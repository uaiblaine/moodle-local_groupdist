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

namespace local_groupdist;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/groupdist/lib.php');

/**
 * The course Reports link to the distribution log.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_groupdist_extend_settings_navigation
 */
final class lib_test extends \advanced_testcase {
    /**
     * Whether the callback adds the log link to a course's Reports container.
     *
     * @param \stdClass $course The course.
     * @return bool True when the link is added.
     */
    private function offers_the_log(\stdClass $course): bool {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $settingsnav = new \settings_navigation($PAGE);
        $settingsnav->add('Reports', null, \navigation_node::TYPE_CONTAINER, null, 'coursereports');
        local_groupdist_extend_settings_navigation($settingsnav, \core\context\course::instance($course->id));
        return (bool) $settingsnav->find('localgroupdistaudit', \navigation_node::TYPE_SETTING);
    }

    /**
     * The link follows the log's own rule (\local_groupdist\local\auditaccess):
     * in a separate-groups course a teacher without moodle/site:accessallgroups
     * is not offered it. The control is the same teacher with the capability back.
     *
     * @return void
     */
    public function test_the_link_follows_the_audit_rule(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['groupmode' => SEPARATEGROUPS]);
        $context = \core\context\course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->setUser($teacher);
        $this->assertTrue(has_capability('local/groupdist:viewauditlog', $context));
        $this->assertFalse($this->offers_the_log($course));

        unassign_capability('moodle/site:accessallgroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertTrue($this->offers_the_log($course));
    }
}
