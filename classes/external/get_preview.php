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

namespace local_groupdist\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_groupdist\local\access;
use local_groupdist\local\allocator;
use local_groupdist\local\distribution;
use local_groupdist\local\nearesttext;
use local_groupdist\local\options;
use local_groupdist\local\plaintext;
use local_groupdist\local\profilefields;
use local_groupdist\local\ruleset;
use local_groupdist\local\suitedtext;

/**
 * Preview web service: compute the distribution and return one page of groups.
 *
 * Every call recomputes the full allocation deterministically (same options +
 * seed = same result) and slices the requested group window, so paging needs
 * no server-side state. Nothing is ever written.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_preview extends external_api {
    /** @var int Hard cap on how many groups the preview will ever page through. */
    public const GROUP_CAP = 25;

    /** @var int Largest allowed page size. */
    public const MAX_PAGE = 10;

    /** @var int Sample size of members shown per group. */
    public const MEMBER_SAMPLE = 5;

    /** @var int Most value entries listed per rule in the rules report. */
    public const REPORT_VALUE_CAP = 15;

    /** @var int Most destination group names listed per report entry. */
    public const REPORT_GROUP_CAP = 5;

    /** @var int Most values a balance table names as columns before "Other". */
    public const BALANCE_COLUMNS = 6;

    /** @var int Distance from the ideal at which a balance cell, card or verdict is flagged. */
    public const BALANCE_OFF = 2;

    /**
     * Parameter definition.
     *
     * @return external_function_parameters The parameters.
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'groupids' => new external_value(PARAM_SEQUENCE, 'Comma-separated target group ids'),
            'roleid' => new external_value(PARAM_INT, 'Role filter (0 = any)', VALUE_DEFAULT, 0),
            'cohortid' => new external_value(PARAM_INT, 'Cohort filter (0 = any)', VALUE_DEFAULT, 0),
            'allocateby' => new external_value(PARAM_ALPHA, 'Allocation order', VALUE_DEFAULT, 'random'),
            'ignoregrouped' => new external_value(PARAM_BOOL, 'Skip users already in a selected group', VALUE_DEFAULT, true),
            'onlyactive' => new external_value(PARAM_BOOL, 'Only active enrolments', VALUE_DEFAULT, true),
            'includefuture' => new external_value(PARAM_BOOL, 'Also include future-start enrolments', VALUE_DEFAULT, false),
            'affinityrules' => new external_multiple_structure(
                new external_single_structure([
                    'source' => new external_value(PARAM_ALPHANUMEXT, 'Rule source key'),
                    'mode' => new external_value(PARAM_ALPHA, 'Rule strategy (together/apart/balance/suited/nearest)'),
                    // Compared with what participants stored, never printed as it came: the ruleset bounds it.
                    'answer' => new external_value(PARAM_RAW, 'Suited rule: the value that needs the feature', VALUE_OPTIONAL),
                    'negate' => new external_value(PARAM_BOOL, 'Suited rule: any other value needs it', VALUE_OPTIONAL),
                    'unanswered' => new external_value(PARAM_BOOL, 'Suited rule: no value needs it too', VALUE_OPTIONAL),
                    'feature' => new external_value(PARAM_INT, 'Suited rule: group custom field id', VALUE_OPTIONAL),
                    'without' => new external_value(PARAM_BOOL, 'Suited rule: groups without the feature', VALUE_OPTIONAL),
                    'must' => new external_value(PARAM_BOOL, 'Suited rule: never an unsuited group', VALUE_OPTIONAL),
                    'tolerance' => new external_value(PARAM_INT, 'Nearest rule: km that count as equally near', VALUE_OPTIONAL),
                    'far' => new external_value(PARAM_INT, 'Nearest rule: km past which one is a visitor', VALUE_OPTIONAL),
                    // Located, and printed only through plaintext::format(): the ruleset bounds them too.
                    'arrivalcity' => new external_value(PARAM_RAW, 'Nearest rule: where another city arrives', VALUE_OPTIONAL),
                    'arrivalstate' => new external_value(PARAM_RAW, 'Nearest rule: where another state arrives', VALUE_OPTIONAL),
                ]),
                'Affinity rules in priority order',
                VALUE_DEFAULT,
                []
            ),
            'useseats' => new external_value(PARAM_BOOL, 'Respect the seats field', VALUE_DEFAULT, true),
            'overbook' => new external_value(PARAM_INT, 'Overbooking per group', VALUE_DEFAULT, 0),
            'seed' => new external_value(PARAM_INT, 'Deterministic seed'),
            'limitfrom' => new external_value(PARAM_INT, 'Group window offset', VALUE_DEFAULT, 0),
            'limitnum' => new external_value(PARAM_INT, 'Group window size', VALUE_DEFAULT, 5),
        ]);
    }

    /**
     * Compute the preview page.
     *
     * @param int $courseid Course id.
     * @param string $groupids Comma-separated group ids.
     * @param int $roleid Role filter.
     * @param int $cohortid Cohort filter.
     * @param string $allocateby Allocation order.
     * @param bool $ignoregrouped Skip users already in a selected group.
     * @param bool $onlyactive Only active enrolments.
     * @param bool $includefuture Also include future-start enrolments.
     * @param array $affinityrules Affinity rules in priority order.
     * @param bool $useseats Respect the seats field.
     * @param int $overbook Overbooking per group.
     * @param int $seed Deterministic seed.
     * @param int $limitfrom Group window offset.
     * @param int $limitnum Group window size.
     * @return array The preview payload.
     */
    public static function execute(
        int $courseid,
        string $groupids,
        int $roleid,
        int $cohortid,
        string $allocateby,
        bool $ignoregrouped,
        bool $onlyactive,
        bool $includefuture,
        array $affinityrules,
        bool $useseats,
        int $overbook,
        int $seed,
        int $limitfrom,
        int $limitnum
    ): array {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'groupids' => $groupids,
            'roleid' => $roleid,
            'cohortid' => $cohortid,
            'allocateby' => $allocateby,
            'ignoregrouped' => $ignoregrouped,
            'onlyactive' => $onlyactive,
            'includefuture' => $includefuture,
            'affinityrules' => $affinityrules,
            'useseats' => $useseats,
            'overbook' => $overbook,
            'seed' => $seed,
            'limitfrom' => $limitfrom,
            'limitnum' => $limitnum,
        ]);

        // Context derived server-side from the course id, never from a raw contextid.
        $context = \core\context\course::instance($params['courseid']);
        self::validate_context($context);
        if (isguestuser()) {
            throw new \moodle_exception('noguest');
        }
        access::require_distribute($context);

        $options = options::from_array($params);
        // The rules, the role and the cohort, by the rule apply.php and the task ask too.
        $refused = access::refused_option($options, $context);
        if ($refused !== null) {
            throw new \invalid_parameter_exception($refused);
        }
        $coursegroups = distribution::get_destination_groups($context);
        $options->groupids = array_values(array_intersect(
            $options->groupids,
            array_map('intval', array_keys($coursegroups))
        ));

        $distribution = distribution::build($options, $context);
        $totals = $distribution->totals();

        $limitfrom = max(0, $params['limitfrom']);
        $limitnum = min(max(1, $params['limitnum']), self::MAX_PAGE);
        $windowsize = max(0, min($limitnum, self::GROUP_CAP - $limitfrom));
        $window = $windowsize ? array_slice($distribution->groups, $limitfrom, $windowsize) : [];

        $existingsamples = self::fetch_existing_samples($distribution, $window);

        $rules = $options->affinityrules->get_rules();
        $gradedisplays = [];
        foreach ($rules as $i => $rule) {
            if (ruleset::is_grade_source($rule['source'])) {
                // Allowed above, so the item is readable: the fallback is never taken.
                $gradedisplays[$i] = profilefields::get_grade_display($rule['source'], $context)
                    ?? ['decimals' => 2, 'scale' => []];
            }
        }
        $valuemaps = self::build_value_maps($rules, $context, $distribution->users, $gradedisplays);
        $balancestats = self::build_balance_stats($distribution, $rules);
        $gradestats = self::build_grade_stats($distribution, $gradedisplays);
        $kept = self::kept_candidates($distribution);
        $suitednames = [];
        foreach ($rules as $i => $rule) {
            if ($rule['mode'] === options::AFFINITY_SUITED) {
                $suitednames[$i] = suitedtext::names($rule, $context);
            }
        }

        $groupspayload = [];
        foreach ($window as $group) {
            $allocated = $distribution->allocation->assignments[$group['id']] ?? [];
            $total = $group['current'] + count($allocated);

            $members = [];
            foreach (array_slice($allocated, 0, self::MEMBER_SAMPLE) as $userid) {
                $user = $distribution->users[$userid];
                $affinities = [];
                foreach ($rules as $i => $rule) {
                    $value = trim((string) ($user->{'affinity' . $i} ?? ''));
                    if ($value === '') {
                        continue;
                    }
                    $affinities[] = [
                        'value' => self::display_value($valuemaps, $i, $value, $context),
                        'apart' => ($rule['mode'] === options::AFFINITY_APART),
                    ];
                }
                $enrolstart = '';
                if (!empty($user->futurestart)) {
                    $enrolstart = get_string('enrolstartbadge', 'local_groupdist', userdate(
                        (int) $user->futurestart,
                        get_string('strftimedatefullshort', 'langconfig')
                    ));
                }
                $members[] = [
                    'fullname' => fullname($user),
                    'affinities' => $affinities,
                    'enrolstart' => $enrolstart,
                    'isnew' => true,
                ];
            }
            foreach ($existingsamples[$group['id']] ?? [] as $user) {
                if (count($members) >= self::MEMBER_SAMPLE) {
                    break;
                }
                $members[] = ['fullname' => fullname($user), 'affinities' => [], 'enrolstart' => '', 'isnew' => false];
            }

            $rulestatus = [];
            foreach ($rules as $i => $rule) {
                $keptcounts = self::count_values($distribution, $kept[(int) $group['id']], $i);
                $newcounts = self::count_values($distribution, $allocated, $i);
                if (isset($gradestats[$i])) {
                    // A grade rule states the group's average beside the overall one.
                    $groupfacts = $gradestats[$i]['groups'][(int) $group['id']];
                    $ok = true;
                    $text = ($groupfacts['count'] === 0) ? '' : get_string('rulestatusaverage', 'local_groupdist', (object) [
                        'average' => format_float($groupfacts['sum'] / $groupfacts['count'], $gradestats[$i]['decimals']),
                        'overall' => $gradestats[$i]['overallaverage'],
                    ]);
                } else if ($rule['mode'] === options::AFFINITY_BALANCE) {
                    // The value furthest from its ideal in this group speaks for the rule.
                    $furthest = self::furthest_from_ideal($balancestats[$i], (int) $group['id']);
                    $ok = ($furthest === null) || ($furthest['deviation'] < self::BALANCE_OFF);
                    $text = ($furthest === null) ? '' : get_string('rulestatusbalance', 'local_groupdist', (object) [
                        'value' => self::display_value($valuemaps, $i, $furthest['value'], $context),
                        'count' => $furthest['count'],
                        'ideal' => format_float($furthest['ideal'], 1),
                    ]);
                } else if (isset($suitednames[$i])) {
                    $facts = $distribution->allocation->suited[$i][$group['id']] ?? ['needed' => 0, 'unsuited' => 0];
                    $ok = ($facts['unsuited'] === 0);
                    $text = match (true) {
                        !$ok => get_string('rulestatusunsuited', 'local_groupdist', $facts['unsuited']),
                        $facts['needed'] > 0 => get_string('rulestatussuited', 'local_groupdist', $facts['needed']),
                        default => '',
                    };
                } else if ($rule['mode'] === options::AFFINITY_NEAREST) {
                    // It never fails inside a group: how far its members come is all there is to say.
                    $ok = true;
                    $facts = $distribution->allocation->nearest[$i][$group['id']] ?? null;
                    $average = $facts ? nearesttext::average($facts) : '';
                    $text = ($average === '') ? '' : get_string('rulestatusnearest', 'local_groupdist', $average);
                } else if ($rule['mode'] === options::AFFINITY_TOGETHER) {
                    $counts = $newcounts + $keptcounts;
                    $ok = count($counts) <= 1;
                    $single = $counts ? array_key_first($counts) : '';
                    $text = $ok
                        ? self::display_value($valuemaps, $i, (string) $single, $context)
                        : get_string('rulestatusvalues', 'local_groupdist', count($counts));
                } else {
                    $repeats = 0;
                    foreach ($newcounts as $value => $count) {
                        // The first one placed repeats only a value a kept member holds.
                        $repeats += isset($keptcounts[$value]) ? $count : $count - 1;
                    }
                    $ok = ($repeats === 0);
                    $text = $ok ? '' : get_string('rulestatusrepeats', 'local_groupdist', $repeats);
                }
                $rulestatus[] = [
                    'index' => $i + 1,
                    'label' => profilefields::get_label($rule['source'], $context),
                    'ok' => $ok,
                    'text' => $text,
                ];
            }

            $seats = $group['seats'];
            $overflow = ($seats !== null) ? max(0, $total - $seats) : 0;
            $denominator = ($seats !== null) ? max(1, $seats + $overflow) : 0;
            $groupspayload[] = [
                'id' => $group['id'],
                'name' => plaintext::format($group['name'], $context),
                'location' => plaintext::format((string) ($group['location'] ?? ''), $context),
                'seats' => $seats ?? -1,
                'current' => $group['current'],
                'allocated' => count($allocated),
                'total' => $total,
                'overflow' => $overflow,
                'hasseats' => ($seats !== null && $options->useseats),
                'fillpct' => $denominator ? (int) round(min($total, $seats) / $denominator * 100) : 0,
                'spillpct' => $denominator ? (int) round($overflow / $denominator * 100) : 0,
                'members' => $members,
                'rules' => $rulestatus,
                'hiddencount' => max(0, $total - count($members)),
            ];
        }

        $groupstotal = count($distribution->groups);
        return [
            'totals' => [
                'candidates' => $totals['candidates'],
                'groups' => $totals['groups'],
                'memberships' => $totals['memberships'],
                'unassigned' => $totals['unassigned'],
                'seatstotal' => $totals['seatstotal'],
                'overbooked' => $totals['overbooked'],
                'average' => $totals['groups'] ? format_float($totals['memberships'] / $totals['groups'], 1) : '0',
            ],
            'warnings' => self::format_warnings($distribution, $context, $valuemaps, $suitednames),
            /* Why the run would write nothing, '' when it would write. Two
               flat scalars rather than a nested structure, matching this
               payload's other sentinels (seats -1, location ''). */
            'noopreason' => $distribution->noop_reason(),
            'noopmessage' => $distribution->noop_message(),
            'rulereport' => self::build_rule_report(
                $distribution,
                $valuemaps,
                $balancestats,
                $gradestats,
                $suitednames,
                $context
            ),
            'groups' => $groupspayload,
            'locationlabel' => \local_groupdist\local\fields::get_location_label(),
            'total' => $groupstotal,
            'shownmax' => min($groupstotal, self::GROUP_CAP),
            'capped' => $groupstotal > self::GROUP_CAP,
            'fingerprint' => $distribution->fingerprint,
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure The structure.
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'totals' => new external_single_structure([
                'candidates' => new external_value(PARAM_INT, 'Users taking part'),
                'groups' => new external_value(PARAM_INT, 'Target groups'),
                'memberships' => new external_value(PARAM_INT, 'Memberships the run would create'),
                'unassigned' => new external_value(PARAM_INT, 'Users left without a group'),
                'seatstotal' => new external_value(PARAM_INT, 'Sum of declared seats (-1 when none declared)'),
                'overbooked' => new external_value(PARAM_INT, 'Memberships beyond declared seats'),
                'average' => new external_value(PARAM_TEXT, 'Average new members per group, localised'),
            ]),
            'warnings' => new external_multiple_structure(new external_single_structure([
                'type' => new external_value(PARAM_ALPHANUMEXT, 'Warning type'),
                'message' => new external_value(PARAM_TEXT, 'Localised message'),
            ])),
            'noopreason' => new external_value(PARAM_ALPHANUMEXT, 'Why the run would write nothing ("" when it would)'),
            'noopmessage' => new external_value(PARAM_TEXT, 'Localised explanation of that ("" when the run would write)'),
            'rulereport' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, '1-based rule priority'),
                'label' => new external_value(PARAM_TEXT, 'Rule source label; the whole rule in words for a suited or nearest one'),
                'mode' => new external_value(PARAM_TEXT, 'Localised short mode name'),
                'apart' => new external_value(PARAM_BOOL, 'Whether the rule is keep-apart'),
                'balance' => new external_value(PARAM_BOOL, 'Whether the rule balances across groups'),
                'numeric' => new external_value(PARAM_BOOL, 'Whether the rule balances a grade (its table is "grade")'),
                'suited' => new external_value(PARAM_BOOL, 'Whether the rule is a suited one (its table is "offer")'),
                'nearest' => new external_value(PARAM_BOOL, 'Whether the rule goes by distance (its table is "distance")'),
                'entries' => new external_multiple_structure(new external_single_structure([
                    'value' => new external_value(PARAM_TEXT, 'Display value'),
                    'count' => new external_value(PARAM_INT, 'Holders of the value, placed or kept'),
                    'groups' => new external_value(PARAM_TEXT, 'Destination group names (capped list)'),
                    'flagtext' => new external_value(PARAM_TEXT, 'Split/violation note ("" when clean)'),
                ])),
                'more' => new external_value(PARAM_INT, 'Value entries beyond the cap'),
                'novalue' => new external_value(PARAM_INT, 'Participants without a value in this rule'),
                'novaluetext' => new external_value(PARAM_TEXT, 'Localised count without a value or grade ("" when none)'),
                'kepttext' => new external_value(PARAM_TEXT, 'Localised count of kept members in the figures ("" when none)'),
                'table' => new external_single_structure([
                    'columns' => new external_multiple_structure(new external_single_structure([
                        'value' => new external_value(PARAM_TEXT, 'Display value, "Other" or "No value"'),
                        'ideal' => new external_value(PARAM_TEXT, 'Ideal holders per group, localised ("" for the two buckets)'),
                    ])),
                    'rows' => new external_multiple_structure(new external_single_structure([
                        'name' => new external_value(PARAM_TEXT, 'Group name'),
                        'cells' => new external_multiple_structure(new external_single_structure([
                            'count' => new external_value(PARAM_INT, 'Holders of the column value in the group'),
                            'off' => new external_value(PARAM_BOOL, 'Whether the count is BALANCE_OFF or more from the ideal'),
                        ])),
                    ])),
                    'overall' => new external_multiple_structure(new external_single_structure([
                        'count' => new external_value(PARAM_INT, 'Holders of the column value in every group'),
                        'share' => new external_value(PARAM_TEXT, 'Their share of the participants counted, localised'),
                    ])),
                    'more' => new external_value(PARAM_INT, 'Groups beyond the table cap'),
                    'verdict' => new external_value(PARAM_TEXT, 'One-line verdict ("" when nothing to judge)'),
                    'verdictok' => new external_value(PARAM_BOOL, 'Whether every group is within BALANCE_OFF of the ideal'),
                ], 'Balance table (empty for keep together and keep apart)'),
                'grade' => new external_single_structure([
                    'rows' => new external_multiple_structure(new external_single_structure([
                        'name' => new external_value(PARAM_TEXT, 'Group name'),
                        'counted' => new external_value(PARAM_INT, 'Members of the group with a grade'),
                        'average' => new external_value(PARAM_TEXT, 'Their average, localised ("" when none)'),
                        'range' => new external_value(PARAM_TEXT, 'Lowest and highest grade, localised ("" when none)'),
                    ])),
                    'overall' => new external_single_structure([
                        'counted' => new external_value(PARAM_TEXT, 'Graded participants of all counted, localised'),
                        'average' => new external_value(PARAM_TEXT, 'Their average, localised ("" when none)'),
                        'range' => new external_value(PARAM_TEXT, 'Lowest and highest grade, localised ("" when none)'),
                    ]),
                    'more' => new external_value(PARAM_INT, 'Groups beyond the table cap'),
                    'verdict' => new external_value(PARAM_TEXT, 'Largest gap of a group average from the overall ("" when none)'),
                ], 'Grade table (empty unless the rule balances a grade)'),
                'offer' => new external_single_structure([
                    'feature' => new external_value(PARAM_TEXT, 'Name of the group field the rule asks for'),
                    'rows' => new external_multiple_structure(new external_single_structure([
                        'name' => new external_value(PARAM_TEXT, 'Group name'),
                        'offer' => new external_value(PARAM_TEXT, 'What the group had of it before the run, localised'),
                        'needed' => new external_value(PARAM_INT, 'New members who should go to such a group'),
                        'unsuited' => new external_value(PARAM_INT, 'Those of them this group does not serve'),
                    ])),
                    'more' => new external_value(PARAM_INT, 'Groups beyond the table cap'),
                    'verdict' => new external_value(PARAM_TEXT, 'One-line verdict ("" for any other rule)'),
                    'verdictok' => new external_value(PARAM_BOOL, 'Whether everybody the rule speaks of is served'),
                ], 'Offer table (empty unless the rule is a suited one)'),
                'distance' => new external_single_structure([
                    'rows' => new external_multiple_structure(new external_single_structure([
                        'name' => new external_value(PARAM_TEXT, 'Group name'),
                        'measured' => new external_value(PARAM_INT, 'New members whose distance to the group is known'),
                        'innearest' => new external_value(PARAM_INT, 'Those of them no destination group is nearer to'),
                        'average' => new external_value(PARAM_TEXT, 'Their average distance, localised ("" when it is not told)'),
                        'longest' => new external_value(PARAM_TEXT, 'The longest of them, localised ("" when it is not told)'),
                        'note' => new external_value(PARAM_TEXT, 'Why the two are not told, localised ("" when they are)'),
                    ])),
                    'more' => new external_value(PARAM_INT, 'Groups beyond the table cap'),
                    'verdict' => new external_value(PARAM_TEXT, 'The run in one line ("" for any other rule)'),
                ], 'Distance table (empty unless the rule goes by distance)'),
            ])),
            'groups' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Group id'),
                'name' => new external_value(PARAM_TEXT, 'Group name'),
                'location' => new external_value(PARAM_TEXT, 'Location field value ("" when unset)'),
                'seats' => new external_value(PARAM_INT, 'Declared seats (-1 when unset)'),
                'current' => new external_value(PARAM_INT, 'Current member count'),
                'allocated' => new external_value(PARAM_INT, 'New members allocated by this run'),
                'total' => new external_value(PARAM_INT, 'Resulting member count'),
                'overflow' => new external_value(PARAM_INT, 'Members beyond declared seats'),
                'hasseats' => new external_value(PARAM_BOOL, 'Whether the capacity meter applies'),
                'fillpct' => new external_value(PARAM_INT, 'Meter fill percentage'),
                'spillpct' => new external_value(PARAM_INT, 'Meter overbooking percentage'),
                'members' => new external_multiple_structure(new external_single_structure([
                    'fullname' => new external_value(PARAM_TEXT, 'Member name'),
                    'affinities' => new external_multiple_structure(new external_single_structure([
                        'value' => new external_value(PARAM_TEXT, 'Display value'),
                        'apart' => new external_value(PARAM_BOOL, 'Whether the rule is keep-apart'),
                    ]), 'One badge per non-empty rule value, in priority order'),
                    'enrolstart' => new external_value(PARAM_TEXT, 'Future enrolment start note ("" when current)'),
                    'isnew' => new external_value(PARAM_BOOL, 'Whether this run adds the member'),
                ])),
                'rules' => new external_multiple_structure(new external_single_structure([
                    'index' => new external_value(PARAM_INT, '1-based rule priority'),
                    'label' => new external_value(PARAM_TEXT, 'Rule source label'),
                    'ok' => new external_value(PARAM_BOOL, 'Whether the rule holds inside this group'),
                    'text' => new external_value(PARAM_TEXT, 'Status detail ("" when none)'),
                ]), 'Per-rule status, the participants the group keeps included'),
                'hiddencount' => new external_value(PARAM_INT, 'Members not shown in the sample'),
            ])),
            'locationlabel' => new external_value(PARAM_TEXT, 'Stored display name of the location field'),
            'total' => new external_value(PARAM_INT, 'Total target groups'),
            'shownmax' => new external_value(PARAM_INT, 'Most groups the preview will page through'),
            'capped' => new external_value(PARAM_BOOL, 'Whether the preview cap hides groups'),
            'fingerprint' => new external_value(PARAM_ALPHANUM, 'Plan fingerprint, re-checked at apply time'),
        ]);
    }

    /**
     * Fetch up to MEMBER_SAMPLE existing members (names only) per windowed group.
     *
     * Only groups whose allocated sample leaves room are queried for, and each
     * of those with its own LIMIT, earliest members first: one query per group
     * (at most MAX_PAGE of them) reads a handful of rows, where one query over
     * the whole window would read every membership row of every group in it.
     *
     * @param distribution $distribution The distribution.
     * @param array $window The sliced group entries.
     * @return array Map of groupid => list of user records.
     */
    private static function fetch_existing_samples(distribution $distribution, array $window): array {
        global $DB;

        $namefields = implode(', ', array_map(
            function (string $field): string {
                return 'u.' . $field;
            },
            \core_user\fields::for_name()->get_required_fields()
        ));
        $samples = [];
        foreach ($window as $group) {
            $allocated = count($distribution->allocation->assignments[$group['id']] ?? []);
            if ($group['current'] <= 0 || $allocated >= self::MEMBER_SAMPLE) {
                continue;
            }
            // The results are keyed by the first column, and a membership id is unique.
            $records = $DB->get_records_sql(
                "SELECT gm.id AS gmid, u.id, {$namefields}
                   FROM {groups_members} gm
                   JOIN {user} u ON u.id = gm.userid
                  WHERE gm.groupid = :groupid AND u.deleted = 0
               ORDER BY gm.id",
                ['groupid' => (int) $group['id']],
                0,
                self::MEMBER_SAMPLE - $allocated
            );
            if ($records) {
                $samples[(int) $group['id']] = array_values($records);
            }
        }
        return $samples;
    }

    /**
     * Per-rule maps of raw values to display text.
     *
     * Raw values are shown as-is except where they would be opaque: country
     * codes map to country names, the binary membership flag of a cohort or
     * group source maps to that source's label, a checkbox profile field's
     * '1' and '0' map to Yes and No, and a grade (stored with five decimals)
     * maps to the item's own display: its decimals, or the scale item.
     *
     * @param array $rules The ruleset entries.
     * @param \core\context\course $context The course context.
     * @param array $users The candidates (userid => record), whose grades and composite values are mapped.
     * @param array $gradedisplays Rule index => grade display facts, for the grade rules.
     * @return array List (rule index => map of raw value => display text).
     */
    private static function build_value_maps(
        array $rules,
        \core\context\course $context,
        array $users,
        array $gradedisplays
    ): array {
        $valuemaps = [];
        foreach ($rules as $i => $rule) {
            if (isset($gradedisplays[$i])) {
                $valuemaps[$i] = [];
                foreach ($users as $user) {
                    $value = trim((string) ($user->{'affinity' . $i} ?? ''));
                    if ($value !== '' && !isset($valuemaps[$i][$value])) {
                        $valuemaps[$i][$value] = profilefields::format_grade($value, $gradedisplays[$i]);
                    }
                }
            } else if ($rule['source'] === 'country') {
                $valuemaps[$i] = get_string_manager()->get_list_of_countries(true);
            } else if (\local_groupdist\local\ruleset::is_membership_source($rule['source'])) {
                // Cohort and group sources both store '1' for members, so the
                // only sensible display text is the rule's own label.
                $valuemaps[$i] = ['1' => profilefields::get_label($rule['source'], $context)];
            } else if (profilefields::is_checkbox_source($rule['source'])) {
                $valuemaps[$i] = profilefields::checkbox_labels();
            } else {
                $valuemaps[$i] = [];
                foreach ($users as $user) {
                    $value = trim((string) ($user->{'affinity' . $i} ?? ''));
                    // A field type that stores its parts as JSON (a state and a city) knows how to show them.
                    if (str_starts_with($value, '{') && !isset($valuemaps[$i][$value])) {
                        $valuemaps[$i][$value] = profilefields::display_stored($rule['source'], $value);
                    }
                }
            }
        }
        return $valuemaps;
    }

    /**
     * One affinity value as the preview should show it.
     *
     * A mapped source (country, cohort or group) resolves to its display text;
     * anything else is stored profile text and can hold markup: the builder
     * no longer offers a text area source, but profilefields::is_allowed()
     * still accepts one, and a text area is PARAM_RAW. {@see plaintext::format()} makes it safe for the
     * PARAM_TEXT return fields, where one participant's bare "<" would
     * otherwise fail the whole response.
     *
     * @param array $valuemaps Maps from {@see build_value_maps()}.
     * @param int $ruleindex Position of the rule in the ruleset.
     * @param string $value The raw stored value.
     * @param \core\context\course $context The course context.
     * @return string The display text, safe for a PARAM_TEXT field.
     */
    private static function display_value(array $valuemaps, int $ruleindex, string $value, \core\context\course $context): string {
        if (isset($valuemaps[$ruleindex][$value])) {
            return (string) $valuemaps[$ruleindex][$value];
        }
        return plaintext::format($value, $context);
    }

    /**
     * Global per-rule report: value clusters, destinations and trouble flags.
     *
     * Computed over the full allocation, not the paged window, and over the
     * candidates the groups keep ({@see self::kept_candidates()}): which values
     * clustered where, which were split, which keep-apart values had to repeat.
     * Values held by fewer than two participants are skipped; entries
     * beyond REPORT_VALUE_CAP are reported as a remainder count ('more'). A
     * balance rule, a suited one and a nearest one carry a table instead of
     * value entries.
     *
     * @param distribution $distribution The distribution.
     * @param array $valuemaps Per-rule display maps from build_value_maps().
     * @param array $balancestats Per balance rule facts from build_balance_stats().
     * @param array $gradestats Per grade rule facts from build_grade_stats().
     * @param array $suitednames Per suited rule names from suitedtext::names().
     * @param \core\context\course $context The course context.
     * @return array Report entries, one per rule.
     */
    private static function build_rule_report(
        distribution $distribution,
        array $valuemaps,
        array $balancestats,
        array $gradestats,
        array $suitednames,
        \core\context\course $context
    ): array {
        $rules = $distribution->options->affinityrules->get_rules();
        if (!$rules) {
            return [];
        }

        $groupnames = [];
        foreach ($distribution->groups as $group) {
            $groupnames[$group['id']] = plaintext::format($group['name'], $context);
        }

        $violations = [];
        $novalue = [];
        $notmeasured = [];
        foreach ($distribution->warnings as $warning) {
            if ($warning['type'] === allocator::WARNING_APART) {
                $violations[$warning['rule']][$warning['value']] = $warning['count'];
            } else if (in_array($warning['type'], [allocator::WARNING_NOVALUE, allocator::WARNING_ASSUMED], true)) {
                $novalue[$warning['rule']] = $warning['count'];
            } else if (in_array($warning['type'], [distribution::WARNING_NOLOCATION, distribution::WARNING_NOARRIVAL], true)) {
                $notmeasured[$warning['rule']] = ($notmeasured[$warning['rule']] ?? 0) + $warning['count'];
            }
        }

        $emptytable = [
            'columns' => [],
            'rows' => [],
            'overall' => [],
            'more' => 0,
            'verdict' => '',
            'verdictok' => true,
        ];
        $emptygrade = [
            'rows' => [],
            'overall' => ['counted' => '', 'average' => '', 'range' => ''],
            'more' => 0,
            'verdict' => '',
        ];
        $emptyoffer = ['feature' => '', 'rows' => [], 'more' => 0, 'verdict' => '', 'verdictok' => true];
        $emptydistance = ['rows' => [], 'more' => 0, 'verdict' => ''];
        $keptbygroup = self::kept_candidates($distribution);
        $kept = array_unique(array_merge(...array_values($keptbygroup)));
        $kepttext = match (count($kept)) {
            0 => '',
            1 => get_string('rulereportkeptone', 'local_groupdist'),
            default => get_string('rulereportkept', 'local_groupdist', count($kept)),
        };
        $report = [];
        foreach ($rules as $i => $rule) {
            if (isset($suitednames[$i])) {
                // Its figures are of the participants being placed: a kept member's need is in what the group has left.
                $unanswered = $novalue[$i] ?? 0;
                $report[] = [
                    'index' => $i + 1,
                    'label' => suitedtext::describe($rule, $suitednames[$i]),
                    'mode' => options::mode_label($rule['mode']),
                    'apart' => false,
                    'balance' => false,
                    'numeric' => false,
                    'suited' => true,
                    'nearest' => false,
                    'entries' => [],
                    'more' => 0,
                    'novalue' => $unanswered,
                    'novaluetext' => self::no_value_text($unanswered, false),
                    'kepttext' => '',
                    'table' => $emptytable,
                    'grade' => $emptygrade,
                    'offer' => self::build_offer_table($distribution, $i, $rule, $suitednames[$i]['feature'], $groupnames),
                    'distance' => $emptydistance,
                ];
                continue;
            }
            if ($rule['mode'] === options::AFFINITY_NEAREST) {
                $unmeasured = $notmeasured[$i] ?? 0;
                $report[] = [
                    'index' => $i + 1,
                    'label' => nearesttext::describe($rule, profilefields::get_label($rule['source'], $context), $context),
                    'mode' => options::mode_label($rule['mode']),
                    'apart' => false,
                    'balance' => false,
                    'numeric' => false,
                    'suited' => false,
                    'nearest' => true,
                    'entries' => [],
                    'more' => 0,
                    'novalue' => $unmeasured,
                    'novaluetext' => match ($unmeasured) {
                        0 => '',
                        1 => get_string('rulereportnotmeasuredone', 'local_groupdist'),
                        default => get_string('rulereportnotmeasured', 'local_groupdist', $unmeasured),
                    },
                    'kepttext' => '',
                    'table' => $emptytable,
                    'grade' => $emptygrade,
                    'offer' => $emptyoffer,
                    'distance' => self::build_distance_table($distribution, $i, $groupnames),
                ];
                continue;
            }
            // The figures are of the groups' members, placed and kept: the warning counts the placed ones without a value.
            $missing = ($novalue[$i] ?? 0) + count(array_filter($kept, function (int $userid) use ($distribution, $i): bool {
                return trim((string) ($distribution->users[$userid]->{'affinity' . $i} ?? '')) === '';
            }));
            if ($rule['mode'] === options::AFFINITY_BALANCE) {
                $numeric = isset($gradestats[$i]);
                $report[] = [
                    'index' => $i + 1,
                    'label' => profilefields::get_label($rule['source'], $context),
                    'mode' => options::mode_label($rule['mode']),
                    'apart' => false,
                    'balance' => true,
                    'numeric' => $numeric,
                    'suited' => false,
                    'nearest' => false,
                    'entries' => [],
                    'more' => 0,
                    'novalue' => $missing,
                    'novaluetext' => self::no_value_text($missing, $numeric),
                    'kepttext' => $kepttext,
                    'table' => $numeric
                        ? $emptytable
                        : self::build_balance_table($balancestats[$i], $groupnames, $valuemaps, $i, $context),
                    'grade' => $numeric ? self::build_grade_table($gradestats[$i], $groupnames) : $emptygrade,
                    'offer' => $emptyoffer,
                    'distance' => $emptydistance,
                ];
                continue;
            }
            $buckets = [];
            foreach ($distribution->allocation->assignments as $groupid => $userids) {
                foreach (array_merge($keptbygroup[$groupid], $userids) as $userid) {
                    $value = trim((string) ($distribution->users[$userid]->{'affinity' . $i} ?? ''));
                    if ($value === '') {
                        continue;
                    }
                    // Holders are people: one kept in two groups is one, in both.
                    $buckets[$value]['users'][$userid] = true;
                    $buckets[$value]['groups'][$groupid] = true;
                }
            }
            $buckets = array_filter($buckets, function (array $bucket): bool {
                return count($bucket['users']) >= 2;
            });
            uksort($buckets, function ($a, $b) use ($buckets): int {
                $bysize = count($buckets[$b]['users']) <=> count($buckets[$a]['users']);
                return $bysize !== 0 ? $bysize : strcmp((string) $a, (string) $b);
            });

            $apart = ($rule['mode'] === options::AFFINITY_APART);
            $entries = [];
            foreach (array_slice($buckets, 0, self::REPORT_VALUE_CAP, true) as $value => $bucket) {
                $names = array_values(array_intersect_key($groupnames, $bucket['groups']));
                $shown = array_slice($names, 0, self::REPORT_GROUP_CAP);
                $groupstext = implode(', ', $shown) . (count($names) > count($shown) ? ', …' : '');
                $flagtext = '';
                if ($apart && !empty($violations[$i][$value])) {
                    $flagtext = get_string('rulereportviolations', 'local_groupdist', $violations[$i][$value]);
                } else if (!$apart && count($names) > 1) {
                    $flagtext = get_string('rulereportsplit', 'local_groupdist', count($names));
                }
                $entries[] = [
                    'value' => self::display_value($valuemaps, $i, (string) $value, $context),
                    'count' => count($bucket['users']),
                    'groups' => $groupstext,
                    'flagtext' => $flagtext,
                ];
            }

            $report[] = [
                'index' => $i + 1,
                'label' => profilefields::get_label($rule['source'], $context),
                'mode' => options::mode_label($rule['mode']),
                'apart' => $apart,
                'balance' => false,
                'numeric' => false,
                'suited' => false,
                'nearest' => false,
                'entries' => $entries,
                'more' => max(0, count($buckets) - self::REPORT_VALUE_CAP),
                'novalue' => $missing,
                'novaluetext' => self::no_value_text($missing, false),
                'kepttext' => $kepttext,
                'table' => $emptytable,
                'grade' => $emptygrade,
                'offer' => $emptyoffer,
                'distance' => $emptydistance,
            ];
        }
        return $report;
    }

    /**
     * The offer table of one suited rule: what each group had, who should go to it and who it does not serve.
     *
     * The verdict counts the whole run, the participants a 'must' rule left
     * without a group included; the rows stop at GROUP_CAP groups.
     *
     * @param distribution $distribution The distribution.
     * @param int $ruleindex Position of the rule in the ruleset.
     * @param array $rule The rule.
     * @param string $feature The feature's name.
     * @param array $groupnames Display names by group id, in distribution order.
     * @return array The table context (feature, rows, more, verdict, verdictok).
     */
    private static function build_offer_table(
        distribution $distribution,
        int $ruleindex,
        array $rule,
        string $feature,
        array $groupnames
    ): array {
        $facts = $distribution->allocation->suited[$ruleindex] ?? [];
        $rows = [];
        foreach (array_slice($distribution->groups, 0, self::GROUP_CAP) as $group) {
            $rows[] = [
                'name' => $groupnames[$group['id']],
                'offer' => suitedtext::offer($group['features'][$rule['feature']] ?? []),
                'needed' => $facts[$group['id']]['needed'] ?? 0,
                'unsuited' => $facts[$group['id']]['unsuited'] ?? 0,
            ];
        }
        $total = array_sum(array_column($facts, 'needed'));
        $missed = array_sum(array_column($facts, 'unsuited'));
        foreach ($distribution->allocation->unassigned as $userid) {
            if (ruleset::needs($rule, (string) ($distribution->users[$userid]->{'affinity' . $ruleindex} ?? ''))) {
                $total++;
                $missed++;
            }
        }
        $a = (object) ['served' => $total - $missed, 'total' => $total, 'groups' => suitedtext::groups($rule, $feature)];
        return [
            'feature' => $feature,
            'rows' => $rows,
            'more' => max(0, count($groupnames) - self::GROUP_CAP),
            'verdict' => ($total === 0)
                ? get_string('suitedverdictnobody', 'local_groupdist', $a)
                : get_string('suitedverdict', 'local_groupdist', $a),
            'verdictok' => ($missed === 0),
        ];
    }

    /**
     * The distance table of one nearest rule: how far the new members of each group come.
     *
     * A group with fewer than {@see nearesttext::MIN_MEASURED} measured members
     * gives its counts and a note instead of its distances, for every reader:
     * the average of one person is that person's distance. The verdict counts
     * the whole run ({@see nearesttext::verdict()}); the rows stop at GROUP_CAP
     * groups.
     *
     * @param distribution $distribution The distribution.
     * @param int $ruleindex Position of the rule in the ruleset.
     * @param array $groupnames Display names by group id, in distribution order.
     * @return array The table context (rows, more, verdict).
     */
    private static function build_distance_table(distribution $distribution, int $ruleindex, array $groupnames): array {
        $facts = $distribution->allocation->nearest[$ruleindex] ?? [];
        $rows = [];
        foreach (array_slice($groupnames, 0, self::GROUP_CAP, true) as $groupid => $name) {
            $group = $facts[$groupid] ?? ['measured' => 0, 'metres' => 0, 'longest' => 0, 'nearest' => 0];
            $average = nearesttext::average($group);
            $rows[] = [
                'name' => $name,
                'measured' => $group['measured'],
                'innearest' => $group['nearest'],
                'average' => $average,
                'longest' => nearesttext::longest($group),
                'note' => match (true) {
                    empty($distribution->located[$ruleindex][$groupid]) => get_string('nearestnoaddress', 'local_groupdist'),
                    $average === '' => get_string('nearestfew', 'local_groupdist', nearesttext::MIN_MEASURED),
                    default => '',
                },
            ];
        }
        return [
            'rows' => $rows,
            'more' => max(0, count($groupnames) - self::GROUP_CAP),
            'verdict' => nearesttext::verdict($facts),
        ];
    }

    /**
     * The candidates each destination group already has, who stay in it.
     *
     * Empty while members of the selected groups are ignored. A member who is
     * not a candidate (left out by the role or cohort filter) is not listed: the
     * allocator does not weigh them either. A member of two destination groups
     * is listed in both, as they count in both.
     *
     * @param distribution $distribution The distribution.
     * @return array Group id => candidate ids.
     */
    private static function kept_candidates(distribution $distribution): array {
        $kept = [];
        foreach ($distribution->groups as $group) {
            $kept[(int) $group['id']] = array_keys(array_intersect_key($group['existing'], $distribution->users));
        }
        return $kept;
    }

    /**
     * How many of some participants hold each value of one rule.
     *
     * @param distribution $distribution The distribution.
     * @param array $userids Candidate ids.
     * @param int $ruleindex Position of the rule in the ruleset.
     * @return array Value => holders, in the order found; no entry for "no value".
     */
    private static function count_values(distribution $distribution, array $userids, int $ruleindex): array {
        $counts = [];
        foreach ($userids as $userid) {
            $value = trim((string) ($distribution->users[$userid]->{'affinity' . $ruleindex} ?? ''));
            if ($value !== '') {
                $counts[$value] = ($counts[$value] ?? 0) + 1;
            }
        }
        return $counts;
    }

    /**
     * Per balance rule: how many holders of each value every group got.
     *
     * Over the members this run allocates and the candidates their groups keep
     * ({@see self::kept_candidates()}), as the allocator counts them, and across
     * every destination group rather than the paged window. A value's ideal is
     * its holders over the number of destination groups. The "Why here?" line of
     * the distribution log divides the same way, over the members the run
     * allocated alone: the log holds no row for a kept one
     * ({@see \local_groupdist\local\auditreader::plan_explanations()}).
     *
     * @param distribution $distribution The distribution.
     * @param array $rules The ruleset entries.
     * @return array Rule index => facts: 'counts' (groupid => value => holders),
     *   'novalue' (groupid => participants without a value), 'totals' (value =>
     *   holders, most held first, then by value) and 'groups' (the divisor).
     */
    private static function build_balance_stats(distribution $distribution, array $rules): array {
        $kept = self::kept_candidates($distribution);
        $stats = [];
        foreach ($rules as $i => $rule) {
            if ($rule['mode'] !== options::AFFINITY_BALANCE || ruleset::is_grade_source($rule['source'])) {
                continue;
            }
            $counts = [];
            $novalue = [];
            $totals = [];
            foreach ($distribution->groups as $group) {
                $groupid = (int) $group['id'];
                $counts[$groupid] = [];
                $novalue[$groupid] = 0;
                foreach (array_merge($kept[$groupid], $distribution->allocation->assignments[$groupid] ?? []) as $userid) {
                    $value = trim((string) ($distribution->users[$userid]->{'affinity' . $i} ?? ''));
                    if ($value === '') {
                        $novalue[$groupid]++;
                        continue;
                    }
                    $counts[$groupid][$value] = ($counts[$groupid][$value] ?? 0) + 1;
                    $totals[$value] = ($totals[$value] ?? 0) + 1;
                }
            }
            // A numeric value becomes an integer array key: compare as strings.
            uksort($totals, function ($a, $b) use ($totals): int {
                $byholders = $totals[$b] <=> $totals[$a];
                return $byholders !== 0 ? $byholders : strcmp((string) $a, (string) $b);
            });
            $stats[$i] = [
                'counts' => $counts,
                'novalue' => $novalue,
                'totals' => $totals,
                'groups' => max(1, count($distribution->groups)),
            ];
        }
        return $stats;
    }

    /**
     * The value of a balance rule furthest from its ideal in one group.
     *
     * Every value of the rule is weighed, the ones the group did not get
     * included; on a tie the most held value wins.
     *
     * @param array $stat One rule's facts from build_balance_stats().
     * @param int $groupid The group.
     * @return array|null Keys 'value' (raw), 'count', 'ideal' and 'deviation';
     *   null when nobody holds a value.
     */
    private static function furthest_from_ideal(array $stat, int $groupid): ?array {
        $furthest = null;
        foreach ($stat['totals'] as $value => $holders) {
            $ideal = $holders / $stat['groups'];
            $count = $stat['counts'][$groupid][$value] ?? 0;
            $deviation = abs($count - $ideal);
            if ($furthest === null || $deviation > $furthest['deviation']) {
                $furthest = ['value' => (string) $value, 'count' => $count, 'ideal' => $ideal, 'deviation' => $deviation];
            }
        }
        return $furthest;
    }

    /**
     * The rules report's count of participants without a value, in the singular for one.
     *
     * @param int $count Participants without a value in the rule.
     * @param bool $numeric Whether the rule balances a grade, which words it "without a grade".
     * @return string The localised count, '' when there is none.
     */
    private static function no_value_text(int $count, bool $numeric): string {
        return match (true) {
            $count === 0 => '',
            $numeric && $count === 1 => get_string('rulereportnogradeone', 'local_groupdist'),
            $numeric => get_string('rulereportnograde', 'local_groupdist', $count),
            $count === 1 => get_string('rulereportnovalueone', 'local_groupdist'),
            default => get_string('rulereportnovalue', 'local_groupdist', $count),
        };
    }

    /**
     * Per grade rule: each group's graded members, their sum and range.
     *
     * Over the members this run allocates and the candidates their groups keep,
     * across every destination group, like {@see self::build_balance_stats()}.
     * Members without a grade are left out of every figure. The distribution
     * log's "Why here?" line computes its overall average over the members the
     * run allocated ({@see \local_groupdist\local\auditreader::plan_explanations()}).
     *
     * @param distribution $distribution The distribution.
     * @param array $gradedisplays Rule index => grade display facts, for the grade rules.
     * @return array Rule index => facts: 'groups' (groupid => count, sum, low,
     *   high), 'count', 'sum', 'low', 'high', 'allocated', 'display', 'decimals',
     *   'overallaverage' (localised, '' when nobody has a grade).
     */
    private static function build_grade_stats(distribution $distribution, array $gradedisplays): array {
        $kept = self::kept_candidates($distribution);
        $stats = [];
        foreach ($gradedisplays as $i => $display) {
            $facts = ['groups' => [], 'count' => 0, 'sum' => 0.0, 'low' => null, 'high' => null, 'allocated' => 0];
            foreach ($distribution->groups as $group) {
                $groupid = (int) $group['id'];
                $groupfacts = ['count' => 0, 'sum' => 0.0, 'low' => null, 'high' => null];
                foreach (array_merge($kept[$groupid], $distribution->allocation->assignments[$groupid] ?? []) as $userid) {
                    $facts['allocated']++;
                    $value = trim((string) ($distribution->users[$userid]->{'affinity' . $i} ?? ''));
                    if ($value === '') {
                        continue;
                    }
                    $grade = (float) $value;
                    $groupfacts['count']++;
                    $groupfacts['sum'] += $grade;
                    $groupfacts['low'] = ($groupfacts['low'] === null) ? $grade : min($groupfacts['low'], $grade);
                    $groupfacts['high'] = ($groupfacts['high'] === null) ? $grade : max($groupfacts['high'], $grade);
                }
                $facts['groups'][$groupid] = $groupfacts;
                $facts['count'] += $groupfacts['count'];
                $facts['sum'] += $groupfacts['sum'];
                if ($groupfacts['count'] > 0) {
                    $facts['low'] = ($facts['low'] === null) ? $groupfacts['low'] : min($facts['low'], $groupfacts['low']);
                    $facts['high'] = ($facts['high'] === null) ? $groupfacts['high'] : max($facts['high'], $groupfacts['high']);
                }
            }
            $facts['display'] = $display;
            $facts['decimals'] = (int) $display['decimals'];
            $facts['overallaverage'] = ($facts['count'] > 0)
                ? format_float($facts['sum'] / $facts['count'], $facts['decimals'])
                : '';
            $stats[$i] = $facts;
        }
        return $stats;
    }

    /**
     * The grade table of one rule: per group the graded count, average and
     * range, an overall row and the largest distance from the overall average.
     *
     * Rows stop at GROUP_CAP groups like the balance table; the verdict weighs
     * every group that has a graded member.
     *
     * @param array $stat One rule's facts from build_grade_stats().
     * @param array $groupnames Display names by group id, in distribution order.
     * @return array The grade table context (rows, overall, more, verdict).
     */
    private static function build_grade_table(array $stat, array $groupnames): array {
        $decimals = $stat['decimals'];
        $range = function (?float $low, ?float $high) use ($stat): string {
            if ($low === null) {
                return '';
            }
            return get_string('graderange', 'local_groupdist', (object) [
                'low' => profilefields::format_grade((string) $low, $stat['display']),
                'high' => profilefields::format_grade((string) $high, $stat['display']),
            ]);
        };
        $overall = ($stat['count'] > 0) ? $stat['sum'] / $stat['count'] : null;

        $rows = [];
        $furthest = null;
        foreach (array_keys($groupnames) as $groupid) {
            $facts = $stat['groups'][$groupid];
            $average = ($facts['count'] > 0) ? $facts['sum'] / $facts['count'] : null;
            if ($average !== null) {
                $furthest = max($furthest ?? 0.0, abs($average - $overall));
            }
            if (count($rows) >= self::GROUP_CAP) {
                continue;
            }
            $rows[] = [
                'name' => $groupnames[$groupid],
                'counted' => $facts['count'],
                'average' => ($average === null) ? '' : format_float($average, $decimals),
                'range' => $range($facts['low'], $facts['high']),
            ];
        }
        return [
            'rows' => $rows,
            'overall' => [
                'counted' => get_string('gradecountedof', 'local_groupdist', (object) [
                    'counted' => $stat['count'],
                    'total' => $stat['allocated'],
                ]),
                'average' => $stat['overallaverage'],
                'range' => $range($stat['low'], $stat['high']),
            ],
            'more' => max(0, count($groupnames) - self::GROUP_CAP),
            'verdict' => ($furthest === null) ? '' : get_string(
                'balanceverdictaverages',
                'local_groupdist',
                format_float($furthest, $decimals)
            ),
        ];
    }

    /**
     * The balance table of one rule: groups by values, an overall row and a verdict.
     *
     * Columns are the BALANCE_COLUMNS most held values, then "Other" for the
     * rest and "No value" for participants without one. Rows stop at
     * GROUP_CAP groups, like the preview itself, but the verdict and the
     * flagged cells weigh every value of every group.
     *
     * @param array $stat One rule's facts from build_balance_stats().
     * @param array $groupnames Display names by group id, in distribution order.
     * @param array $valuemaps Per-rule display maps from build_value_maps().
     * @param int $ruleindex Position of the rule in the ruleset.
     * @param \core\context\course $context The course context.
     * @return array The table context (columns, rows, overall, more, verdict, verdictok).
     */
    private static function build_balance_table(
        array $stat,
        array $groupnames,
        array $valuemaps,
        int $ruleindex,
        \core\context\course $context
    ): array {
        $shown = array_slice($stat['totals'], 0, self::BALANCE_COLUMNS, true);
        $hasother = count($stat['totals']) > count($shown);
        $novaluetotal = array_sum($stat['novalue']);
        $allocated = array_sum($stat['totals']) + $novaluetotal;

        $columns = [];
        foreach ($shown as $value => $holders) {
            $columns[] = [
                'value' => self::display_value($valuemaps, $ruleindex, (string) $value, $context),
                'ideal' => get_string('balanceideal', 'local_groupdist', format_float($holders / $stat['groups'], 1)),
            ];
        }
        if ($hasother) {
            $columns[] = ['value' => get_string('balanceother', 'local_groupdist'), 'ideal' => ''];
        }
        if ($novaluetotal > 0) {
            $columns[] = ['value' => get_string('balancenovalue', 'local_groupdist'), 'ideal' => ''];
        }

        $rows = [];
        $offgroups = 0;
        $maxdeviation = 0.0;
        foreach (array_keys($groupnames) as $groupid) {
            $groupcounts = $stat['counts'][$groupid] ?? [];
            $groupoff = false;
            foreach ($stat['totals'] as $value => $holders) {
                $deviation = abs(($groupcounts[$value] ?? 0) - $holders / $stat['groups']);
                $maxdeviation = max($maxdeviation, $deviation);
                $groupoff = $groupoff || ($deviation >= self::BALANCE_OFF);
            }
            $offgroups += $groupoff ? 1 : 0;
            if (count($rows) >= self::GROUP_CAP) {
                continue;
            }
            $cells = [];
            foreach ($shown as $value => $holders) {
                $count = $groupcounts[$value] ?? 0;
                $cells[] = ['count' => $count, 'off' => abs($count - $holders / $stat['groups']) >= self::BALANCE_OFF];
            }
            if ($hasother) {
                $cells[] = ['count' => array_sum(array_diff_key($groupcounts, $shown)), 'off' => false];
            }
            if ($novaluetotal > 0) {
                $cells[] = ['count' => $stat['novalue'][$groupid] ?? 0, 'off' => false];
            }
            $rows[] = ['name' => $groupnames[$groupid], 'cells' => $cells];
        }

        $share = function (int $count) use ($allocated): string {
            return get_string('percents', 'moodle', format_float(100 * $count / max(1, $allocated), 0));
        };
        $overall = [];
        foreach ($shown as $holders) {
            $overall[] = ['count' => $holders, 'share' => $share($holders)];
        }
        if ($hasother) {
            $other = array_sum(array_diff_key($stat['totals'], $shown));
            $overall[] = ['count' => $other, 'share' => $share($other)];
        }
        if ($novaluetotal > 0) {
            $overall[] = ['count' => $novaluetotal, 'share' => $share($novaluetotal)];
        }

        $verdict = '';
        if ($stat['totals']) {
            $verdict = ($offgroups > 0)
                ? get_string('balanceverdictoff', 'local_groupdist', $offgroups)
                : get_string('balanceverdictwithin', 'local_groupdist', max(1, (int) ceil($maxdeviation)));
        }
        return [
            'columns' => $columns,
            'rows' => $rows,
            'overall' => $overall,
            'more' => max(0, count($groupnames) - self::GROUP_CAP),
            'verdict' => $verdict,
            'verdictok' => ($offgroups === 0),
        ];
    }

    /**
     * Localise the distribution's typed warnings.
     *
     * @param distribution $distribution The distribution.
     * @param \core\context\course $context The course context.
     * @param array $valuemaps Per-rule display maps from build_value_maps().
     * @param array $suitednames Per suited rule names from suitedtext::names().
     * @return array List of ['type' => ..., 'message' => ...].
     */
    private static function format_warnings(
        distribution $distribution,
        \core\context\course $context,
        array $valuemaps,
        array $suitednames
    ): array {
        $rules = $distribution->options->affinityrules->get_rules();
        $rulelabel = function (array $warning) use ($rules, $context): string {
            $source = $rules[$warning['rule'] ?? -1]['source'] ?? '';
            return profilefields::get_label($source, $context);
        };
        $formatted = [];
        foreach ($distribution->warnings as $warning) {
            $count = $warning['count'] ?? 0;
            switch ($warning['type']) {
                case distribution::WARNING_NOSEATS:
                    $message = get_string('warningnoseats', 'local_groupdist', (object) [
                        'count' => $count,
                        'field' => \local_groupdist\local\fields::get_seats_label(),
                    ]);
                    break;
                case distribution::WARNING_COMMSLOW:
                    $message = get_string('warningcommslow', 'local_groupdist');
                    break;
                case allocator::WARNING_UNASSIGNED:
                    $message = get_string('warningunassigned', 'local_groupdist', $count);
                    break;
                case allocator::WARNING_SPLIT:
                    $parts = array_map(function (array $part) use ($valuemaps, $context): string {
                        return self::display_value($valuemaps, $part['rule'], $part['value'], $context);
                    }, $warning['parts']);
                    $message = get_string('warningsplit', 'local_groupdist', (object) [
                        'value' => implode(' / ', $parts),
                        'count' => $count,
                    ]);
                    break;
                case allocator::WARNING_APART:
                    $rawvalue = (string) $warning['value'];
                    $message = get_string($count === 1 ? 'warningapartone' : 'warningapart', 'local_groupdist', (object) [
                        'value' => self::display_value($valuemaps, (int) $warning['rule'], $rawvalue, $context),
                        'field' => $rulelabel($warning),
                        'count' => $count,
                    ]);
                    break;
                case allocator::WARNING_NOVALUE:
                    $source = $rules[$warning['rule'] ?? -1]['source'] ?? '';
                    $a = (object) ['count' => $count, 'field' => $rulelabel($warning)];
                    $grade = ruleset::is_grade_source($source);
                    $message = match (true) {
                        $grade && $count === 1 => get_string('warningnogradeone', 'local_groupdist', $a),
                        $grade => get_string('warningnograde', 'local_groupdist', $a),
                        $count === 1 => get_string('warningnovalueone', 'local_groupdist', $a),
                        default => get_string('warningnovalue', 'local_groupdist', $a),
                    };
                    break;
                case allocator::WARNING_UNSUITED:
                case allocator::WARNING_MUST:
                case allocator::WARNING_ASSUMED:
                    $names = $suitednames[$warning['rule']];
                    $groups = suitedtext::groups($rules[$warning['rule']], $names['feature']);
                    $message = suitedtext::warning($warning['type'], $count, $names['field'], $groups);
                    break;
                case distribution::WARNING_NOLOCATION:
                case distribution::WARNING_NOARRIVAL:
                case distribution::WARNING_NOGROUPLOCATION:
                    $message = nearesttext::warning($warning['type'], $count, $rules[$warning['rule']], $rulelabel($warning));
                    break;
                case allocator::WARNING_CONTRADICTION:
                    $message = get_string('warningcontradiction', 'local_groupdist', (object) [
                        'count' => $count,
                        'field' => $rulelabel($warning),
                    ]);
                    break;
                default:
                    $message = $warning['type'];
            }
            $formatted[] = ['type' => $warning['type'], 'message' => $message];
        }
        return $formatted;
    }
}
