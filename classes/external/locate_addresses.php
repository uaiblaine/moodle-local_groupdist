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
use core_external\external_single_structure;
use core_external\external_value;
use local_groupdist\event\locations_requested;
use local_groupdist\local\proximity;

/**
 * Ask again, in the background, for the locations that ran out before a run by distance.
 *
 * It queues tasks of the address library, which decides what may be asked and
 * how much of the site's budget is left. Asking twice queues nothing twice.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class locate_addresses extends external_api {
    /**
     * Parameter definition.
     *
     * @return external_function_parameters The parameters.
     */
    public static function execute_parameters(): external_function_parameters {
        return address_ws::parameters();
    }

    /**
     * Queue the renewal of the expired locations.
     *
     * @param int $courseid Course id.
     * @param string $groupids Comma-separated group ids.
     * @param string $source The address field, as a rule source key.
     * @param int $roleid Role filter.
     * @param int $cohortid Cohort filter.
     * @param bool $onlyactive Only active enrolments.
     * @param bool $includefuture Also include future-start enrolments.
     * @return array How many were queued, and the sentence that says so.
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

        $queued = proximity::request_renewal($source, $userids, $groupids, $context);
        if ($queued > 0) {
            locations_requested::create([
                'context' => $context,
                'other' => ['source' => $source, 'queued' => $queued],
            ])->trigger();
        }
        return [
            'queued' => $queued,
            'message' => match ($queued) {
                0 => get_string('locatenone', 'local_groupdist'),
                1 => get_string('locatequeuedone', 'local_groupdist'),
                default => get_string('locatequeued', 'local_groupdist', $queued),
            },
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure The structure.
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'queued' => new external_value(PARAM_INT, 'Locations that will be asked for again'),
            'message' => new external_value(PARAM_TEXT, 'Localised outcome'),
        ]);
    }
}
