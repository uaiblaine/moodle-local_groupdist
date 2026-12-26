<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * The door rules, entered through every door.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_groupdist\local;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every door asks access::may_distribute() or access::may_manage_groups().
 *
 * Each test enters through the real page or web service, as the actor the
 * rule is about: a teacher whose enrolment is suspended in a course with a
 * password-less guest method (the role still answers the capability and the
 * course lets them in), or a teacher without moodle/site:accessallgroups in a
 * course in separate groups. Each refusal has its control in the same test.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(access::class)]
final class door_rules_test extends \advanced_testcase {
    /** @var string[] The doors that distribute. */
    private const DISTRIBUTE_DOORS = [
        'distribute', 'status', 'apply', 'get_preview', 'search_groups', 'search_cohorts', 'get_address_coverage',
        'locate_addresses',
    ];

    /** @var string[] The doors that edit groups. */
    private const GROUP_DOORS = ['bulkedit', 'get_bulkedit_rows', 'save_group_fields', 'settings_modal'];

    /**
     * Every door, by name.
     *
     * @return array Data sets of [door].
     */
    public static function door_provider(): array {
        $doors = [];
        foreach (array_merge(self::DISTRIBUTE_DOORS, self::GROUP_DOORS) as $door) {
            $doors[$door] = [$door];
        }
        return $doors;
    }

    /**
     * The doors that distribute, by name.
     *
     * @return array Data sets of [door].
     */
    public static function distribute_door_provider(): array {
        $doors = [];
        foreach (self::DISTRIBUTE_DOORS as $door) {
            $doors[$door] = [$door];
        }
        return $doors;
    }

