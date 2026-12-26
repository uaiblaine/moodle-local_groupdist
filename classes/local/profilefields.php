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
 * Enumeration and authorization of the affinity rule sources.
 *
 * Native user columns follow the rules core applies to them on its own pages
 * ({@see self::native_field_allowed()}). Custom profile fields follow core's
 * visibility semantics (profile_field_base::is_visible(), listing case).
 * Cohorts follow cohort_get_cohort()'s parent-context and visibility rules, so
 * a hidden cohort id can never become a membership oracle.
 *
 * Course groups start from groups_get_all_groups(), and the visibility
 * decision is then made here rather than trusted from that helper
 * ({@see self::get_source_groups()}). The result is never more permissive than
 * the destination set of the same request
 * ({@see distribution::get_destination_groups()}); both leave out OWN groups
 * for a user without viewhiddengroups.
 *
 * Grade items are read only by a reader who may read every grade of the
 * course ({@see self::can_read_grades()}), and only the course's own value and
 * scale items are sources ({@see self::get_grade_items()}).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profilefields {
    /**
     * Custom profile field types the rule builder does not offer.
     *
     * Their values do not group people: a text area holds free prose (and the
     * candidate query compares only its first 255 characters), a date is a
     * timestamp almost every participant holds alone, and an address is a
     * place, which only a nearest rule reads ({@see proximity}). They stay visibility
     * sources for {@see self::is_allowed()}, so a run recorded with one keeps
     * its values unmasked in the audit log.
     *
     * @var string[]
     */
    private const UNGROUPABLE_DATATYPES = ['textarea', 'datetime', proximity::FIELD_TYPE];

    /**
     * The profile-field sources the acting user may rule on, as select options.
     *
     * Custom profile fields are filtered per core's listing semantics:
     * everyone sees PROFILE_VISIBLE_ALL fields; teacher-visible fields need
     * moodle/site:viewuseridentity at the course; private/hidden fields need
     * moodle/user:viewalldetails. The preview prints each candidate's value,
     * so offering a more restricted field would leak it. Cohorts are handled
     * separately (they can number in the thousands and are picked through a
     * bounded list or a search — never enumerated here).
     *
     * @param \core\context\course $context The course context.
     * @return array Option key => label. Keys use the ruleset source
     *   encoding: a native column name or profile_<id>.
     */
    public static function get_fields(\core\context\course $context): array {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $result = [];
        $identity = \core_user\fields::get_identity_fields($context, false);
        foreach (options::NATIVE_AFFINITY_FIELDS as $field) {
            if (self::native_field_allowed($field, $identity, $context)) {
                $result[$field] = get_string($field);
            }
        }

        $viewall = has_capability('moodle/user:viewalldetails', $context);
        $viewidentity = has_capability('moodle/site:viewuseridentity', $context);
        foreach (profile_get_custom_fields() as $field) {
            switch ((int) $field->visible) {
                case PROFILE_VISIBLE_ALL:
                    $allowed = true;
                    break;
                case PROFILE_VISIBLE_TEACHERS:
                    $allowed = $viewidentity;
                    break;
                default:
                    // PROFILE_VISIBLE_PRIVATE and PROFILE_VISIBLE_NONE.
                    $allowed = $viewall;
            }
            if (!$allowed) {
                continue;
            }
            $result['profile_' . (int) $field->id] = self::plain($field->name, \core\context\system::instance());
        }
        return $result;
    }

    /**
     * The profile-field sources the rule builder offers: {@see self::get_fields()}
     * without the types whose values do not group people, and without password
     * fields, which a new rule may not use ({@see self::may_rule_on()}).
     *
     * @param \core\context\course $context The course context.
     * @return array Option key => label, as get_fields() returns them.
     */
    public static function get_offered_fields(\core\context\course $context): array {
        $offered = self::get_fields($context);
        foreach (profile_get_custom_fields() as $field) {
            if (in_array($field->datatype, self::UNGROUPABLE_DATATYPES, true) || self::is_password_field($field)) {
                unset($offered['profile_' . (int) $field->id]);
            }
        }
        return $offered;
    }

    /**
     * Whether a custom profile field record is a password field: a text field
     * whose "Is this a password field?" setting (param3) is on.
     *
     * @param \stdClass $field The field record, as profile_get_custom_fields() returns it.
     * @return bool True for a password field.
     */
    private static function is_password_field(\stdClass $field): bool {
        return ($field->datatype ?? '') === 'text' && (int) ($field->param3 ?? 0) === 1;
    }

    /**
     * Whether a source is a password custom profile field.
     *
     * @param string $source The source encoding.
     * @return bool True for a password field.
     */
    public static function is_password_source(string $source): bool {
        global $CFG;

        $fieldid = ruleset::source_profile_fieldid($source);
        if (!$fieldid) {
            return false;
        }
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $field = profile_get_custom_fields()[$fieldid] ?? null;
        return $field !== null && self::is_password_field($field);
    }

    /**
     * Whether the acting user may put a source into a NEW rule: what
     * {@see self::is_allowed()} accepts, less a password field and an address.
     *
     * A password field's values are secrets its owner typed, and a rule would
     * print them on the preview and keep them in the audit log. It is refused
     * here rather than in is_allowed(), which also decides whether a recorded
     * run's values are masked; the log masks a recorded password rule on its
     * own, for every reader ({@see auditreader}). An address is no value to
     * compare people by either: a nearest rule measures from it, and asks
     * {@see proximity::may_use_source()} instead of this. Every door that starts
     * a run asks this ({@see access::may_use_rule()}).
     *
     * @param string $key The source encoding.
     * @param \core\context\course $context The course context.
     * @return bool True when a new rule may use the source.
     */
    public static function may_rule_on(string $key, \core\context\course $context): bool {
        return self::is_allowed($key, $context)
            && !self::is_password_source($key)
            && !proximity::is_address_source($key);
    }

    /**
     * Whether a source is a checkbox custom profile field.
     *
     * Core stores such a field as '1' or '0', which the preview and the audit
     * log show as Yes and No. A participant who never saved the field has no
     * row at all, and so no value.
     *
     * @param string $source The source encoding.
     * @return bool True for a checkbox profile field.
     */
    public static function is_checkbox_source(string $source): bool {
        global $CFG;

        $fieldid = ruleset::source_profile_fieldid($source);
        if (!$fieldid) {
            return false;
        }
        require_once($CFG->dirroot . '/user/profile/lib.php');
        return (profile_get_custom_fields()[$fieldid]->datatype ?? '') === 'checkbox';
    }

    /**
     * Display text of a checkbox profile field's stored value.
     *
     * @return array Stored value => display text.
     */
    public static function checkbox_labels(): array {
        return ['1' => get_string('yes'), '0' => get_string('no')];
    }

    /**
     * Whether a native user column may be a source for the acting user.
     *
     * Department and institution are identity fields: core shows them only
     * when they are listed in showuseridentity and the viewer holds
     * moodle/site:viewuseridentity, which is what $identity already encodes
     * (core_user\fields::get_identity_fields() also drops a listed field that
     * hiddenuserfields hides). City and country are shown to whoever can see
     * the profile unless hiddenuserfields hides them, in which case a course
     * needs moodle/course:viewhiddenuserfields — the same test
     * get_identity_fields() and user_get_user_details() make inside a course.
     *
     * @param string $field One of options::NATIVE_AFFINITY_FIELDS.
     * @param array $identity The identity fields the acting user may see here.
     * @param \core\context\course $context The course context.
     * @return bool True when the column may be offered.
     */
    private static function native_field_allowed(string $field, array $identity, \core\context\course $context): bool {
        global $CFG;

        if ($field === 'department' || $field === 'institution') {
            return in_array($field, $identity, true);
        }
        $hidden = array_filter(explode(',', (string) ($CFG->hiddenuserfields ?? '')));
        if (!in_array($field, $hidden, true)) {
            return true;
        }
        return has_capability('moodle/course:viewhiddenuserfields', $context);
    }

    /**
     * The course groups the acting user may rule on, as id => name.
     *
     * Unlike cohorts, groups ARE enumerated: the never-enumerate rule exists
     * because cohorts are site-level and platforms carry thousands, while
     * groups are course-bounded and step 1 already loads every group record of
     * the course to validate the submitted destinations. The picker is still
     * bounded — see options_form::GROUP_MENU_LIMIT — but that bound is about
     * usability, not disclosure.
     *
     * The rule is: a group may be a source only when the actor can already read
     * its WHOLE membership, because that is exactly what a source discloses —
     * the preview paints a badge on every member. Per visibility level:
     * ALL is readable by anyone; MEMBERS by a member (core lets a member of a
     * MEMBERS group see the full list); OWN by nobody but a viewhiddengroups
     * holder, since core shows a plain member only their own row
     * (visibility::sql_member_visibility_where()); NONE likewise.
     *
     * Every arm is stated here rather than delegated to groups_get_all_groups().
     * That helper filters by visibility in its SQL path (admitting OWN groups the
     * actor belongs to, which a source must not), but it short-circuits to an
     * unfiltered cache read whenever core_group\visibility::can_view_all_groups()
     * says the course has no hidden groups, and that check fails open on a cold
     * cache: course_has_hidden_groups() warms the core/coursehiddengroups entry
     * but returns the value it read before warming, so a missing entry reports
     * "nothing hidden". After a cache purge one call therefore returns every
     * group, NONE-visibility ones included, and anything trusting that result
     * would leak a hidden group's name and, through is_allowed(), its membership.
     *
     * Do not use groups_get_group() (no course check, no visibility check: a
     * cross-course membership oracle) or groups_group_visible() (that tests the
     * activity group mode, a different axis from the visibility column).
     *
     * @param \core\context\course $context The course context.
     * @param bool $escape Whether to HTML-escape the names. The default is the
     *   plain spelling, which is what the rule builder's data attribute and the
     *   web service need; a moodleform validation error is a raw sink and wants
     *   true. Same switch, and the same reason, as core's
     *   field_controller::get_formatted_name().
     * @return array Group id => formatted name, ordered by name.
     */
    public static function get_source_groups(\core\context\course $context, bool $escape = false): array {
        global $DB, $USER;

        /* Deliberately not memoised: this is one indexed query (two at most),
           and a static keyed by course id would survive resetAfterTest() and
           serve a stale listing when a later test reuses the course id. */
        $courseid = (int) $context->instanceid;
        $viewhidden = has_capability('moodle/course:viewhiddengroups', $context);
        $mine = null;

        $result = [];
        foreach (groups_get_all_groups($courseid) as $group) {
            $visibility = (int) $group->visibility;
            if (!$viewhidden && $visibility !== GROUPS_VISIBILITY_ALL) {
                if ($visibility !== GROUPS_VISIBILITY_MEMBERS) {
                    // OWN and NONE: never a source without the capability.
                    continue;
                }
                if ($mine === null) {
                    /* The actor's memberships, read from the table in one query,
                       fetched at most once and only when a MEMBERS group is in
                       play. */
                    $mine = $DB->get_records_sql_menu(
                        "SELECT gm.groupid, 1 AS ismember
                           FROM {groups_members} gm
                           JOIN {groups} g ON g.id = gm.groupid
                          WHERE g.courseid = :courseid AND gm.userid = :userid",
                        ['courseid' => $courseid, 'userid' => $USER->id]
                    );
                }
                if (!isset($mine[(int) $group->id])) {
                    continue;
                }
            }
            $result[(int) $group->id] = $escape
                ? format_string($group->name, true, ['context' => $context])
                : self::plain($group->name, $context);
        }
        \core_collator::asort($result);
        return $result;
    }

    /**
     * Whether a given source key is offered to the acting user.
     *
     * Used to validate submitted rules server-side (form, web service, apply).
     * Cohort sources are checked through cohort_get_cohort() — the same
     * parent-context and visibility rules the picker menu implied. Group
     * sources are checked against get_source_groups(), which is likewise the
     * exact set the picker offered, so the picker can never offer what this
     * rejects. Grade sources are checked against get_grade_items(), the
     * picker's own list: a missing item, another course's item, a text item,
     * an outcome and a reader without the grade capabilities all read alike.
     *
     * @param string $key The source encoding.
     * @param \core\context\course $context The course context.
     * @return bool True when allowed.
     */
    public static function is_allowed(string $key, \core\context\course $context): bool {
        global $CFG;

        if ($itemid = ruleset::source_gradeitemid($key)) {
            return array_key_exists($itemid, self::get_grade_items($context));
        }
        if ($cohortid = ruleset::source_cohortid($key)) {
            require_once($CFG->dirroot . '/cohort/lib.php');
            return (bool) cohort_get_cohort($cohortid, $context);
        }
        if ($groupid = ruleset::source_groupid($key)) {
            return array_key_exists($groupid, self::get_source_groups($context));
        }
        return array_key_exists($key, self::get_fields($context));
    }

    /**
     * Format an admin-set name for output, in the plain spelling
     * ({@see plaintext::format()}).
     *
     * Every consumer of these labels escapes for itself (the rule builder
     * prints them through Mustache double stashes, rules.js writes search
     * results with textContent, and get_preview returns them in PARAM_TEXT
     * fields), so the default escaping would show a cohort named "A & B" as
     * "A &amp; B". The context is always passed explicitly so a label is
     * filtered in its own context whatever code builds it, rather than in
     * whatever $PAGE->context happens to be.
     *
     * options_form's cohortid select does not come through here: core renders
     * a select's options through a triple stash
     * (lib/form/templates/element-select.mustache), so that label must stay
     * escaped and builds its own format_string() call.
     *
     * @param string $name The stored name.
     * @param \core\context $context The context to format in.
     * @return string The formatted name, not HTML-escaped.
     */
    private static function plain(string $name, \core\context $context): string {
        return plaintext::format($name, $context);
    }

    /**
     * Human-readable label of a source key.
     *
     * @param string $key The source encoding.
     * @param \core\context\course $context The course context.
     * @return string The label ('' when unknown or not visible).
     */
    public static function get_label(string $key, \core\context\course $context): string {
        global $CFG, $DB;

        if ($itemid = ruleset::source_gradeitemid($key)) {
            $name = self::get_grade_items($context)[$itemid] ?? '';
            return $name === '' ? '' : get_string('gradesourcelabel', 'local_groupdist', $name);
        }
        if ($cohortid = ruleset::source_cohortid($key)) {
            require_once($CFG->dirroot . '/cohort/lib.php');
            // The authorization helper returns a partial record (id, contextid,
            // visible) — the name needs its own lookup.
            if (!$cohort = cohort_get_cohort($cohortid, $context)) {
                return '';
            }
            $name = (string) $DB->get_field('cohort', 'name', ['id' => $cohortid]);
            $cohortcontext = \core\context::instance_by_id($cohort->contextid);
            return get_string('cohortsourcelabel', 'local_groupdist', self::plain($name, $cohortcontext));
        }
        if ($groupid = ruleset::source_groupid($key)) {
            // Formatted in the course context passed in (see plain()). An
            // unresolvable group returns '' exactly as an unresolvable cohort does.
            $name = self::get_source_groups($context)[$groupid] ?? '';
            return $name === '' ? '' : get_string('groupsourcelabel', 'local_groupdist', $name);
        }
        // Whoever may only measure from an address knows the field by its name, not by its values.
        return self::get_fields($context)[$key] ?? proximity::get_sources($context)[$key]['label'] ?? '';
    }

    /**
     * The answers a source can hold, when they are a closed list.
     *
     * The rule builder offers them for a suited rule; any other source is free
     * text, which the teacher types and {@see ruleset::needs()} compares
     * without regard to case or accents.
     *
     * @param string $key The source encoding.
     * @return array List of arrays with 'value' (as stored) and 'label' (plain); [] for free text.
     */
    public static function get_answers(string $key): array {
        global $CFG;

        $labels = [];
        if ($key === 'country') {
            $labels = get_string_manager()->get_list_of_countries(true);
        } else if (self::is_checkbox_source($key)) {
            $labels = self::checkbox_labels();
        } else if ($fieldid = ruleset::source_profile_fieldid($key)) {
            require_once($CFG->dirroot . '/user/profile/lib.php');
            $field = profile_get_custom_fields()[$fieldid] ?? null;
            if ($field && $field->datatype === 'menu') {
                // A menu stores the option as the administrator typed it.
                foreach (explode("\n", (string) $field->param1) as $option) {
                    if (trim($option) !== '') {
                        $labels[trim($option)] = self::plain($option, \core\context\system::instance());
                    }
                }
            }
        }
        $answers = [];
        foreach ($labels as $value => $label) {
            $answers[] = ['value' => (string) $value, 'label' => $label];
        }
        return $answers;
    }

    /**
     * A stored profile value as its own field type shows it, in the plain spelling.
     *
     * @param string $key The source encoding.
     * @param string $value The stored value.
     * @return string The plain text; the value itself for a source that is no profile field.
     */
    public static function display_stored(string $key, string $value): string {
        global $CFG;

        $context = \core\context\system::instance();
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $field = profile_get_custom_fields()[ruleset::source_profile_fieldid($key)] ?? null;
        if (!$field) {
            return self::plain($value, $context);
        }
        $instance = profile_get_user_field($field->datatype, (int) $field->id, 0, $field);
        $instance->data = $value;
        // The type returns markup, so its text is taken out of it before the usual formatting.
        return self::plain(html_to_text((string) $instance->display_data(), 0, false), $context);
    }

    /**
     * One answer of a suited rule as a reader should see it.
     *
     * @param string $key The source encoding.
     * @param string $answer The answer, as the rule holds it.
     * @param \core\context\course $context The course context.
     * @return string The plain text.
     */
    public static function get_answer_label(string $key, string $answer, \core\context\course $context): string {
        foreach (self::get_answers($key) as $known) {
            if ($known['value'] === $answer) {
                return $known['label'];
            }
        }
        return self::plain($answer, $context);
    }

    /**
     * Whether the acting user may read every grade of the course.
     *
     * A grade source shows each participant's grade, group averages and ranges
     * in the preview and the distribution log, hidden items and hidden grades
     * included, since the allocator reads every final grade. So it needs
     * moodle/grade:viewall (every participant's grades) AND
     * moodle/grade:viewhidden (the hidden ones): viewall alone would let its
     * holder read hidden grades through the averages. It also needs the
     * grader report's group scope: in a course whose own group mode is
     * separate groups, a reader without moodle/site:accessallgroups sees only
     * their groups' participants there, and this source would show every
     * one. That mirrors grade_report::setup_groups() (grade/report/lib.php,
     * the groups_get_course_groupmode() read and the SEPARATEGROUPS plus
     * accessallgroups test) and grade_report_grader::process_data()
     * (grade/report/grader/lib.php): the course's own group mode, not the
     * forced one, and the capability at the course context. The one answer
     * every door asks: the builder offer, form validation, get_preview,
     * apply.php and the log's masking.
     *
     * @param \core\context\course $context The course context.
     * @return bool True when both capabilities are held and the group scope allows every participant.
     */
    public static function can_read_grades(\core\context\course $context): bool {
        global $CFG;
        require_once($CFG->libdir . '/grouplib.php');

        if (
            !has_capability('moodle/grade:viewall', $context)
            || !has_capability('moodle/grade:viewhidden', $context)
        ) {
            return false;
        }
        $groupmode = groups_get_course_groupmode(get_course($context->instanceid));
        return $groupmode != SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context);
    }

    /**
     * The grade items the acting user may balance by, as itemid => label.
     *
     * Value and scale items of this course, the course total and category
     * totals included, outcomes and text items left out; in gradebook order.
     * Read straight from {grade_items}, so an item of another course is never
     * in it. Empty for a reader without {@see self::can_read_grades()}. The
     * labels are core's own names for the items (grade_item::get_name() with
     * the full category total wording), in the plain spelling.
     *
     * @param \core\context\course $context The course context.
     * @return array Grade item id => plain label, in sortorder.
     */
    public static function get_grade_items(\core\context\course $context): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/grade/constants.php');

        if (!self::can_read_grades($context)) {
            return [];
        }
        $records = $DB->get_records_sql(
            "SELECT gi.id, gi.itemtype, gi.itemname, gc.fullname AS categoryname
               FROM {grade_items} gi
          LEFT JOIN {grade_categories} gc ON gi.itemtype = :categorytype AND gc.id = gi.iteminstance
              WHERE gi.courseid = :courseid
                    AND gi.gradetype IN (:typevalue, :typescale)
                    AND gi.outcomeid IS NULL
           ORDER BY gi.sortorder, gi.id",
            [
                'categorytype' => 'category',
                'courseid' => (int) $context->instanceid,
                'typevalue' => GRADE_TYPE_VALUE,
                'typescale' => GRADE_TYPE_SCALE,
            ]
        );
        $items = [];
        foreach ($records as $record) {
            $items[(int) $record->id] = self::grade_item_label($record, $context);
        }
        return $items;
    }

    /**
     * Core's name of one grade item, in the plain spelling.
     *
     * Mirrors grade_item::get_name(true): the item's own name when it has one,
     * "Course total" for the course item, and "<category> total" for a
     * category item, without loading a grade_item per row.
     *
     * @param \stdClass $record The item row (itemtype, itemname, categoryname).
     * @param \core\context\course $context The course context.
     * @return string The label.
     */
    private static function grade_item_label(\stdClass $record, \core\context\course $context): string {
        if ((string) $record->itemname !== '') {
            return self::plain((string) $record->itemname, $context);
        }
        if ($record->itemtype === 'course') {
            return get_string('coursetotal', 'grades');
        }
        if ($record->itemtype === 'category') {
            return get_string('categorytotalfull', 'grades', (object) [
                'category' => self::plain((string) $record->categoryname, $context),
            ]);
        }
        return get_string('gradenoun');
    }

    /**
     * What displaying a grade source's values needs: decimals and scale items.
     *
     * Recorded in the run's rule snapshot ({@see runlog::create()}), so a log
     * read later shows the grades as they were shown at apply time, whatever
     * happened to the item since.
     *
     * @param string $key The source encoding.
     * @param \core\context\course $context The course context.
     * @return array|null Keys 'decimals' (int) and 'scale' (list of plain item
     *   names, [] for a value item); null when the key is no grade source the
     *   acting user may read.
     */
    public static function get_grade_display(string $key, \core\context\course $context): ?array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

        $itemid = ruleset::source_gradeitemid($key);
        if (!$itemid || !array_key_exists($itemid, self::get_grade_items($context))) {
            return null;
        }
        $item = \grade_item::fetch(['id' => $itemid, 'courseid' => (int) $context->instanceid]);
        if (!$item) {
            return null;
        }
        $scale = [];
        if ((int) $item->gradetype === GRADE_TYPE_SCALE && $item->scaleid) {
            $items = (string) $DB->get_field('scale', 'scale', ['id' => (int) $item->scaleid]);
            foreach (explode(',', $items) as $name) {
                $scale[] = self::plain(trim($name), $context);
            }
        }
        return ['decimals' => (int) $item->get_decimals(), 'scale' => $scale];
    }

    /**
     * One stored grade as a reader should see it.
     *
     * A scale grade shows the scale item at its rounded position (1-based, the
     * way core stores a scale grade), falling back to the number outside the
     * scale; any other grade is the number in the item's decimals.
     *
     * @param string $value The stored grade (a canonical decimal string).
     * @param array $display The item's display facts from get_grade_display().
     * @return string The display text.
     */
    public static function format_grade(string $value, array $display): string {
        $number = (float) $value;
        $scale = $display['scale'] ?? [];
        $position = (int) round($number);
        if ($scale && $position >= 1 && $position <= count($scale)) {
            return (string) $scale[$position - 1];
        }
        return format_float($number, (int) ($display['decimals'] ?? 2));
    }
}
