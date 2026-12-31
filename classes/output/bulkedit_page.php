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

namespace local_groupdist\output;

use core_group\customfield\group_handler;
use local_groupdist\local\bulkedit_columns;
use local_groupdist\local\bulkedit_widths;
use local_groupdist\local\dimensionskit\assets;
use local_groupdist\local\fields;
use local_groupdist\local\group_rules;

/**
 * Bulk edit page: one table row per selected group, one column per group
 * custom field (this plugin's and any other), inline-editable where the
 * field type allows it.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulkedit_page implements \renderable, \templatable {
    /** @var string[] Field types editable inline; everything else edits via the modal. */
    public const INLINE_TYPES = ['number', 'text', 'select', 'checkbox'];

    /** @var string[] The two sets of groups the page lists: the ones selected on group/index.php, or every one. */
    public const SCOPES = ['selected', 'all'];

    /** @var int The most group ids one request may name ({@see \local_groupdist\external\get_bulkedit_rows}). */
    public const MAX_GROUPIDS = 5000;

    /** @var int[] The page sizes the pager offers; the first default is DEFAULT_PAGE_SIZE. */
    public const PAGE_SIZES = [30, 50, 100];

    /** @var int The page size the table opens with. */
    public const DEFAULT_PAGE_SIZE = 50;

    /**
     * @var array How each column after Members sorts: 'number', 'text', or '' for a
     *   column that does not sort (its value is long, an image or a secret).
     */
    protected const CORE_SORT = [
        'freeseats' => 'number',
        'description' => '',
        'picture' => '',
        'enrolmentkey' => '',
        'visibility' => 'number',
        'participation' => 'number',
        'messaging' => 'number',
        'groupings' => 'text',
        'created' => 'number',
        'modified' => 'number',
    ];

    /** @var \stdClass The course. */
    protected \stdClass $course;

    /** @var array Selected group records, in natural name order. */
    protected array $groups;

    /** @var string The scope the page opens with, one of {@see SCOPES}. */
    protected string $scope;

    /** @var int How many groups "All groups" lists. */
    protected int $allcount;

    /**
     * Constructor.
     *
     * @param \stdClass $course The course record.
     * @param array $groups Selected group records, already destination groups (any order; sorted here).
     * @param string $scope The scope the page opens with, one of {@see SCOPES}.
     * @param int|null $allcount How many groups "All groups" lists; null counts the destination groups.
     */
    public function __construct(\stdClass $course, array $groups, string $scope = 'selected', ?int $allcount = null) {
        $this->course = $course;
        $context = \core\context\course::instance($course->id);
        $this->groups = self::sort_groups($groups, $context);
        $this->scope = in_array($scope, self::SCOPES, true) ? $scope : 'selected';
        $this->allcount = $allcount ?? count(\local_groupdist\local\distribution::get_destination_groups($context));
    }

    /**
     * Sort groups by their plain name in natural order ("Group 2" before
     * "Group 10"), ties by id, as the client's collator sorts the table.
     *
     * @param array $groups Group records.
     * @param \core\context\course $context The course, to format the names in.
     * @return array The records as a list, sorted.
     */
    public static function sort_groups(array $groups, \core\context\course $context): array {
        $byid = [];
        foreach ($groups as $group) {
            $byid[(int) $group->id] = $group;
        }
        ksort($byid);
        $names = array_map(fn(\stdClass $group): string => self::plain($group->name, $context), $byid);
        // PHP's sort is stable, so groups of the same name keep the id order above.
        \core_collator::asort($names, \core_collator::SORT_NATURAL);
        return array_values(array_map(fn(int $id): \stdClass => $byid[$id], array_keys($names)));
    }

    /**
     * The groups one scope lists, in natural name order.
     *
     * Every group comes from {@see \local_groupdist\local\distribution::get_destination_groups()},
     * the one listing rule of this plugin: for "selected", the posted ids are
     * intersected with it, so a foreign, hidden or missing id is dropped and
     * reads like a missing one; for "all", the whole set.
     *
     * @param \core\context\course $context The course.
     * @param string $scope One of {@see SCOPES}.
     * @param int[] $groupids The selected ids (read for "selected" only).
     * @return array Group records, sorted.
     */
    public static function scope_groups(\core\context\course $context, string $scope, array $groupids): array {
        $destinations = \local_groupdist\local\distribution::get_destination_groups($context);
        if ($scope !== 'all') {
            $wanted = array_flip(array_map('intval', $groupids));
            $destinations = array_intersect_key($destinations, $wanted);
        }
        return self::sort_groups($destinations, $context);
    }

    /**
     * Format a stored name for output, in the plain spelling
     * ({@see \local_groupdist\local\plaintext::format()}).
     *
     * Every consumer of this class's context arrays escapes for itself: the
     * table renders through Mustache double stashes, and bulkedit.js writes
     * the same values with textContent after the settings modal saves. With
     * format_string()'s default escaping a group called "Ana & Bruno" would
     * read "Ana &amp; Bruno" on screen in both.
     *
     * @param string $text The stored name.
     * @param \core\context $context The context to format in.
     * @return string The formatted name, not HTML-escaped.
     */
    protected static function plain(string $text, \core\context $context): string {
        return \local_groupdist\local\plaintext::format($text, $context);
    }

    /**
     * Column metadata for every group custom field on the site.
     *
     * @return array List of column descriptors (key, fieldid, shortname, label,
     *   type and type flags, the number input's hasmin/min/step, select options).
     */
    public static function get_field_columns(): array {
        /* Group custom fields are defined site-wide: group_handler's own
           get_configuration_context() is the system context. */
        $fieldcontext = \core\context\system::instance();
        $columns = [];
        foreach (group_handler::create()->get_fields() as $field) {
            $type = $field->get('type');
            $options = [];
            if ($type === 'select') {
                $raw = (string) $field->get_configdata_property('options');
                foreach (preg_split('/\s*\n\s*/', trim($raw)) as $index => $label) {
                    // Select custom fields store the 1-based option index.
                    $options[] = ['value' => $index + 1, 'label' => self::plain($label, $fieldcontext)];
                }
            }
            $isseats = $field->get('shortname') === fields::SHORTNAME_SEATS;
            /* A number field whose value a provider computes (customfield_number's
               "field type" setting) is not typed by hand: core's group form shows
               it read-only, and so does the table. */
            $computed = $field instanceof \customfield_number\field_controller && !$field->is_editable();
            $isnumber = $type === 'number' && !$computed;
            /* The input's min attribute states the floor the inline save enforces:
               the field's own minimum, and for seats never below 0
               ({@see \local_groupdist\external\save_group_fields::validate_cell()}). */
            $minimum = $isnumber ? (string) ($field->get_configdata_property('minimumvalue') ?? '') : '';
            if ($isseats && $isnumber && ($minimum === '' || (float) $minimum < 0)) {
                $minimum = '0';
            }
            $columns[] = [
                'key' => bulkedit_columns::field_key((int) $field->get('id')),
                // The save web service's name for the cell ({@see \local_groupdist\external\save_group_fields}).
                'field' => 'cf_' . $field->get('shortname'),
                'fieldid' => (int) $field->get('id'),
                'shortname' => $field->get('shortname'),
                'label' => self::plain($field->get('name'), $fieldcontext),
                // The field type, which sizes the column ({@see bulkedit_widths::sizing()}); no cell carries it.
                'type' => $type,
                'isseats' => $isseats,
                'isnumber' => $isnumber,
                'istext' => $type === 'text',
                /* A password-type text field stays inline-editable (core's own group
                   form puts the stored value in a password input too), drawn as one,
                   and its value travels only while its column is shown ({@see build_row()}). */
                'ispassword' => bulkedit_columns::is_password_field($field),
                'isselect' => $type === 'select',
                'ischeckbox' => $type === 'checkbox',
                'isreadonly' => $computed || !in_array($type, self::INLINE_TYPES, true),
                // A boolean beside the value: Mustache's PHP renderer skips a section whose value is the string "0".
                'hasmin' => $minimum !== '',
                'min' => $minimum,
                // Seats take whole numbers only; other number fields keep their configured decimal places.
                'step' => $isseats ? '1' : 'any',
                'options' => $options,
            ];
        }
        return $columns;
    }

    /**
     * The course groupings each group belongs to, read in one query.
     *
     * @param int[] $groupids The group ids.
     * @param \core\context\course $context The course, to format the names in.
     * @return array Map groupid => (groupingid => plain grouping name), by name.
     */
    protected static function read_groupings(array $groupids, \core\context\course $context): array {
        global $DB;
        if (!$groupids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);
        $rows = $DB->get_recordset_sql(
            "SELECT gg.id, gg.groupid, gg.groupingid, gp.name
               FROM {groupings_groups} gg
               JOIN {groupings} gp ON gp.id = gg.groupingid
              WHERE gg.groupid {$insql}
           ORDER BY gp.name, gp.id",
            $params
        );
        $names = [];
        foreach ($rows as $row) {
            $names[(int) $row->groupid][(int) $row->groupingid] = self::plain($row->name, $context);
        }
        $rows->close();
        return $names;
    }

    /**
     * Whether each group's conversation is enabled, read in one query.
     *
     * Core keeps one conversation per group (component core_group, item type
     * groups) and switches it on and off with the group's messaging setting, so
     * its enabled flag is the setting; a group that never had messaging has no
     * row. One query rather than get_conversation_by_area() per group.
     *
     * @param int[] $groupids The group ids.
     * @param \core\context\course $context The course context the conversations live in.
     * @return array Map groupid => true for the groups whose messaging is on.
     */
    protected static function read_messaging(array $groupids, \core\context\course $context): array {
        global $DB;
        if (!$groupids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);
        $params += [
            'component' => 'core_group',
            'itemtype' => 'groups',
            'contextid' => $context->id,
            'enabled' => 1,
        ];
        $on = $DB->get_fieldset_sql(
            "SELECT itemid
               FROM {message_conversations}
              WHERE component = :component AND itemtype = :itemtype AND contextid = :contextid
                    AND enabled = :enabled AND itemid {$insql}",
            $params
        );
        return array_fill_keys(array_map('intval', $on), true);
    }

    /**
     * The template context of one core column's cell.
     *
     * Every value is plain text, escaped once by the template's double stash.
     * The cell carries its own column key, so the client can render it again
     * through the same partial after the settings modal saves. A column this
     * user edits in place ({@see editor()}) holds its editor instead of the text.
     *
     * @param string $key The core column key.
     * @param \stdClass $group The group record.
     * @param int $members The member count.
     * @param int|null $seats The seats, or null when not set.
     * @param array $groupings The group's groupings, groupingid => plain name.
     * @param bool $messaging Whether the group's messaging is on.
     * @param array $editing What this user edits: 'fields' (from {@see group_rules::editable_fields()}),
     *   'keysloaded' (whether enrolment keys are in the page) and 'groupname' (the plain name, for the
     *   editors' labels); [] for none.
     * @return array The cell context.
     */
    protected static function core_cell(
        string $key,
        \stdClass $group,
        int $members,
        ?int $seats,
        array $groupings,
        bool $messaging,
        array $editing = []
    ): array {
        $cell = [
            'key' => $key,
            'iscore' => true,
            'label' => get_string('column' . $key, 'local_groupdist'),
            'field' => '',
            'istext' => false,
            'text' => '',
            'title' => '',
            'isdanger' => false,
            'ismuted' => false,
            'ispicture' => false,
            'pictureurl' => '',
            'islabels' => false,
            'labels' => [],
            'iseditor' => false,
            'istextinput' => false,
            'ispasswordinput' => false,
            'isselectinput' => false,
            'ischeckboxinput' => false,
            'value' => '',
            'maxlength' => 0,
            'options' => [],
            'checked' => false,
            'disabled' => false,
            'editorlabel' => '',
            'revealname' => '',
            'revealshow' => '',
            'revealhide' => '',
            'islocked' => false,
            'lockkind' => '',
            'locklabel' => '',
            'isunavailable' => false,
            // The saved value the client's sort compares, '' where the column does not sort ({@see CORE_SORT}).
            'sortvalue' => '',
        ];
        switch ($key) {
            case 'freeseats':
                $free = $seats === null ? null : $seats - $members;
                $cell['istext'] = true;
                $cell['text'] = $free === null ? '' : (string) $free;
                $cell['isdanger'] = $free !== null && $free < 0;
                $cell['sortvalue'] = $cell['text'];
                break;
            case 'description':
                // Plain text: content_to_text() reads the stored format, and the excerpt keeps one line.
                $text = trim(content_to_text((string) $group->description, (int) $group->descriptionformat));
                $text = preg_replace('/\s+/u', ' ', $text) ?? '';
                $cell['istext'] = true;
                $cell['text'] = self::excerpt($text, 80);
                // The tooltip is capped too: the title travels once per row, in the page and in the modal's reply.
                $cell['title'] = self::excerpt($text, 500);
                break;
            case 'picture':
                $url = get_group_picture_url($group, $group->courseid, true);
                if ($url) {
                    $cell['ispicture'] = true;
                    $cell['pictureurl'] = $url->out(false);
                } else {
                    $cell['istext'] = true;
                    $cell['ismuted'] = true;
                    $cell['text'] = get_string('nopicture', 'local_groupdist');
                }
                break;
            case 'idnumber':
                $cell['istext'] = true;
                $cell['text'] = (string) $group->idnumber;
                $cell['title'] = (string) $group->idnumber;
                $cell['sortvalue'] = (string) $group->idnumber;
                break;
            case 'enrolmentkey':
                // Never drawn as text: the key is in the page only as its editor, and only while its column is shown.
                $cell['istext'] = true;
                $cell['ismuted'] = true;
                $cell['text'] = get_string('enrolmentkeyreload', 'local_groupdist');
                break;
            case 'visibility':
                $cell['istext'] = true;
                $cell['text'] = self::visibility_label((int) $group->visibility);
                $cell['sortvalue'] = (string) (int) $group->visibility;
                break;
            case 'participation':
                $cell['istext'] = true;
                $cell['text'] = get_string(!empty($group->participation) ? 'yes' : 'no');
                $cell['sortvalue'] = !empty($group->participation) ? '1' : '0';
                break;
            case 'messaging':
                $cell['istext'] = true;
                $cell['text'] = get_string($messaging ? 'yes' : 'no');
                $cell['sortvalue'] = $messaging ? '1' : '0';
                break;
            case 'groupings':
                $cell['islabels'] = (bool) $groupings;
                $cell['labels'] = array_map(fn(string $name): array => ['name' => $name], array_values($groupings));
                $cell['sortvalue'] = implode(', ', $groupings);
                break;
            case 'created':
            case 'modified':
                $time = (int) ($key === 'created' ? $group->timecreated : $group->timemodified);
                $cell['istext'] = true;
                $cell['text'] = $time ? userdate($time, get_string('strftimedatetimeshort', 'core_langconfig')) : '';
                $cell['sortvalue'] = $time ? (string) $time : '';
                break;
        }
        if (in_array($key, $editing['fields'] ?? [], true)) {
            $cell = self::editor($cell, $group, $members, $messaging, $editing);
        }
        return $cell;
    }

    /**
     * The label core's form gives a membership visibility.
     *
     * @param int $visibility A GROUPS_VISIBILITY_* value.
     * @return string The label.
     */
    protected static function visibility_label(int $visibility): string {
        return match ($visibility) {
            GROUPS_VISIBILITY_ALL => get_string('visibilityall', 'group'),
            GROUPS_VISIBILITY_MEMBERS => get_string('visibilitymembers', 'group'),
            GROUPS_VISIBILITY_OWN => get_string('visibilityown', 'group'),
            default => get_string('visibilitynone', 'group'),
        };
    }

    /**
     * Turn a core column's cell into its editor, by the rules of
     * {@see group_rules}, which the save applies again.
     *
     * Visibility and participation stay text with the lock button while the
     * group has members (the count the page read; the save reads it again).
     * Participation and messaging are drawn disabled and "Not available"
     * while the visibility hides the membership. The enrolment key is a
     * password input with the reveal button, present only when the page
     * loaded the keys.
     *
     * @param array $cell The read-only cell context.
     * @param \stdClass $group The group record.
     * @param int $members The member count.
     * @param bool $messaging Whether the group's messaging is on.
     * @param array $editing As for {@see core_cell()}.
     * @return array The cell context.
     */
    protected static function editor(array $cell, \stdClass $group, int $members, bool $messaging, array $editing): array {
        $key = $cell['key'];
        $names = ['column' => $cell['label'], 'group' => (string) ($editing['groupname'] ?? '')];
        $locked = in_array($key, ['visibility', 'participation'], true) && $members > 0;
        if ($locked) {
            $cell['islocked'] = true;
            $cell['lockkind'] = $key;
            $cell['locklabel'] = $key === 'visibility'
                ? get_string('lockbuttonvisibility', 'local_groupdist', $names['group'])
                : get_string('lockbuttonparticipation', 'local_groupdist', $names['group']);
            return $cell;
        }
        if ($key === 'enrolmentkey' && empty($editing['keysloaded'])) {
            return $cell;
        }
        $cell['field'] = 'core_' . $key;
        $cell['iseditor'] = true;
        $cell['istext'] = false;
        $cell['text'] = '';
        $cell['title'] = '';
        $cell['ismuted'] = false;
        $cell['editorlabel'] = get_string('cellname', 'local_groupdist', $names);
        switch ($key) {
            case 'idnumber':
                $cell['istextinput'] = true;
                $cell['value'] = (string) $group->idnumber;
                $cell['maxlength'] = group_rules::IDNUMBER_MAXLENGTH;
                break;
            case 'enrolmentkey':
                $cell['ispasswordinput'] = true;
                $cell['value'] = (string) $group->enrolmentkey;
                $cell['maxlength'] = group_rules::ENROLMENTKEY_MAXLENGTH;
                $cell['revealname'] = get_string('revealkeyname', 'local_groupdist', $names['group']);
                $cell['revealshow'] = get_string('revealkeyshow', 'local_groupdist');
                $cell['revealhide'] = get_string('revealkeyhide', 'local_groupdist');
                break;
            case 'visibility':
                $cell['isselectinput'] = true;
                $cell['value'] = (string) (int) $group->visibility;
                $cell['options'] = array_map(fn(int $visibility): array => [
                    'value' => $visibility,
                    'label' => self::visibility_label($visibility),
                    'selected' => $visibility === (int) $group->visibility,
                ], group_rules::VISIBILITIES);
                break;
            case 'participation':
            case 'messaging':
                $on = $key === 'messaging' ? $messaging : !empty($group->participation);
                $cell['ischeckboxinput'] = true;
                $cell['checked'] = $on;
                $cell['value'] = $on ? '1' : '0';
                // Core turns both off under a visibility that hides the membership, and its form hides them.
                $cell['isunavailable'] = group_rules::hides_membership((int) $group->visibility);
                $cell['disabled'] = $cell['isunavailable'];
                break;
        }
        return $cell;
    }

    /**
     * How a custom field column sorts.
     *
     * @param array $column A column descriptor from {@see get_field_columns()}.
     * @return string 'number', 'text', or '' when it does not sort.
     */
    protected static function field_sort_type(array $column): string {
        if ($column['isreadonly'] || $column['ispassword']) {
            return '';
        }
        if ($column['isnumber'] || $column['ischeckbox']) {
            return 'number';
        }
        return 'text';
    }

    /**
     * Build one row's template context.
     *
     * @param \stdClass $group The group record.
     * @param array $columns Field column descriptors from {@see get_field_columns()}.
     * @param array $fielddata Map fieldid => data controller for this group.
     * @param int $members Current member count.
     * @param array|null $catalogue Columns from {@see bulkedit_columns::catalogue()};
     *   null for the custom field cells alone, in the order of $columns.
     * @param array $groupings The group's groupings, groupingid => plain name.
     * @param bool $messaging Whether the group's messaging is on.
     * @param string[] $shown Keys of the columns the user shows ([] marks none hidden).
     * @param string[] $editable The group's own fields this user edits in place
     *   ({@see group_rules::editable_fields()}); [] for none.
     * @return array The row context.
     */
    public static function build_row(
        \stdClass $group,
        array $columns,
        array $fielddata,
        int $members,
        ?array $catalogue = null,
        array $groupings = [],
        bool $messaging = false,
        array $shown = [],
        array $editable = []
    ): array {
        $context = \core\context\course::instance($group->courseid);
        $name = self::plain($group->name, $context);
        $editing = [
            'fields' => $editable,
            // The keys reach the page only while their column is named shown: [] loads none, failing closed.
            'keysloaded' => in_array('enrolmentkey', $shown, true),
            'groupname' => $name,
        ];
        $bynames = [];
        foreach ($fielddata as $data) {
            $bynames[$data->get_field()->get('shortname')] = $data;
        }

        $seats = null;
        $fieldcells = [];
        foreach ($columns as $column) {
            $data = $bynames[$column['shortname']] ?? null;
            $rawvalue = '';
            $displayvalue = '';
            $checked = false;
            $sortvalue = '';
            $options = array_map(fn(array $option): array => $option + ['selected' => false], $column['options']);
            // A password reaches the page only while its column is named shown, as the keys do: [] loads none.
            $withheld = $column['ispassword'] && !in_array($column['key'], $shown, true);
            if ($data && !$withheld) {
                $value = $data->get_value();
                if ($column['isnumber']) {
                    $rawvalue = ($value === null || $value === '') ? '' : (string) (float) $value;
                    if ($rawvalue !== '' && (float) $rawvalue == (int) (float) $rawvalue) {
                        $rawvalue = (string) (int) (float) $rawvalue;
                    }
                } else if ($column['isselect']) {
                    $selected = (int) $value;
                    // The option index the select starts from, which the client compares edits with.
                    $rawvalue = (string) $selected;
                    $options = array_map(function (array $option) use ($selected): array {
                        return ['selected' => $option['value'] === $selected] + $option;
                    }, $options);
                } else if ($column['ischeckbox']) {
                    $checked = !empty($value);
                } else if ($column['isreadonly']) {
                    $displayvalue = (string) $data->export_value();
                } else {
                    $rawvalue = (string) $value;
                }
            }
            if ($column['isseats']) {
                $seats = ($rawvalue === '') ? null : (int) $rawvalue;
            }
            /* What the client sorts by: the saved value, the option's label for a
               select, nothing for a secret or a read-only (formatted) value. */
            if ($column['isselect']) {
                $chosen = array_filter($options, fn(array $option): bool => $option['selected']);
                $sortvalue = $chosen ? (string) reset($chosen)['label'] : '';
            } else if ($column['ischeckbox']) {
                $sortvalue = $checked ? '1' : '0';
            } else if (!$column['isreadonly'] && !$column['ispassword']) {
                $sortvalue = $rawvalue;
            }
            /* A merge, not a union: the cell's own keys win, and 'options' replaces the column's unannotated list.
               The type sizes the column only: the rows web service returns an allowlist of the cell's keys. */
            $fieldcells[$column['key']] = array_merge(array_diff_key($column, ['type' => true]), [
                'iscore' => false,
                'editorlabel' => get_string('cellname', 'local_groupdist', ['column' => $column['label'], 'group' => $name]),
                'revealname' => $column['ispassword']
                    ? get_string('revealname', 'local_groupdist', ['column' => $column['label'], 'group' => $name]) : '',
                'revealshow' => get_string('revealshow', 'local_groupdist', $column['label']),
                'revealhide' => get_string('revealhide', 'local_groupdist', $column['label']),
                'value' => $rawvalue,
                'displayvalue' => $displayvalue,
                'checked' => $checked,
                'options' => $options,
                'empty' => $column['isseats'] && $rawvalue === '',
                'sortvalue' => $sortvalue,
                'sorttype' => self::field_sort_type($column),
                // No editor and no value: the client reads the rows again when the column is shown.
                'withheld' => $withheld,
            ]);
        }

        // The cells after ID and Members, in the catalogue's order; Group name has no cell of its own.
        $cells = [];
        $catalogue ??= array_map(fn(array $column): array => ['key' => $column['key'], 'core' => false], $columns);
        foreach ($catalogue as $column) {
            if (in_array($column['key'], ['group', 'name', 'idnumber', 'members'], true)) {
                continue;
            }
            if ($column['core']) {
                $cell = self::core_cell($column['key'], $group, $members, $seats, $groupings, $messaging, $editing);
            } else if (isset($fieldcells[$column['key']])) {
                $cell = $fieldcells[$column['key']];
            } else {
                continue;
            }
            $cell['hidden'] = $shown && !in_array($column['key'], $shown, true);
            $cells[] = $cell;
        }

        $over = ($seats !== null && $members > $seats) ? $members - $seats : 0;
        $pictureurl = get_group_picture_url($group, $group->courseid, false);
        $nameeditable = in_array('name', $editable, true);
        return [
            'groupid' => (int) $group->id,
            'name' => $name,
            // The row header's tooltip carries the internal id, which no column shows.
            'rowtitle' => get_string('rowtitle', 'local_groupdist', ['name' => $name, 'id' => (int) $group->id]),
            'nameeditable' => $nameeditable,
            // The name editor holds the stored name, as core's form does: the plain one would drop multilang markup.
            'rawname' => $nameeditable ? (string) $group->name : '',
            'nameeditorlabel' => get_string('cellname', 'local_groupdist', [
                'column' => get_string('columnname', 'local_groupdist'),
                'group' => $name,
            ]),
            'namemaxlength' => group_rules::NAME_MAXLENGTH,
            'idnumber' => (string) $group->idnumber,
            'visibility' => (int) $group->visibility,
            'idcell' => self::core_cell('idnumber', $group, $members, $seats, $groupings, $messaging, $editing),
            'pictureurl' => $pictureurl ? $pictureurl->out(false) : '',
            'initial' => mb_strtoupper(mb_substr($name, 0, 1)),
            'members' => $members,
            'over' => $over,
            'isover' => $over > 0,
            // The saved seats ('' when not set) and groupings the client's filters read.
            'seats' => $seats === null ? '' : (string) $seats,
            'groupingids' => array_keys($groupings),
            // The line under a changed name, built here: a name in a {{#str}} parameter could be read as JSON.
            'wasname' => get_string('wasname', 'local_groupdist', $name),
            // The row box's hidden label, built here for the same reason.
            'selectlabel' => get_string('selectgroup', 'local_groupdist', $name),
            'idhidden' => $shown && !in_array('idnumber', $shown, true),
            'membershidden' => $shown && !in_array('members', $shown, true),
            'cells' => $cells,
        ];
    }

    /**
     * Build the rows of some groups of one course, reading every table once.
     *
     * Also what the settings modal calls for the one row it refreshes, so a
     * refreshed row carries exactly the cells the page drew.
     *
     * @param \core\context\course $context The course.
     * @param array $groups Group records of that course, in display order.
     * @param string[] $shown Keys of the columns the user shows ([] marks none hidden).
     * @return array List of row contexts.
     */
    public static function build_rows(\core\context\course $context, array $groups, array $shown = []): array {
        $groupids = array_map(fn(\stdClass $group): int => (int) $group->id, $groups);
        $catalogue = bulkedit_columns::catalogue($context);
        $columns = self::get_field_columns();
        $alldata = group_handler::create()->get_instances_data($groupids, true);
        $counts = fields::get_member_counts($groupids);
        $groupings = self::read_groupings($groupids, $context);
        $offered = array_column($catalogue, 'key');
        $messaging = in_array('messaging', $offered, true) ? self::read_messaging($groupids, $context) : [];
        $editable = group_rules::editable_fields($context);

        $rows = [];
        foreach ($groups as $group) {
            $id = (int) $group->id;
            $rows[] = self::build_row(
                $group,
                $columns,
                $alldata[$id] ?? [],
                $counts[$id] ?? 0,
                $catalogue,
                $groupings[$id] ?? [],
                isset($messaging[$id]),
                $shown,
                $editable
            );
        }
        return $rows;
    }

    /**
     * The lock popover's options: core's four visibilities, each with what it
     * lets course participants see. The popover marks the group's own one as
     * current when it opens.
     *
     * @return array Key 'modes': list of value, label and description.
     */
    protected static function lock_popover_context(): array {
        $modes = [];
        foreach (group_rules::VISIBILITIES as $visibility) {
            $modes[] = [
                'value' => $visibility,
                'label' => self::visibility_label($visibility),
                'description' => match ($visibility) {
                    GROUPS_VISIBILITY_ALL => get_string('lockmodeall', 'local_groupdist'),
                    GROUPS_VISIBILITY_MEMBERS => get_string('lockmodemembers', 'local_groupdist'),
                    GROUPS_VISIBILITY_OWN => get_string('lockmodeown', 'local_groupdist'),
                    default => get_string('lockmodenone', 'local_groupdist'),
                },
            ];
        }
        return ['modes' => $modes];
    }

    /**
     * The filters of the bar: each a facet with its options, counted by the client over the rows it loaded. The bar
     * searches a facet of many options; a course without groupings has no Groupings facet.
     *
     * @param \core\context\course $context The course.
     * @param array $columns Field column descriptors from {@see get_field_columns()}.
     * @return array List of facets: key, label, kind ('single' or 'multi'), options (value, label) and, for
     *   Groupings, find (label, nomatch: the words of its search).
     */
    protected function facets(\core\context\course $context, array $columns): array {
        $str = fn(string $id, $a = null): string => get_string($id, 'local_groupdist', $a);
        $choices = fn(array $map): array => array_map(
            fn($value, $label): array => ['value' => (string) $value, 'label' => $label],
            array_keys($map),
            $map
        );
        $facets = [
            ['key' => 'seats', 'label' => fields::get_seats_label(), 'kind' => 'single',
                'options' => $choices(['notset' => $str('facetnotset'), 'set' => $str('facetset')])],
            ['key' => 'capacity', 'label' => $str('facetcapacity'), 'kind' => 'single',
                'options' => $choices(['over' => $str('facetover'), 'full' => $str('facetfull'),
                    'free' => $str('facetfree')])],
            ['key' => 'members', 'label' => $str('memberscolumn'), 'kind' => 'single',
                'options' => $choices(['empty' => $str('facetempty'), 'with' => $str('facetwithmembers')])],
            ['key' => 'visibility', 'label' => $str('columnvisibility'), 'kind' => 'multi',
                'options' => $choices(array_combine(
                    group_rules::VISIBILITIES,
                    array_map(fn(int $value): string => self::visibility_label($value), group_rules::VISIBILITIES)
                ))],
        ];
        $groupings = [];
        foreach (groups_get_all_groupings($this->course->id) as $grouping) {
            $groupings[(int) $grouping->id] = self::plain($grouping->name, $context);
        }
        \core_collator::asort($groupings, \core_collator::SORT_NATURAL);
        // Without a grouping in the course, "No grouping" holds every group and the search has nothing to find.
        if ($groupings) {
            $facets[] = ['key' => 'grouping', 'label' => $str('columngroupings'), 'kind' => 'single',
                'options' => $choices(['none' => $str('facetnogrouping')] + $groupings),
                // The number is the client's to fill: the kit's own placeholder.
                'find' => ['label' => $str('facetsearchgroupings', '{$a}'), 'nomatch' => $str('facetnomatch')]];
        }
        $facets[] = ['key' => 'picture', 'label' => $str('columnpicture'), 'kind' => 'single',
            'options' => $choices(['with' => $str('facetwithpicture'), 'without' => $str('facetwithoutpicture')])];
        $facets[] = ['key' => 'changes', 'label' => $str('facetchanges'), 'kind' => 'single',
            'options' => $choices(['unsaved' => $str('facetunsaved'), 'refused' => $str('facetrefused')])];
        foreach ($columns as $column) {
            if ($column['isselect']) {
                $options = ['0' => $str('facetnotset')];
                foreach ($column['options'] as $option) {
                    $options[(string) $option['value']] = $option['label'];
                }
            } else if ($column['ischeckbox']) {
                $options = ['1' => get_string('yes'), '0' => get_string('no')];
            } else {
                continue;
            }
            $facets[] = ['key' => $column['key'], 'label' => $column['label'], 'kind' => 'single',
                'options' => $choices($options)];
        }
        return $facets;
    }

    /**
     * The filter bar's data, which bulkedit.js hands to the kit and keeps up to date.
     *
     * @param array $facets What {@see facets()} answers.
     * @param array $catalogue The columns' catalogue ({@see bulkedit_columns::catalogue()}).
     * @param array $choice The user's columns ({@see bulkedit_columns::read()}).
     * @return array The kit's bar data; each set of columns also names its columns (keys).
     */
    protected function bar(array $facets, array $catalogue, array $choice): array {
        $str = fn(string $id): string => get_string($id, 'local_groupdist');
        $columns = [];
        foreach ($catalogue as $column) {
            $hint = null;
            if ($column['key'] === 'name') {
                // Group name adds no column: it makes the name in the first column editable.
                $hint = $str('columnnamehint');
            } else if (!$column['fixed'] && !$column['editable']) {
                $hint = $str('columnreadonly');
            }
            $columns[] = [
                'key' => $column['key'],
                'label' => $column['label'],
                'fixed' => $column['fixed'],
                'isnew' => in_array($column['key'], $choice['new'], true),
                'hint' => $hint,
                'heading' => $str($column['core'] ? 'columnheadinggroup' : 'columnheadingfields'),
            ];
        }
        $selected = count($this->groups);

        return [
            'id' => 'local-groupdist-bar',
            'label' => $str('barlabel'),
            'assets' => assets::export(),
            'words' => ['things' => $str('barthings'), 'thingsOne' => $str('barthing')],
            'count' => ['total' => null],
            // Drawn only while groups are selected: "All groups" alone is no choice.
            'scope' => $selected ? [
                'label' => $str('scopelabel'),
                'value' => $this->scope,
                'cells' => [
                    ['value' => 'selected', 'label' => $str('scopeselected'), 'count' => $selected],
                    ['value' => 'all', 'label' => $str('scopeall'), 'count' => $this->allcount],
                ],
            ] : null,
            'facets' => $facets,
            'values' => (object) [],
            'columns' => [
                'catalogue' => $columns,
                'shown' => $choice['shown'],
                'sets' => array_map(fn(array $set): array => [
                    'name' => $set['key'],
                    'label' => $set['label'],
                    'keys' => $set['keys'],
                ], bulkedit_columns::sets($catalogue)),
            ],
            'search' => ['value' => '', 'min' => 1, 'placeholder' => $str('searchlabel')],
        ];
    }

    /**
     * Export the page shell's context: the filter bar's data, the
     * heading row, the pager and the selection the client loads the rows of.
     * The rows themselves come from {@see \local_groupdist\external\get_bulkedit_rows},
     * drawn a page at a time through the local_groupdist/bulkedit_row partial.
     *
     * @param \renderer_base $output The renderer.
     * @return array The template context.
     */
    public function export_for_template(\renderer_base $output): array {
        $context = \core\context\course::instance($this->course->id);
        $catalogue = bulkedit_columns::catalogue($context);
        $choice = bulkedit_columns::read($catalogue);
        $shown = $choice['shown'];
        $columns = self::get_field_columns();
        $byfield = array_column($columns, null, 'key');

        $default = bulkedit_columns::default_keys($catalogue);
        $sizing = bulkedit_widths::sizing($catalogue, $columns);
        $stored = bulkedit_widths::read($sizing);
        $widths = [];
        foreach ($sizing as $key => $size) {
            $widths[$key] = ['width' => $stored[$key] ?? $size['default'], 'default' => $size['default'], 'min' => $size['min']];
        }
        // The row action keeps its width: no minimum marks a column bulkedit.js neither resizes nor stores.
        $widths['actions'] = ['width' => bulkedit_widths::ACTIONS_WIDTH, 'default' => bulkedit_widths::ACTIONS_WIDTH];
        $headings = [];
        $knownids = [];
        foreach ($catalogue as $column) {
            if (!$column['core']) {
                $knownids[] = $column['fieldid'];
            }
            if (!in_array($column['key'], ['group', 'name', 'idnumber', 'members'], true)) {
                $field = $byfield[$column['key']] ?? null;
                $sorttype = $field ? self::field_sort_type($field) : (self::CORE_SORT[$column['key']] ?? '');
                $headings[] = [
                    'key' => $column['key'],
                    'label' => $column['label'],
                    // The save's name for the column's cells, which the status line maps edits back with.
                    'field' => $field ? $field['field'] : 'core_' . $column['key'],
                    'hidden' => !in_array($column['key'], $shown, true),
                    'sortable' => $sorttype !== '',
                    'sorttype' => $sorttype,
                    'resizelabel' => get_string('resizecolumn', 'local_groupdist', $column['label']),
                ];
            }
        }
        $selectedids = array_map(fn(\stdClass $group): int => (int) $group->id, $this->groups);
        // The fields "Set a value..." offers: every column the table draws as an editor for this user.
        $bulkfields = [];
        $secretkeys = array_values(array_column(
            array_filter($catalogue, fn(array $column): bool => $column['secret']),
            'key'
        ));
        foreach ($catalogue as $column) {
            if (!$column['editable']) {
                continue;
            }
            $field = $byfield[$column['key']] ?? null;
            $bulkfields[] = [
                'key' => $column['key'],
                'label' => $column['label'],
                'field' => $field ? $field['field'] : 'core_' . $column['key'],
                // A secret column's cells are editors only while the page holds its values ({@see build_row()}).
                'secret' => $column['secret'],
            ];
        }

        return [
            'courseid' => (int) $this->course->id,
            'scope' => $this->scope,
            'selectedids' => implode(',', $selectedids),
            'headings' => $headings,
            'idhidden' => !in_array('idnumber', $shown, true),
            'membershidden' => !in_array('members', $shown, true),
            // Plain JSON, escaped once by the template's double stash; bulkedit.js parses the attribute.
            'bar' => json_encode($this->bar($this->facets($context, $columns), $catalogue, $choice)),
            'pagesizes' => array_map(fn(int $size): array => [
                'size' => $size,
                'selected' => $size === self::DEFAULT_PAGE_SIZE,
            ], self::PAGE_SIZES),
            'pagesize' => self::DEFAULT_PAGE_SIZE,
            'bulkfields' => $bulkfields,
            'shown' => implode(',', $shown),
            'defaultkeys' => implode(',', $default),
            'knownids' => implode(',', $knownids),
            // Plain label, so each legend text is built from it here and printed escaped once.
            'legendnoseatslabel' => get_string('legendnoseats', 'local_groupdist', fields::get_seats_label()),
            'legendoverlabel' => get_string('legendover', 'local_groupdist', fields::get_seats_label()),
            'seatsshortname' => fields::SHORTNAME_SEATS,
            'nameedit' => in_array('name', $shown, true),
            // The secret columns, and those whose values this page holds: the stored choice names them shown.
            'secretkeys' => implode(',', $secretkeys),
            'loadedkeys' => implode(',', array_values(array_intersect($secretkeys, $shown))),
            'lockpopover' => self::lock_popover_context(),
            // Plain JSON, escaped once by the template's double stash; bulkedit.js parses the attribute.
            'widths' => json_encode($widths),
            'resizegroup' => get_string('resizecolumn', 'local_groupdist', get_string('group', 'group')),
            'resizeidnumber' => get_string('resizecolumn', 'local_groupdist', get_string('idnumbercolumn', 'local_groupdist')),
            'resizemembers' => get_string('resizecolumn', 'local_groupdist', get_string('memberscolumn', 'local_groupdist')),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * Cut plain text to at most a number of characters, with an ellipsis when cut.
     *
     * Not shorten_text(): it reads its input as HTML, so a description that
     * says "<xxx ...>" in words is taken for a tag and kept whole past the limit.
     *
     * @param string $text Plain text
     * @param int $max The most characters returned, the ellipsis included
     * @return string
     */
    private static function excerpt(string $text, int $max): string {
        if (\core_text::strlen($text) <= $max) {
            return $text;
        }
        return rtrim(\core_text::substr($text, 0, $max - 1)) . '…';
    }
}
