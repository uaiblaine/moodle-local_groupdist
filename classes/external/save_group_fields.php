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
use core_customfield\data_controller;
use core_group\customfield\group_handler;
use local_groupdist\local\access;
use local_groupdist\local\distribution;
use local_groupdist\local\fields;
use local_groupdist\local\group_rules;
use local_groupdist\local\plaintext;
use local_groupdist\output\bulkedit_page;

/**
 * Chunked save of the bulk edit table's cells: a group's own fields and its
 * custom fields.
 *
 * A cell names its field in one vocabulary: core_<name> for a field of the
 * group itself ({@see group_rules::FIELDS}), cf_<shortname> for a custom field,
 * so a custom field whose shortname is "name" cannot be taken for the group's
 * name. The client sends only changed cells, in sequential chunks; this end
 * caps each call at {@see self::MAX_CHANGES} cells, whatever the size of the
 * course.
 *
 * Each cell is validated as core's group form would validate that field
 * (custom fields in {@see self::validate_cell()}, the group's own fields by
 * {@see group_rules}, which the settings modal asks too). A cell that fails
 * is reported in 'errors' and left unwritten; the valid cells of the same
 * call are still saved. A malformed request (a group of another course or
 * one the caller may not see, a field that is not inline-editable for this
 * caller, an unknown option) fails the whole call before anything is written.
 *
 * A group with a valid cell of its own fields is written by one
 * groups_update_group() call, which saves its custom fields too and does what
 * core's form does after a save (event, caches, the conversation's name).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_group_fields extends external_api {
    /** @var int Hard cap of changed cells per call — the client chunks below this. */
    public const MAX_CHANGES = 200;

    /** @var string Prefix of a field of the group itself. */
    public const CORE_PREFIX = 'core_';

    /** @var string Prefix of a group custom field, followed by its shortname. */
    public const CUSTOM_PREFIX = 'cf_';

    /**
     * Parameter definition.
     *
     * @return external_function_parameters The parameters.
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'changes' => new external_multiple_structure(
                new external_single_structure([
                    'groupid' => new external_value(PARAM_INT, 'Group id'),
                    'field' => new external_value(PARAM_ALPHANUMEXT, 'core_<name> or cf_<custom field shortname>'),
                    'value' => new external_value(PARAM_RAW, 'New value (normalised per field server-side)'),
                ]),
                'Changed cells only'
            ),
        ]);
    }

    /**
     * Save the changed cells.
     *
     * @param int $courseid The course id.
     * @param array $changes The changed cells.
     * @return array Keys 'saved' (the cells written), 'errors' (the cells
     *   refused, with the message core's group form would show) and 'groups'
     *   (the stored state of each group whose own fields were written).
     * @throws \invalid_parameter_exception On a malformed request, before any write.
     */
    public static function execute(int $courseid, array $changes): array {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->libdir . '/formslib.php');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'changes' => $changes,
        ]);

        if (count($params['changes']) > self::MAX_CHANGES) {
            throw new \invalid_parameter_exception('Too many changes in one call (max ' . self::MAX_CHANGES . ')');
        }

        $context = \core\context\course::instance($params['courseid']);
        self::validate_context($context);
        if (isguestuser()) {
            throw new \moodle_exception('noguest');
        }
        access::require_manage_groups($context);

        // Editable custom fields, keyed by shortname (inline-editable types only).
        $columns = [];
        foreach (bulkedit_page::get_field_columns() as $column) {
            if (empty($column['isreadonly'])) {
                $columns[$column['shortname']] = $column;
            }
        }
        $corefields = group_rules::editable_fields($context);
        /* The groups the bulk edit page lists, by the same rule; never
           groups_get_all_groups(), which returns hidden groups on a cold cache
           ({@see distribution::get_destination_groups()}). */
        $coursegroups = distribution::get_destination_groups($context);

        // Normalise and bucket the changes per group, refusing a malformed request before any write.
        $bygroup = [];
        foreach ($params['changes'] as $change) {
            $groupid = (int) $change['groupid'];
            $field = (string) $change['field'];
            if (!isset($coursegroups[$groupid])) {
                throw new \invalid_parameter_exception('Group not in course: ' . $groupid);
            }
            $bygroup[$groupid][$field] = self::normalise($field, (string) $change['value'], $columns, $corefields);
        }

        // Groups whose name or ID number this call changes: a holder among them is a swap, saved in two steps.
        $pending = ['name' => [], 'idnumber' => []];
        foreach ($bygroup as $groupid => $cells) {
            foreach (array_keys($pending) as $name) {
                $value = $cells[self::CORE_PREFIX . $name] ?? null;
                if ($value !== null && trim($value) !== trim((string) $coursegroups[$groupid]->$name)) {
                    $pending[$name][] = $groupid;
                }
            }
        }

        $handler = group_handler::create();
        $instances = $handler->get_instances_data(array_keys($bygroup), true);
        $saved = [];
        $errors = [];
        $groups = [];
        /* One group at a time, validating right before saving, so a unique
           value (a name, an ID number, a custom field) sees the cells this call
           already wrote for earlier groups. */
        foreach ($bygroup as $groupid => $cells) {
            $controllers = [];
            foreach ($instances[$groupid] ?? [] as $data) {
                $controllers[$data->get_field()->get('shortname')] = $data;
            }
            // The stored row as it is now, not as the page or an earlier group of this call read it.
            $group = groups_get_group($groupid, '*', MUST_EXIST);
            [$core, $coreerrors, $waiting] = self::validate_core($group, $cells, $pending, $context);
            $properties = [];
            $cellerrors = $coreerrors;
            foreach ($cells as $field => $value) {
                if (!str_starts_with($field, self::CUSTOM_PREFIX)) {
                    continue;
                }
                $shortname = substr($field, strlen(self::CUSTOM_PREFIX));
                $message = self::validate_cell($columns[$shortname], $value, $controllers[$shortname] ?? null);
                if ($message !== null) {
                    $cellerrors[$field] = $message;
                } else {
                    $properties['customfield_' . $shortname] = $value;
                }
            }
            foreach ($cellerrors as $field => $message) {
                $errors[] = ['groupid' => $groupid, 'field' => (string) $field, 'message' => $message];
            }

            if ($core) {
                try {
                    $groups[] = self::write_core($group, $core, $properties, $context);
                } catch (\moodle_exception $e) {
                    if ($e->errorcode !== 'idnumbertaken') {
                        throw $e;
                    }
                    /* Another request took the ID number since the check above;
                       groups_update_group() refuses before writing anything, so
                       the whole group is reported unsaved, as the call goes on. */
                    $errors[] = [
                        'groupid' => $groupid,
                        'field' => self::CORE_PREFIX . 'idnumber',
                        'message' => get_string('idnumbertaken'),
                    ];
                    $core = [];
                    $properties = [];
                }
            } else if ($properties) {
                /* Only the changed customfield_* properties are set: the data
                   controller skips a field whose property is absent, so the
                   group's other values stay as they are. */
                $handler->instance_form_save((object) (['id' => $groupid] + $properties));
            }

            foreach ($core as $name => $value) {
                $saved[] = ['groupid' => $groupid, 'field' => self::CORE_PREFIX . $name, 'value' => (string) $value];
            }
            foreach ($properties as $element => $value) {
                $saved[] = [
                    'groupid' => $groupid,
                    'field' => self::CUSTOM_PREFIX . substr($element, strlen('customfield_')),
                    'value' => (string) $value,
                ];
            }
            /* Reached, this group's rename no longer waits, unless it was refused
               for waiting on another (a swap): saved, its old value is free; refused
               for any other reason, its holder keeps it, and a later check says so. */
            foreach ($pending as $name => $ids) {
                if (!in_array($name, $waiting, true)) {
                    $pending[$name] = array_values(array_diff($ids, [$groupid]));
                }
            }
        }

        return ['saved' => $saved, 'errors' => $errors, 'groups' => $groups];
    }

    /**
     * Validate the cells of a group's own fields.
     *
     * Each one by its rule in {@see group_rules}, read against the stored row:
     * the name, the ID number and the enrolment key as core's form checks them;
     * visibility and participation locked once the group has members (a change
     * is refused, the stored value is not); participation and messaging
     * refused on while the visibility the save leaves hides the membership,
     * since core would turn them off.
     *
     * @param \stdClass $group The stored group row.
     * @param array $cells The group's normalised cells, by field.
     * @param array $pending Ids of the groups this call renames and has not reached yet, under 'name' and 'idnumber'.
     * @param \core\context\course $context The course context.
     * @return array [values by core field name, without prefix; messages by field, with it;
     *   names of the fields refused because another group of $pending still holds the value].
     */
    private static function validate_core(\stdClass $group, array $cells, array $pending, \core\context\course $context): array {
        $values = [];
        $errors = [];
        $waiting = [];
        $locked = null;
        $islocked = function () use (&$locked, $group): bool {
            $locked ??= group_rules::is_locked((int) $group->id);
            return $locked;
        };
        $others = fn(array $ids): array => array_values(array_diff($ids, [(int) $group->id]));

        foreach (group_rules::FIELDS as $name) {
            $field = self::CORE_PREFIX . $name;
            if (!array_key_exists($field, $cells)) {
                continue;
            }
            $value = $cells[$field];
            $message = match ($name) {
                'name' => group_rules::name_error($group, $value, $others($pending['name'])),
                'idnumber' => group_rules::idnumber_error($group, $value, $others($pending['idnumber'])),
                'enrolmentkey' => group_rules::enrolment_key_error($group, $value),
                'visibility' => ($value !== (int) $group->visibility && $islocked())
                    ? get_string('errorlockedmembers', 'local_groupdist') : null,
                'participation' => ($value !== (int) !empty($group->participation) && $islocked())
                    ? get_string('errorlockedmembers', 'local_groupdist') : null,
                default => null,
            };
            if ($message === null && in_array($name, ['participation', 'messaging'], true) && $value === 1) {
                // Visibility comes before both in group_rules::FIELDS, so $values holds the one this save leaves.
                $visibility = $values['visibility'] ?? (int) $group->visibility;
                if (group_rules::hides_membership($visibility)) {
                    $message = get_string('errorhiddenvisibility', 'local_groupdist');
                }
            }
            if ($message !== null) {
                $errors[$field] = $message;
                $holder = match ($name) {
                    'name' => (int) groups_get_group_by_name((int) $group->courseid, trim($value)),
                    'idnumber' => (int) (groups_get_group_by_idnumber((int) $group->courseid, trim($value))->id ?? 0),
                    default => 0,
                };
                if ($holder && in_array($holder, $others($pending[$name] ?? []), true)) {
                    $waiting[] = $name;
                }
            } else {
                $values[$name] = in_array($name, ['name', 'idnumber'], true) ? trim($value) : $value;
            }
        }
        return [$values, $errors, $waiting];
    }

    /**
     * Write a group's own fields, and its changed custom fields with them,
     * through groups_update_group().
     *
     * The record carries only the fields the save writes, plus the group's
     * current messaging state when the save does not set it:
     * groups_update_group() reads $data->enablemessaging unguarded, and a
     * record without it turns the group's conversation off.
     *
     * @param \stdClass $group The stored group row.
     * @param array $core Valid values by core field name.
     * @param array $properties Valid customfield_<shortname> values.
     * @param \core\context\course $context The course context.
     * @return array The group's stored state after the write, for the client.
     */
    private static function write_core(\stdClass $group, array $core, array $properties, \core\context\course $context): array {
        $groupid = (int) $group->id;
        $record = (object) ['id' => $groupid, 'courseid' => (int) $group->courseid];
        foreach ($core as $name => $value) {
            $column = $name === 'messaging' ? 'enablemessaging' : $name;
            $record->$column = $value;
        }
        $hadconversation = \core_message\api::get_conversation_by_area('core_group', 'groups', $groupid, $context->id) !== false;
        if (!property_exists($record, 'enablemessaging')) {
            $record->enablemessaging = (int) group_rules::messaging_enabled($groupid, $context);
        }
        foreach ($properties as $element => $value) {
            $record->$element = $value;
        }
        groups_update_group($record);

        $fresh = groups_get_group($groupid, '*', MUST_EXIST);
        $messaging = group_rules::messaging_enabled($groupid, $context);
        return [
            'groupid' => $groupid,
            'name' => (string) $fresh->name,
            'displayname' => plaintext::format((string) $fresh->name, $context),
            'idnumber' => (string) $fresh->idnumber,
            'visibility' => (int) $fresh->visibility,
            'participation' => !empty($fresh->participation),
            'messaging' => $messaging,
            'conversationcreated' => $messaging && !$hadconversation,
        ];
    }

    /**
     * Return structure definition.
     *
     * @return external_single_structure The structure.
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_multiple_structure(new external_single_structure([
                'groupid' => new external_value(PARAM_INT, 'Group id'),
                'field' => new external_value(PARAM_ALPHANUMEXT, 'core_<name> or cf_<custom field shortname>'),
                'value' => new external_value(PARAM_RAW, 'The normalised value that was stored'),
            ])),
            'errors' => new external_multiple_structure(new external_single_structure([
                'groupid' => new external_value(PARAM_INT, 'Group id'),
                'field' => new external_value(PARAM_ALPHANUMEXT, 'core_<name> or cf_<custom field shortname>'),
                // PARAM_RAW like core's external_warnings: a lang pack may put
                // markup in these strings, and the client writes it as text.
                'message' => new external_value(PARAM_RAW, 'Why the cell was not saved'),
            ]), 'Cells refused by validation and left unwritten'),
            'groups' => new external_multiple_structure(new external_single_structure([
                'groupid' => new external_value(PARAM_INT, 'Group id'),
                'name' => new external_value(PARAM_RAW, 'The stored name, as the name editor holds it'),
                'displayname' => new external_value(PARAM_RAW, 'The name as the page shows it, plain text'),
                'idnumber' => new external_value(PARAM_RAW, 'The stored ID number'),
                'visibility' => new external_value(PARAM_INT, 'The stored membership visibility'),
                'participation' => new external_value(PARAM_BOOL, 'The stored participation'),
                'messaging' => new external_value(PARAM_BOOL, 'Whether group messaging is on'),
                'conversationcreated' => new external_value(PARAM_BOOL, 'Whether this save created the group conversation'),
            ]), 'Stored state of each group whose own fields were written'),
        ]);
    }

    /**
     * Normalise a submitted cell, refusing a field this caller may not set.
     *
     * @param string $field The posted field name.
     * @param string $value The raw submitted value.
     * @param array $columns Inline-editable custom field columns, by shortname.
     * @param string[] $corefields The group's own fields this caller may set ({@see group_rules::editable_fields()}).
     * @return string|int|float|null The normalised value.
     * @throws \invalid_parameter_exception For a field not editable here or an unknown option.
     */
    private static function normalise(string $field, string $value, array $columns, array $corefields) {
        if (str_starts_with($field, self::CUSTOM_PREFIX)) {
            $shortname = substr($field, strlen(self::CUSTOM_PREFIX));
            if (!isset($columns[$shortname])) {
                throw new \invalid_parameter_exception('Field not inline-editable: ' . $field);
            }
            return self::normalise_value($columns[$shortname], $value);
        }
        $name = str_starts_with($field, self::CORE_PREFIX) ? substr($field, strlen(self::CORE_PREFIX)) : '';
        if (!in_array($name, $corefields, true)) {
            throw new \invalid_parameter_exception('Field not inline-editable: ' . $field);
        }
        return match ($name) {
            // PARAM_TEXT is the type core's form gives the name; the ID number and the key are PARAM_RAW there.
            'name' => clean_param($value, PARAM_TEXT),
            'idnumber', 'enrolmentkey' => $value,
            'visibility' => self::normalise_visibility($value),
            'participation', 'messaging' => ($value === '1') ? 1 : 0,
        };
    }

    /**
     * One of core's four visibilities.
     *
     * @param string $value The submitted value.
     * @return int The visibility.
     * @throws \invalid_parameter_exception For any other value.
     */
    private static function normalise_visibility(string $value): int {
        $visibility = (int) $value;
        if ((string) $visibility !== $value || !in_array($visibility, group_rules::VISIBILITIES, true)) {
            throw new \invalid_parameter_exception('Invalid option for ' . self::CORE_PREFIX . 'visibility');
        }
        return $visibility;
    }

    /**
     * Normalise a submitted value for its field type.
     *
     * @param array $column The column descriptor.
     * @param string $value The raw submitted value.
     * @return string|int|float|null The value in the shape instance_form_save
     *   expects; null for a number that does not parse, which
     *   {@see self::validate_cell()} reports.
     */
    private static function normalise_value(array $column, string $value) {
        if ($column['isnumber']) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                // Number fields treat '' as unset.
                return '';
            }
            $number = unformat_float($trimmed, true);
            return ($number === false || $number === null) ? null : $number;
        }
        if ($column['isselect']) {
            $index = (int) $value;
            if ($index < 0 || $index > count($column['options'])) {
                throw new \invalid_parameter_exception('Invalid option for ' . $column['shortname']);
            }
            return $index;
        }
        if ($column['ischeckbox']) {
            return $value ? 1 : 0;
        }
        // Text: PARAM_TEXT, the type the field's own form element declares.
        return clean_param($value, PARAM_TEXT);
    }

    /**
     * Validate one normalised cell the way core's group form validates the field.
     *
     * The form checks a field in three layers, and this repeats them for the
     * one element a cell carries: the element's own format check (a number
     * must parse), the QuickForm rules the data controller adds in
     * instance_form_definition() (required, and a number's ceiling, which
     * {@see fields::number_ceiling()} reads from the column so it also holds
     * where core has no ceiling rule), then the controller's instance_form_validation()
     * (a number's minimum and maximum, a text's maximum length, a select's
     * required check, unique values). The handler-level
     * instance_form_validation() cannot be called instead: it validates every
     * editable field, and the text and number controllers read their element
     * from the data array unguarded, so a partial row would raise warnings.
     *
     * Two rules are this plugin's own, and apply to the seats field alone: a
     * seat count is never negative, whatever minimum an admin configures on the
     * field, and it is a whole number. The distribution reads seats as an
     * integer ({@see \local_groupdist\local\fields::get_group_values()}), so
     * 2.5 would be stored, shown rounded by the field's display and used
     * truncated. Every other number field keeps its own minimum and decimal
     * places. The settings modal applies the whole-number rule too
     * ({@see \local_groupdist\form\group_settings_form::validate_seats()}).
     *
     * @param array $column The column descriptor.
     * @param string|int|float|null $value The value from {@see self::normalise_value()}.
     * @param data_controller|null $data The group's data controller for this field.
     * @return string|null The error message, or null when the cell may be saved.
     */
    private static function validate_cell(array $column, $value, ?data_controller $data): ?string {
        if ($column['isnumber'] && $value === null) {
            return get_string('err_numeric', 'form');
        }
        if ($column['isnumber'] && $value !== '') {
            if ($column['isseats'] && $value < 0) {
                return get_string('minimumvalueerror', 'customfield_number', 0);
            }
            if ($column['isseats'] && floor($value) != $value) {
                return get_string('errorseatswhole', 'local_groupdist');
            }
            $ceiling = fields::number_ceiling();
            if ($value >= $ceiling) {
                return get_string('maximumvalueerror', 'customfield_number', $ceiling - 1);
            }
        }
        if (!$data) {
            // Not reached in practice: get_instances_data() returns a controller
            // for every field of every group, data or not.
            return null;
        }
        // An unchecked box submits nothing, so the required rule sees ''.
        $submitted = ($column['ischeckbox'] && !$value) ? '' : (string) $value;
        $required = $data->get_field()->get_configdata_property('required');
        if ($required && !(new \MoodleQuickForm_Rule_Required())->validate($submitted)) {
            return get_string('err_required', 'form');
        }
        $errors = $data->instance_form_validation([$data->get_form_element_name() => $value], []);
        return $errors ? (string) reset($errors) : null;
    }
}
