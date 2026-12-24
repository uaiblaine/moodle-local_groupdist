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
 * Affinity field enumeration tests — the visibility gates mirror core's
 * profile_field_base::is_visible() semantics.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\local\profilefields
 */
final class profilefields_test extends \advanced_testcase {
    /**
     * Create one custom profile field per visibility level.
     *
     * @return array Map of visibility constant => field record.
     */
    private function make_fields(): array {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $generator = $this->getDataGenerator();
        $fields = [];
        $levels = [
            PROFILE_VISIBLE_ALL => 'visall',
            PROFILE_VISIBLE_TEACHERS => 'visteachers',
            PROFILE_VISIBLE_PRIVATE => 'visprivate',
            PROFILE_VISIBLE_NONE => 'visnone',
        ];
        foreach ($levels as $visible => $shortname) {
            $fields[$visible] = $generator->create_custom_profile_field([
                'shortname' => $shortname,
                'name' => 'Field ' . $shortname,
                'datatype' => 'text',
                'visible' => $visible,
            ]);
        }
        return $fields;
    }

    /**
     * Field and cohort labels reach callers unescaped, because every consumer
     * escapes for itself ({@see profilefields::plain()}).
     *
     * A bare ampersand is a valid fixture; a tag-shaped one would not be,
     * since format_string strips tags identically in both escape modes.
     *
     * @return void
     */
    public function test_labels_are_not_pre_escaped(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);

        $field = $this->getDataGenerator()->create_custom_profile_field([
            'shortname' => 'ampfield',
            'name' => 'Turma A & B',
            'datatype' => 'text',
            'visible' => PROFILE_VISIBLE_ALL,
        ]);
        $cohort = $this->getDataGenerator()->create_cohort([
            'contextid' => \core\context\system::instance()->id,
            'name' => 'Ciencias & Letras',
        ]);

