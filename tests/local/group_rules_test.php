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
 * Tests of the rules shared by the settings modal and the bulk save.
 *
 * The save's own tests drive these rules through the web service; these pin
 * the parts only a direct call reaches: the escaped spelling the modal asks
 * for, and the field list per caller.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\local\group_rules
 */
final class group_rules_test extends \advanced_testcase {
    /**
     * The name is quoted plain for the web service and escaped for the form.
     */
    public function test_the_name_message_is_escaped_only_on_request(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Ana & Bruno']);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Other']);

        $this->assertSame(
            get_string('groupnameexists', 'group', 'Ana & Bruno'),
            group_rules::name_error($group, 'Ana & Bruno')
        );
        $this->assertSame(
            get_string('groupnameexists', 'group', 'Ana &amp; Bruno'),
            group_rules::name_error($group, 'Ana & Bruno', [], true)
        );
        // Control: the group's own name, padded, is no conflict.
        $this->assertNull(group_rules::name_error($group, ' Other '));
    }

    /**
     * The lock reads the membership table when asked.
     */
    public function test_the_lock_follows_the_members(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->assertFalse(group_rules::is_locked((int) $group->id));

        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        $this->assertTrue(group_rules::is_locked((int) $group->id));
    }

    /**
     * Only "Only see own membership" and "Hidden" hide the membership.
     */
    public function test_which_visibilities_hide_the_membership(): void {
        $this->assertFalse(group_rules::hides_membership(GROUPS_VISIBILITY_ALL));
        $this->assertFalse(group_rules::hides_membership(GROUPS_VISIBILITY_MEMBERS));
        $this->assertTrue(group_rules::hides_membership(GROUPS_VISIBILITY_OWN));
        $this->assertTrue(group_rules::hides_membership(GROUPS_VISIBILITY_NONE));
    }

    /**
     * The ID number and messaging are offered where core's form offers them.
     */
    public function test_the_editable_fields_follow_core(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $this->assertSame(group_rules::FIELDS, group_rules::editable_fields($context));

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:changeidnumber', CAP_PROHIBIT, $roleid, $context->id, true);
        set_config('messaging', 0);
        $this->assertSame(
            ['name', 'enrolmentkey', 'visibility', 'participation'],
            group_rules::editable_fields($context)
        );
    }
}