    /**
     * A teacher whose enrolment is suspended is refused at every door, where
     * a password-less guest method still lets them into the course.
     *
     * Control: the same teacher with the enrolment active again passes.
     *
     * @param string $door The door to enter.
     * @return void
     */
    #[DataProvider('door_provider')]
    public function test_a_suspended_teacher_is_refused(string $door): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $group] = $this->make_course();
        $guest = enrol_get_plugin('guest');
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        $guest->update_status($instance, ENROL_INSTANCE_ENABLED);
        $this->assertSame('', (string) $instance->password);
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->setUser($teacher);

        // The convenient facts: the role still answers, and the course lets them in.
        $this->assertTrue(has_capability('local/groupdist:distribute', $context));
        $this->assertTrue(has_capability('moodle/course:managegroups', $context));
        $this->assertTrue(can_access_course($course));
        $this->assertSame('nopermissions', $this->enter($door, $course, $group));

        // Control: the enrolment active again.
        $manual = enrol_get_plugin('manual');
        $manualinstance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $manual->update_user_enrol($manualinstance, $teacher->id, ENROL_USER_ACTIVE);
        $this->assertNull($this->enter($door, $course, $group));
    }

    /**
     * In a course in separate groups, a teacher without
     * moodle/site:accessallgroups is refused at every distribution door.
     *
     * Control: the same teacher once the course leaves separate groups.
     *
     * @param string $door The door to enter.
     * @return void
     */
    #[DataProvider('distribute_door_provider')]
    public function test_separate_groups_need_accessallgroups_to_distribute(string $door): void {
        global $COURSE, $DB;
        $this->resetAfterTest();
        [$course, $context, $group, $teacher] = $this->make_course(['groupmode' => SEPARATEGROUPS]);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($teacher);

        $this->assertTrue(has_capability('local/groupdist:distribute', $context));
        $this->assertSame('nopermissions', $this->enter($door, $course, $group));

        // Control: the same course in no groups mode. The refused request left the
        // course in $COURSE, which get_course() hands out before the database.
        $DB->set_field('course', 'groupmode', NOGROUPS, ['id' => $course->id]);
        rebuild_course_cache($course->id, true);
        $COURSE = $DB->get_record('course', ['id' => $course->id], '*', MUST_EXIST);
        $this->assertNull($this->enter($door, $course, $group));
    }

    /**
     * The group scope is the distribution's alone: editing groups follows
     * core's group pages, which ask moodle/course:managegroups in any group mode.
     *
     * @return void
     */
    public function test_separate_groups_leave_group_editing_to_managegroups(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $group, $teacher] = $this->make_course(['groupmode' => SEPARATEGROUPS]);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($teacher);

        $this->assertFalse(access::may_distribute($context));
        $this->assertTrue(access::may_manage_groups($context));
        foreach (self::GROUP_DOORS as $door) {
            $this->assertNull($this->enter($door, $course, $group), $door);
        }
    }

    /**
     * The site course is no course to distribute in or edit groups of, even
     * for an administrator.
     *
     * Control: the administrator in an ordinary course.
     *
     * @return void
     */
    public function test_the_site_course_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $site = \core\context\course::instance(SITEID);
        $this->assertTrue(has_capability('local/groupdist:distribute', $site));
        $this->assertFalse(access::may_distribute($site));
        $this->assertFalse(access::may_manage_groups($site));
        $this->assertFalse(auditaccess::can_read($site));
        $this->assertSame('nopermissions', $this->call_ws('local_groupdist_search_groups', ['courseid' => SITEID]));

        [$course, $context] = $this->make_course();
        $this->assertTrue(access::may_distribute($context));
        $this->assertNull($this->call_ws('local_groupdist_search_groups', ['courseid' => (int) $course->id]));
    }

    /**
     * A course with one group, a student and an editing teacher.
     *
     * @param array $courserecord Course record overrides.
     * @return array [course, context, group, teacher].
     */
    private function make_course(array $courserecord = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course($courserecord);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        return [$course, \core\context\course::instance($course->id), $group, $teacher];
    }

    /**
     * Enter one door as the current user.
     *
     * @param string $door The door's name.
     * @param \stdClass $course The course.
     * @param \stdClass $group A group of the course.
     * @return string|null The refusal's error code, or null when the door let the user in.
     */
    private function enter(string $door, \stdClass $course, \stdClass $group): ?string {
        $courseid = (int) $course->id;
        $groupids = (string) $group->id;
        return match ($door) {
            'distribute' => $this->run_page('distribute.php', [], ['id' => $courseid, 'groups' => [(int) $group->id]]),
            'status' => $this->run_page('status.php', ['id' => $courseid], []),
            'apply' => $this->run_page('apply.php', [], [
                'courseid' => $courseid,
                'groupids' => $groupids,
                'fingerprint' => 'stale',
                'seed' => 7,
            ]),
            'bulkedit' => $this->run_page('bulkedit.php', [], ['id' => $courseid, 'groups' => [(int) $group->id]]),
            'get_preview' => $this->call_ws('local_groupdist_get_preview', [
                'courseid' => $courseid,
                'groupids' => $groupids,
                'seed' => 7,
            ]),
            'search_groups' => $this->call_ws('local_groupdist_search_groups', ['courseid' => $courseid]),
            'search_cohorts' => $this->call_ws('local_groupdist_search_cohorts', ['courseid' => $courseid]),
            'get_address_coverage', 'locate_addresses' => $this->call_address_ws($door, $courseid, $groupids),
            'get_bulkedit_rows' => $this->call_ws('local_groupdist_get_bulkedit_rows', [
                'courseid' => $courseid,
                'scope' => 'all',
                'groupids' => [],
            ]),
            'save_group_fields' => $this->call_ws('local_groupdist_save_group_fields', [
                'courseid' => $courseid,
                'changes' => [],
            ]),
            'settings_modal' => $this->call_ws('core_form_dynamic_form', [
                'form' => \local_groupdist\form\group_settings_form::class,
                'formdata' => http_build_query(['groupid' => (int) $group->id], '', '&'),
            ]),
        };
    }

    /**
     * Run a page script as a request would, and read how it ended.
     *
     * @param string $script The script's name under local/groupdist.
     * @param array $get The GET parameters.
     * @param array $post The POST parameters, sesskey added.
     * @return string|null The refusal's error code, or null when the page rendered or redirected.
     */
    private function run_page(string $script, array $get, array $post): ?string {
        // The page runs in this method's scope and reads these as its globals.
        global $CFG, $DB, $OUTPUT, $PAGE, $SESSION, $SITE, $USER;

        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();
        $_GET = $get;
        $_POST = $post ? $post + ['sesskey' => sesskey()] : [];
        ob_start();
        try {
            require($CFG->dirroot . '/local/groupdist/' . $script);
            return null;
        } catch (\moodle_exception $e) {
            // Under PHPUnit, redirect() throws instead of sending a Location header.
            return $e->errorcode === 'redirecterrordetected' ? null : $e->errorcode;
        } finally {
            ob_end_clean();
            $_GET = [];
            $_POST = [];
        }
    }

    /**
     * Call a web service through the full external stack.
     *
     * @param string $function The function's name.
     * @param array $args Its arguments.
     * @return string|null The refusal's error code, or null when it answered.
     */
    private function call_ws(string $function, array $args): ?string {
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function($function, $args);
        return $response['error'] ? (string) ($response['exception']->errorcode ?? 'error') : null;
    }

    /**
     * Enter one of the two services about addresses, on a site that may have no address field.
     *
     * @param string $door The service's name after the plugin's.
     * @param int $courseid The course.
     * @param string $groupids The groups.
     * @return string|null The refusal's error code; null once past the door, where the source, no address field, is refused.
     */
    private function call_address_ws(string $door, int $courseid, string $groupids): ?string {
        $code = $this->call_ws('local_groupdist_' . $door, [
            'courseid' => $courseid,
            'groupids' => $groupids,
            'source' => 'profile_0',
        ]);
        return $code === 'invalidparameter' ? null : $code;
    }
}
