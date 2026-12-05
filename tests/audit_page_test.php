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

use local_groupdist\local\distribution;
use local_groupdist\local\options;
use local_groupdist\local\runlog;

/**
 * The distribution log page (audit.php) requested as a browser would.
 *
 * A page script has no class to cover; the rule it asks is
 * \local_groupdist\local\auditaccess, whose web service door is pinned in
 * tests/external/get_audit_test.php.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class audit_page_test extends \advanced_testcase {
    /**
     * A course with one run applied by the admin, and an editing teacher.
     *
     * @param array $courserecord Extra course fields (the group mode).
     * @return array [course, context, run id, teacher].
     */
    private function seed(array $courserecord = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course($courserecord);
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma A']);
        $generator->create_and_enrol($course);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setAdminUser();
        $distribution = distribution::build(options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 11,
        ]), $context);
        $runid = runlog::create($distribution, (int) get_admin()->id, $context);
        return [$course, $context, $runid, $teacher];
    }

    /**
     * Request audit.php as the current user.
     *
     * @param array $params The GET parameters.
     * @return string The page HTML.
     */
    private function render_audit(array $params): string {
        // The page runs in this method's scope and reads these as its globals.
        global $CFG, $DB, $OUTPUT, $PAGE, $SESSION, $SITE, $USER;

        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();
        $_GET = $params;
        ob_start();
        try {
            require($CFG->dirroot . '/local/groupdist/audit.php');
        } finally {
            $html = ob_get_clean();
            $_GET = [];
        }
        return $html;
    }

    /**
     * The error code audit.php refuses a request with, or null when it renders.
     *
     * @param array $params The GET parameters.
     * @return string|null The exception's error code, or null.
     */
    private function refusal(array $params): ?string {
        try {
            $this->render_audit($params);
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        return null;
    }

    /**
     * In a separate-groups course, a teacher without moodle/site:accessallgroups
     * is refused the run list and the run detail, like a missing capability.
     *
     * The teacher holds local/groupdist:viewauditlog (the convenient fact); the
     * control is the same teacher once the course leaves separate groups.
     *
     * @return void
     */
    public function test_separate_groups_needs_accessallgroups(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $runid, $teacher] = $this->seed(['groupmode' => SEPARATEGROUPS]);
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->setUser($teacher);
        $this->assertTrue(has_capability('local/groupdist:viewauditlog', $context));
        $this->assertFalse(local\auditaccess::can_read($context));
        $this->assertSame('nopermissions', $this->refusal(['id' => $course->id]));
        $this->assertSame('nopermissions', $this->refusal(['id' => $course->id, 'run' => $runid]));

        // Control: the course's own group mode decides, not the teacher.
        $DB->set_field('course', 'groupmode', NOGROUPS, ['id' => $course->id]);
        rebuild_course_cache($course->id, true);
        // The refused requests left the course in $COURSE, which get_course() serves first.
        $GLOBALS['COURSE'] = $DB->get_record('course', ['id' => $course->id], '*', MUST_EXIST);
        $this->assertTrue(local\auditaccess::can_read($context));
        $this->assertNull($this->refusal(['id' => $course->id]));
        $this->assertStringContainsString('Turma A', $this->render_audit(['id' => $course->id, 'run' => $runid]));
    }

    /**
     * A teacher whose enrolment is suspended is refused, even where a guest
     * method without a password lets them through require_login() and the
     * role their enrolment left still answers the capability.
     *
     * The control is the same teacher with the enrolment active again.
     *
     * @return void
     */
    public function test_a_suspended_teacher_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $runid] = $this->seed();
        $guest = enrol_get_plugin('guest');
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        $guest->update_status($instance, ENROL_INSTANCE_ENABLED);
        $this->assertSame('', (string) $instance->password);

        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user(
            $teacher->id,
            $course->id,
            'editingteacher',
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );
        $this->setUser($teacher);
        // The convenient facts: the role still answers, and the course lets them in.
        $this->assertTrue(has_capability('local/groupdist:viewauditlog', $context));
        $this->assertTrue(can_access_course($course));
        $this->assertSame('nopermissions', $this->refusal(['id' => $course->id, 'run' => $runid]));

        // Control: the same teacher with the enrolment active again.
        $manual = enrol_get_plugin('manual');
        $manualinstance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $manual->update_user_enrol($manualinstance, $teacher->id, ENROL_USER_ACTIVE);
        $this->assertNull($this->refusal(['id' => $course->id, 'run' => $runid]));
    }

    /**
     * A run id that does not exist and a run id of another course get the
     * same answer, so the page tells no run ids apart.
     *
     * The control is the course's own run, which renders.
     *
     * @return void
     */
    public function test_missing_and_foreign_runs_read_alike(): void {
        $this->resetAfterTest();
        [, , $foreignrunid] = $this->seed();
        [$course, , $runid, $teacher] = $this->seed();

        $this->setUser($teacher);
        $this->assertNull($this->refusal(['id' => $course->id, 'run' => $runid]));
        $this->assertSame('invaliddata', $this->refusal(['id' => $course->id, 'run' => $foreignrunid]));
        $this->assertSame('invaliddata', $this->refusal(['id' => $course->id, 'run' => $foreignrunid + $runid + 1000]));
    }
}
