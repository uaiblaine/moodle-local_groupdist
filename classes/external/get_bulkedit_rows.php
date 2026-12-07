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
use local_groupdist\local\bulkedit_columns;
use local_groupdist\output\bulkedit_page;

/**
 * The bulk edit table's rows, for the client's model: every group of one
 * scope, built by {@see bulkedit_page::build_rows()}, the builder the page's
 * settings modal refreshes a row with.
 *
 * Reads only. The groups come from {@see bulkedit_page::scope_groups()}: the
 * posted ids are intersected with the destination groups, so a foreign,
 * hidden or missing id is dropped and reads like a missing one. Whether the
 * enrolment keys travel is decided by the stored column preference
 * ({@see bulkedit_columns::read()}), never by the request.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_bulkedit_rows extends external_api {
    /**
     * Parameter definition.
     *
     * @return external_function_parameters The parameters.
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'scope' => new external_value(PARAM_ALPHA, 'selected or all'),
            'groupids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Group id'),
                'The selected groups (read for the selected scope only)',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Build the rows of one scope.
     *
     * @param int $courseid The course id.
     * @param string $scope One of {@see bulkedit_page::SCOPES}.
     * @param array $groupids The selected group ids.
     * @return array Key 'rows': the row contexts, in natural name order.
     * @throws \invalid_parameter_exception On an unknown scope or too many ids, before anything is read.
     */
    public static function execute(int $courseid, string $scope, array $groupids = []): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'scope' => $scope,
            'groupids' => $groupids,
        ]);
        if (!in_array($params['scope'], bulkedit_page::SCOPES, true)) {
            throw new \invalid_parameter_exception('Unknown scope');
        }
        if (count($params['groupids']) > bulkedit_page::MAX_GROUPIDS) {
            throw new \invalid_parameter_exception('Too many groups in one call (max ' . bulkedit_page::MAX_GROUPIDS . ')');
        }

        $context = \core\context\course::instance($params['courseid']);
        self::validate_context($context);
        if (isguestuser()) {
            throw new \moodle_exception('noguest');
        }
        access::require_manage_groups($context);

        $groups = bulkedit_page::scope_groups($context, $params['scope'], $params['groupids']);
        // The keys travel only while the stored choice shows their column; an empty choice fails closed.
        $shown = bulkedit_columns::read(bulkedit_columns::catalogue($context))['shown'];
        return ['rows' => bulkedit_page::build_rows($context, $groups, $shown)];
    }

    /**
     * One cell: the union of a core column's cell and a custom field's, every
     * key optional but the column's own, so neither shape loses a key.
     *
     * @return external_single_structure The structure.
     */
    public static function cell_structure(): external_single_structure {
        $text = fn(string $desc): external_value => new external_value(PARAM_RAW, $desc, VALUE_OPTIONAL);
        $flag = fn(string $desc): external_value => new external_value(PARAM_BOOL, $desc, VALUE_OPTIONAL);
        $int = fn(string $desc): external_value => new external_value(PARAM_INT, $desc, VALUE_OPTIONAL);
        return new external_single_structure([
            'key' => new external_value(PARAM_ALPHANUMEXT, 'Column key'),
            'iscore' => new external_value(PARAM_BOOL, 'Whether a column of the group itself'),
            'hidden' => $flag('Whether the stored choice hides the column'),
            'label' => $text('Plain column label'),
            'field' => $text('The save web service name of the cell, empty when not editable'),
            'istext' => $flag('Drawn as text (core) or a text editor (custom field)'),
            'text' => $text('Plain text'),
            'title' => $text('Plain tooltip'),
            'isdanger' => $flag('Danger tone'),
            'ismuted' => $flag('Muted tone'),
            'ispicture' => $flag('Drawn as the picture'),
            'pictureurl' => $text('Picture URL'),
            'islabels' => $flag('Drawn as labels'),
            'labels' => new external_multiple_structure(
                new external_single_structure(['name' => new external_value(PARAM_RAW, 'Plain label')]),
                'Labels',
                VALUE_OPTIONAL
            ),
            'iseditor' => $flag('Drawn as an editor'),
            'istextinput' => $flag('Text input'),
            'ispasswordinput' => $flag('Password input'),
            'isselectinput' => $flag('Select'),
            'ischeckboxinput' => $flag('Check box'),
            'value' => $text('Saved value'),
            'maxlength' => $int('Editor maximum length'),
            'options' => new external_multiple_structure(
                new external_single_structure([
                    'value' => new external_value(PARAM_INT, 'Option value'),
                    'label' => new external_value(PARAM_RAW, 'Plain option label'),
                    'selected' => new external_value(PARAM_BOOL, 'Whether the saved value', VALUE_OPTIONAL),
                ]),
                'Options',
                VALUE_OPTIONAL
            ),
            'checked' => $flag('Saved check box state'),
            'disabled' => $flag('Editor disabled'),
            'editorlabel' => $text('Plain editor name'),
            'revealname' => $text('Reveal button name'),
            'revealshow' => $text('Reveal tooltip, masked'),
            'revealhide' => $text('Reveal tooltip, shown'),
            'islocked' => $flag('Locked while the group has members'),
            'lockkind' => $text('visibility or participation'),
            'locklabel' => $text('Lock button name'),
            'isunavailable' => $flag('Not available under the visibility'),
            'sortvalue' => $text('Saved value the client sorts by'),
            'sorttype' => $text('number, text or empty'),
            'fieldid' => $int('Custom field id'),
            'shortname' => $text('Custom field shortname'),
            'isseats' => $flag('The seats field'),
            'isnumber' => $flag('Number editor'),
            'ispassword' => $flag('Password text field'),
            'isselect' => $flag('Select field'),
            'ischeckbox' => $flag('Check box field'),
            'isreadonly' => $flag('Read-only field'),
            'hasmin' => $flag('Whether min applies'),
            'min' => $text('Number floor'),
            'step' => $text('Number step'),
            'displayvalue' => $text('Formatted value of a read-only field (HTML from format_text)'),
            'empty' => $flag('Seats not set'),
            'withheld' => $flag('A password whose column is not shown: no value, no editor'),
        ]);
    }

    /**
     * Return definition: an allowlist of every key the builder writes.
     *
     * @return external_single_structure The structure.
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'rows' => new external_multiple_structure(new external_single_structure([
                'groupid' => new external_value(PARAM_INT, 'Group id'),
                'name' => new external_value(PARAM_RAW, 'Plain group name'),
                'rowtitle' => new external_value(PARAM_RAW, 'Plain row tooltip'),
                'nameeditable' => new external_value(PARAM_BOOL, 'Whether the name is edited in place'),
                'rawname' => new external_value(PARAM_RAW, 'Stored name, for the name editor'),
                'nameeditorlabel' => new external_value(PARAM_RAW, 'Plain name editor label'),
                'namemaxlength' => new external_value(PARAM_INT, 'Name maximum length'),
                'idnumber' => new external_value(PARAM_RAW, 'ID number'),
                'visibility' => new external_value(PARAM_INT, 'Membership visibility'),
                'idcell' => self::cell_structure(),
                'pictureurl' => new external_value(PARAM_RAW, 'Avatar URL, empty for none'),
                'initial' => new external_value(PARAM_RAW, 'Initial of the name'),
                'members' => new external_value(PARAM_INT, 'Member count'),
                'over' => new external_value(PARAM_INT, 'Members above the seats'),
                'isover' => new external_value(PARAM_BOOL, 'Whether over the seats'),
                'seats' => new external_value(PARAM_RAW, 'Saved seats, empty when not set'),
                'groupingids' => new external_multiple_structure(new external_value(PARAM_INT, 'Grouping id'), 'Groupings'),
                'wasname' => new external_value(PARAM_RAW, 'Plain line under a changed name'),
                'selectlabel' => new external_value(PARAM_RAW, 'Plain label of the row box'),
                'idhidden' => new external_value(PARAM_BOOL, 'Whether ID number is hidden'),
                'membershidden' => new external_value(PARAM_BOOL, 'Whether Members is hidden'),
                'cells' => new external_multiple_structure(self::cell_structure(), 'Cells after Members'),
            ])),
        ]);
    }
}
