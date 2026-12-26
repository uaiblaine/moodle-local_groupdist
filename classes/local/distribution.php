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
 * One fully computed distribution: candidates + group data + allocation.
 *
 * Built identically by the preview web service (every page call) and by the
 * apply step — determinism comes from the seed inside the options, and the
 * fingerprint detects when the world changed in between.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class distribution {
    /** @var string Warning: seats mode is on but some groups declare no seats value. */
    public const WARNING_NOSEATS = 'noseats';

    /** @var string Warning: communication subsystem makes each membership write expensive. */
    public const WARNING_COMMSLOW = 'commslow';

    /** @var string Warning: participants of a nearest rule without a known location. */
    public const WARNING_NOLOCATION = 'nearestnolocation';

    /** @var string Warning: participants who live far from every group, with no located point where they arrive. */
    public const WARNING_NOARRIVAL = 'nearestnoarrival';

    /** @var string Warning: destination groups without a location, which a nearest rule uses last. */
    public const WARNING_NOGROUPLOCATION = 'nearestnogroup';

    /** @var string No-op: every selected group has been deleted since the options were posted. */
    public const NOOP_NOGROUPS = 'nogroups';

    /** @var string No-op: no course participant matches the member filters. */
    public const NOOP_NOCANDIDATES = 'nocandidates';

    /** @var string No-op: participants match, but no group can take any of them. */
    public const NOOP_NOROOM = 'noroom';

    /** @var string No-op: every candidate already belongs to a selected group. */
    public const NOOP_ALLPLACED = 'allplaced';

    /** @var options The options this distribution was computed from. */
    public options $options;

    /** @var array Ordered candidate records keyed by user id (id, name fields, affinity). */
    public array $users = [];

    /**
     * @var array Ordered group entries: arrays with 'id', 'name', 'seats' (?int),
     *   'location' (?string), 'current' (int), 'capacity' (?int, null = unlimited),
     *   'existing' (map of userid => true; filled only when ignoregrouped is off)
     *   and 'features' (field id => 'has', 'total' and 'left', for the features
     *   the suited rules ask for; {@see self::group_features()}).
     */
    public array $groups = [];

    /**
     * @var array Nearest rule index => group id => bool, whether the group has a location. No
     *   distance and nobody's location can be read here: the allocation has the figures per group,
     *   and the log asks for its records ({@see self::nearest_records()}).
     */
    public array $located = [];

    /** @var array Nearest rule index => what {@see proximity::measure()} returned, for the log alone. */
    private array $measures = [];

    /** @var allocation The computed assignment. */
    public allocation $allocation;

    /** @var array Typed warnings (allocator warnings plus builder warnings). */
    public array $warnings = [];

    /** @var string Fingerprint of the allocator's version and inputs (see compute_fingerprint()), checked again at apply time. */
    public string $fingerprint = '';

    /**
     * Compute a distribution.
     *
     * @param options $options The validated options; groupids not belonging to
     *   the course are dropped.
     * @param \core\context\course $context The course context.
     * @return self The computed distribution.
     */
    public static function build(options $options, \core\context\course $context): self {
        global $DB;

        $distribution = new self();
        $distribution->options = $options;

        // Resolve and order the target groups (name, then id — stable between runs).
        $coursegroups = self::get_destination_groups($context);
        $selected = [];
        foreach ($options->groupids as $groupid) {
            if (isset($coursegroups[$groupid])) {
                $selected[$groupid] = $coursegroups[$groupid];
            }
        }
        usort($selected, function (\stdClass $a, \stdClass $b): int {
            return strcmp($a->name, $b->name) ?: ($a->id <=> $b->id);
        });

        $groupids = array_map(function (\stdClass $group): int {
            return (int) $group->id;
        }, $selected);
        $values = fields::get_group_values($groupids);
        // This run's own partial writes (component + seed as itemid) stay
        // invisible everywhere in the recompute, so an interrupted background
        // apply resumes with the identical plan (see fields::get_member_counts).
        $counts = fields::get_member_counts($groupids, $options->seed);

        /* Existing membership sets tell the allocator which candidates already
           belong to a selected group (they stay there, and their values bind
           the others); with the default "ignore grouped" filter those users
           never become candidates. */
        $existing = array_fill_keys($groupids, []);
        if (!$options->ignoregrouped && $groupids) {
            [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'g');
            $members = $DB->get_recordset_select(
                'groups_members',
                "groupid {$insql} AND (component <> 'local_groupdist' OR itemid <> :exseed)",
                $params + ['exseed' => $options->seed],
                '',
                'id, groupid, userid'
            );
            foreach ($members as $member) {
                $existing[(int) $member->groupid][(int) $member->userid] = true;
            }
            $members->close();
        }

        $features = self::group_features($options, $groupids);

        $noseats = 0;
        foreach ($selected as $group) {
            $groupid = (int) $group->id;
            $seats = $values[$groupid]->seats;
            $current = $counts[$groupid];
            $capacity = null;
            if ($options->useseats) {
                if ($seats === null) {
                    $noseats++;
                } else {
                    $capacity = max(0, $seats + $options->overbook - $current);
                }
            }
            $distribution->groups[] = [
                'id' => $groupid,
                'name' => $group->name,
                'seats' => $seats,
                'location' => $values[$groupid]->location,
                'current' => $current,
                'capacity' => $capacity,
                'existing' => $existing[$groupid],
                'features' => $features[$groupid] ?? [],
            ];
        }
        if ($noseats > 0) {
            $distribution->warnings[] = ['type' => self::WARNING_NOSEATS, 'count' => $noseats];
        }

        global $CFG;
        if (!empty($CFG->enablecommunicationsubsystem)) {
            // In a course whose communication runs in group mode, each membership
            // write syncs the group room with a full course-roster query.
            $distribution->warnings[] = ['type' => self::WARNING_COMMSLOW, 'count' => 0];
        }

        $distribution->users = candidates::fetch($options, $context);

        $affinity = [];
        foreach (array_keys($options->affinityrules->get_rules()) as $i) {
            $affinity[$i] = [];
            foreach ($distribution->users as $user) {
                $affinity[$i][(int) $user->id] = $user->{'affinity' . $i} ?? null;
            }
        }

        $measures = self::measure($distribution, $context);
        $distances = array_map(fn(array $measure): array => $measure['metres'], $measures);
        $distribution->allocation = allocator::allocate(
            array_keys($distribution->users),
            $affinity,
            $distribution->groups,
            $options,
            $distances
        );
        $distribution->warnings = array_merge(
            $distribution->warnings,
            self::distance_warnings($measures, $distribution->allocation),
            $distribution->allocation->warnings
        );
        $distribution->fingerprint = self::compute_fingerprint($distribution, $distances);
        return $distribution;
    }

    /**
     * What the nearest rule measures of the participants to place.
     *
     * A candidate who stays in a selected group is not placed, so not measured.
     *
     * @param self $distribution The distribution, with its users and groups.
     * @param \core\context\course $context The course context.
     * @return array Rule index => what {@see proximity::measure()} returns; [] without a nearest rule.
     */
    private static function measure(self $distribution, \core\context\course $context): array {
        $measures = [];
        foreach ($distribution->options->affinityrules->get_rules() as $i => $rule) {
            if ($rule['mode'] !== options::AFFINITY_NEAREST) {
                continue;
            }
            $staying = [];
            foreach ($distribution->groups as $group) {
                $staying += $group['existing'];
            }
            $userids = array_map('intval', array_keys(array_diff_key($distribution->users, $staying)));
            $measures[$i] = proximity::measure($rule, $userids, array_column($distribution->groups, 'id'), $context);
            $distribution->located[$i] = $measures[$i]['located'];
        }
        $distribution->measures = $measures;
        return $measures;
    }

    /**
     * What the log keeps of each participant placed under a nearest rule.
     *
     * Personal data for {@see runlog::create()}: the preview tells nobody's distance.
     *
     * @return array Rule index => user id => the record of {@see nearestrecord::of_run()}.
     */
    public function nearest_records(): array {
        $records = [];
        foreach ($this->measures as $i => $measure) {
            $records[$i] = nearestrecord::of_run(
                $this->options->affinityrules->get_rules()[$i],
                $measure,
                $this->allocation->assignments,
                array_column($this->groups, 'id')
            );
        }
        return $records;
    }

    /**
     * Whether a destination group had no place left once everybody was placed.
     *
     * @param array $group One entry of {@see self::$groups}.
     * @return bool True for a full group; never for one without a limit.
     */
    public function is_full(array $group): bool {
        return $group['capacity'] !== null
            && count($this->allocation->assignments[$group['id']] ?? []) >= $group['capacity'];
    }

    /**
     * The warnings of the nearest rule: who and what could not be measured.
     *
     * Participants are counted among those who got a group, as every other
     * count of people "allocated without" something is.
     *
     * @param array $measures The measures, by rule index.
     * @param allocation $allocation The computed assignment.
     * @return array The typed warnings.
     */
    private static function distance_warnings(array $measures, allocation $allocation): array {
        $warnings = [];
        $placed = array_merge([], ...array_values($allocation->assignments));
        foreach ($measures as $i => $measure) {
            $counts = [
                self::WARNING_NOLOCATION => count(array_intersect($measure['nolocation'], $placed)),
                self::WARNING_NOARRIVAL => count(array_intersect($measure['noarrival'], $placed)),
                self::WARNING_NOGROUPLOCATION => count(array_keys($measure['located'], false, true)),
            ];
            foreach (array_filter($counts) as $type => $count) {
                $warnings[] = ['type' => $type, 'rule' => $i, 'count' => $count];
            }
        }
        return $warnings;
    }

    /**
     * What each destination group has left of the features the suited rules ask for.
     *
     * A number feature is a supply, and the members a group already has may be
     * using it. Every member counts, a candidate or not: the role or cohort
     * filter of this run says nothing about who parks there. So what is left
     * also reflects the answers of members the teacher cannot list here (a
     * suspended enrolment, without the capability to see those): accepted, since
     * leaving them out would promise their places twice. Somebody whom two
     * rules send to the same feature uses one place of it. This run's own
     * partial writes stay invisible, like everywhere in the recompute.
     *
     * @param options $options The distribution options.
     * @param array $groupids The destination group ids.
     * @return array Group id => field id => array with 'has' (bool), 'total' and
     *   'left' (?int, null when the feature sets no limit); [] without a suited rule.
     */
    private static function group_features(options $options, array $groupids): array {
        global $DB;

        $suited = [];
        foreach ($options->affinityrules->get_rules() as $rule) {
            if ($rule['mode'] === options::AFFINITY_SUITED) {
                $suited[] = $rule;
            }
        }
        if (!$suited || !$groupids) {
            return [];
        }
        $features = features::get_values($groupids, array_values(array_unique(array_column($suited, 'feature'))));

        // Only a supply that is there can be used up, and only by a rule that asks for it.
        $limited = [];
        foreach ($features as $values) {
            foreach ($values as $fieldid => $value) {
                if (!empty($value['total'])) {
                    $limited[$fieldid] = true;
                }
            }
        }
        $consumers = array_filter($suited, function (array $rule) use ($limited): bool {
            return !$rule['without'] && isset($limited[$rule['feature']]);
        });
        $used = [];
        if ($consumers) {
            $members = [];
            [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'g');
            $rows = $DB->get_recordset_select(
                'groups_members',
                "groupid {$insql} AND (component <> 'local_groupdist' OR itemid <> :exseed)",
                $params + ['exseed' => $options->seed],
                '',
                'id, groupid, userid'
            );
            foreach ($rows as $row) {
                $members[(int) $row->userid][] = (int) $row->groupid;
            }
            $rows->close();

            $needing = [];
            foreach ($members ? $consumers : [] as $rule) {
                $values = candidates::source_values($rule['source'], array_keys($members), $options);
                foreach (array_keys($members) as $userid) {
                    if (ruleset::needs($rule, (string) ($values[$userid] ?? ''))) {
                        $needing[$rule['feature']][$userid] = true;
                    }
                }
            }
            foreach ($needing as $fieldid => $userids) {
                foreach (array_keys($userids) as $userid) {
                    foreach ($members[$userid] as $groupid) {
                        $used[$groupid][$fieldid] = ($used[$groupid][$fieldid] ?? 0) + 1;
                    }
                }
            }
        }

        foreach ($features as $groupid => $values) {
            foreach ($values as $fieldid => $value) {
                $features[$groupid][$fieldid]['left'] = ($value['total'] === null)
                    ? null
                    : max(0, $value['total'] - ($used[$groupid][$fieldid] ?? 0));
            }
        }
        return $features;
    }

    /**
     * The course groups the acting user may distribute into, keyed by id.
     *
     * Every entry point resolves submitted destination ids against this set
     * (distribute.php, get_preview, apply.php and build() itself), so it must
     * be the same set on every call or the fingerprint turns the difference
     * into a spurious "stale" refusal. The bulk edit page and save_group_fields
     * use it too, to limit which groups a user can see and edit.
     *
     * A viewhiddengroups holder gets every group; anyone else gets ALL groups
     * plus the MEMBERS groups they belong to. That is the rule
     * groups_get_all_groups() applies in its SQL path minus OWN groups, which
     * that helper admits for a member: core shows a member of an OWN group
     * only their own row, while the preview lists a destination's existing
     * members and counts them. NONE and OWN groups are therefore distributed
     * into only by a holder.
     *
     * The rule is stated here rather than delegated: groups_get_all_groups()
     * reads core/coursehiddengroups to decide whether to filter at all, and on
     * a cold cache that check reports "nothing hidden", so one call returns
     * every group, NONE included ({@see profilefields::get_source_groups()}
     * explains the mechanism).
     *
     * @param \core\context\course $context The course context.
     * @return array Group records (every {groups} column) keyed by id, ordered by name, then id.
     */
    public static function get_destination_groups(\core\context\course $context): array {
        global $DB, $USER;

        $params = ['courseid' => (int) $context->instanceid];
        $visibility = '';
        if (!has_capability('moodle/course:viewhiddengroups', $context)) {
            $visibility = "AND (g.visibility = :all
                                OR (g.visibility = :members
                                    AND EXISTS (SELECT 1
                                                  FROM {groups_members} gm
                                                 WHERE gm.groupid = g.id AND gm.userid = :userid)))";
            $params += [
                'all' => GROUPS_VISIBILITY_ALL,
                'members' => GROUPS_VISIBILITY_MEMBERS,
                'userid' => (int) $USER->id,
            ];
        }
        return $DB->get_records_sql(
            "SELECT g.*
               FROM {groups} g
              WHERE g.courseid = :courseid {$visibility}
           ORDER BY g.name, g.id",
            $params
        );
    }

    /**
     * Aggregate numbers for the preview header.
     *
     * @return array Keys: candidates, groups, memberships, unassigned, seatstotal
     *   (sum of declared seats, -1 when none declared), overbooked (memberships
     *   beyond declared seats; 0 when seats are not used as capacity).
     */
    public function totals(): array {
        $seatstotal = -1;
        $overbooked = 0;
        $allocated = [];
        foreach ($this->allocation->assignments as $groupid => $userids) {
            $allocated[$groupid] = count($userids);
        }
        foreach ($this->groups as $group) {
            if ($group['seats'] !== null) {
                $seatstotal = ($seatstotal === -1) ? 0 : $seatstotal;
                $seatstotal += $group['seats'];
                $total = $group['current'] + ($allocated[$group['id']] ?? 0);
                $overbooked += max(0, $total - $group['seats']);
            }
        }
        return [
            'candidates' => count($this->users),
            'groups' => count($this->groups),
            'memberships' => $this->allocation->count_memberships(),
            'unassigned' => count($this->allocation->unassigned),
            'seatstotal' => $seatstotal,
            'overbooked' => $this->options->useseats ? $overbooked : 0,
        ];
    }

    /**
     * Why this run would write nothing, or '' when it would write something.
     *
     * Keyed on memberships === 0 rather than on an empty candidate list,
     * because that is the condition the preview's Apply button is disabled by
     * and there is more than one way to reach it. The arms are exhaustive and
     * ordered outermost first, so every no-op gets exactly one reason.
     *
     * Display only: nothing here feeds compute_fingerprint(), which must stay
     * a function of the allocator's inputs alone.
     *
     * @return string One of the NOOP_* constants, or '' when memberships > 0.
     */
    public function noop_reason(): string {
        if ($this->allocation->count_memberships() > 0) {
            return '';
        }
        if (!$this->groups) {
            // The web service re-intersects the selection against the course's
            // live groups on every call, so a deletion mid-preview lands here.
            return self::NOOP_NOGROUPS;
        }
        if (!$this->users) {
            return self::NOOP_NOCANDIDATES;
        }
        if ($this->allocation->unassigned) {
            return self::NOOP_NOROOM;
        }
        /* Candidates, groups, nobody unassigned and still nothing to write:
           every one of them already sits in a selected group, where the
           allocator keeps them. */
        return self::NOOP_ALLPLACED;
    }

    /**
     * The teacher-facing explanation of a no-op run.
     *
     * Each reason maps to a literal string id, never a composed one. The
     * ignore-grouped hint is appended rather than folded in because it states
     * that the filter is switched on, not that the filter is the cause, which
     * would need a probe.
     *
     * @return string The localised message, or '' when the run would write.
     */
    public function noop_message(): string {
        $reason = $this->noop_reason();
        $message = match ($reason) {
            self::NOOP_NOGROUPS => get_string('noopnogroups', 'local_groupdist'),
            self::NOOP_NOCANDIDATES => get_string('noopnocandidates', 'local_groupdist'),
            self::NOOP_NOROOM => get_string('noopnoroom', 'local_groupdist'),
            self::NOOP_ALLPLACED => get_string('noopallplaced', 'local_groupdist'),
            default => '',
        };
        if ($reason === self::NOOP_NOCANDIDATES && $this->options->ignoregrouped) {
            $message .= ' ' . get_string('noophintignoregrouped', 'local_groupdist');
        }
        return $message;
    }

    /**
     * Fingerprint of everything the plan depends on besides the options.
     *
     * Covers the allocator's version, since an upgrade between the preview and
     * the apply can change the plan while every input stays the same, and, in
     * fetch order, every input the allocator's output is a function of: each
     * candidate's id, sort keys (name, idnumber — they drive the ordering,
     * including the seeded shuffle's input permutation) and one affinity value
     * per rule in rule order, plus each group's id, declared seats, current
     * member count, existing-member set and, with a suited rule, what it has
     * left of each feature. A nearest rule adds every distance it measured, so
     * a location that moves or runs out counts too. Any concurrent
     * change to one of these shifts the fingerprint and the apply step refuses
     * to write a plan the teacher never saw.
     *
     * Static and called as self::compute_fingerprint() because phpmd's
     * UnusedPrivateMethod rule does not resolve a call made on a local variable
     * of the class, which is what this static factory would otherwise write.
     * It is not dead code: every build() runs it, and removing it would
     * silently disable both the staleness check and resumable applies.
     *
     * @param self $distribution The fully built distribution to fingerprint.
     * @param array $distances The distances given to the allocator, by rule index.
     * @return string The sha256 fingerprint.
     */
    private static function compute_fingerprint(self $distribution, array $distances): string {
        $rulecount = $distribution->options->affinityrules->count();
        $userparts = [];
        foreach ($distribution->users as $user) {
            $part = [
                (int) $user->id,
                (string) ($user->lastname ?? ''),
                (string) ($user->firstname ?? ''),
                (string) ($user->idnumber ?? ''),
            ];
            for ($i = 0; $i < $rulecount; $i++) {
                $part[] = trim((string) ($user->{'affinity' . $i} ?? ''));
            }
            $userparts[] = $part;
        }
        $groupparts = [];
        foreach ($distribution->groups as $group) {
            $existing = array_map('intval', array_keys($group['existing']));
            sort($existing);
            $part = [$group['id'], $group['seats'], $group['current'], $existing];
            if ($group['features']) {
                $part[] = $group['features'];
            }
            $groupparts[] = $part;
        }
        if ($distances) {
            $groupparts[] = $distances;
        }
        return hash('sha256', json_encode([allocator::VERSION, $userparts, $groupparts]));
    }
}