        $fields = profilefields::get_fields($context);
        $this->assertSame('Turma A & B', $fields['profile_' . $field->id]);
        $this->assertSame('Turma A & B', profilefields::get_label('profile_' . $field->id, $context));
        $this->assertStringContainsString(
            'Ciencias & Letras',
            profilefields::get_label('cohort_' . $cohort->id, $context)
        );
        $this->assertStringNotContainsString(
            'Ciencias &amp; Letras',
            profilefields::get_label('cohort_' . $cohort->id, $context)
        );
    }

    /**
     * With formatstringstriptags off, field, cohort and group labels still
     * reach callers plain ({@see plaintext::format()}), while the escaped arm
     * of get_source_groups() keeps the spelling a raw form sink needs.
     *
     * @return void
     */
    public function test_labels_are_plain_with_formatstringstriptags_off(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        set_config('formatstringstriptags', 0);
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $field = $generator->create_custom_profile_field([
            'shortname' => 'ampfield',
            'name' => 'Turma A & B',
            'datatype' => 'text',
            'visible' => PROFILE_VISIBLE_ALL,
        ]);
        $cohort = $generator->create_cohort([
            'contextid' => \core\context\system::instance()->id,
            'name' => 'Turno <3 anos',
        ]);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Ciencias & Letras']);
        $angled = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma <3 anos']);

        $this->assertSame('Turma A & B', profilefields::get_fields($context)['profile_' . $field->id]);
        $this->assertSame('Turma A & B', profilefields::get_label('profile_' . $field->id, $context));
        $this->assertSame(
            get_string('cohortsourcelabel', 'local_groupdist', 'Turno < 3 anos'),
            profilefields::get_label('cohort_' . $cohort->id, $context)
        );
        $groups = profilefields::get_source_groups($context);
        $this->assertSame('Ciencias & Letras', $groups[(int) $group->id]);
        $this->assertSame('Turma < 3 anos', $groups[(int) $angled->id]);
        $this->assertSame(
            get_string('groupsourcelabel', 'local_groupdist', 'Ciencias & Letras'),
            profilefields::get_label('group_' . $group->id, $context)
        );
        // Control: the escaped arm is a raw sink's spelling, and stays escaped.
        $this->assertSame('Ciencias &amp; Letras', profilefields::get_source_groups($context, true)[(int) $group->id]);
    }

    /**
     * An editing teacher sees ALL and TEACHERS fields, never private/hidden ones.
     */
    public function test_editingteacher_sees_teacher_visible_fields_only(): void {
        $this->resetAfterTest();
        $fields = $this->make_fields();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $this->setUser($teacher);
        $available = profilefields::get_fields($context);

        $this->assertArrayHasKey('profile_' . $fields[PROFILE_VISIBLE_ALL]->id, $available);
        $this->assertArrayHasKey('profile_' . $fields[PROFILE_VISIBLE_TEACHERS]->id, $available);
        $this->assertArrayNotHasKey('profile_' . $fields[PROFILE_VISIBLE_PRIVATE]->id, $available);
        $this->assertArrayNotHasKey('profile_' . $fields[PROFILE_VISIBLE_NONE]->id, $available);

        // The is_allowed() gate must agree with the listing (WS/apply use it).
        $this->assertTrue(profilefields::is_allowed('profile_' . $fields[PROFILE_VISIBLE_ALL]->id, $context));
        $this->assertFalse(profilefields::is_allowed('profile_' . $fields[PROFILE_VISIBLE_PRIVATE]->id, $context));
    }

    /**
     * With moodle/user:viewalldetails (manager-level) every field is offered —
     * the control proving the teacher-side exclusion is the capability, not
     * a broken listing.
     */
    public function test_viewalldetails_sees_every_field(): void {
        $this->resetAfterTest();
        $fields = $this->make_fields();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);

        $this->setAdminUser();
        $available = profilefields::get_fields($context);

        foreach ($fields as $field) {
            $this->assertArrayHasKey('profile_' . $field->id, $available);
        }
    }

    /**
     * City and country are offered by default; cohorts are never enumerated here.
     */
    public function test_city_and_country_offered_by_default(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $cohort = $this->getDataGenerator()->create_cohort(['visible' => 1]);

        $this->setUser($student);
        $available = profilefields::get_fields($context);

        $this->assertArrayHasKey('city', $available);
        $this->assertArrayHasKey('country', $available);
        // Cohorts are picked through the bounded menu or the search, and are
        // authorized per rule via cohort_get_cohort() — never listed here.
        $this->assertArrayNotHasKey('cohort_' . $cohort->id, $available);
        $this->assertTrue(profilefields::is_allowed('cohort_' . $cohort->id, $context));
    }

    /**
     * Department and institution are identity fields: offered only when
     * showuseridentity lists them AND the user holds moodle/site:viewuseridentity.
     *
     * The teacher arm under the default setting is the control for the
     * capability arm: the same teacher is refused until the setting lists the
     * fields, and the student is refused after it does.
     */
    public function test_department_and_institution_follow_showuseridentity(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        set_config('showuseridentity', 'email');
        $this->setUser($teacher);
        foreach (['department', 'institution'] as $field) {
            $this->assertArrayNotHasKey($field, profilefields::get_fields($context));
            $this->assertFalse(profilefields::is_allowed($field, $context));
        }

        set_config('showuseridentity', 'email,department,institution');
        foreach (['department', 'institution'] as $field) {
            $this->assertArrayHasKey($field, profilefields::get_fields($context));
            $this->assertTrue(profilefields::is_allowed($field, $context));
        }

        $this->setUser($student);
        foreach (['department', 'institution'] as $field) {
            $this->assertArrayNotHasKey($field, profilefields::get_fields($context));
            $this->assertFalse(profilefields::is_allowed($field, $context));
        }
    }

    /**
     * City and country hidden through hiddenuserfields are offered only to a
     * holder of moodle/course:viewhiddenuserfields (an editing teacher, not a
     * student). The student arm before the setting changes is the control.
     */
    public function test_city_and_country_follow_hiddenuserfields(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($student);
        $this->assertTrue(profilefields::is_allowed('city', $context));

        set_config('hiddenuserfields', 'city,country');
        foreach (['city', 'country'] as $field) {
            $this->assertArrayNotHasKey($field, profilefields::get_fields($context));
            $this->assertFalse(profilefields::is_allowed($field, $context));
        }

        $this->setUser($teacher);
        foreach (['city', 'country'] as $field) {
            $this->assertArrayHasKey($field, profilefields::get_fields($context));
            $this->assertTrue(profilefields::is_allowed($field, $context));
        }
    }

    /**
     * get_fields() lists FIELDS. Course groups have their own listing helper,
     * so a group source must not appear here — the two are separate because
     * they answer to different visibility rules and different pickers.
     */
    public function test_groups_are_not_listed_among_the_fields(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Lab team']);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $this->setUser($teacher);

        $this->assertArrayNotHasKey('group_' . $group->id, profilefields::get_fields($context));
        // The control: it really is usable as a source, so the assertion above
        // is about enumeration and not about permission.
        $this->assertTrue(profilefields::is_allowed('group_' . $group->id, $context));
    }

    /**
     * A group source is authorized against this course's groups only.
     */
    public function test_group_source_is_course_scoped(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $other = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $mine = $generator->create_group(['courseid' => $course->id, 'name' => 'Mine']);
        $theirs = $generator->create_group(['courseid' => $other->id, 'name' => 'Theirs']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setUser($teacher);

        $this->assertTrue(profilefields::is_allowed('group_' . $mine->id, $context));
        /* Another course's group must not resolve. groups_get_group() would
           accept it — it checks neither the course nor the visibility — which
           is exactly why the helper here is groups_get_all_groups(). */
        $this->assertFalse(profilefields::is_allowed('group_' . $theirs->id, $context));
        $this->assertFalse(profilefields::is_allowed('group_' . ($theirs->id + 1000), $context));
        $this->assertSame('', profilefields::get_label('group_' . $theirs->id, $context));
    }

    /**
     * Which visibility levels may be a rule source, and for whom.
     *
     * A rule source exposes who is in the group (the preview paints a badge on
     * each member), so the set is the groups whose full membership the actor
     * can already read: ALL for anyone, MEMBERS for a member, OWN and NONE
     * only with viewhiddengroups ({@see profilefields::get_source_groups()}).
     */
    public function test_group_source_visibility_matrix(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $levels = [
            'all' => GROUPS_VISIBILITY_ALL,
            'members' => GROUPS_VISIBILITY_MEMBERS,
            'own' => GROUPS_VISIBILITY_OWN,
            'none' => GROUPS_VISIBILITY_NONE,
        ];
        $groups = [];
        foreach ($levels as $name => $visibility) {
            $groups[$name] = $generator->create_group([
                'courseid' => $course->id,
                'name' => 'Group ' . $name,
                'visibility' => $visibility,
            ]);
        }

        // A student who is a member of every group, and holds no group capability.
        $student = $generator->create_and_enrol($course, 'student');
        foreach ($groups as $group) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
        }

        $this->setUser($student);
        $offered = profilefields::get_source_groups($context);

        $this->assertArrayHasKey((int) $groups['all']->id, $offered);
        // A member of a MEMBERS group may read the whole member list, so it is
        // a sound source.
        $this->assertArrayHasKey((int) $groups['members']->id, $offered);
        // OWN is the one case groups_get_all_groups() returns but this must not:
        // core shows a member only their own row there.
        $this->assertArrayNotHasKey((int) $groups['own']->id, $offered);
        $this->assertArrayNotHasKey((int) $groups['none']->id, $offered);
        $this->assertFalse(profilefields::is_allowed('group_' . $groups['own']->id, $context));

        /* The control: an actor holding viewhiddengroups is offered every
           group, OWN and NONE included, so the exclusions above come from the
           capability and not from a broken listing. */
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $offered = profilefields::get_source_groups($context);
        foreach ($groups as $name => $group) {
            $this->assertArrayHasKey((int) $group->id, $offered, $name . ' should be offered to a teacher');
        }
        $this->assertTrue(profilefields::is_allowed('group_' . $groups['own']->id, $context));
    }

    /**
     * The visibility rule holds on a cold cache, where groups_get_all_groups()
     * fails open and returns every group of the course
     * ({@see profilefields::get_source_groups()} explains why).
     *
     * create_group() warms the core/coursehiddengroups entry, so the matrix
     * test above only sees the warm path; this one purges it first. Changes
     * that must make it fail while the matrix test passes: replacing the
     * visibility arms in get_source_groups() with the groups_get_all_groups()
     * result minus the OWN groups for an actor without viewhiddengroups.
     */
    public function test_group_source_visibility_holds_on_a_cold_cache(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $open = $generator->create_group([
            'courseid' => $course->id,
            'name' => 'Open group',
            'visibility' => GROUPS_VISIBILITY_ALL,
        ]);
        $secret = $generator->create_group([
            'courseid' => $course->id,
            'name' => 'Secret group',
            'visibility' => GROUPS_VISIBILITY_NONE,
        ]);
        $notmine = $generator->create_group([
            'courseid' => $course->id,
            'name' => 'Members only',
            'visibility' => GROUPS_VISIBILITY_MEMBERS,
        ]);
        $student = $generator->create_and_enrol($course, 'student');

        $this->setUser($student);
        \cache_helper::purge_by_definition('core', 'coursehiddengroups');

        $offered = profilefields::get_source_groups($context);
        // The control: the readable group is still offered, so a pass here is
        // the visibility arms and not an empty listing.
        $this->assertArrayHasKey((int) $open->id, $offered);
        $this->assertArrayNotHasKey((int) $secret->id, $offered);
        $this->assertArrayNotHasKey((int) $notmine->id, $offered);
        $this->assertFalse(profilefields::is_allowed('group_' . $secret->id, $context));
        $this->assertFalse(profilefields::is_allowed('group_' . $notmine->id, $context));
    }

    /**
     * A group name reaches its consumers plain, like every other source label,
     * and the snapshot label carries the "Group: " prefix.
     *
     * The fixture is a bare ampersand on purpose: format_string() rewrites
     * & and any surviving < or >, and nothing else — a tag-shaped fixture is
     * stripped identically in both escape modes and would prove nothing.
     */
    public function test_group_labels_are_not_pre_escaped(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma A & B']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setUser($teacher);

        $this->assertSame('Turma A & B', profilefields::get_source_groups($context)[(int) $group->id]);
        $label = profilefields::get_label('group_' . $group->id, $context);
        $this->assertStringContainsString('Turma A & B', $label);
        $this->assertStringNotContainsString('Turma A &amp; B', $label);
        $this->assertStringContainsString('Group:', $label);
    }

    /**
     * The builder offers every visible custom field whose values can group
     * people, and only those; the audit's visibility check still accepts the
     * rest.
     *
     * Changes that must make it fail: dropping the type filter from the offer,
     * or moving it into get_fields() (a recorded run would turn masked).
     *
     * @return void
     */
    public function test_offered_fields_leave_out_text_areas_and_dates(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $context = \core\context\course::instance($generator->create_course()->id);

        $ids = [];
        foreach (['text', 'menu', 'checkbox', 'textarea', 'datetime'] as $datatype) {
            $field = $generator->create_custom_profile_field([
                'shortname' => 'f' . $datatype,
                'name' => 'Field ' . $datatype,
                'datatype' => $datatype,
                'visible' => PROFILE_VISIBLE_ALL,
                'param1' => $datatype === 'menu' ? "One\nTwo" : null,
            ]);
            $ids[$datatype] = 'profile_' . $field->id;
        }

        $offered = profilefields::get_offered_fields($context);
        foreach (['text', 'menu', 'checkbox'] as $datatype) {
            $this->assertArrayHasKey($ids[$datatype], $offered, "A {$datatype} field was not offered.");
        }
        foreach (['textarea', 'datetime'] as $datatype) {
            $this->assertArrayNotHasKey($ids[$datatype], $offered, "A {$datatype} field was offered.");
            $this->assertTrue(profilefields::is_allowed($ids[$datatype], $context), "A {$datatype} field turned masked.");
        }
        // The native columns are offered as before.
        $this->assertArrayHasKey('city', $offered);
    }

    /**
     * A password text field is never offered and never accepted in a new rule,
     * while is_allowed() still accepts it, so a run recorded with one before
     * keeps its values unmasked in the log. A plain text field beside it is
     * offered and accepted (control).
     *
     * Changes that must make it fail: dropping the password check from
     * may_rule_on() or from the offer, or moving it into is_allowed().
     *
     * @return void
     */
    public function test_a_password_field_is_never_a_new_rule_source(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $context = \core\context\course::instance($generator->create_course()->id);

        $sources = [];
        foreach (['secret' => 1, 'plain' => 0] as $shortname => $ispassword) {
            $field = $generator->create_custom_profile_field([
                'shortname' => $shortname,
                'name' => 'Field ' . $shortname,
                'datatype' => 'text',
                'visible' => PROFILE_VISIBLE_ALL,
                'param3' => $ispassword,
            ]);
            $sources[$shortname] = 'profile_' . $field->id;
        }

        $offered = profilefields::get_offered_fields($context);
        $this->assertArrayNotHasKey($sources['secret'], $offered);
        $this->assertTrue(profilefields::is_password_source($sources['secret']));
        $this->assertFalse(profilefields::may_rule_on($sources['secret'], $context));
        $this->assertTrue(profilefields::is_allowed($sources['secret'], $context), 'A recorded password rule turned masked.');

        $this->assertArrayHasKey($sources['plain'], $offered);
        $this->assertFalse(profilefields::is_password_source($sources['plain']));
        $this->assertTrue(profilefields::may_rule_on($sources['plain'], $context));
        $this->assertFalse(profilefields::is_password_source('city'));
    }

    /**
     * A checkbox profile field is recognised as one, and nothing else is.
     *
     * @return void
     */
    public function test_checkbox_source_is_recognised(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $checkbox = $generator->create_custom_profile_field([
            'shortname' => 'needsaccess',
            'name' => 'Needs accessibility support',
            'datatype' => 'checkbox',
        ]);
        $text = $generator->create_custom_profile_field([
            'shortname' => 'bench',
            'name' => 'Bench',
            'datatype' => 'text',
        ]);

        $this->assertTrue(profilefields::is_checkbox_source('profile_' . $checkbox->id));
        $this->assertFalse(profilefields::is_checkbox_source('profile_' . $text->id));
        $this->assertFalse(profilefields::is_checkbox_source('city'));
        $this->assertFalse(profilefields::is_checkbox_source('cohort_' . $checkbox->id));
        $this->assertSame(['1' => get_string('yes'), '0' => get_string('no')], profilefields::checkbox_labels());
    }

    /**
     * Make a course with one grade item of each kind the grade source must tell apart.
     *
     * @return array Keys course, context, value, scale, text, outcome, category
     *   (the category's own total item), coursetotal (grade_item records).
     */
    private function make_grade_items(): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $scale = $generator->create_scale(['courseid' => $course->id, 'scale' => 'Low, Middle, High']);
        $category = $generator->create_grade_category(['courseid' => $course->id, 'fullname' => 'Labs & Projects']);
        $outcome = $generator->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'outcome1',
            'scaleid' => $scale->id,
        ]);
        $items = [
            'course' => $course,
            'context' => $context,
            'value' => $generator->create_grade_item(['courseid' => $course->id, 'itemname' => 'Midterm & final']),
            'scale' => $generator->create_grade_item([
                'courseid' => $course->id,
                'itemname' => 'Participation',
                'scaleid' => $scale->id,
            ]),
            'text' => $generator->create_grade_item([
                'courseid' => $course->id,
                'itemname' => 'Feedback only',
                'gradetype' => GRADE_TYPE_TEXT,
            ]),
            'outcome' => $generator->create_grade_item([
                'courseid' => $course->id,
                'itemname' => 'Outcome item',
                'outcomeid' => $outcome->id,
            ]),
        ];
        $items['category'] = \grade_item::fetch(['itemtype' => 'category', 'iteminstance' => $category->id]);
        $items['coursetotal'] = \grade_item::fetch_course_item($course->id);
        return $items;
    }

    /**
     * A grade item is a source only for a reader holding both
     * moodle/grade:viewall and moodle/grade:viewhidden at the course.
     *
     * Entered as an editing teacher (who holds both by default), so the
     * capability is the only thing that changes: each prohibit turns the same
     * item refused, and lifting it makes it allowed again (the control).
     *
     * @return void
     */
    public function test_grade_source_needs_viewall_and_viewhidden(): void {
        $this->resetAfterTest();
        $items = $this->make_grade_items();
        $context = $items['context'];
        $teacher = $this->getDataGenerator()->create_and_enrol($items['course'], 'editingteacher');
        $roleid = (int) $this->get_role_id('editingteacher');
        $key = 'grade_' . $items['value']->id;

        $this->setUser($teacher);
        $this->assertTrue(profilefields::can_read_grades($context));
        $this->assertTrue(profilefields::is_allowed($key, $context));
        $this->assertArrayHasKey((int) $items['value']->id, profilefields::get_grade_items($context));

        foreach (['moodle/grade:viewhidden', 'moodle/grade:viewall'] as $capability) {
            assign_capability($capability, CAP_PROHIBIT, $roleid, $context->id, true);
            accesslib_clear_all_caches_for_unit_testing();
            $this->assertFalse(profilefields::can_read_grades($context), $capability);
            $this->assertFalse(profilefields::is_allowed($key, $context), $capability);
            $this->assertSame([], profilefields::get_grade_items($context), $capability);
            $this->assertSame('', profilefields::get_label($key, $context), $capability);

            unassign_capability($capability, $roleid, $context->id);
            accesslib_clear_all_caches_for_unit_testing();
            $this->assertTrue(profilefields::is_allowed($key, $context), $capability);
        }

        // A student holds neither.
        $student = $this->getDataGenerator()->create_and_enrol($items['course'], 'student');
        $this->setUser($student);
        $this->assertFalse(profilefields::is_allowed($key, $context));
    }

    /**
     * A grade source follows the grader report's group scope.
     *
     * In a course whose group mode is separate groups, a reader without
     * moodle/site:accessallgroups sees only their groups in the grader report,
     * so the source that shows every participant's grade is refused to them.
     * The editing teacher holds viewall and viewhidden throughout; the
     * controls are another group mode and the capability restored.
     *
     * @return void
     */
    public function test_grade_source_follows_the_separate_groups_scope(): void {
        global $DB;
        $this->resetAfterTest();
        $items = $this->make_grade_items();
        $context = $items['context'];
        $course = $items['course'];
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $roleid = (int) $this->get_role_id('editingteacher');
        $key = 'grade_' . $items['value']->id;
        $this->setUser($teacher);

        // The convenient facts hold: both grade capabilities are there.
        $this->assertTrue(has_capability('moodle/grade:viewall', $context));
        $this->assertTrue(has_capability('moodle/grade:viewhidden', $context));

        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $course->id]);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        \course_modinfo::clear_instance_cache();
        $this->assertFalse(profilefields::can_read_grades($context));
        $this->assertFalse(profilefields::is_allowed($key, $context));
        $this->assertSame([], profilefields::get_grade_items($context));

        // Control 1: the same reader in a course with visible groups, then without groups.
        foreach ([VISIBLEGROUPS, NOGROUPS] as $mode) {
            $DB->set_field('course', 'groupmode', $mode, ['id' => $course->id]);
            \course_modinfo::clear_instance_cache();
            $this->assertTrue(profilefields::can_read_grades($context), (string) $mode);
            $this->assertTrue(profilefields::is_allowed($key, $context), (string) $mode);
        }

        // Control 2: separate groups again, with accessallgroups restored.
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $course->id]);
        unassign_capability('moodle/site:accessallgroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        \course_modinfo::clear_instance_cache();
        $this->assertTrue(profilefields::can_read_grades($context));
        $this->assertTrue(profilefields::is_allowed($key, $context));
    }

    /**
     * Which items a grade source accepts: value and scale items, the course
     * total and category totals, never a text item, an outcome or another
     * course's item. Each refused key reads like an unknown one.
     *
     * @return void
     */
    public function test_grade_source_accepts_only_this_courses_value_and_scale_items(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $items = $this->make_grade_items();
        $context = $items['context'];
        $other = $this->getDataGenerator()->create_grade_item([
            'courseid' => $this->getDataGenerator()->create_course()->id,
            'itemname' => 'Elsewhere',
        ]);

        foreach (['value', 'scale', 'category', 'coursetotal'] as $kind) {
            $this->assertTrue(profilefields::is_allowed('grade_' . $items[$kind]->id, $context), $kind);
        }
        foreach (['text', 'outcome'] as $kind) {
            $this->assertFalse(profilefields::is_allowed('grade_' . $items[$kind]->id, $context), $kind);
            $this->assertSame('', profilefields::get_label('grade_' . $items[$kind]->id, $context), $kind);
        }
        $this->assertFalse(profilefields::is_allowed('grade_' . $other->id, $context));
        $this->assertSame('', profilefields::get_label('grade_' . $other->id, $context));
        $this->assertFalse(profilefields::is_allowed('grade_' . ($other->id + 1000), $context));

        // Grade items are their own source kind: never listed among the fields.
        $this->assertArrayNotHasKey('grade_' . $items['value']->id, profilefields::get_fields($context));
    }

    /**
     * The offered list: in gradebook order, labels in the plain spelling, the
     * totals named the way core names them.
     *
     * @return void
     */
    public function test_grade_items_are_listed_in_gradebook_order_with_plain_labels(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $items = $this->make_grade_items();
        $context = $items['context'];

        $offered = profilefields::get_grade_items($context);
        $expected = [];
        foreach (['value', 'scale', 'category', 'coursetotal'] as $kind) {
            $expected[(int) $items[$kind]->id] = (int) $items[$kind]->sortorder;
        }
        asort($expected);
        $this->assertSame(array_keys($expected), array_keys($offered));
        $this->assertSame('Midterm & final', $offered[(int) $items['value']->id]);
        $this->assertSame(get_string('coursetotal', 'grades'), $offered[(int) $items['coursetotal']->id]);
        $this->assertSame(
            get_string('categorytotalfull', 'grades', (object) ['category' => 'Labs & Projects']),
            $offered[(int) $items['category']->id]
        );
        $this->assertSame(
            get_string('gradesourcelabel', 'local_groupdist', 'Midterm & final'),
            profilefields::get_label('grade_' . $items['value']->id, $context)
        );
    }

    /**
     * What a run records to display a grade later, and how a grade is shown.
     *
     * @return void
     */
    public function test_grade_display_records_decimals_and_scale_items(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $items = $this->make_grade_items();
        $context = $items['context'];
        $valueitem = \grade_item::fetch(['id' => $items['value']->id]);
        $valueitem->decimals = 1;
        $valueitem->update();

        $value = profilefields::get_grade_display('grade_' . $items['value']->id, $context);
        $this->assertSame(['decimals' => 1, 'scale' => []], $value);
        $this->assertSame(format_float(78.25, 1), profilefields::format_grade('78.25000', $value));

        $scale = profilefields::get_grade_display('grade_' . $items['scale']->id, $context);
        $this->assertSame(['Low', 'Middle', 'High'], $scale['scale']);
        $this->assertSame('Middle', profilefields::format_grade('2.00000', $scale));
        $this->assertSame('High', profilefields::format_grade('2.60000', $scale));
        // Outside the scale the number is shown rather than nothing.
        $this->assertSame(format_float(7, $scale['decimals']), profilefields::format_grade('7.00000', $scale));

        $this->assertNull(profilefields::get_grade_display('city', $context));
        $this->assertNull(profilefields::get_grade_display('grade_' . $items['text']->id, $context));
    }

    /**
     * The role id of an archetype's first role.
     *
     * @param string $archetype The archetype.
     * @return int The role id.
     */
    private function get_role_id(string $archetype): int {
        $roles = get_archetype_roles($archetype);
        return (int) reset($roles)->id;
    }
}
