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
use local_groupdist\local\nearesttext;
use local_groupdist\local\proximity;

/**
 * How many participants and groups a nearest rule could measure, asked while the rule is being chosen.
 *
 * The answer holds counts and sentences made of them, and nothing of anybody:
 * no name, no address, no distance. Nothing is written and no outside service
 * is asked.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_address_coverage extends external_api {
    /**
     * Parameter definition.
     *
     * @return external_function_parameters The parameters.
     */
    public static function execute_parameters(): external_function_parameters {
        return address_ws::parameters();
    }

    /**
     * Count the located participants and groups.
     *
     * @param int $courseid Course id.
     * @param string $groupids Comma-separated group ids.
     * @param string $source The address field, as a rule source key.
     * @param int $roleid Role filter.
     * @param int $cohortid Cohort filter.
     * @param bool $onlyactive Only active enrolments.
     * @param bool $includefuture Also include future-start enrolments.
     * @return array The figures and their words.
     */
    public static function execute(
        int $courseid,
        string $groupids,
        string $source,
        int $roleid,
        int $cohortid,
        bool $onlyactive,
        bool $includefuture
    ): array {
        [$source, $userids, $groupids, $context] = address_ws::resolve(self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'groupids' => $groupids,
            'source' => $source,
            'roleid' => $roleid,
            'cohortid' => $cohortid,
            'onlyactive' => $onlyactive,
            'includefuture' => $includefuture,
        ]));

        $coverage = proximity::get_coverage($source, $userids, $groupids, $context);
        $people = $coverage['people'];
        $groups = $coverage['groups'];
        $needsgroups = $groups['located'] === 0;
        $mayedit = $needsgroups && access::may_manage_groups($context);
        return [
            'people' => [
                'total' => $people['total'],
                'located' => $people['located'],
                'city' => $people['city'],
                'expired' => $people['expired'],
                // Not told apart: that somebody removed their location is theirs to tell.
                'none' => $people['none'] + $people['removed'],
            ],
            'groups' => $groups,
            'renewable' => $coverage['renewable'],
            'canlocate' => $coverage['canrenew'] && $coverage['renewable'] > 0,
            'complete' => $people['located'] === $people['total'] && $groups['located'] === $groups['total'],
            'summary' => nearesttext::coverage($coverage),
            'gaps' => nearesttext::coverage_gaps($coverage),
            'approximate' => proximity::get_precision($source, $context) === proximity::CELL
                ? get_string('coverageapproximate', 'local_groupdist')
                : '',
            'groupsneeded' => $needsgroups ? get_string('coveragenogroups', 'local_groupdist') : '',
            'groupsurl' => $mayedit
                ? (new \moodle_url('/local/groupdist/bulkedit.php', ['id' => $courseid, 'scope' => 'all']))->out(false)
                : '',
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure The structure.
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'people' => new external_single_structure([
                'total' => new external_value(PARAM_INT, 'Participants a run would place'),
                'located' => new external_value(PARAM_INT, 'Those of them with a location'),
                'city' => new external_value(PARAM_INT, 'Those of whom only the city is known'),
                'expired' => new external_value(PARAM_INT, 'Those whose location ran out'),
                'none' => new external_value(PARAM_INT, 'Those without an address, or with one that is not located'),
            ]),
            'groups' => new external_single_structure([
                'total' => new external_value(PARAM_INT, 'Destination groups'),
                'located' => new external_value(PARAM_INT, 'Those of them with a location'),
            ]),
            'renewable' => new external_value(PARAM_INT, 'Locations that ran out, of participants and groups'),
            'canlocate' => new external_value(PARAM_BOOL, 'Whether the site can ask for them again now'),
            'complete' => new external_value(PARAM_BOOL, 'Whether every participant and every group is located'),
            'summary' => new external_value(PARAM_TEXT, 'The figures in one localised line'),
            'gaps' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Localised reason that some are missing')),
            'approximate' => new external_value(PARAM_TEXT, 'Localised note for who measures from cells ("" for the others)'),
            'groupsneeded' => new external_value(PARAM_TEXT, 'Localised note when no group is located ("" otherwise)'),
            'groupsurl' => new external_value(PARAM_URL, 'Where their addresses are filled in ("" for who may not)'),
        ]);
    }
}
