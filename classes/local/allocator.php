<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_groupdist\local;

/**
 * Pure, deterministic distribution engine.
 *
 * No database access: candidates, capacities and existing memberships come in
 * as plain arrays, the result goes out as an {@see allocation}. Given the same
 * inputs and seed the output is identical, which is what lets the preview web
 * service and the (possibly minutes-later) apply step recompute the same plan
 * instead of persisting it.
 *
 * Multi-rule semantics (all rules always apply — an implicit AND):
 * keep-together rules jointly cluster users by the composite tuple of their
 * values; keep-apart rules each add "no two users sharing a value in one
 * group", enforced simultaneously via per-group held-value sets keyed by
 * (rule, value). List position is the priority: when a pair is bound together
 * and separated at once, the rule closer to the top of the list prevails and
 * the loser's violations are counted; when no group satisfies every apart
 * rule, violations are taken lexicographically — the lowest-priority rule
 * yields first. A balance rule sits in the same comparison but ranks
 * groups instead of refusing them: it contributes how many holders of the
 * participant's value a group already has, where a keep-apart rule
 * contributes held or not, so each value is spread over the groups in
 * proportion (30 holders over 8 groups land 4, 4, 4, 4, 4, 4, 3, 3) and a
 * balance rule is never infeasible. A grade rule is balance over a number
 * rather than a value: it contributes the group's count of graded members and
 * their running sum, so graded participants, highest grade first, go to the
 * group with the fewest graded members, ties to the lowest sum, which brings
 * the group averages together; a participant without a grade is placed by the
 * other rules and group size alone. Equal sums are equal averages only while
 * the graded counts are equal, so a swap pass then exchanges pairs of placed
 * participants who differ in nothing but that grade until no exchange brings
 * the averages closer ({@see improve_grade()}). Capacity is a hard constraint.
 *
 * A suited rule compares a participant with a group instead of with the other
 * participants: whoever needs a feature costs 1 in a group that does not serve
 * them and 0 in one that does. A feature that counts people is a supply, used
 * up as they are placed. With 'must' the rule is the other hard constraint: an
 * unsuited group is never chosen, and a participant no suited group has a seat
 * for stays without a group. That makes the order of placement matter, so
 * whoever must have a feature is placed first, fewest suited groups first, then,
 * among the participants placed one by one, whoever a rule at the top of the
 * list prefers to serve.
 *
 * A nearest rule costs a participant the square of the distance to the group, in
 * steps of the rule's tolerance: the square spares anybody a very long trip, and
 * within one step the rules below decide. The distances come in as whole
 * metres; whoever has none is placed by the other rules. When it is the first
 * rule that spreads people, whoever would lose most with their second best group
 * is placed first, and a swap pass follows ({@see self::improve_nearest()}).
 *
 * A candidate who already belongs to a selected group (possible only with the
 * ignore-grouped filter off) is kept there: it is never written anywhere, never
 * left unassigned, and counts as placed. Its rule values still bind the others:
 * an apart value it holds counts as held by each of its groups, and a together
 * cluster with its composite value prefers its group. Members who are not
 * candidates (left out by the role or cohort filter) are not considered.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class allocator {
    /**
     * @var int Version of the plans this class gives: raised whenever the same
     *   inputs would give another plan. The fingerprint carries it, so a plan
     *   previewed by an earlier version of the code is refused as stale instead
     *   of being applied as another one ({@see distribution::compute_fingerprint()}).
     */
    public const VERSION = 3;

    /** @var string Warning: users left without a group (no selected group had room left). */
    public const WARNING_UNASSIGNED = 'unassigned';

    /** @var string Warning: an affinity cluster did not fit one group and was split. */
    public const WARNING_SPLIT = 'affinitysplit';

    /** @var string Warning: keep-apart impossible for a (rule, value) — violations counted. */
    public const WARNING_APART = 'apartinfeasible';

    /** @var string Warning: users without a value in a rule's source. */
    public const WARNING_NOVALUE = 'novalue';

    /** @var string Warning: together and apart rules bound the same pair; priority decided. */
    public const WARNING_CONTRADICTION = 'affinitycontradiction';

    /** @var string Warning: participants who need a feature placed, for lack of a suited seat, in a group without it. */
    public const WARNING_UNSUITED = 'unsuited';

    /** @var string Warning: participants left without a group because they must have a feature no free seat offers. */
    public const WARNING_MUST = 'suitedmust';

    /** @var string Warning: participants without an answer, taken as needing the feature. */
    public const WARNING_ASSUMED = 'suitedassumed';

    /** @var string Separator joining composite key components; a value may hold it too ({@see self::join_values()}). */
    private const KEY_SEPARATOR = "\x1F";

    /** @var string Spread kind: keep apart, a group holding the value or not. */
    private const SPREAD_APART = 'apart';

    /** @var string Spread kind: balance a value, how many holders a group has. */
    private const SPREAD_BALANCE = 'balance';

    /** @var string Spread kind: balance a grade, a group's graded members and their sum. */
    private const SPREAD_NUMERIC = 'numeric';

    /** @var string Spread kind: a suited rule, whether the group serves who needs its feature. */
    private const SPREAD_SUITED = 'suited';

    /** @var string Spread kind: a nearest rule, how far the group is. */
    private const SPREAD_NEAREST = 'nearest';

    /** @var int Metres of one step of a nearest rule without a tolerance. */
    private const FINEST_STEP = 100;

    /**
     * @var int Cost, for somebody measured, of a group without a location: more than any distance
     *   on Earth in the finest steps, about 4 x 10^10, and far from overflowing in a sum of thousands.
     */
    private const COST_UNKNOWN = 10 ** 11;

    /** @var int Fixed-point scale of a grade: five decimals, the precision core stores. */
    private const NUMERIC_SCALE = 100000;

    /** @var int Most sweeps over the pairs of groups the swap pass makes per grade or nearest rule. */
    private const SWAP_SWEEPS = 10;

    /**
     * Run the allocation.
     *
     * @param array $userids Candidate user ids, already in the requested order
     *   (the seeded shuffle for the random order happens here).
     * @param array $affinity List of per-rule value maps, index-aligned with
     *   the options ruleset: [ruleindex => [userid => value]]; null/'' = no
     *   value. Ignored when the options carry no affinity rule.
     * @param array $groups Ordered list of arrays with keys: 'id' (int),
     *   'capacity' (int|null, null = unlimited), 'current' (int),
     *   'existing' (map of userid => true for current members) and, for the
     *   suited rules, 'features' (field id => 'has' (bool) and 'left' (int|null)).
     * @param options $options The distribution options (allocateby, ruleset, seed).
     * @param array $distances What the nearest rule measures: rule index => user id => group id => whole
     *   metres. A user who is absent was not measured; null, or a missing group, is a group without a location.
     * @return allocation The computed assignment plus typed warnings.
     */
    public static function allocate(
        array $userids,
        array $affinity,
        array $groups,
        options $options,
        array $distances = []
    ): allocation {
        $result = new allocation();
        $state = [];
        foreach ($groups as $group) {
            $capacity = $group['capacity'];
            $state[] = [
                'id' => (int) $group['id'],
                'remaining' => ($capacity === null) ? PHP_INT_MAX : max(0, (int) $capacity),
                'final' => (int) $group['current'],
                'existing' => $group['existing'] ?? [],
                'values' => [],
                'graded' => [],
                'sums' => [],
                'features' => $group['features'] ?? [],
                'suited' => [],
                'assigned' => [],
            ];
            $result->assignments[(int) $group['id']] = [];
        }

        $userids = array_values(array_unique(array_map('intval', $userids)));
        if ($options->allocateby === options::ALLOCATE_RANDOM) {
            $userids = self::seeded_shuffle($userids, $options->seed);
        }

        if (!$state || !$userids) {
            return $result;
        }

        [$kept, $userids] = self::keep_existing($state, $userids);
        if ($options->affinityrules->is_empty()) {
            self::fill_balanced($state, $userids, $result);
        } else {
            $rules = $options->affinityrules->get_rules();
            $costs = self::nearest_costs($rules, $distances, $userids, array_column($state, 'id'));
            self::fill_rules($state, $userids, $kept, $affinity, $rules, $costs, $result);
        }

        foreach ($state as $groupstate) {
            $result->assignments[$groupstate['id']] = $groupstate['assigned'];
            foreach ($groupstate['suited'] as $i => $facts) {
                $result->suited[$i][$groupstate['id']] = $facts;
            }
        }
        self::record_distances($result, $distances);
        foreach ($result->suited as $i => $bygroup) {
            $unsuited = array_sum(array_column($bygroup, 'unsuited'));
            if ($unsuited > 0) {
                $result->warnings[] = ['type' => self::WARNING_UNSUITED, 'rule' => $i, 'count' => $unsuited];
            }
        }
        if ($result->unassigned) {
            $result->warnings[] = ['type' => self::WARNING_UNASSIGNED, 'count' => count($result->unassigned)];
        }
        return $result;
    }

    /**
     * Take the candidates who already belong to a selected group out of the placement.
     *
     * They stay where they are and count as placed; the group's current count
     * already includes them, so they take no capacity. Placement never sees
     * them, which is what lets every placement path ignore existing members.
     *
     * @param array $state Group state.
     * @param array $userids Ordered candidate ids.
     * @return array [kept, free]: kept maps userid => list of the state indexes
     *   of the user's selected groups; free lists the others in candidate order.
     */
    private static function keep_existing(array $state, array $userids): array {
        $kept = [];
        $free = [];
        foreach ($userids as $userid) {
            $indexes = [];
            foreach ($state as $index => $groupstate) {
                if (isset($groupstate['existing'][$userid])) {
                    $indexes[] = $index;
                }
            }
            if ($indexes) {
                $kept[$userid] = $indexes;
            } else {
                $free[] = $userid;
            }
        }
        return [$kept, $free];
    }

    /**
     * Multi-rule fill: cluster by composite together-keys, spread apart, balance and grade values.
     *
     * Keep-apart, balance and grade rules are the "spread" rules. The first
     * two read the per-group count of holders of each (rule, value), apart as
     * held or not, balance as the count itself; a grade rule reads the group's
     * graded members and the sum of their grades instead, in integers (grade
     * times NUMERIC_SCALE), so no float comparison decides a placement. The
     * users kept in their groups ({@see keep_existing()}) are not placed, but
     * their values are: each spread value they hold, and each grade, counts in
     * each of their groups, and a cluster sharing their composite together
     * value prefers their groups. What they use of a feature is already taken
     * out of the 'left' the caller gives, together with every other member's.
     * The no-value warnings count neither the kept users nor the ones left
     * without a group: their text says "were allocated".
     *
     * @param array $state Group state, modified in place.
     * @param array $userids Ordered ids of the candidates to place.
     * @param array $kept Users kept in their groups: userid => list of state indexes.
     * @param array $affinity Per-rule value maps ([ruleindex => [userid => value]]).
     * @param array $rules The ruleset entries ('source' and 'mode'), position = priority.
     * @param array $costs Nearest rule index => user id => group id => cost, from {@see self::nearest_costs()}.
     * @param allocation $result Receives unassigned users and warnings.
     * @return void
     */
    private static function fill_rules(
        array &$state,
        array $userids,
        array $kept,
        array $affinity,
        array $rules,
        array $costs,
        allocation $result
    ): void {
        $val = function (int $ruleindex, int $userid) use ($affinity): string {
            return trim((string) ($affinity[$ruleindex][$userid] ?? ''));
        };

        // The spread rules map rule index => SPREAD_* kind, in priority order.
        $togetheridx = [];
        $spread = [];
        $suited = [];
        foreach ($rules as $i => $rule) {
            if ($rule['mode'] === options::AFFINITY_TOGETHER) {
                $togetheridx[] = $i;
            } else if ($rule['mode'] === options::AFFINITY_SUITED) {
                $spread[$i] = self::SPREAD_SUITED;
                $suited[$i] = $rule + ['needs' => []];
                foreach ($userids as $userid) {
                    if (ruleset::needs($rule, $val($i, $userid))) {
                        $suited[$i]['needs'][$userid] = true;
                    }
                }
            } else if ($rule['mode'] === options::AFFINITY_NEAREST) {
                $spread[$i] = self::SPREAD_NEAREST;
            } else if (ruleset::is_grade_source($rule['source'])) {
                $spread[$i] = self::SPREAD_NUMERIC;
            } else {
                $spread[$i] = ($rule['mode'] === options::AFFINITY_BALANCE) ? self::SPREAD_BALANCE : self::SPREAD_APART;
            }
        }
        $apartidx = array_keys($spread, self::SPREAD_APART, true);
        $numericidx = array_keys($spread, self::SPREAD_NUMERIC, true);

        /* Each grade once, as a fixed-point integer: rule index => userid =>
           int, users without a grade absent. Read by $num() below. */
        $numbers = [];
        foreach ($numericidx as $i) {
            $numbers[$i] = [];
            foreach ($affinity[$i] ?? [] as $userid => $value) {
                $value = trim((string) $value);
                if ($value !== '' && is_numeric($value)) {
                    $numbers[$i][(int) $userid] = (int) round((float) $value * self::NUMERIC_SCALE);
                }
            }
        }
        $num = function (int $ruleindex, int $userid) use ($numbers): ?int {
            return $numbers[$ruleindex][$userid] ?? null;
        };

        // The kept users' spread values count in their groups from the start,
        // and their composite together values say which groups a cluster prefers.
        $anchors = [];
        foreach ($kept as $userid => $indexes) {
            $key = $togetheridx ? self::together_key($togetheridx, $userid, $val) : null;
            foreach ($indexes as $index) {
                foreach ($spread as $i => $kind) {
                    if ($kind === self::SPREAD_SUITED || $kind === self::SPREAD_NEAREST) {
                        continue;
                    }
                    if ($kind === self::SPREAD_NUMERIC) {
                        $grade = $num($i, $userid);
                        if ($grade !== null) {
                            $state[$index]['graded'][$i] = ($state[$index]['graded'][$i] ?? 0) + 1;
                            $state[$index]['sums'][$i] = ($state[$index]['sums'][$i] ?? 0) + $grade;
                        }
                        continue;
                    }
                    $value = $val($i, $userid);
                    if ($value !== '') {
                        $valuekey = $i . self::KEY_SEPARATOR . $value;
                        $state[$index]['values'][$valuekey] = ($state[$index]['values'][$valuekey] ?? 0) + 1;
                    }
                }
                if ($key !== null) {
                    $anchors[$key][$index] = ($anchors[$key][$index] ?? 0) + 1;
                }
            }
        }

        // The rule that orders the participants placed one by one: the first one that spreads them.
        $ordering = array_diff_key($spread, $suited);
        $first = array_key_first($ordering);
        $open = array_column(array_filter($state, fn(array $group): bool => $group['remaining'] > 0), 'id');

        // Cluster construction: composite tuple of every together rule's value.
        // Users empty on ALL together components fall to the singleton pool.
        $clusters = [];
        $singles = [];
        if ($togetheridx) {
            $map = [];
            foreach ($userids as $userid) {
                $key = self::together_key($togetheridx, $userid, $val);
                if ($key === null) {
                    $singles[] = $userid;
                } else {
                    $map[$key][] = $userid;
                }
            }
            foreach ($map as $key => $members) {
                $parts = [];
                // Every member holds the same values, so the first one's name the cluster.
                $values = array_map(fn(int $i): string => $val($i, $members[0]), $togetheridx);
                foreach (array_combine($togetheridx, $values) as $i => $value) {
                    if ($value !== '') {
                        $parts[] = ['rule' => $i, 'value' => $value];
                    }
                }
                $clusters[] = [
                    'key' => (string) $key,
                    'value' => implode(' / ', $values),
                    'parts' => $parts,
                    'members' => $members,
                ];
            }
            usort($clusters, function (array $a, array $b): int {
                $bysize = count($b['members']) <=> count($a['members']);
                return $bysize !== 0 ? $bysize : strcmp($a['key'], $b['key']);
            });
            /* The participants placed one by one after the clusters take the
               grade greedy's order too: highest grade first. */
            $singles = self::order_by_needs($singles, $suited);
            if ($first !== null && $spread[$first] === self::SPREAD_NEAREST) {
                $singles = self::order_by_loss($singles, $costs[$first], $open);
            } else if ($numericidx) {
                $singles = self::order_by_grade($singles, $numericidx[0], $num);
            }
        } else {
            /* No together rule: everyone is placed one by one, ordered by the
               highest-priority spread rule that has an order of its own (see
               order_by_first_spread()). Inside each of its value groups,
               whoever needs a feature comes first. */
            $singles = self::order_by_needs($userids, $suited);
            if ($first !== null && $spread[$first] === self::SPREAD_NEAREST) {
                $singles = self::order_by_loss($singles, $costs[$first], $open);
            } else if ($ordering) {
                $singles = self::order_by_first_spread($singles, $ordering, $val, $num);
            }
        }
        // The suited rules above every other rule order the whole list, whatever the rules below them do.
        $others = array_diff(array_keys($rules), array_keys($suited));
        $leading = $others ? array_filter($suited, fn(int $i): bool => $i < min($others), ARRAY_FILTER_USE_KEY) : $suited;
        $singles = self::order_by_needs($singles, $leading);

        // Contradiction scan: a pair inside one cluster sharing an apart value.
        // The composite binds every pair through the highest-priority together
        // rule; comparing that against the apart rule's position decides. A
        // balance rule takes no member out of a cluster, so it is not scanned.
        // Listed above the together rules it can still split one that another
        // group would take whole: its cost ranks the groups before the fit
        // does ({@see self::place_cluster()}).
        $ejected = [];
        if ($clusters && $apartidx) {
            $mintogether = $togetheridx[0];
            $contradictions = [];
            foreach ($clusters as &$cluster) {
                foreach ($apartidx as $i) {
                    $byvalue = [];
                    foreach ($cluster['members'] as $userid) {
                        $value = $val($i, $userid);
                        if ($value !== '') {
                            $byvalue[$value][] = $userid;
                        }
                    }
                    foreach ($byvalue as $members) {
                        if (count($members) < 2) {
                            continue;
                        }
                        if ($i < $mintogether) {
                            // Apart outranks the together bond: keep the first
                            // member, eject the rest to be placed separately.
                            $eject = array_slice($members, 1);
                            $cluster['members'] = array_values(array_diff($cluster['members'], $eject));
                            $ejected = array_merge($ejected, $eject);
                            $winner = $i;
                        } else {
                            // The together bond prevails; the apart violations
                            // are inevitable and get counted at placement.
                            $winner = $mintogether;
                        }
                        $contradictions[$winner] = ($contradictions[$winner] ?? 0) + count($members) - 1;
                    }
                }
            }
            unset($cluster);
            ksort($contradictions);
            foreach ($contradictions as $rule => $count) {
                $result->warnings[] = ['type' => self::WARNING_CONTRADICTION, 'rule' => $rule, 'count' => $count];
            }
        }

        // Placement. Violations aggregate per (rule, value) for the warnings.
        $violations = [];
        $mintogether = $togetheridx ? $togetheridx[0] : null;
        $lookup = ['val' => $val, 'num' => $num, 'suited' => $suited, 'costs' => $costs];
        $units = self::order_by_choice($state, $clusters, array_merge($ejected, $singles), $suited);
        foreach ($units as $unit) {
            if (is_array($unit)) {
                $prefer = $anchors[$unit['key']] ?? [];
                self::place_cluster($state, $unit, $spread, $mintogether, $prefer, $lookup, $violations, $result);
            } else {
                self::place_single($state, $unit, $spread, $lookup, $violations, $result);
            }
        }

        /* The swap pass of each grade or nearest rule, in priority order. A swap
           exchanges two participants identical on every other rule, so it
           changes no other rule's counts, sums or distances, and the later
           passes leave what the earlier ones did alone. Only the participants
           placed one by one move: a together cluster, an ejected member and a
           kept member stay put. */
        $passes = array_intersect($spread, [self::SPREAD_NUMERIC, self::SPREAD_NEAREST]);
        if ($passes) {
            $where = [];
            foreach ($state as $index => $groupstate) {
                foreach ($groupstate['assigned'] as $userid) {
                    if (!$togetheridx || self::together_key($togetheridx, $userid, $val) === null) {
                        $where[$userid] = $index;
                    }
                }
            }
            foreach ($passes as $i => $pass) {
                $holds = function (int $userid) use ($rules, $spread, $i, $val, $num, $costs, $suited, $pass): array {
                    $parts = [];
                    foreach (array_keys($rules) as $j) {
                        if ($j === $i) {
                            continue;
                        }
                        $kind = $spread[$j] ?? '';
                        $parts[] = match (true) {
                            $kind === self::SPREAD_NUMERIC => (string) ($num($j, $userid) ?? ''),
                            $kind === self::SPREAD_NEAREST => implode(',', $costs[$j][$userid] ?? []),
                            // All a suited rule weighs of somebody is whether they need the feature.
                            $kind === self::SPREAD_SUITED && $pass === self::SPREAD_NEAREST
                                => isset($suited[$j]['needs'][$userid]) ? '1' : '',
                            default => $val($j, $userid),
                        };
                    }
                    return $parts;
                };
                if ($pass === self::SPREAD_NEAREST) {
                    self::improve_nearest($state, $where, $costs[$i], $holds);
                    continue;
                }
                $signature = fn(int $userid): string => self::join_values($holds($userid));
                self::improve_grade($state, $i, $where, $num, $signature);
            }
        }

        /* Per-rule no-value warnings, ahead of the others (informative; empty
           values never constrain). A rule that takes a missing answer for a yes
           was applied to everybody without one, placed or not. Whoever is
           outside the cohort or group of a suited rule has answered: they do
           not belong to it. A nearest rule has no values: whoever builds the
           distances knows why somebody has none. */
        $placed = array_diff($userids, $result->unassigned);
        $novalue = [];
        foreach ($rules as $i => $rule) {
            if (
                (isset($suited[$i]) && ruleset::is_membership_source($rule['source']))
                || ($spread[$i] ?? '') === self::SPREAD_NEAREST
            ) {
                continue;
            }
            $assumed = isset($suited[$i]) && $rule['unanswered'];
            $missing = array_filter($assumed ? $userids : $placed, fn(int $userid): bool => $val($i, $userid) === '');
            if ($missing) {
                $novalue[] = [
                    'type' => $assumed ? self::WARNING_ASSUMED : self::WARNING_NOVALUE,
                    'rule' => $i,
                    'count' => count($missing),
                ];
            }
        }
        $result->warnings = array_merge($novalue, $result->warnings);

        ksort($violations);
        foreach ($violations as $i => $byvalue) {
            ksort($byvalue);
            foreach ($byvalue as $value => $count) {
                $result->warnings[] = [
                    'type' => self::WARNING_APART,
                    'rule' => $i,
                    'value' => (string) $value,
                    'count' => $count,
                ];
            }
        }
    }

    /**
     * What each group costs each participant to place, for the nearest rules.
     *
     * The square of the distance in whole steps of the rule's tolerance.
     *
     * @param array $rules The ruleset entries.
     * @param array $distances Rule index => user id => group id => metres or null.
     * @param int[] $userids The participants to place.
     * @param int[] $groupids The groups, in state order.
     * @return array Rule index => user id => group id => cost; a participant who was not measured is absent.
     */
    private static function nearest_costs(array $rules, array $distances, array $userids, array $groupids): array {
        $costs = [];
        foreach ($rules as $i => $rule) {
            if ($rule['mode'] !== options::AFFINITY_NEAREST) {
                continue;
            }
            $step = self::nearest_step($rule);
            $costs[$i] = [];
            foreach ($userids as $userid) {
                if (!isset($distances[$i][$userid])) {
                    continue;
                }
                $row = [];
                foreach ($groupids as $groupid) {
                    $metres = $distances[$i][$userid][$groupid] ?? null;
                    $row[$groupid] = ($metres === null) ? self::COST_UNKNOWN : intdiv($metres, $step) ** 2;
                }
                $costs[$i][$userid] = $row;
            }
        }
        return $costs;
    }

    /**
     * The step in which a nearest rule compares distances: groups in the same one are equally near.
     *
     * @param array $rule The nearest rule.
     * @return int The step, in metres.
     */
    public static function nearest_step(array $rule): int {
        return ($rule['tolerance'] > 0) ? $rule['tolerance'] * 1000 : self::FINEST_STEP;
    }

    /**
     * Record, per group, how far its new members are from it.
     *
     * @param allocation $result The finished assignment; receives the facts.
     * @param array $distances Rule index => user id => group id => metres or null.
     * @return void
     */
    private static function record_distances(allocation $result, array $distances): void {
        foreach ($distances as $i => $byuser) {
            $result->nearest[$i] = [];
            foreach ($result->assignments as $groupid => $userids) {
                $facts = ['measured' => 0, 'metres' => 0, 'longest' => 0, 'nearest' => 0];
                foreach ($userids as $userid) {
                    $metres = $byuser[$userid][$groupid] ?? null;
                    if ($metres === null) {
                        continue;
                    }
                    $known = array_filter($byuser[$userid], fn(?int $other): bool => $other !== null);
                    $facts['measured']++;
                    $facts['metres'] += $metres;
                    $facts['longest'] = max($facts['longest'], $metres);
                    $facts['nearest'] += ($metres === min($known)) ? 1 : 0;
                }
                if ($facts['measured'] > 0) {
                    $result->nearest[$i][$groupid] = $facts;
                }
            }
        }
    }

    /**
     * Order users so that whoever needs a feature comes first.
     *
     * By the rules in priority order: who needs the first rule's feature, then
     * the second's among them, and so on. Users alike keep their given order.
     *
     * @param array $userids Ordered user ids.
     * @param array $suited Suited rules to order by (rule index => rule with its 'needs' map).
     * @return array The reordered user ids.
     */
    private static function order_by_needs(array $userids, array $suited): array {
        if (!$suited || !$userids) {
            return $userids;
        }
        $buckets = [];
        foreach ($userids as $userid) {
            $bits = '';
            foreach ($suited as $rule) {
                $bits .= isset($rule['needs'][$userid]) ? '1' : '0';
            }
            $buckets[$bits][] = $userid;
        }
        // The keys have one length, so string order is the order of the bits.
        krsort($buckets, SORT_STRING);
        return array_merge(...array_values($buckets));
    }

    /**
     * The order of placement: clusters, then users one by one, whoever must have a feature first.
     *
     * A seat of a suited group taken by somebody who could sit anywhere may be
     * the only one another participant can take, and a 'must' rule would leave
     * that one without a group. So the clusters and the users with such a need
     * go before all the others, those with the fewest suited groups first.
     *
     * @param array $state Group state.
     * @param array $clusters Clusters in their order.
     * @param array $singles User ids placed one by one, in their order.
     * @param array $suited Suited rules (rule index => rule with its 'needs' map).
     * @return array List of clusters (arrays) and user ids (ints).
     */
    private static function order_by_choice(array $state, array $clusters, array $singles, array $suited): array {
        $units = array_merge($clusters, $singles);
        $musts = array_filter($suited, fn(array $rule): bool => $rule['must'] && $rule['needs']);
        if (!$musts) {
            return $units;
        }
        $first = [];
        $rest = [];
        foreach ($units as $position => $unit) {
            $members = is_array($unit) ? $unit['members'] : [$unit];
            $asked = array_filter($musts, function (array $rule) use ($members): bool {
                return (bool) array_intersect_key(array_flip($members), $rule['needs']);
            });
            if (!$asked) {
                $rest[] = $unit;
                continue;
            }
            $choices = 0;
            foreach ($state as $groupstate) {
                foreach ($asked as $rule) {
                    if (!self::serves($groupstate, $rule)) {
                        continue 2;
                    }
                }
                $choices++;
            }
            $first[] = [$choices, $position, $unit];
        }
        usort($first, fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        return array_merge(array_column($first, 2), $rest);
    }

    /**
     * Whether a group serves one more person who needs what a suited rule asks for.
     *
     * @param array $groupstate The group's state entry.
     * @param array $rule The suited rule.
     * @return bool True when it does.
     */
    private static function serves(array $groupstate, array $rule): bool {
        $feature = $groupstate['features'][$rule['feature']] ?? ['has' => false, 'left' => null];
        if ($rule['without']) {
            return !$feature['has'];
        }
        return $feature['has'] && ($feature['left'] === null || $feature['left'] > 0);
    }

    /**
     * How many of a chunk's members each suited rule would leave unserved in a group.
     *
     * Two rules may draw on one supply, so what is missing of it is counted over
     * everybody the chunk brings to it, and held against each of those rules.
     *
     * @param array $groupstate The group's state entry.
     * @param array $chunk Candidate member ids.
     * @param array $suited Suited rules (rule index => rule with its 'needs' map).
     * @return array Rule index => members unserved.
     */
    private static function count_unserved(array $groupstate, array $chunk, array $suited): array {
        if (!$suited) {
            return [];
        }
        $chunk = array_flip($chunk);
        $needing = [];
        $drawing = [];
        foreach ($suited as $i => $rule) {
            $needing[$i] = array_intersect_key($chunk, $rule['needs']);
            if (!$rule['without']) {
                $drawing[$rule['feature']] = ($drawing[$rule['feature']] ?? []) + $needing[$i];
            }
        }
        $unserved = [];
        foreach ($suited as $i => $rule) {
            $count = count($needing[$i]);
            $feature = $groupstate['features'][$rule['feature']] ?? ['has' => false, 'left' => null];
            if ($rule['without']) {
                $unserved[$i] = $feature['has'] ? $count : 0;
            } else if (!$feature['has']) {
                $unserved[$i] = $count;
            } else {
                $missing = ($feature['left'] === null) ? 0 : max(0, count($drawing[$rule['feature']]) - $feature['left']);
                $unserved[$i] = min($count, $missing);
            }
        }
        return $unserved;
    }

    /**
     * Whether a 'must' rule keeps a chunk out of a group.
     *
     * @param array $unserved Members unserved per rule, from {@see self::count_unserved()}.
     * @param array $suited Suited rules.
     * @return bool True when one does.
     */
    private static function is_refused(array $unserved, array $suited): bool {
        foreach ($unserved as $i => $count) {
            if ($count > 0 && $suited[$i]['must']) {
                return true;
            }
        }
        return false;
    }

    /**
     * The composite together key of one user, or null when every component is empty.
     *
     * @param array $togetheridx Together rule indexes in priority order.
     * @param int $userid The user.
     * @param callable $val Value lookup: fn (ruleindex, userid) => trimmed string.
     * @return string|null The components, joined by {@see self::join_values()}.
     */
    private static function together_key(array $togetheridx, int $userid, callable $val): ?string {
        $parts = [];
        $allempty = true;
        foreach ($togetheridx as $i) {
            $value = $val($i, $userid);
            $parts[] = $value;
            if ($value !== '') {
                $allempty = false;
            }
        }
        return $allempty ? null : self::join_values($parts);
    }

    /**
     * One key for a list of values, different for every different list.
     *
     * A value is free text and may hold the separator: it is escaped, and so is
     * the escape character. For identity only: what a list holds is read from
     * the values, never back from its key.
     *
     * @param array $values The values.
     * @return string The key.
     */
    private static function join_values(array $values): string {
        return implode(self::KEY_SEPARATOR, array_map(function (string $value): string {
            return strtr($value, ["\x1E" => "\x1E1", self::KEY_SEPARATOR => "\x1E2"]);
        }, $values));
    }

    /**
     * Place one cluster, splitting across groups when it does not fit.
     *
     * Groups are chosen by a lexicographic key in rule priority order: the
     * cost of each spread rule above the highest together rule, then the
     * pull of the cluster's kept members (more of them in a group is better),
     * then whether the group takes the whole cluster and, when it does not,
     * the most remaining capacity, so the cluster is split into few parts,
     * then the cost of the spread rules below it. The smallest final size, as
     * in the fill without rules, and the group order decide the ties. The fit
     * comes before the lower rules because their cost is that of the members
     * the group takes: the fewer it takes, the cheaper it looks. A nearest rule
     * weighs the whole cluster whatever the group takes of it, or a far group
     * with one seat would look nearer than a near one with ten.
     *
     * A group that would leave unserved a member who must have a feature is not
     * a choice for the cluster. When that leaves none although seats are free,
     * those members leave the cluster and are placed one by one, and the
     * cluster goes on without them.
     *
     * @param array $state Group state, modified in place.
     * @param array $cluster Cluster entry ('key', 'value', 'parts' and 'members').
     * @param array $spread Spread rules in priority order: rule index => SPREAD_* kind.
     * @param int|null $mintogether Index of the highest-priority together rule.
     * @param array $prefer Kept members sharing the cluster's key: state index => count.
     * @param array $lookup The value lookups: 'val' fn (ruleindex, userid) => trimmed
     *   string, 'num' fn (ruleindex, userid) => fixed-point grade or null,
     *   'suited' the suited rules (rule index => rule with its 'needs' map) and
     *   'costs' the nearest rules' costs, from {@see self::nearest_costs()}.
     * @param array $violations Aggregated (rule => value => count), modified in place.
     * @param allocation $result Receives unassigned users and warnings.
     * @return void
     */
    private static function place_cluster(
        array &$state,
        array $cluster,
        array $spread,
        ?int $mintogether,
        array $prefer,
        array $lookup,
        array &$violations,
        allocation $result
    ): void {
        $remainder = $cluster['members'];
        $parts = [];
        while ($remainder) {
            $best = null;
            $bestkey = null;
            $refused = false;
            foreach ($state as $index => $groupstate) {
                if ($groupstate['remaining'] <= 0) {
                    continue;
                }
                $take = min(count($remainder), $groupstate['remaining']);
                $chunk = array_slice($remainder, 0, $take);
                $unserved = self::count_unserved($groupstate, $chunk, $lookup['suited']);
                if (self::is_refused($unserved, $lookup['suited'])) {
                    $refused = true;
                    continue;
                }
                $chunkvector = self::chunk_costs($groupstate, $chunk, $remainder, $spread, $lookup);
                /* Remaining capacity ranks only the groups the cluster does not
                   fit: a group without a seat limit has more of it than any
                   other, always, and would take every cluster. */
                $overflow = count($remainder) > $groupstate['remaining'];
                $room = $overflow ? $groupstate['remaining'] : 0;
                $bond = [-($prefer[$index] ?? 0), (int) $overflow, -$room];
                $key = [];
                $bound = false;
                foreach ($chunkvector as $i => $costs) {
                    if (!$bound && $mintogether !== null && $i > $mintogether) {
                        $key = array_merge($key, $bond);
                        $bound = true;
                    }
                    $key = array_merge($key, $costs);
                }
                if (!$bound) {
                    $key = array_merge($key, $bond);
                }
                $key = array_merge($key, [$groupstate['final'], $index]);
                if ($best === null || $key < $bestkey) {
                    $best = $index;
                    $bestkey = $key;
                }
            }
            if ($best === null && $refused) {
                foreach ($lookup['suited'] as $rule) {
                    $leaving = $rule['must'] ? array_intersect_key(array_flip($remainder), $rule['needs']) : [];
                    foreach (array_keys($leaving) as $userid) {
                        $index = self::place_single($state, $userid, $spread, $lookup, $violations, $result);
                        if ($index !== null) {
                            $parts[$index] = true;
                        }
                    }
                    $remainder = array_values(array_diff($remainder, array_keys($leaving)));
                }
                continue;
            }
            if ($best === null) {
                $result->unassigned = array_merge($result->unassigned, $remainder);
                break;
            }

            $take = min(count($remainder), $state[$best]['remaining']);
            self::assign_many($state[$best], array_slice($remainder, 0, $take), $spread, $lookup, $violations);
            $remainder = array_slice($remainder, $take);
            $parts[$best] = true;
        }
        if (count($parts) > 1) {
            $result->warnings[] = [
                'type' => self::WARNING_SPLIT,
                'value' => $cluster['value'],
                'parts' => $cluster['parts'],
                'count' => count($parts),
            ];
        }
    }

    /**
     * Place one unclustered user (no together rule, ejected users, no-value pool).
     *
     * Groups are chosen by (the entries of each spread rule in priority order,
     * smallest final size, group order): a keep-apart rule's entry is 1 when
     * the group already holds the user's value, a balance rule's is how many
     * holders of it the group has, and a grade rule's is the pair (graded
     * members, sum of their grades), so a graded user goes to the group with
     * the fewest graded members, ties to the lowest sum. A user without the
     * value or the grade contributes a constant, which ranks no group. A suited
     * rule's entry is 1 when the user needs its feature and the group does not
     * serve them, which a 'must' rule turns into a refusal, and a nearest rule's
     * is the group's cost for them. For a
     * user with no spread value this is a balanced fill.
     *
     * @param array $state Group state, modified in place.
     * @param int $userid The user to place.
     * @param array $spread Spread rules in priority order: rule index => SPREAD_* kind.
     * @param array $lookup The value lookups and the suited rules, as for place_cluster().
     * @param array $violations Aggregated (rule => value => count), modified in place.
     * @param allocation $result Receives unassigned users and the 'must' warnings.
     * @return int|null The state index of the group chosen; null when there was none.
     */
    private static function place_single(
        array &$state,
        int $userid,
        array $spread,
        array $lookup,
        array &$violations,
        allocation $result
    ): ?int {
        $best = null;
        $bestkey = null;
        $refusedby = null;
        foreach ($state as $index => $groupstate) {
            if ($groupstate['remaining'] <= 0) {
                continue;
            }
            $unserved = self::count_unserved($groupstate, [$userid], $lookup['suited']);
            if (self::is_refused($unserved, $lookup['suited'])) {
                foreach ($unserved as $i => $count) {
                    if ($count > 0 && $lookup['suited'][$i]['must']) {
                        $refusedby = min($refusedby ?? $i, $i);
                    }
                }
                continue;
            }
            $vector = [];
            foreach ($spread as $i => $kind) {
                if ($kind === self::SPREAD_SUITED) {
                    $vector[] = $unserved[$i];
                    continue;
                }
                if ($kind === self::SPREAD_NEAREST) {
                    $vector[] = $lookup['costs'][$i][$userid][$groupstate['id']] ?? 0;
                    continue;
                }
                if ($kind === self::SPREAD_NUMERIC) {
                    $graded = $lookup['num']($i, $userid) !== null;
                    $vector[] = $graded ? ($groupstate['graded'][$i] ?? 0) : 0;
                    $vector[] = $graded ? ($groupstate['sums'][$i] ?? 0) : 0;
                    continue;
                }
                $value = $lookup['val']($i, $userid);
                $count = ($value === '') ? 0 : ($groupstate['values'][$i . self::KEY_SEPARATOR . $value] ?? 0);
                $vector[] = ($kind === self::SPREAD_BALANCE) ? $count : min(1, $count);
            }
            $key = array_merge($vector, [$groupstate['final'], $index]);
            if ($best === null || $key < $bestkey) {
                $best = $index;
                $bestkey = $key;
            }
        }
        if ($best === null) {
            $result->unassigned[] = $userid;
            if ($refusedby !== null) {
                self::count_must($result, $refusedby);
            }
            return null;
        }
        self::assign_many($state[$best], [$userid], $spread, $lookup, $violations);
        return $best;
    }

    /**
     * Count one more participant a 'must' rule left without a group.
     *
     * Counted against the rule nearest the top of those that refused a free seat.
     *
     * @param allocation $result Receives the warning, or its raised count.
     * @param int $ruleindex The rule.
     * @return void
     */
    private static function count_must(allocation $result, int $ruleindex): void {
        foreach ($result->warnings as $key => $warning) {
            if ($warning['type'] === self::WARNING_MUST && $warning['rule'] === $ruleindex) {
                $result->warnings[$key]['count']++;
                return;
            }
        }
        $result->warnings[] = ['type' => self::WARNING_MUST, 'rule' => $ruleindex, 'count' => 1];
    }

    /**
     * Cost, per spread rule, of placing a chunk into a group as-is.
     *
     * Keep apart: placing k members sharing a value costs k violations when
     * the group already holds the value, k - 1 otherwise. Balance: the pairs
     * of same-value holders the placement creates, k * c + k * (k - 1) / 2
     * with c holders already in the group, which for one member is c, the
     * count {@see place_single()} compares. A grade rule: the group's graded
     * members and their sum before the placement, the pair place_single()
     * compares, when the chunk carries a grade at all, and a constant
     * otherwise; the chunk is placed whole either way. A suited rule: how many
     * of the chunk the group would not serve ({@see self::count_unserved()}).
     * A nearest rule: the costs of the whole cluster in the group, added up.
     *
     * @param array $groupstate The group's state entry.
     * @param array $chunk Candidate member ids.
     * @param array $cluster Every member still to place, the chunk among them.
     * @param array $spread Spread rules in priority order: rule index => SPREAD_* kind.
     * @param array $lookup The value lookups and the suited rules, as for place_cluster().
     * @return array Rule index => list of costs (one, or two for a grade rule), in priority order.
     */
    private static function chunk_costs(
        array $groupstate,
        array $chunk,
        array $cluster,
        array $spread,
        array $lookup
    ): array {
        $vector = [];
        $unserved = self::count_unserved($groupstate, $chunk, $lookup['suited']);
        foreach ($spread as $i => $kind) {
            if ($kind === self::SPREAD_SUITED) {
                $vector[$i] = [$unserved[$i]];
                continue;
            }
            if ($kind === self::SPREAD_NEAREST) {
                $total = 0;
                foreach ($cluster as $userid) {
                    $total += $lookup['costs'][$i][$userid][$groupstate['id']] ?? 0;
                }
                $vector[$i] = [$total];
                continue;
            }
            if ($kind === self::SPREAD_NUMERIC) {
                $graded = false;
                foreach ($chunk as $userid) {
                    $graded = $graded || ($lookup['num']($i, $userid) !== null);
                }
                $vector[$i] = $graded ? [$groupstate['graded'][$i] ?? 0, $groupstate['sums'][$i] ?? 0] : [0, 0];
                continue;
            }
            $counts = [];
            foreach ($chunk as $userid) {
                $value = $lookup['val']($i, $userid);
                if ($value !== '') {
                    $counts[$value] = ($counts[$value] ?? 0) + 1;
                }
            }
            $total = 0;
            foreach ($counts as $value => $k) {
                $held = $groupstate['values'][$i . self::KEY_SEPARATOR . $value] ?? 0;
                if ($kind === self::SPREAD_BALANCE) {
                    $total += $k * $held + intdiv($k * ($k - 1), 2);
                } else {
                    $total += ($held > 0) ? $k : ($k - 1);
                }
            }
            $vector[$i] = [$total];
        }
        return $vector;
    }

    /**
     * Processing order for rulesets without a together rule.
     *
     * When the first spread rule is a grade rule, by grade (see
     * order_by_grade()). Otherwise by that rule's values: value groups largest
     * first, then value order; users without a value come last. Inside each
     * value group, and among those without a value, members keep candidate
     * order, or, when a grade rule follows, go highest grade first (the order
     * the grade greedy needs), still in candidate order among equal grades.
     *
     * @param array $userids Ordered candidate ids.
     * @param array $spread Spread rules in priority order: rule index => SPREAD_* kind.
     * @param callable $val Value lookup: fn (ruleindex, userid) => trimmed string.
     * @param callable $num Grade lookup: fn (ruleindex, userid) => fixed-point grade or null.
     * @return array The reordered user ids.
     */
    private static function order_by_first_spread(array $userids, array $spread, callable $val, callable $num): array {
        $first = (int) array_key_first($spread);
        $numericidx = array_keys($spread, self::SPREAD_NUMERIC, true);
        if ($spread[$first] === self::SPREAD_NUMERIC) {
            return self::order_by_grade($userids, $first, $num);
        }
        $map = [];
        $novalue = [];
        foreach ($userids as $userid) {
            $value = $val($first, $userid);
            if ($value === '') {
                $novalue[] = $userid;
            } else {
                $map[$value][] = $userid;
            }
        }
        $buckets = [];
        foreach ($map as $value => $members) {
            $buckets[] = ['value' => (string) $value, 'members' => $members];
        }
        usort($buckets, function (array $a, array $b): int {
            $bysize = count($b['members']) <=> count($a['members']);
            return $bysize !== 0 ? $bysize : strcmp($a['value'], $b['value']);
        });
        $ordered = [];
        foreach ($buckets as $bucket) {
            $members = $bucket['members'];
            if ($numericidx) {
                $members = self::order_by_grade($members, $numericidx[0], $num);
            }
            $ordered = array_merge($ordered, $members);
        }
        if ($numericidx) {
            $novalue = self::order_by_grade($novalue, $numericidx[0], $num);
        }
        return array_merge($ordered, $novalue);
    }

    /**
     * Order users by one grade rule: highest grade first, equal grades in
     * their given order, users without a grade last in their given order.
     *
     * @param array $userids Ordered user ids.
     * @param int $ruleindex The grade rule.
     * @param callable $num Grade lookup: fn (ruleindex, userid) => fixed-point grade or null.
     * @return array The reordered user ids.
     */
    private static function order_by_grade(array $userids, int $ruleindex, callable $num): array {
        $graded = [];
        $ungraded = [];
        foreach (array_values($userids) as $position => $userid) {
            $grade = $num($ruleindex, $userid);
            if ($grade === null) {
                $ungraded[] = $userid;
            } else {
                $graded[] = [$grade, $position, $userid];
            }
        }
        // The position makes the comparison total, so the order never depends on the sort.
        usort($graded, function (array $a, array $b): int {
            return ($b[0] <=> $a[0]) ?: ($a[1] <=> $b[1]);
        });
        return array_merge(array_column($graded, 2), $ungraded);
    }

    /**
     * Order users by what a nearest rule costs them if they miss their best group, most first.
     *
     * The loss is the difference between their best and their second best
     * group, among those with a seat to give. Equal losses keep their given
     * order, and users who were not measured come last in theirs.
     *
     * @param array $userids Ordered user ids.
     * @param array $costs User id => group id => cost.
     * @param int[] $open Ids of the groups with room.
     * @return array The reordered user ids.
     */
    private static function order_by_loss(array $userids, array $costs, array $open): array {
        $open = array_flip($open);
        $measured = [];
        $others = [];
        foreach (array_values($userids) as $position => $userid) {
            if (!isset($costs[$userid])) {
                $others[] = $userid;
                continue;
            }
            $row = array_values(array_intersect_key($costs[$userid], $open));
            sort($row);
            $measured[] = [count($row) > 1 ? $row[1] - $row[0] : 0, $position, $userid];
        }
        // The position makes the comparison total, so the order never depends on the sort.
        usort($measured, fn(array $a, array $b): int => ($b[0] <=> $a[0]) ?: ($a[1] <=> $b[1]));
        return array_merge(array_column($measured, 2), $others);
    }

    /**
     * Swap pass of a nearest rule: lower the sum of its costs after placement.
     *
     * The greedy gives each participant the best group left, so the last ones
     * pay for the first. This pass repairs that in two ways: it moves a
     * participant to a nearer group with room, and exchanges two participants
     * of two groups when that lowers the sum of their costs.
     *
     * What moves: only the participants in $where, placed one by one by this
     * run. An exchange takes two who hold the same on every other rule, so
     * every other rule's counts, the group sizes and what each group has left
     * stay as they were. A move changes sizes and counts, so it takes only who
     * holds nothing on any other rule. Somebody who was not measured costs
     * nothing anywhere and may be the other half of an exchange.
     *
     * At a pair of groups and among those alike, what each of one group would
     * gain by crossing depends on nobody else, so matching both lists best first
     * while the two together gain is the best set of exchanges there.
     *
     * Order and bound: sweeps over the pairs of groups in state order, until one
     * changes nothing and at most SWAP_SWEEPS of them. A sweep looks at each of
     * n participants once per other group and sorts only the lists that have
     * something to exchange: O(G x n x log n) for G groups. Every step lowers
     * the sum and all of it is integers, so the preview and the apply take the
     * same steps from the same inputs.
     *
     * @param array $state Group state, modified in place (assigned, final, remaining).
     * @param array $where Movable participants: userid => state index, modified in place.
     * @param array $costs User id => group id => cost.
     * @param callable $holds Fn (userid) => list of what the participant holds on every other rule, '' for nothing.
     * @return void
     */
    private static function improve_nearest(array &$state, array &$where, array $costs, callable $holds): void {
        $alike = [];
        $free = [];
        foreach ($where as $userid => $index) {
            $parts = $holds($userid);
            $alike[self::join_values($parts)][$index][] = $userid;
            if (isset($costs[$userid]) && implode('', $parts) === '') {
                $free[] = $userid;
            }
        }
        $freekey = $free ? self::join_values($holds($free[0])) : null;
        // Where each stands in the assignment of their group: an exchange takes the other's place.
        $places = [];
        foreach ($state as $groupstate) {
            $places += array_flip($groupstate['assigned']);
        }

        for ($sweep = 0; $sweep < self::SWAP_SWEEPS; $sweep++) {
            $changed = false;
            foreach ($free as $userid) {
                $from = $where[$userid];
                $to = $from;
                foreach ($state as $index => $groupstate) {
                    if (
                        $groupstate['remaining'] > 0
                        && $costs[$userid][$groupstate['id']] < $costs[$userid][$state[$to]['id']]
                    ) {
                        $to = $index;
                    }
                }
                if ($to === $from) {
                    continue;
                }
                unset($state[$from]['assigned'][$places[$userid]]);
                $state[$to]['assigned'][] = $userid;
                $places[$userid] = array_key_last($state[$to]['assigned']);
                foreach ([[$from, -1], [$to, 1]] as [$index, $change]) {
                    $state[$index]['final'] += $change;
                    $state[$index]['remaining'] -= $change;
                }
                $list = $alike[$freekey][$from];
                unset($list[array_search($userid, $list, true)]);
                $alike[$freekey][$from] = array_values($list);
                $alike[$freekey][$to][] = $userid;
                $where[$userid] = $to;
                $changed = true;
            }
            foreach (array_keys($alike) as $key) {
                // The groups these are in, in state order: most of the ways to be alike have few people.
                $indexes = array_keys(array_filter($alike[$key]));
                sort($indexes);
                foreach ($indexes as $position => $a) {
                    foreach (array_slice($indexes, $position + 1) as $b) {
                        $swaps = self::find_exchanges(
                            $alike[$key][$a],
                            $alike[$key][$b],
                            $state[$a]['id'],
                            $state[$b]['id'],
                            $costs
                        );
                        foreach ($swaps as [$i, $j]) {
                            [$one, $other] = [$alike[$key][$a][$i], $alike[$key][$b][$j]];
                            [$alike[$key][$a][$i], $alike[$key][$b][$j]] = [$other, $one];
                            $state[$a]['assigned'][$places[$one]] = $other;
                            $state[$b]['assigned'][$places[$other]] = $one;
                            [$places[$one], $places[$other]] = [$places[$other], $places[$one]];
                            [$where[$one], $where[$other]] = [$b, $a];
                            $changed = true;
                        }
                    }
                }
            }
            if (!$changed) {
                break;
            }
        }
        foreach (array_keys($state) as $index) {
            $state[$index]['assigned'] = array_values($state[$index]['assigned']);
        }
    }

    /**
     * The exchanges between two groups that lower the sum of a nearest rule's costs.
     *
     * @param int[] $ones Participants of one group.
     * @param int[] $others Participants of the other, alike on every other rule.
     * @param int $groupid The first group.
     * @param int $otherid The second group.
     * @param array $costs User id => group id => cost.
     * @return array List of pairs of positions, one in each list.
     */
    private static function find_exchanges(array $ones, array $others, int $groupid, int $otherid, array $costs): array {
        if (!$ones || !$others) {
            return [];
        }
        // What each adds to the sum by crossing: below zero is a gain.
        $change = function (array $userids, int $from, int $to) use ($costs): array {
            $changes = [];
            foreach ($userids as $userid) {
                $changes[] = isset($costs[$userid]) ? $costs[$userid][$to] - $costs[$userid][$from] : 0;
            }
            return $changes;
        };
        $ones = $change($ones, $groupid, $otherid);
        $others = $change($others, $otherid, $groupid);
        if (min($ones) + min($others) >= 0) {
            return [];
        }
        // A stable sort, so equal changes keep their order.
        asort($ones);
        asort($others);
        $pairs = [];
        foreach (array_map(null, array_keys($ones), array_keys($others)) as [$i, $j]) {
            if ($i === null || $j === null || $ones[$i] + $others[$j] >= 0) {
                break;
            }
            $pairs[] = [$i, $j];
        }
        return $pairs;
    }

    /**
     * Swap pass of one grade rule: bring the group averages closer after placement.
     *
     * The greedy balances graded counts first and grade sums second, which is
     * balancing averages only while the counts are equal: three groups ending
     * with 4, 4 and 3 graded members can end 9 points apart although every
     * sum was the lowest available when it grew. This pass repairs that by
     * exchanging two participants of two different groups.
     *
     * What moves: only the participants in $where (placed one by one by this
     * run, so never a kept member nor a member of a together cluster), and
     * only two whose $signature is equal, that is who hold the same value on
     * every other rule of the ruleset, keep-apart, balance and the other grade
     * rules alike. An exchange then leaves every other rule's per-group counts
     * and sums, the apart violations they imply, the group sizes and so the
     * capacity exactly as they were; only this rule's graded counts and sums
     * change. Two graded participants may be exchanged, and a graded for an
     * ungraded one when the group giving the grade has exactly one graded
     * member more than the other: the two groups trade their graded counts,
     * so the counts the greedy balanced stay the same multiset.
     *
     * Objective: the weighted spread of the group averages around the overall
     * average of this rule's graded members in the destination groups (kept
     * members included, as in the greedy), the sum over the groups with a
     * graded member of n × (average − overall)². The overall average and the
     * total never change, so an exchange between groups a and b (p and q graded
     * members, sums A and B) is judged on those two groups alone, in integers:
     * - two graded members, x leaving a and y leaving b, d = x − y, improve it
     *   exactly when |d × (p + q) − (q × A − p × B)| < |q × A − p × B|, and
     *   the best pair minimises the left side;
     * - a graded x leaving a for an ungraded member of b, with p = q + 1,
     *   improves it exactly when |A − p × x| < |B − q × x|, and the best x
     *   is the one nearest (p × A − q × B) / (p + q).
     * Grades are fixed-point integers (NUMERIC_SCALE) below 10^10 (core's grade
     * columns hold ten digits), so these products stay within PHP_INT_MAX for
     * groups up to about 30,000 graded members and no float decides a swap: the
     * preview and the apply take the same swaps from the same inputs.
     *
     * Order and bound: sweeps over the pairs of groups in state order (a < b);
     * at each pair the best exchange is taken while one improves, ties going to
     * the first found (signatures in string order, each list by value, then
     * user id). The search
     * at a pair walks the smaller side of each signature and binary-searches the
     * other, so a sweep costs O(G × n × log n) for G groups and n movable
     * participants. Every exchange strictly lowers the objective, so the pass
     * ends at a fixed point; it also stops after SWAP_SWEEPS sweeps or n
     * exchanges, whichever comes first.
     *
     * @param array $state Group state, modified in place (assigned, graded, sums).
     * @param int $rule The grade rule's index.
     * @param array $where Movable participants: userid => state index, modified in place.
     * @param callable $num Grade lookup: fn (ruleindex, userid) => fixed-point grade or null.
     * @param callable $signature Fn (userid) => string of the participant's values on every other rule.
     * @return void
     */
    private static function improve_grade(array &$state, int $rule, array &$where, callable $num, callable $signature): void {
        $lists = ['graded' => [], 'ungraded' => []];
        foreach (array_keys($state) as $index) {
            $lists['graded'][$index] = [];
            $lists['ungraded'][$index] = [];
        }
        $userids = array_keys($where);
        sort($userids);
        foreach ($userids as $userid) {
            $value = $num($rule, $userid);
            $kind = ($value === null) ? 'ungraded' : 'graded';
            $lists[$kind][$where[$userid]][$signature($userid)][] = ($value === null) ? $userid : [$value, $userid];
        }
        foreach ($lists as $kind => $bygroup) {
            foreach ($bygroup as $index => $bykey) {
                ksort($bykey, SORT_STRING);
                foreach ($bykey as $key => $list) {
                    usort($list, function ($x, $y): int {
                        return self::compare_entries($x, $y);
                    });
                    $bykey[$key] = $list;
                }
                $lists[$kind][$index] = $bykey;
            }
        }

        $indexes = array_keys($state);
        $budget = count($where);
        for ($sweep = 0; $sweep < self::SWAP_SWEEPS && $budget > 0; $sweep++) {
            $improved = false;
            foreach ($indexes as $position => $a) {
                foreach (array_slice($indexes, $position + 1) as $b) {
                    while ($budget > 0) {
                        $swap = self::find_swap($state, $rule, $a, $b, $lists);
                        if ($swap === null) {
                            break;
                        }
                        self::apply_swap($state, $rule, $swap, $lists, $where, $num, $signature($swap[1]));
                        $budget--;
                        $improved = true;
                    }
                }
            }
            if (!$improved) {
                break;
            }
        }
    }

    /**
     * The best improving exchange of one grade rule between two groups, if any.
     *
     * Two graded members first; a graded for an ungraded member only when no
     * such pair improves. The tests and the scores are the integer forms
     * {@see improve_grade()} derives.
     *
     * @param array $state Group state.
     * @param int $rule The grade rule's index.
     * @param int $a One group's state index.
     * @param int $b The other group's state index.
     * @param array $lists The movable members: 'graded' => index => signature =>
     *   sorted [value, userid] list, 'ungraded' => index => signature => sorted userids.
     * @return array|null [from, userid, to, otherid]: userid leaves group from
     *   for group to and otherid makes the opposite move; null when nothing improves.
     */
    private static function find_swap(array $state, int $rule, int $a, int $b, array $lists): ?array {
        $p = $state[$a]['graded'][$rule] ?? 0;
        $q = $state[$b]['graded'][$rule] ?? 0;
        $sa = $state[$a]['sums'][$rule] ?? 0;
        $sb = $state[$b]['sums'][$rule] ?? 0;

        // Graded for graded: the group with the higher average gives the higher grade.
        $diff = $q * $sa - $p * $sb;
        if ($p > 0 && $q > 0 && $diff !== 0) {
            [$high, $low, $diff] = ($diff > 0) ? [$a, $b, $diff] : [$b, $a, -$diff];
            $m = $p + $q;
            $best = null;
            $bestscore = $diff;
            foreach ($lists['graded'][$high] as $key => $highs) {
                $lows = $lists['graded'][$low][$key] ?? [];
                if (!$lows) {
                    continue;
                }
                // Walk the smaller side; the partner nearest the target is one of two neighbours.
                $walkhigh = count($highs) <= count($lows);
                foreach ($walkhigh ? $highs : $lows as [$value, $userid]) {
                    $target = $walkhigh ? $value * $m - $diff : $value * $m + $diff;
                    foreach (self::nearest($walkhigh ? $lows : $highs, $target, $m) as [$other, $otherid]) {
                        [$x, $xid, $y, $yid] = $walkhigh
                            ? [$value, $userid, $other, $otherid]
                            : [$other, $otherid, $value, $userid];
                        $score = abs(($x - $y) * $m - $diff);
                        if ($score < $bestscore) {
                            $bestscore = $score;
                            $best = [$high, $xid, $low, $yid];
                        }
                    }
                }
            }
            if ($best !== null) {
                return $best;
            }
        }

        // Graded for ungraded, from the group with exactly one graded member more.
        if (abs($p - $q) !== 1) {
            return null;
        }
        [$giver, $taker, $pg, $qt, $sg, $st] = ($p > $q) ? [$a, $b, $p, $q, $sa, $sb] : [$b, $a, $q, $p, $sb, $sa];
        $m = $pg + $qt;
        $target = $pg * $sg - $qt * $st;
        $best = null;
        $bestscore = null;
        foreach ($lists['graded'][$giver] as $key => $list) {
            $takers = $lists['ungraded'][$taker][$key] ?? [];
            if (!$takers) {
                continue;
            }
            foreach (self::nearest($list, $target, $m) as [$x, $xid]) {
                $score = abs($x * $m - $target);
                if ($bestscore === null || $score < $bestscore) {
                    $bestscore = $score;
                    $best = [$x, $xid, $takers[0]];
                }
            }
        }
        if ($best !== null && abs($sg - $pg * $best[0]) < abs($st - $qt * $best[0])) {
            return [$giver, $best[1], $taker, $best[2]];
        }
        return null;
    }

    /**
     * The entries of a sorted [value, userid] list next to a target, from below and from above.
     *
     * @param array $list Entries sorted by value, then user id.
     * @param int $target The target, scaled: the entries compared are value × $scale.
     * @param int $scale The scale of the target.
     * @return array The last entry below the target and the first at or above it, those that exist.
     */
    private static function nearest(array $list, int $target, int $scale): array {
        $low = 0;
        $high = count($list);
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($list[$middle][0] * $scale < $target) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }
        $found = [];
        if ($low > 0) {
            $found[] = $list[$low - 1];
        }
        if ($low < count($list)) {
            $found[] = $list[$low];
        }
        return $found;
    }

    /**
     * Exchange two participants between two groups, keeping every fact of the pass current.
     *
     * Each takes the other's position in the group's assignment, so the
     * assignment order changes only where the two stood.
     *
     * @param array $state Group state, modified in place.
     * @param int $rule The grade rule's index.
     * @param array $swap [from, userid, to, otherid], as find_swap() returns it.
     * @param array $lists The movable members by group and signature, modified in place.
     * @param array $where Movable participants: userid => state index, modified in place.
     * @param callable $num Grade lookup: fn (ruleindex, userid) => fixed-point grade or null.
     * @param string $key The signature the two share.
     * @return void
     */
    private static function apply_swap(
        array &$state,
        int $rule,
        array $swap,
        array &$lists,
        array &$where,
        callable $num,
        string $key
    ): void {
        [$from, $userid, $to, $otherid] = $swap;
        $frompos = array_search($userid, $state[$from]['assigned'], true);
        $topos = array_search($otherid, $state[$to]['assigned'], true);
        $state[$from]['assigned'][$frompos] = $otherid;
        $state[$to]['assigned'][$topos] = $userid;
        $where[$userid] = $to;
        $where[$otherid] = $from;

        foreach ([[$userid, $from, $to], [$otherid, $to, $from]] as [$mover, $source, $dest]) {
            $value = $num($rule, $mover);
            $kind = ($value === null) ? 'ungraded' : 'graded';
            $entry = ($value === null) ? $mover : [$value, $mover];
            if ($value !== null) {
                $state[$source]['graded'][$rule]--;
                $state[$source]['sums'][$rule] -= $value;
                $state[$dest]['graded'][$rule] = ($state[$dest]['graded'][$rule] ?? 0) + 1;
                $state[$dest]['sums'][$rule] = ($state[$dest]['sums'][$rule] ?? 0) + $value;
            }

            $list = $lists[$kind][$source][$key];
            array_splice($list, (int) array_search($entry, $list, true), 1);
            if ($list) {
                $lists[$kind][$source][$key] = $list;
            } else {
                unset($lists[$kind][$source][$key]);
            }

            $list = $lists[$kind][$dest][$key] ?? [];
            $position = 0;
            while ($position < count($list) && self::compare_entries($list[$position], $entry) < 0) {
                $position++;
            }
            array_splice($list, $position, 0, [$entry]);
            if (!isset($lists[$kind][$dest][$key])) {
                $lists[$kind][$dest][$key] = $list;
                ksort($lists[$kind][$dest], SORT_STRING);
            } else {
                $lists[$kind][$dest][$key] = $list;
            }
        }
    }

    /**
     * Total order of the swap pass's list entries: by value, then user id.
     *
     * @param array|int $a A [value, userid] entry, or a user id.
     * @param array|int $b An entry of the same shape.
     * @return int Negative, zero or positive.
     */
    private static function compare_entries($a, $b): int {
        if (is_array($a)) {
            return ($a[0] <=> $b[0]) ?: ($a[1] <=> $b[1]);
        }
        return $a <=> $b;
    }

    /**
     * No-affinity fill: quotas that equalise final group sizes, then contiguous chunks.
     *
     * Quotas are simulated first (greedy: next user to the group with the
     * smallest final size that still has capacity), then the ordered user list
     * is sliced sequentially — so alphabetical orders produce contiguous runs
     * per group, like core autogroup. No user here belongs to a selected group
     * ({@see keep_existing()}), so no slice can hand a member back to its own.
     *
     * @param array $state Group state, modified in place.
     * @param array $userids Ordered candidate ids.
     * @param allocation $result Receives unassigned users.
     * @return void
     */
    private static function fill_balanced(array &$state, array $userids, allocation $result): void {
        $quotas = array_fill(0, count($state), 0);
        $placed = 0;
        $total = count($userids);
        while ($placed < $total) {
            $index = self::pick_min_final($state);
            if ($index === null) {
                break;
            }
            $quotas[$index]++;
            $state[$index]['remaining']--;
            $state[$index]['final']++;
            $placed++;
        }

        $offset = 0;
        foreach ($quotas as $index => $quota) {
            if ($quota > 0) {
                $state[$index]['assigned'] = array_slice($userids, $offset, $quota);
                $offset += $quota;
            }
        }
        $result->unassigned = array_slice($userids, $offset);
    }

    /**
     * Append users to a group's assignment, updating counters, value counts and violations.
     *
     * Only a keep-apart rule records a violation: a balance rule has no
     * failure state, only a more or less even spread, which the preview
     * reports. A grade rule adds to the group's graded count and sum, never to
     * the per-value counts. A suited rule counts who needs its feature and who
     * of them goes unserved, and each user takes one place of every supply they
     * need, however many rules send them to it.
     *
     * @param array $groupstate One group's state entry, modified in place.
     * @param array $userids Users to add.
     * @param array $spread Spread rules in priority order: rule index => SPREAD_* kind.
     * @param array $lookup The value lookups and the suited rules, as for place_cluster().
     * @param array $violations Aggregated (rule => value => count), modified in place.
     * @return void
     */
    private static function assign_many(
        array &$groupstate,
        array $userids,
        array $spread,
        array $lookup,
        array &$violations
    ): void {
        foreach ($userids as $userid) {
            $groupstate['assigned'][] = $userid;
            $groupstate['final']++;
            $groupstate['remaining']--;
            $taken = [];
            foreach ($lookup['suited'] as $i => $rule) {
                if (!isset($rule['needs'][$userid])) {
                    continue;
                }
                $served = self::serves($groupstate, $rule);
                $facts = $groupstate['suited'][$i] ?? ['needed' => 0, 'unsuited' => 0];
                $facts['needed']++;
                $facts['unsuited'] += $served ? 0 : 1;
                $groupstate['suited'][$i] = $facts;
                if ($served && !$rule['without'] && $groupstate['features'][$rule['feature']]['left'] !== null) {
                    $taken[$rule['feature']] = true;
                }
            }
            foreach (array_keys($taken) as $fieldid) {
                $groupstate['features'][$fieldid]['left']--;
            }
            foreach ($spread as $i => $kind) {
                if ($kind === self::SPREAD_SUITED || $kind === self::SPREAD_NEAREST) {
                    continue;
                }
                if ($kind === self::SPREAD_NUMERIC) {
                    $grade = $lookup['num']($i, $userid);
                    if ($grade !== null) {
                        $groupstate['graded'][$i] = ($groupstate['graded'][$i] ?? 0) + 1;
                        $groupstate['sums'][$i] = ($groupstate['sums'][$i] ?? 0) + $grade;
                    }
                    continue;
                }
                $value = $lookup['val']($i, $userid);
                if ($value === '') {
                    continue;
                }
                $key = $i . self::KEY_SEPARATOR . $value;
                $held = $groupstate['values'][$key] ?? 0;
                if ($kind === self::SPREAD_APART && $held > 0) {
                    $violations[$i][$value] = ($violations[$i][$value] ?? 0) + 1;
                }
                $groupstate['values'][$key] = $held + 1;
            }
        }
    }

    /**
     * Pick the group with the smallest final size among those with capacity left.
     *
     * @param array $state Group state.
     * @return int|null The state index, or null when no group qualifies.
     */
    private static function pick_min_final(array $state): ?int {
        $best = null;
        foreach ($state as $index => $groupstate) {
            if ($groupstate['remaining'] <= 0) {
                continue;
            }
            if ($best === null || $groupstate['final'] < $state[$best]['final']) {
                $best = $index;
            }
        }
        return $best;
    }

    /**
     * Deterministic Fisher-Yates shuffle.
     *
     * Reseeds the global Mersenne Twister immediately before drawing, so the
     * result is reproducible from the seed and the input order; core's
     * group/autogroup.php reseeds the global generator the same way
     * (srand() + shuffle()).
     *
     * @param array $items The items to shuffle.
     * @param int $seed The seed.
     * @return array The shuffled items.
     */
    private static function seeded_shuffle(array $items, int $seed): array {
        mt_srand($seed);
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }
        return $items;
    }
}
