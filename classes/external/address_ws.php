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
use core_external\external_value;
use local_groupdist\local\access;
use local_groupdist\local\candidates;
use local_groupdist\local\distribution;
use local_groupdist\local\options;

/**
 * What the two web services about the addresses of a nearest rule share.
 *
 * Both speak of the participants a run with the form's present choices would
 * place and of its destination groups, so one preamble authorises the caller
 * and finds them. Neither answers with a person: only with counts.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class address_ws {
    /**
     * The parameters of both services: the address field and the choices of the form that say who takes part.
     *
     * @return external_function_parameters The parameters.
     */
    public static function parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'groupids' => new external_value(PARAM_SEQUENCE, 'Comma-separated target group ids'),
            'source' => new external_value(PARAM_ALPHANUMEXT, 'Rule source key of an address field (profile_<id>)'),
            'roleid' => new external_value(PARAM_INT, 'Role filter (0 = any)', VALUE_DEFAULT, 0),
            'cohortid' => new external_value(PARAM_INT, 'Cohort filter (0 = any)', VALUE_DEFAULT, 0),
            'onlyactive' => new external_value(PARAM_BOOL, 'Only active enrolments', VALUE_DEFAULT, true),
            'includefuture' => new external_value(PARAM_BOOL, 'Also include future-start enrolments', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Authorise the caller, and find who and what the figures are about.
     *
     * The source, the role and the cohort are judged as options of a run with
     * one nearest rule, by the rule that the preview and the apply ask. Members
     * of the destination groups are left out whatever the form says of them: a
     * run either ignores them or leaves them where they are, and measures
     * neither.
     *
     * @param array $params The validated parameters.
     * @return array [source key, participant ids, destination group ids, course context].
     * @throws \required_capability_exception When the caller may not distribute in the course.
     * @throws \invalid_parameter_exception When they may not use the source, the role or the cohort.
     * @throws \moodle_exception When the source is no profile field.
     */
    public static function resolve(array $params): array {
        // Context derived server-side from the course id, never from a raw contextid.
        $context = \core\context\course::instance($params['courseid']);
        external_api::validate_context($context);
        if (isguestuser()) {
            throw new \moodle_exception('noguest');
        }
        access::require_distribute($context);

        $options = options::from_array([
            'affinityrules' => [['source' => $params['source'], 'mode' => options::AFFINITY_NEAREST]],
            'ignoregrouped' => true,
        ] + $params);
        $refused = access::refused_option($options, $context);
        if ($refused !== null) {
            throw new \invalid_parameter_exception($refused);
        }
        $options->groupids = array_values(array_intersect(
            $options->groupids,
            array_map('intval', array_keys(distribution::get_destination_groups($context)))
        ));
        $userids = array_map('intval', array_keys(candidates::fetch($options, $context)));
        return [$params['source'], $userids, $options->groupids, $context];
    }
}
