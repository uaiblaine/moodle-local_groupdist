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
 * the averages closer ({@see improve_grade()}). Capacity stays the only hard
 * constraint.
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
    public const VERSION = 2;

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

    /** @var string Separator joining composite key components; a value may hold it too ({@see self::join_values()}). */
    private const KEY_SEPARATOR = "\x1F";

    /** @var string Spread kind: keep apart, a group holding the value or not. */
    private const SPREAD_APART = 'apart';

    /** @var string Spread kind: balance a value, how many holders a group has. */
    private const SPREAD_BALANCE = 'balance';

    /** @var string Spread kind: balance a grade, a group's graded members and their sum. */
    private const SPREAD_NUMERIC = 'numeric';

    /** @var int Fixed-point scale of a grade: five decimals, the precision core stores. */
    private const NUMERIC_SCALE = 100000;

    /** @var int Most sweeps over the pairs of groups the swap pass makes per grade rule; see improve_grade(). */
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
     *   'existing' (map of userid => true for current members).
     * @param options $options The distribution options (allocateby, ruleset, seed).
     * @return allocation The computed assignment plus typed warnings.
     */
    public static function allocate(array $userids, array $affinity, array $groups, options $options): allocation {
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
            self::fill_rules($state, $userids, $kept, $affinity, $options->affinityrules->get_rules(), $result);
        }

        foreach ($state as $groupstate) {
            $result->assignments[$groupstate['id']] = $groupstate['assigned'];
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
     * value prefers their groups. The no-value warnings count neither the kept
     * users nor the ones left without a group: their text says "were allocated".
     *
     * @param array $state Group state, modified in place.
     * @param array $userids Ordered ids of the candidates to place.
     * @param array $kept Users kept in their groups: userid => list of state indexes.
     * @param array $affinity Per-rule value maps ([ruleindex => [userid => value]]).
     * @param array $rules The ruleset entries ('source' and 'mode'), position = priority.
     * @param allocation $result Receives unassigned users and warnings.
     * @return void
     */
    private static function fill_rules(
        array &$state,
        array $userids,
        array $kept,
        array $affinity,
        array $rules,
        allocation $result
    ): void {
        $val = function (int $ruleindex, int $userid) use ($affinity): string {
            return trim((string) ($affinity[$ruleindex][$userid] ?? ''));
        };

        // The spread rules map rule index => SPREAD_* kind, in priority order.
        $togetheridx = [];
        $spread = [];
        foreach ($rules as $i => $rule) {
            if ($rule['mode'] === options::AFFINITY_TOGETHER) {
                $togetheridx[] = $i;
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
            if ($numericidx) {
                $singles = self::order_by_grade($singles, $numericidx[0], $num);
            }
        } else {
            /* No together rule: everyone is placed one by one, ordered by the
               highest-priority spread rule (see order_by_first_spread()). */
            $singles = self::order_by_first_spread($userids, $spread, $val, $num);
        }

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
        $lookup = ['val' => $val, 'num' => $num];
        foreach ($clusters as $cluster) {
            $prefer = $anchors[$cluster['key']] ?? [];
            self::place_cluster($state, $cluster, $spread, $mintogether, $prefer, $lookup, $violations, $result);
        }
        foreach (array_merge($ejected, $singles) as $userid) {
            self::place_single($state, $userid, $spread, $lookup, $violations, $result);
        }

        /* The swap pass of each grade rule, in priority order. A swap exchanges
           two participants identical on every other rule, so it changes no
           other rule's counts or sums, and the later passes leave the earlier
           rules' sums alone. Only the participants placed one by one move: a
           together cluster, an ejected member and a kept member stay put. */
        if ($numericidx) {
            $where = [];
            foreach ($state as $index => $groupstate) {
                foreach ($groupstate['assigned'] as $userid) {
                    if (!$togetheridx || self::together_key($togetheridx, $userid, $val) === null) {
                        $where[$userid] = $index;
                    }
                }
            }
            foreach ($numericidx as $i) {
                $signature = function (int $userid) use ($rules, $spread, $i, $val, $num): string {
                    $parts = [];
                    foreach (array_keys($rules) as $j) {
                        if ($j === $i) {
                            continue;
                        }
                        $numeric = ($spread[$j] ?? '') === self::SPREAD_NUMERIC;
                        $parts[] = $numeric ? (string) ($num($j, $userid) ?? '') : $val($j, $userid);
                    }
                    return self::join_values($parts);
                };
                self::improve_grade($state, $i, $where, $num, $signature);
            }
        }

        // Per-rule no-value warnings, ahead of the others (informative; empty values never constrain).
        $placed = array_diff($userids, $result->unassigned);
        $novalue = [];
        foreach (array_keys($rules) as $i) {
            $missing = array_filter($placed, fn(int $userid): bool => $val($i, $userid) === '');
            if ($missing) {
                $novalue[] = ['type' => self::WARNING_NOVALUE, 'rule' => $i, 'count' => count($missing)];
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
     * the group takes: the fewer it takes, the cheaper it looks.
     *
     * @param array $state Group state, modified in place.
     * @param array $cluster Cluster entry ('key', 'value', 'parts' and 'members').
     * @param array $spread Spread rules in priority order: rule index => SPREAD_* kind.
     * @param int|null $mintogether Index of the highest-priority together rule.
     * @param array $prefer Kept members sharing the cluster's key: state index => count.
     * @param array $lookup The value lookups: 'val' fn (ruleindex, userid) => trimmed
     *   string, and 'num' fn (ruleindex, userid) => fixed-point grade or null.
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
        $parts = 0;
        while ($remainder) {
            $best = null;
            $bestkey = null;
            foreach ($state as $index => $groupstate) {
                if ($groupstate['remaining'] <= 0) {
                    continue;
                }
                $take = min(count($remainder), $groupstate['remaining']);
                $chunkvector = self::chunk_costs($groupstate, array_slice($remainder, 0, $take), $spread, $lookup);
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
            if ($best === null) {
                $result->unassigned = array_merge($result->unassigned, $remainder);
                break;
            }

            $take = min(count($remainder), $state[$best]['remaining']);
            self::assign_many($state[$best], array_slice($remainder, 0, $take), $spread, $lookup, $violations);
            $remainder = array_slice($remainder, $take);
            $parts++;
        }
        if ($parts > 1) {
            $result->warnings[] = [
                'type' => self::WARNING_SPLIT,
                'value' => $cluster['value'],
                'parts' => $cluster['parts'],
                'count' => $parts,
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
     * value or the grade contributes a constant, which ranks no group. For a
     * user with no spread value this is a balanced fill.
     *
     * @param array $state Group state, modified in place.
     * @param int $userid The user to place.
     * @param array $spread Spread rules in priority order: rule index => SPREAD_* kind.
     * @param array $lookup The value lookups ('val' and 'num'), as for place_cluster().
     * @param array $violations Aggregated (rule => value => count), modified in place.
     * @param allocation $result Receives unassigned users.
     * @return void
     */
    private static function place_single(
        array &$state,
        int $userid,
        array $spread,
        array $lookup,
        array &$violations,
        allocation $result
    ): void {
        $best = null;
        $bestkey = null;
        foreach ($state as $index => $groupstate) {
            if ($groupstate['remaining'] <= 0) {
                continue;
            }
            $vector = [];
            foreach ($spread as $i => $kind) {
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
            return;
        }
        self::assign_many($state[$best], [$userid], $spread, $lookup, $violations);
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
     * otherwise; the chunk is placed whole either way.
     *
     * @param array $groupstate The group's state entry.
     * @param array $chunk Candidate member ids.
     * @param array $spread Spread rules in priority order: rule index => SPREAD_* kind.
     * @param array $lookup The value lookups ('val' and 'num'), as for place_cluster().
     * @return array Rule index => list of costs (one, or two for a grade rule), in priority order.
     */
    private static function chunk_costs(array $groupstate, array $chunk, array $spread, array $lookup): array {
        $vector = [];
        foreach ($spread as $i => $kind) {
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
     * the per-value counts.
     *
     * @param array $groupstate One group's state entry, modified in place.
     * @param array $userids Users to add.
     * @param array $spread Spread rules in priority order: rule index => SPREAD_* kind.
     * @param array $lookup The value lookups ('val' and 'num'), as for place_cluster().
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
            foreach ($spread as $i => $kind) {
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
