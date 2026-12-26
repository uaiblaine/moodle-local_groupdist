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
use core_group\customfield\group_handler;
use local_groupdist\local\distribution;
use local_groupdist\local\fields;
use local_groupdist\local\options;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Preview web service tests.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\external\get_preview
 */
final class get_preview_test extends \externallib_advanced_testcase {
    /**
     * Set up a course with groups and users; returns common WS args.
     *
     * @param int $groupcount Groups to create.
     * @param int $usercount Users to enrol.
     * @return array [course, groups, args].
     */
    private function make_course(int $groupcount, int $usercount): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $groups = [];
        for ($i = 1; $i <= $groupcount; $i++) {
            $groups[] = $generator->create_group([
                'courseid' => $course->id,
                'name' => sprintf('Group %02d', $i),
            ]);
        }
        for ($i = 0; $i < $usercount; $i++) {
            $generator->create_and_enrol($course);
        }
        $args = [
            'courseid' => (int) $course->id,
            'groupids' => implode(',', array_map(function (\stdClass $group): int {
                return (int) $group->id;
            }, $groups)),
            'seed' => 123,
        ];
        return [$course, $groups, $args];
    }

    /**
     * Call the function through the full external stack.
     *
     * @param array $args The request arguments.
     * @return array The cleaned response.
     */
    private function call(array $args): array {
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('local_groupdist_get_preview', $args);
        $this->assertFalse($response['error'], $response['exception']->message ?? '');
        return external_api::clean_returnvalue(get_preview::execute_returns(), $response['data']);
    }

    /**
     * A teacher gets totals, paged groups and a stable fingerprint.
     */
    public function test_preview_pages_are_consistent(): void {
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(8, 20);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $page1 = $this->call($args + ['limitfrom' => 0, 'limitnum' => 5]);
        // 20 students plus the acting teacher: roleid 0 means any role.
        $this->assertSame(21, $page1['totals']['candidates']);
        $this->assertSame(8, $page1['totals']['groups']);
        $this->assertCount(5, $page1['groups']);
        $this->assertSame(8, $page1['total']);
        $this->assertFalse($page1['capped']);

        $page2 = $this->call($args + ['limitfrom' => 5, 'limitnum' => 5]);
        $this->assertCount(3, $page2['groups']);
        $this->assertSame($page1['fingerprint'], $page2['fingerprint']);

        // No overlap between pages.
        $ids1 = array_column($page1['groups'], 'id');
        $ids2 = array_column($page2['groups'], 'id');
        $this->assertSame([], array_intersect($ids1, $ids2));

        // Member samples are capped.
        foreach ($page1['groups'] as $group) {
            $this->assertLessThanOrEqual(get_preview::MEMBER_SAMPLE, count($group['members']));
        }
    }

    /**
     * The location label survives the web service unescaped.
     *
     * The value is a PARAM_TEXT return field, and PARAM_TEXT strips tags but
     * never touches entities ({@see \core\param::clean_param_value_text()}), so
     * the plain spelling arrives intact. It must: preview.js renders it in
     * preview_groups.mustache through a double stash, which escapes for itself.
     *
     * @return void
     */
    public function test_the_location_label_crosses_the_web_service_unescaped(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 4);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setAdminUser();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        $DB->set_field('customfield_field', 'name', 'Local & Sala', ['id' => fields::get_location_field()->get('id')]);
        fields::reset_field_cache();
        $this->setUser($teacher);

        $response = $this->call($args + ['limitfrom' => 0, 'limitnum' => 2]);

        $this->assertSame('Local & Sala', $response['locationlabel']);
    }

    /**
     * The 25-group cap is enforced server-side.
     */
    public function test_preview_group_cap(): void {
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(30, 5);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = $this->call($args + ['limitfrom' => 0, 'limitnum' => 5]);
        $this->assertTrue($result['capped']);
        $this->assertSame(30, $result['total']);
        $this->assertSame(get_preview::GROUP_CAP, $result['shownmax']);

        // A window beyond the cap comes back empty.
        $beyond = $this->call($args + ['limitfrom' => 25, 'limitnum' => 5]);
        $this->assertCount(0, $beyond['groups']);
    }

    /**
     * Call the function expecting a refusal, and return the exception info.
     *
     * @param array $args The request arguments.
     * @return \stdClass The exception info call_external_function() reports.
     */
    private function refused(array $args): \stdClass {
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('local_groupdist_get_preview', $args);
        $this->assertTrue($response['error'], 'The call was accepted.');
        return $response['exception'];
    }

    /**
     * Assert a refusal is the invalid_parameter_exception get_preview raises
     * for one parameter.
     *
     * The debug info's first line is the parameter name. Parameter validation
     * and the ruleset's own shape checks raise the same error code, with a
     * longer first line ("affinityrules: bad source"), so matching the whole
     * line tells this check apart from those.
     *
     * @param string $param The parameter get_preview names.
     * @param \stdClass $exception The exception info.
     * @return void
     */
    private function assert_rejected_parameter(string $param, \stdClass $exception): void {
        $this->assertSame('invalidparameter', $exception->errorcode);
        $this->assertSame($param, explode(PHP_EOL, $exception->debuginfo)[0]);
    }

    /**
     * The capability gate is real: a student is rejected, and a teacher making
     * the same call is answered (control).
     *
     * The error code pins the refusal to the require_capability() call, not to
     * any error the call could raise.
     */
    public function test_preview_requires_capability(): void {
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 3);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $this->setUser($teacher);
        $this->assertSame(2, $this->call($args)['totals']['groups']);

        $this->setUser($student);
        $this->assertSame('nopermissions', $this->refused($args)->errorcode);
    }

    /**
     * A cohort the user cannot see is rejected — the WS must not become a
     * hidden-cohort membership oracle. A visible cohort passes (control).
     *
     * The error code and the debug info pin the refusal to the cohort check
     * ({@see self::assert_rejected_parameter()}).
     */
    public function test_preview_rejects_hidden_cohort(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 3);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $hidden = $this->getDataGenerator()->create_cohort(['visible' => 0]);
        $visible = $this->getDataGenerator()->create_cohort(['visible' => 1]);

        $this->setUser($teacher);
        $this->assert_rejected_parameter('cohortid', $this->refused($args + ['cohortid' => (int) $hidden->id]));

        $control = $this->call($args + ['cohortid' => (int) $visible->id]);
        $this->assertSame(0, $control['totals']['candidates']);
    }

    /**
     * An affinity source the caller is not offered (here a profile field id
     * that does not exist) is rejected server-side, and a native field passes
     * (control).
     */
    public function test_preview_rejects_disallowed_affinity_field(): void {
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 3);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $exception = $this->refused($args + ['affinityrules' => [['source' => 'profile_999999', 'mode' => 'together']]]);
        $this->assert_rejected_parameter('affinityrules', $exception);

        $control = $this->call($args + ['affinityrules' => [['source' => 'city', 'mode' => 'together']]]);
        $this->assertCount(1, $control['rulereport']);
    }

    /**
     * A password profile field the teacher may see is refused as a rule
     * source; a plain text field is accepted (control).
     *
     * @return void
     */
    public function test_preview_refuses_a_password_field_rule(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 3);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $sources = [];
        foreach (['secret' => 1, 'plain' => 0] as $shortname => $ispassword) {
            $field = $this->getDataGenerator()->create_custom_profile_field([
                'shortname' => $shortname,
                'name' => 'Field ' . $shortname,
                'datatype' => 'text',
                'visible' => PROFILE_VISIBLE_ALL,
                'param3' => $ispassword,
            ]);
            $sources[$shortname] = 'profile_' . $field->id;
        }
        $this->setUser($teacher);

        $exception = $this->refused($args + ['affinityrules' => [['source' => $sources['secret'], 'mode' => 'together']]]);
        $this->assert_rejected_parameter('affinityrules', $exception);

        $control = $this->call($args + ['affinityrules' => [['source' => $sources['plain'], 'mode' => 'together']]]);
        $this->assertCount(1, $control['rulereport']);
    }

    /**
     * A role filter outside the roles the caller may see is refused, although
     * the role is assigned in the course and so among its profile roles; the
     * student role is accepted (control).
     *
     * Changes that must make it fail: accepting any role id, or checking the
     * profile roles alone (the convenient fact, true here).
     *
     * @return void
     */
    public function test_preview_refuses_a_role_the_caller_may_not_see(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 3);
        $context = \core\context\course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $unseen = $this->getDataGenerator()->create_role(['shortname' => 'unseen']);
        $holder = $this->getDataGenerator()->create_and_enrol($course);
        role_assign($unseen, $holder->id, $context->id);
        $student = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $this->setUser($teacher);
        $this->assertArrayHasKey($unseen, get_profile_roles($context));
        $this->assertArrayNotHasKey($unseen, get_viewable_roles($context));

        $this->assert_rejected_parameter('roleid', $this->refused($args + ['roleid' => $unseen]));

        $control = $this->call($args + ['roleid' => $student]);
        $this->assertSame(4, $control['totals']['candidates']);
    }

    /**
     * Multi-rule payload: per-member badge lists, per-group rule status and
     * the global rules report all survive the return-structure allowlist.
     */
    public function test_preview_multi_rule_payload(): void {
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 0);
        $generator = $this->getDataGenerator();
        foreach ([['Ana', 'Lima', 'X'], ['Bia', 'Melo', 'X'], ['Caio', 'Reis', 'Y']] as [$first, $last, $city]) {
            $user = $generator->create_and_enrol($course);
            $user->firstname = $first;
            $user->lastname = $last;
            $user->city = $city;
            $user->department = 'D1';
            user_update_user($user, false);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        // Department is an identity field, offered only when the site lists it.
        set_config('showuseridentity', 'email,department');

        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [
                ['source' => 'city', 'mode' => 'together'],
                ['source' => 'department', 'mode' => 'apart'],
            ],
        ]);

        // Rules report: one section per rule; city X clusters two students.
        $this->assertCount(2, $result['rulereport']);
        $this->assertSame(1, $result['rulereport'][0]['index']);
        $this->assertSame('X', $result['rulereport'][0]['entries'][0]['value']);
        $this->assertSame(2, $result['rulereport'][0]['entries'][0]['count']);

        // Group cards: per-rule status footer and per-member badge lists.
        foreach ($result['groups'] as $group) {
            $this->assertCount(2, $group['rules']);
            foreach ($group['members'] as $member) {
                $this->assertArrayHasKey('affinities', $member);
            }
        }
    }

    /**
     * A profile value containing a bare "<" must not take the whole preview
     * down.
     *
     * A textarea custom profile field is the fixture because it stores PARAM_RAW,
     * while core cleans the standard user fields on save. The value lands in
     * PARAM_TEXT return fields, and clean_returnvalue() throws when strip_tags()
     * would change it, failing every page of the preview for everyone.
     * {@see get_preview::display_value()} strips it first.
     *
     * @return void
     */
    public function test_a_profile_value_with_an_angle_bracket_does_not_break_the_preview(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 0);
        $generator = $this->getDataGenerator();
        $field = $generator->create_custom_profile_field([
            'datatype' => 'textarea',
            'shortname' => 'notes',
            'name' => 'Notes',
        ]);

        foreach (['Turno <3 anos', 'Turno <3 anos', 'Sem marca'] as $value) {
            $user = $generator->create_and_enrol($course);
            profile_save_data((object) ['id' => $user->id, 'profile_field_notes' => $value]);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'profile_' . $field->id, 'mode' => 'together']],
        ]);

        /* The report lists clustered values only, so the two matching
           students are the single entry. The tag-looking tail is stripped, as
           it is everywhere format_string runs. */
        $this->assertCount(1, $result['rulereport'][0]['entries']);
        $entry = $result['rulereport'][0]['entries'][0];
        $this->assertSame(2, $entry['count']);
        $this->assertStringStartsWith('Turno', $entry['value']);
        $this->assertStringNotContainsString('<', $entry['value'], 'A bare "<" reached a PARAM_TEXT field.');

        $badges = [];
        foreach ($result['groups'] as $group) {
            foreach ($group['members'] as $member) {
                foreach ($member['affinities'] as $affinity) {
                    $badges[] = $affinity['value'];
                }
            }
        }
        $this->assertNotEmpty($badges, 'The affinity badges were not built at all.');
        foreach ($badges as $badge) {
            $this->assertStringNotContainsString('<', $badge);
        }
    }

    /**
     * Markup in the same field is stripped rather than carried into the
     * payload — the preview renders these values through a Mustache double
     * stash, but a textarea field can hold a whole document and there is no
     * reason for any of it to travel.
     *
     * @return void
     */
    public function test_markup_in_a_profile_value_is_stripped(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 0);
        $generator = $this->getDataGenerator();
        $field = $generator->create_custom_profile_field([
            'datatype' => 'textarea',
            'shortname' => 'notes',
            'name' => 'Notes',
        ]);

        foreach (['<b>Manha</b>', '<b>Manha</b>'] as $value) {
            $user = $generator->create_and_enrol($course);
            profile_save_data((object) ['id' => $user->id, 'profile_field_notes' => $value]);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'profile_' . $field->id, 'mode' => 'together']],
        ]);

        $values = array_column($result['rulereport'][0]['entries'], 'value');
        $this->assertContains('Manha', $values);
        $this->assertNotContains('<b>Manha</b>', $values);
    }

    /**
     * The warning sentences carry the raw value too, and are the branch a
     * "together"-only fixture never reaches.
     *
     * Three students sharing one value under a keep-apart rule cannot all be
     * separated across two groups, so the allocator raises WARNING_APART and
     * the value is interpolated into the message — which is a PARAM_TEXT
     * field like the rest.
     *
     * @return void
     */
    public function test_a_warning_message_carrying_a_raw_value_survives_the_allowlist(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 0);
        $generator = $this->getDataGenerator();
        $field = $generator->create_custom_profile_field([
            'datatype' => 'textarea',
            'shortname' => 'notes',
            'name' => 'Notes',
        ]);

        for ($i = 0; $i < 3; $i++) {
            $user = $generator->create_and_enrol($course);
            profile_save_data((object) ['id' => $user->id, 'profile_field_notes' => 'Turma <3 X']);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'profile_' . $field->id, 'mode' => 'apart']],
        ]);

        $messages = array_column($result['warnings'], 'message');
        $this->assertNotEmpty($messages, 'The keep-apart rule raised no warning, so nothing was covered.');
        $carrying = array_filter($messages, static function (string $message): bool {
            return str_contains($message, 'Turma');
        });
        $this->assertNotEmpty($carrying, 'No warning interpolated the value.');
        foreach ($messages as $message) {
            $this->assertStringNotContainsString('<', $message);
        }
    }

    /**
     * Group names and rule labels cross the preview payload unescaped. Both
     * land in Mustache double stashes client-side (preview_groups.mustache
     * for the card heading and the per-rule footer, preview_rulereport for
     * the section title and the destination list), so escaping them here
     * would show a group called "Turma A & B" as "Turma A &amp; B".
     *
     * @return void
     */
    public function test_group_names_and_rule_labels_cross_the_payload_unescaped(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma A & B']);
        $field = $generator->create_custom_profile_field([
            'datatype' => 'text',
            'shortname' => 'ampf',
            'name' => 'Turno & Sala',
        ]);
        for ($i = 0; $i < 2; $i++) {
            $user = $generator->create_and_enrol($course);
            profile_save_data((object) ['id' => $user->id, 'profile_field_ampf' => 'Manha & Tarde']);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = $this->call([
            'courseid' => (int) $course->id,
            'groupids' => (string) $group->id,
            'seed' => 7,
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'profile_' . $field->id, 'mode' => 'together']],
        ]);

        $this->assertSame('Turma A & B', $result['groups'][0]['name']);
        $this->assertSame('Turno & Sala', $result['rulereport'][0]['label']);
        // The destination list is the joined group names.
        $this->assertStringContainsString('Turma A & B', $result['rulereport'][0]['entries'][0]['groups']);
        $this->assertStringNotContainsString('&amp;', json_encode($result));
    }

    /**
     * A hidden cohort as a rule source is rejected — same oracle rule as the
     * cohort member filter. A visible cohort passes (control).
     */
    public function test_preview_rejects_hidden_cohort_rule(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 3);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $hidden = $this->getDataGenerator()->create_cohort(['visible' => 0]);
        $visible = $this->getDataGenerator()->create_cohort(['visible' => 1]);

        $this->setUser($teacher);
        $exception = $this->refused($args + ['affinityrules' => [['source' => 'cohort_' . $hidden->id, 'mode' => 'apart']]]);
        $this->assert_rejected_parameter('affinityrules', $exception);

        // Three enrolled users plus the acting teacher (roleid 0 = any role).
        $control = $this->call(
            $args + ['affinityrules' => [['source' => 'cohort_' . $visible->id, 'mode' => 'apart']]]
        );
        $this->assertSame(4, $control['totals']['candidates']);
    }

    /**
     * The no-op reason and its message survive the return-structure allowlist
     * and reach the client.
     *
     * clean_returnvalue() silently strips any key execute_returns() does not
     * declare. The control is a run that would write: it carries the empty
     * sentinel, not a reason. Changes that must make it fail: removing
     * noopreason or noopmessage from execute_returns().
     *
     * @return void
     */
    public function test_the_no_op_reason_reaches_the_client(): void {
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 4);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        // Control: this run writes, so there is no reason to report.
        $writes = $this->call($args);
        $this->assertGreaterThan(0, $writes['totals']['memberships']);
        $this->assertSame('', $writes['noopreason']);
        $this->assertSame('', $writes['noopmessage']);

        // A role on the menu (core lists a role only while somebody holds it) whose
        // only holder is not enrolled empties the candidate list.
        $role = (int) current(get_archetype_roles('teacher'))->id;
        $context = \core\context\course::instance($course->id);
        role_assign($role, $this->getDataGenerator()->create_user()->id, $context->id);
        $empty = $this->call($args + ['roleid' => $role, 'ignoregrouped' => 0]);
        $this->assertSame(0, $empty['totals']['candidates']);
        $this->assertSame('nocandidates', $empty['noopreason']);
        $this->assertSame(
            get_string('noopnocandidates', 'local_groupdist'),
            $empty['noopmessage'],
            'The keep-grouped hint is not appended when that filter is off.'
        );
    }
    /**
     * A group rule renders the group's name everywhere the preview shows a
     * value, never the raw '1' the candidate query stores.
     *
     * get_preview::build_value_maps() dispatches on the source kind
     * independently of candidates.php. Without a group branch the response
     * still validates, while every member badge, the per-group rule status and
     * the rules report read "1".
     */
    public function test_group_rule_shows_the_group_name_not_the_raw_flag(): void {
        $generator = $this->getDataGenerator();
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 0);

        $source = $generator->create_group(['courseid' => $course->id, 'name' => 'Lab team 2026.1']);
        for ($i = 0; $i < 4; $i++) {
            $user = $generator->create_and_enrol($course);
            $generator->create_group_member(['groupid' => $source->id, 'userid' => $user->id]);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'group_' . $source->id, 'mode' => 'together']],
        ]);

        $badges = [];
        foreach ($result['groups'] as $group) {
            foreach ($group['members'] as $member) {
                foreach ($member['affinities'] as $affinity) {
                    $badges[] = $affinity['value'];
                }
            }
        }
        $this->assertNotEmpty($badges, 'The affinity badges were not built at all.');
        foreach ($badges as $badge) {
            $this->assertStringContainsString('Lab team 2026.1', $badge);
            $this->assertNotSame('1', $badge);
        }

        // The rules report and the per-group status read from the same map.
        $this->assertSame(1, count($result['rulereport']));
        $this->assertStringContainsString('Lab team 2026.1', $result['rulereport'][0]['label']);
        foreach ($result['rulereport'][0]['entries'] as $entry) {
            $this->assertStringContainsString('Lab team 2026.1', $entry['value']);
        }
    }

    /**
     * A checkbox field rule shows Yes and No in the preview, never '1' and '0'.
     */
    public function test_checkbox_rule_shows_yes_and_no(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $generator = $this->getDataGenerator();
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 0);

        $generator->create_custom_profile_field([
            'shortname' => 'needsaccess',
            'name' => 'Needs accessibility support',
            'datatype' => 'checkbox',
            'visible' => PROFILE_VISIBLE_ALL,
        ]);
        $fieldid = (int) $DB->get_field('user_info_field', 'id', ['shortname' => 'needsaccess']);
        foreach ([1, 1, 0, 0] as $checked) {
            $user = $generator->create_and_enrol($course);
            profile_save_data((object) ['id' => $user->id, 'profile_field_needsaccess' => $checked]);
        }
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));

        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'profile_' . $fieldid, 'mode' => 'together']],
        ]);

        $badges = [];
        foreach ($result['groups'] as $group) {
            foreach ($group['members'] as $member) {
                foreach ($member['affinities'] as $affinity) {
                    $badges[] = $affinity['value'];
                }
            }
        }
        sort($badges);
        $this->assertSame([get_string('no'), get_string('no'), get_string('yes'), get_string('yes')], $badges);
    }

    /**
     * Enrol students with a city and, optionally, a team in a text profile field.
     *
     * @param \stdClass $course The course.
     * @param array $specs One [city, team] pair per student; team '' for none.
     * @return int The team field id.
     */
    private function enrol_cities(\stdClass $course, array $specs): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $generator = $this->getDataGenerator();
        $generator->create_custom_profile_field([
            'shortname' => 'team',
            'name' => 'Team',
            'datatype' => 'text',
            'visible' => PROFILE_VISIBLE_ALL,
        ]);
        foreach ($specs as [$city, $team]) {
            $user = $generator->create_and_enrol($course, 'student', ['city' => $city]);
            profile_save_data((object) ['id' => $user->id, 'profile_field_team' => $team]);
        }
        return (int) $DB->get_field('user_info_field', 'id', ['shortname' => 'team']);
    }

    /**
     * A balance rule reports its table, verdict and per-group status line.
     *
     * Four from Fortaleza and two from Recife over two groups land two and one
     * in each: every cell on its ideal, the verdict within 1, the cards clean.
     */
    public function test_balance_rule_reports_an_even_table(): void {
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 0);
        $this->enrol_cities($course, [
            ['Fortaleza', ''], ['Fortaleza', ''], ['Fortaleza', ''], ['Fortaleza', ''], ['Recife', ''], ['Recife', ''],
        ]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'city', 'mode' => 'balance']],
        ]);

        $report = $result['rulereport'][0];
        $this->assertTrue($report['balance']);
        $this->assertFalse($report['apart']);
        $this->assertSame(get_string('modebalance', 'local_groupdist'), $report['mode']);
        $this->assertSame([], $report['entries']);
        $table = $report['table'];
        $this->assertSame([
            ['value' => 'Fortaleza', 'ideal' => get_string('balanceideal', 'local_groupdist', format_float(2, 1))],
            ['value' => 'Recife', 'ideal' => get_string('balanceideal', 'local_groupdist', format_float(1, 1))],
        ], $table['columns']);
        $this->assertCount(2, $table['rows']);
        foreach ($table['rows'] as $row) {
            $this->assertSame([['count' => 2, 'off' => false], ['count' => 1, 'off' => false]], $row['cells']);
        }
        $this->assertSame([4, 2], array_column($table['overall'], 'count'));
        $this->assertSame(get_string('balanceverdictwithin', 'local_groupdist', 1), $table['verdict']);
        $this->assertTrue($table['verdictok']);

        foreach ($result['groups'] as $group) {
            $this->assertTrue($group['rules'][0]['ok']);
            $this->assertSame(get_string('rulestatusbalance', 'local_groupdist', (object) [
                'value' => 'Fortaleza',
                'count' => 2,
                'ideal' => format_float(2, 1),
            ]), $group['rules'][0]['text']);
        }
    }

    /**
     * An uneven balance is flagged in the cells, the verdict and the cards.
     *
     * A keep-together rule above the balance rule places the four from
     * Fortaleza, one team, whole in one group: two off the ideal in both groups.
     */
    public function test_balance_rule_flags_an_uneven_table(): void {
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 0);
        $teamfield = $this->enrol_cities($course, [
            ['Fortaleza', 'Blue'], ['Fortaleza', 'Blue'], ['Fortaleza', 'Blue'], ['Fortaleza', 'Blue'],
            ['Recife', ''], ['Recife', ''],
        ]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [
                ['source' => 'profile_' . $teamfield, 'mode' => 'together'],
                ['source' => 'city', 'mode' => 'balance'],
            ],
        ]);

        $table = $result['rulereport'][1]['table'];
        $cells = array_map(function (array $row): array {
            return $row['cells'][0];
        }, $table['rows']);
        usort($cells, function (array $a, array $b): int {
            return $b['count'] <=> $a['count'];
        });
        $this->assertSame([['count' => 4, 'off' => true], ['count' => 0, 'off' => true]], $cells);
        $this->assertSame(get_string('balanceverdictoff', 'local_groupdist', 2), $table['verdict']);
        $this->assertFalse($table['verdictok']);
        foreach ($result['groups'] as $group) {
            $this->assertFalse($group['rules'][1]['ok']);
        }
    }

    /**
     * A group from another course is rejected as a rule source, and one from
     * this course passes (control).
     */
    public function test_preview_rejects_a_group_from_another_course(): void {
        $generator = $this->getDataGenerator();
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(2, 4);

        $mine = $generator->create_group(['courseid' => $course->id, 'name' => 'Mine']);
        $theirs = $generator->create_group(['courseid' => $generator->create_course()->id, 'name' => 'Theirs']);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));

        $exception = $this->refused($args + ['affinityrules' => [['source' => 'group_' . $theirs->id, 'mode' => 'apart']]]);
        $this->assert_rejected_parameter('affinityrules', $exception);

        // Control: a group of this course is accepted, so the rejection above
        // is the course check and not a broken payload.
        $control = $this->call($args + [
            'affinityrules' => [['source' => 'group_' . $mine->id, 'mode' => 'apart']],
        ]);
        $this->assertArrayHasKey('groups', $control);
    }

    /**
     * With formatstringstriptags off, every admin- and user-set string still
     * reaches the payload as plain text ({@see \local_groupdist\local\plaintext}).
     *
     * format_string() then returns clean_text() HTML, which spells a bare "&"
     * as "&amp;" and a bare "<" as "&lt;", and the client's double stashes
     * would show both literally. Covered: a group name, a location value, the
     * location label, a rule label, a rule value (badges, rules report,
     * warning) and the seats label inside a warning.
     *
     * @return void
     */
    public function test_the_payload_is_plain_text_with_formatstringstriptags_off(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        set_config('formatstringstriptags', 0);
        // Precondition: the setting really keeps entities, or nothing below is exercised.
        $this->assertSame(
            'Precondition &amp; check',
            format_string('Precondition & check', true, [
                'context' => \core\context\system::instance(),
                'escape' => false,
            ])
        );

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group1 = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma A & B']);
        $group2 = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma <3 anos']);
        $this->setAdminUser();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        $DB->set_field('customfield_field', 'name', 'Sala & Local', ['id' => fields::get_location_field()->get('id')]);
        $DB->set_field('customfield_field', 'name', 'Vagas & Lugares', ['id' => fields::get_seats_field()->get('id')]);
        fields::reset_field_cache();
        group_handler::create()->instance_form_save((object) [
            'id' => (int) $group1->id,
            'customfield_' . fields::SHORTNAME_LOCATION => 'Bloco 2 & 3',
        ]);
        $field = $generator->create_custom_profile_field([
            'datatype' => 'textarea',
            'shortname' => 'shift',
            'name' => 'Turno & Sala',
        ]);
        // Three holders of one value across two groups: the keep-apart rule must
        // repeat it, so the value also reaches a warning sentence.
        for ($i = 0; $i < 3; $i++) {
            $user = $generator->create_and_enrol($course);
            profile_save_data((object) ['id' => $user->id, 'profile_field_shift' => 'Manha & Tarde']);
        }
        $user = $generator->create_and_enrol($course);
        profile_save_data((object) ['id' => $user->id, 'profile_field_shift' => 'Turno <3 anos']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $result = $this->call([
            'courseid' => (int) $course->id,
            'groupids' => $group1->id . ',' . $group2->id,
            'seed' => 11,
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'profile_' . $field->id, 'mode' => 'apart']],
        ]);

        $cards = array_column($result['groups'], null, 'id');
        $this->assertSame('Turma A & B', $cards[(int) $group1->id]['name']);
        // A bare "<" that would open a tag keeps what follows it, behind a space.
        $this->assertSame('Turma < 3 anos', $cards[(int) $group2->id]['name']);
        $this->assertSame('Bloco 2 & 3', $cards[(int) $group1->id]['location']);
        $this->assertSame('Sala & Local', $result['locationlabel']);
        $this->assertSame('Turno & Sala', $cards[(int) $group1->id]['rules'][0]['label']);
        $this->assertSame('Turno & Sala', $result['rulereport'][0]['label']);
        $this->assertSame('Manha & Tarde', $result['rulereport'][0]['entries'][0]['value']);
        $this->assertStringContainsString('Turma A & B', $result['rulereport'][0]['entries'][0]['groups']);
        $badges = [];
        foreach ($result['groups'] as $card) {
            foreach ($card['members'] as $member) {
                $badges = array_merge($badges, array_column($member['affinities'], 'value'));
            }
        }
        $this->assertCount(4, $badges, 'Every participant fits the sample, so each carries one badge.');
        sort($badges);
        $this->assertSame(['Manha & Tarde', 'Manha & Tarde', 'Manha & Tarde', 'Turno < 3 anos'], $badges);
        $messages = implode("\n", array_column($result['warnings'], 'message'));
        $this->assertStringContainsString('Manha & Tarde', $messages);
        $this->assertStringContainsString('Vagas & Lugares', $messages);
        $this->assertStringNotContainsString('&amp;', json_encode($result));
        $this->assertStringNotContainsString('&lt;', json_encode($result));
    }

    /**
     * The existing-member sample reads one bounded window per group: the
     * earliest members, skipping deleted accounts, and never more than the
     * sample has room for.
     *
     * @return void
     */
    public function test_the_existing_member_sample_is_bounded_per_group(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        $members = [];
        for ($i = 0; $i < get_preview::MEMBER_SAMPLE + 3; $i++) {
            $user = $generator->create_and_enrol($course);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            $members[] = (int) $user->id;
        }
        $DB->set_field('user', 'deleted', 1, ['id' => $members[1]]);

        $this->setAdminUser();
        $distribution = distribution::build(
            options::from_array([
                'courseid' => $course->id,
                'groupids' => [(int) $group->id],
                'ignoregrouped' => 1,
                'seed' => 5,
            ]),
            \core\context\course::instance($course->id)
        );
        // Precondition: every participant is already grouped, so the run
        // allocates nobody and the whole sample comes from existing members.
        $this->assertSame([], $distribution->allocation->assignments[(int) $group->id] ?? []);

        $method = new \ReflectionMethod(get_preview::class, 'fetch_existing_samples');
        $samples = $method->invoke(null, $distribution, $distribution->groups);

        $expected = array_slice(array_values(array_diff($members, [$members[1]])), 0, get_preview::MEMBER_SAMPLE);
        $this->assertSame($expected, array_map('intval', array_column($samples[(int) $group->id], 'id')));
    }

    /**
     * A course with two groups and students holding the given grades in one
     * manual grade item (null: no grade row at all).
     *
     * @param array $grades One entry per student, in enrolment order.
     * @param int $decimals The item's decimal places.
     * @return array [course, args, item, teacher, student ids in enrolment order].
     */
    private function make_graded_course(array $grades, int $decimals = 1): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $generator = $this->getDataGenerator();
        [$course, , $args] = $this->make_course(2, 0);
        $item = $generator->create_grade_item([
            'courseid' => $course->id,
            'itemname' => 'Midterm & final',
            'decimals' => $decimals,
        ]);
        $students = [];
        foreach ($grades as $grade) {
            $student = $generator->create_and_enrol($course, 'student');
            $students[] = (int) $student->id;
            if ($grade !== null) {
                $generator->create_grade_grade(['itemid' => $item->id, 'userid' => $student->id, 'grade' => $grade]);
            }
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $args += [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'grade_' . $item->id, 'mode' => 'balance']],
        ];
        return [$course, $args, $item, $teacher, $students];
    }

    /**
     * A grade source is refused, as any hidden source is, to a teacher who
     * may not read hidden grades, and to anyone who sends it with another
     * mode; the same call is answered once the capability is back (control).
     *
     * @return void
     */
    public function test_preview_refuses_a_grade_source_the_reader_may_not_read(): void {
        $this->resetAfterTest();
        [$course, $args, , $teacher] = $this->make_graded_course([90, 80]);
        $context = \core\context\course::instance($course->id);
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        $this->setUser($teacher);

        assign_capability('moodle/grade:viewhidden', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assert_rejected_parameter('affinityrules', $this->refused($args));

        unassign_capability('moodle/grade:viewhidden', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertCount(1, $this->call($args)['rulereport']);

        $together = $args;
        $together['affinityrules'][0]['mode'] = 'together';
        $this->assertSame('invalidparameter', $this->refused($together)->errorcode);
    }

    /**
     * The grade table: graded count, average and range per group, an overall
     * row, the verdict and the cards' status line, in the item's decimals.
     *
     * Grades 90, 80, 70, 60, 50 and 40 into two groups, highest first, each to
     * the group with fewer graded members, ties to the lower sum: 90, 60 and 50
     * in Group 01 (average 66.7), 80, 70 and 40 in Group 02 (63.3); overall
     * 65.0, so the averages are within 1.7 of it. The participant without a
     * grade is placed last and left out of every average.
     *
     * @return void
     */
    public function test_grade_rule_reports_counts_averages_and_ranges(): void {
        $this->resetAfterTest();
        [, $args, , $teacher] = $this->make_graded_course([90, 80, 70, 60, 50, 40, null]);
        $this->setUser($teacher);

        $result = $this->call($args);
        $report = $result['rulereport'][0];
        $this->assertTrue($report['balance']);
        $this->assertTrue($report['numeric']);
        $this->assertSame(get_string('gradesourcelabel', 'local_groupdist', 'Midterm & final'), $report['label']);
        $this->assertSame(1, $report['novalue']);
        $this->assertSame(get_string('rulereportnogradeone', 'local_groupdist'), $report['novaluetext']);
        $this->assertSame([], $report['table']['columns']);

        $grade = $report['grade'];
        $this->assertSame([
            ['name' => 'Group 01', 'counted' => 3, 'average' => format_float(200 / 3, 1),
                'range' => get_string('graderange', 'local_groupdist', (object) [
                    'low' => format_float(50, 1), 'high' => format_float(90, 1)])],
            ['name' => 'Group 02', 'counted' => 3, 'average' => format_float(190 / 3, 1),
                'range' => get_string('graderange', 'local_groupdist', (object) [
                    'low' => format_float(40, 1), 'high' => format_float(80, 1)])],
        ], $grade['rows']);
        $this->assertSame([
            'counted' => get_string('gradecountedof', 'local_groupdist', (object) ['counted' => 6, 'total' => 7]),
            'average' => format_float(65, 1),
            'range' => get_string('graderange', 'local_groupdist', (object) [
                'low' => format_float(40, 1), 'high' => format_float(90, 1)]),
        ], $grade['overall']);
        $this->assertSame(get_string('balanceverdictaverages', 'local_groupdist', format_float(5 / 3, 1)), $grade['verdict']);
        $this->assertSame(0, $grade['more']);

        $this->assertSame([4, 3], array_column($result['groups'], 'allocated'));
        $this->assertSame(get_string('rulestatusaverage', 'local_groupdist', (object) [
            'average' => format_float(200 / 3, 1),
            'overall' => format_float(65, 1),
        ]), $result['groups'][0]['rules'][0]['text']);
        $this->assertTrue($result['groups'][0]['rules'][0]['ok']);

        // The no-grade warning names the grade rule's own wording, in the singular for one.
        $messages = array_column($result['warnings'], 'message', 'type');
        $this->assertSame(get_string('warningnogradeone', 'local_groupdist', (object) [
            'count' => 1,
            'field' => get_string('gradesourcelabel', 'local_groupdist', 'Midterm & final'),
        ]), $messages['novalue']);

        // A member's badge shows the grade in the item's decimals.
        $badges = array_column(array_merge(...array_column($result['groups'][0]['members'], 'affinities')), 'value');
        $this->assertContains(format_float(90, 1), $badges);
    }

    /**
     * The counts of participants without a grade read in the plural from two
     * on, in the warning, the rules report and its rendered summary; one is
     * the singular, which the test above pins.
     *
     * @return void
     */
    public function test_grade_rule_counts_without_a_grade_in_the_plural(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        [, $args, , $teacher] = $this->make_graded_course([90, 80, null, null]);
        $this->setUser($teacher);

        $result = $this->call($args);
        $report = $result['rulereport'][0];
        $this->assertSame(2, $report['novalue']);
        $plural = get_string('rulereportnograde', 'local_groupdist', 2);
        $this->assertSame($plural, $report['novaluetext']);
        $messages = array_column($result['warnings'], 'message', 'type');
        $this->assertSame(get_string('warningnograde', 'local_groupdist', (object) [
            'count' => 2,
            'field' => get_string('gradesourcelabel', 'local_groupdist', 'Midterm & final'),
        ]), $messages['novalue']);

        $html = $OUTPUT->render_from_template('local_groupdist/preview_rulereport', ['rules' => $result['rulereport']]);
        $this->assertStringContainsString($plural, $html);
        $this->assertStringNotContainsString(get_string('rulereportnogradeone', 'local_groupdist'), $html);

        // Control: with one participant without a grade the summary reads the singular.
        [, $args, , $teacher] = $this->make_graded_course([90, 80, null]);
        $this->setUser($teacher);
        $html = $OUTPUT->render_from_template('local_groupdist/preview_rulereport', ['rules' => $this->call($args)['rulereport']]);
        $this->assertStringContainsString(get_string('rulereportnogradeone', 'local_groupdist'), $html);
    }

    /**
     * The keep-apart warning counts one repeated placement in the singular and
     * two in the plural: three holders over two groups repeat once, four twice.
     *
     * @return void
     */
    public function test_apart_warning_counts_one_placement_in_the_singular(): void {
        $this->resetAfterTest();
        foreach ([3 => 'warningapartone', 4 => 'warningapart'] as $holders => $key) {
            [$course, , $args] = $this->make_course(2, 0);
            foreach (array_fill(0, $holders, 'Olinda') as $city) {
                $this->getDataGenerator()->create_and_enrol($course, 'student', ['city' => $city]);
            }
            $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
            $result = $this->call($args + [
                'roleid' => (int) current(get_archetype_roles('student'))->id,
                'affinityrules' => [['source' => 'city', 'mode' => 'apart']],
            ]);
            $messages = array_column($result['warnings'], 'message', 'type');
            $this->assertSame(get_string($key, 'local_groupdist', (object) [
                'value' => 'Olinda',
                'field' => \local_groupdist\local\profilefields::get_label('city', \core\context\course::instance($course->id)),
                'count' => $holders - 2,
            ]), $messages['apartinfeasible']);
        }
    }

    /**
     * A categorical rule's count of participants without a value reads in the
     * singular for one and in the plural for two, in the warning, the rules
     * report and its rendered summary.
     *
     * @return void
     */
    public function test_value_rule_counts_one_without_a_value_in_the_singular(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        foreach ([1, 2] as $missing) {
            [$course, , $args] = $this->make_course(2, 0);
            foreach (array_merge(['Fortaleza', 'Recife'], array_fill(0, $missing, '')) as $city) {
                $this->getDataGenerator()->create_and_enrol($course, 'student', ['city' => $city]);
            }
            $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
            $result = $this->call($args + [
                'roleid' => (int) current(get_archetype_roles('student'))->id,
                'affinityrules' => [['source' => 'city', 'mode' => 'balance']],
            ]);

            $text = ($missing === 1)
                ? get_string('rulereportnovalueone', 'local_groupdist')
                : get_string('rulereportnovalue', 'local_groupdist', $missing);
            $report = $result['rulereport'][0];
            $this->assertSame($missing, $report['novalue']);
            $this->assertSame($text, $report['novaluetext']);
            $messages = array_column($result['warnings'], 'message', 'type');
            $a = (object) [
                'count' => $missing,
                'field' => \local_groupdist\local\profilefields::get_label('city', \core\context\course::instance($course->id)),
            ];
            $warning = ($missing === 1)
                ? get_string('warningnovalueone', 'local_groupdist', $a)
                : get_string('warningnovalue', 'local_groupdist', $a);
            $this->assertSame($warning, $messages['novalue']);
            $html = $OUTPUT->render_from_template('local_groupdist/preview_rulereport', ['rules' => $result['rulereport']]);
            $this->assertStringContainsString($text, $html);
        }
    }

    /**
     * Members who take part and already belong to a destination group count in
     * the balance table, the verdict and the cards, as they do in the
     * placement: four from Fortaleza kept in one group and four placed in the
     * other are even. Somebody the role filter leaves out is not counted.
     *
     * Control: with the members of the selected groups ignored, the same
     * course is judged on the participants placed alone, and no note says
     * otherwise.
     *
     * @return void
     */
    public function test_balance_table_counts_the_members_a_group_keeps(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        [$course, $groups, $args] = $this->make_course(2, 0);
        $generator = $this->getDataGenerator();
        foreach (range(1, 8) as $i) {
            $student = $generator->create_and_enrol($course, 'student', ['city' => 'Fortaleza']);
            if ($i <= 4) {
                $generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $student->id]);
            }
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher', ['city' => 'Fortaleza']);
        $generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $teacher->id]);
        $this->setUser($teacher);
        $args += [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'city', 'mode' => 'balance']],
        ];

        $result = $this->call($args + ['ignoregrouped' => false]);
        $report = $result['rulereport'][0];
        $this->assertSame([0, 4], array_column($result['groups'], 'allocated'));
        $this->assertSame([4, 4], array_map(fn(array $row): int => $row['cells'][0]['count'], $report['table']['rows']));
        $this->assertSame([8], array_column($report['table']['overall'], 'count'));
        $this->assertSame(get_string('balanceverdictwithin', 'local_groupdist', 1), $report['table']['verdict']);
        $this->assertTrue($report['table']['verdictok']);
        $this->assertSame([true, true], array_map(fn(array $group): bool => $group['rules'][0]['ok'], $result['groups']));
        $note = get_string('rulereportkept', 'local_groupdist', 4);
        $this->assertSame($note, $report['kepttext']);
        $html = $OUTPUT->render_from_template('local_groupdist/preview_rulereport', ['rules' => $result['rulereport']]);
        $this->assertStringContainsString($note, $html);

        $report = $this->call($args + ['ignoregrouped' => true])['rulereport'][0];
        $this->assertSame([4], array_column($report['table']['overall'], 'count'));
        $this->assertSame('', $report['kepttext']);
        $html = $OUTPUT->render_from_template('local_groupdist/preview_rulereport', ['rules' => [$report]]);
        $this->assertStringNotContainsString('local-groupdist-keptnote', $html);
    }

    /**
     * A group whose kept members put it off the balance is flagged although
     * the participants placed are even, and the note reads the singular for
     * one kept member; one without a value is in the "No value" count.
     *
     * @return void
     */
    public function test_balance_table_flags_what_kept_members_unbalance(): void {
        $this->resetAfterTest();
        [$course, $groups, $args] = $this->make_course(2, 0);
        $generator = $this->getDataGenerator();
        foreach (array_merge(array_fill(0, 5, 'Fortaleza'), ['']) as $city) {
            $student = $generator->create_and_enrol($course, 'student', ['city' => $city]);
            $generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $student->id]);
        }
        $generator->create_and_enrol($course, 'student', ['city' => 'Fortaleza']);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        $args += [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'city', 'mode' => 'balance']],
            'ignoregrouped' => false,
        ];

        $report = $this->call($args)['rulereport'][0];
        $this->assertSame([5, 1], array_map(fn(array $row): int => $row['cells'][0]['count'], $report['table']['rows']));
        $this->assertSame(get_string('balanceverdictoff', 'local_groupdist', 2), $report['table']['verdict']);
        $this->assertSame([6, 1], array_column($report['table']['overall'], 'count'));
        $this->assertSame(1, $report['novalue']);
        $this->assertSame(get_string('rulereportnovalueone', 'local_groupdist'), $report['novaluetext']);

        // One member kept alone reads the singular.
        [$course, $groups, $other] = $this->make_course(2, 0);
        $student = $generator->create_and_enrol($course, 'student', ['city' => 'Fortaleza']);
        $generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $student->id]);
        $generator->create_and_enrol($course, 'student', ['city' => 'Fortaleza']);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        $report = $this->call($other + $args)['rulereport'][0];
        $this->assertSame(get_string('rulereportkeptone', 'local_groupdist'), $report['kepttext']);
    }

    /**
     * When the seats run out, the count beside a rule, its table and its
     * warning speak of the same people without a value: those who got a group.
     * The warning says they "were allocated", and whoever was not is in the
     * warning about the seats. A member a group keeps is in the rule's figures
     * and not in the warning, which is of the participants being placed.
     *
     * Control: with the seats ignored, the same course counts all of them.
     *
     * @return void
     */
    public function test_the_counts_without_a_value_agree_when_the_seats_run_out(): void {
        $this->resetAfterTest();
        // The core handler saves only fields the current user can edit.
        $this->setAdminUser();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        [$course, $groups, $args] = $this->make_course(2, 0);
        $generator = $this->getDataGenerator();
        foreach ($groups as $group) {
            group_handler::create()->instance_form_save((object) [
                'id' => $group->id,
                'customfield_' . fields::SHORTNAME_SEATS => 2,
            ]);
        }
        foreach (['Fortaleza', '', '', '', ''] as $city) {
            $generator->create_and_enrol($course, 'student', ['city' => $city]);
        }
        $kept = $generator->create_and_enrol($course, 'student', ['city' => '']);
        $generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $kept->id]);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        $args += [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'city', 'mode' => 'balance']],
            'ignoregrouped' => false,
        ];

        foreach ([[true, 2, 2], [false, 0, 4]] as [$useseats, $unassigned, $placed]) {
            $result = $this->call($args + ['useseats' => $useseats]);
            $this->assertSame($unassigned, $result['totals']['unassigned']);
            $report = $result['rulereport'][0];
            $last = array_key_last($report['table']['columns']);
            $this->assertSame(get_string('balancenovalue', 'local_groupdist'), $report['table']['columns'][$last]['value']);
            $this->assertSame($placed + 1, $report['table']['overall'][$last]['count']);
            $this->assertSame($placed + 1, $report['novalue']);
            $this->assertSame(get_string('rulereportnovalue', 'local_groupdist', $placed + 1), $report['novaluetext']);
            $messages = array_column($result['warnings'], 'message', 'type');
            $this->assertSame(
                get_string('warningnovalue', 'local_groupdist', (object) ['count' => $placed, 'field' => $report['label']]),
                $messages['novalue']
            );
        }
    }

    /**
     * The grade table counts the members a group keeps in its averages, as the
     * placement does, and the no-grade count includes them.
     *
     * Control: with the members of the selected groups ignored, the averages
     * are those of the participants placed.
     *
     * @return void
     */
    public function test_grade_table_counts_the_members_a_group_keeps(): void {
        $this->resetAfterTest();
        [$course, $args, , $teacher, $students] = $this->make_graded_course([90, 80, null, 40, 50]);
        $groupid = (int) explode(',', $args['groupids'])[0];
        foreach (array_slice($students, 0, 3) as $userid) {
            $this->getDataGenerator()->create_group_member(['groupid' => $groupid, 'userid' => $userid]);
        }
        $this->setUser($teacher);

        $report = $this->call($args + ['ignoregrouped' => false])['rulereport'][0];
        $this->assertSame([2, 2], array_column($report['grade']['rows'], 'counted'));
        $this->assertSame([format_float(85, 1), format_float(45, 1)], array_column($report['grade']['rows'], 'average'));
        $this->assertSame(format_float(65, 1), $report['grade']['overall']['average']);
        $this->assertSame(
            get_string('gradecountedof', 'local_groupdist', (object) ['counted' => 4, 'total' => 5]),
            $report['grade']['overall']['counted']
        );
        $this->assertSame(1, $report['novalue']);
        $this->assertSame(get_string('rulereportkept', 'local_groupdist', 3), $report['kepttext']);

        $report = $this->call($args + ['ignoregrouped' => true])['rulereport'][0];
        $this->assertSame(format_float(45, 1), $report['grade']['overall']['average']);
        $this->assertSame(0, $report['novalue']);
        $this->assertSame('', $report['kepttext']);
    }

    /**
     * A participant's own text cannot break the preview of everybody: a city
     * holding the control character the allocator joins values with is a value
     * like any other.
     *
     * @return void
     */
    public function test_a_control_character_in_a_value_does_not_break_the_preview(): void {
        $this->resetAfterTest();
        [$course, , $args] = $this->make_course(1, 0);
        foreach (["A\x1FB", "A\x1FB", 'Recife'] as $city) {
            $student = $this->getDataGenerator()->create_and_enrol($course, 'student', ['city' => $city]);
            $this->assertSame($city, \core_user::get_user($student->id)->city, 'The value is stored as typed');
        }
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'city', 'mode' => 'together']],
        ]);
        $this->assertSame(3, $result['totals']['memberships']);
        $this->assertSame([2], array_column($result['rulereport'][0]['entries'], 'count'));
    }

    /**
     * A keep-apart rule is judged with the members a group keeps, as the
     * placement judges it: each participant this run adds beside a holder of
     * the same value repeats it, and two members who were already together
     * repeat nothing.
     *
     * Control: with the members of the selected groups ignored, the same
     * placement repeats the value once.
     *
     * @return void
     */
    public function test_keep_apart_counts_the_members_a_group_keeps(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $rule = [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'city', 'mode' => 'apart']],
        ];

        // One kept, two placed beside them.
        [$course, $groups, $args] = $this->make_course(1, 0);
        foreach (range(1, 3) as $i) {
            $student = $generator->create_and_enrol($course, 'student', ['city' => 'Fortaleza']);
            if ($i === 1) {
                $generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $student->id]);
            }
        }
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        foreach ([[false, 2, 3, 1], [true, 1, 2, 0]] as [$ignored, $repeats, $holders, $kept]) {
            $result = $this->call($args + $rule + ['ignoregrouped' => $ignored]);
            $this->assertSame(2, $result['groups'][0]['allocated']);
            $this->assertFalse($result['groups'][0]['rules'][0]['ok']);
            $this->assertSame(
                get_string('rulestatusrepeats', 'local_groupdist', $repeats),
                $result['groups'][0]['rules'][0]['text']
            );
            $report = $result['rulereport'][0];
            $this->assertSame([$holders], array_column($report['entries'], 'count'));
            $this->assertSame(
                get_string('rulereportviolations', 'local_groupdist', $repeats),
                $report['entries'][0]['flagtext']
            );
            $this->assertSame($kept ? get_string('rulereportkeptone', 'local_groupdist') : '', $report['kepttext']);
        }

        // Two who were already together, and one placed elsewhere.
        [$course, $groups, $args] = $this->make_course(2, 0);
        foreach (['Fortaleza', 'Fortaleza'] as $city) {
            $student = $generator->create_and_enrol($course, 'student', ['city' => $city]);
            $generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $student->id]);
        }
        $generator->create_and_enrol($course, 'student', ['city' => 'Fortaleza']);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        $result = $this->call($args + $rule + ['ignoregrouped' => false]);
        $this->assertSame([0, 1], array_column($result['groups'], 'allocated'));
        $this->assertSame([true, true], array_map(fn(array $group): bool => $group['rules'][0]['ok'], $result['groups']));
        $this->assertSame(['', ''], array_map(fn(array $group): string => $group['rules'][0]['text'], $result['groups']));
        $report = $result['rulereport'][0];
        $this->assertSame([3], array_column($report['entries'], 'count'));
        $this->assertSame('', $report['entries'][0]['flagtext']);
    }

    /**
     * A keep-together rule is judged with the members a group keeps: the group
     * holds every value found in it, a value kept in two groups is split, and
     * one person who is in both groups is one holder, not a split pair.
     *
     * Control: with the members of the selected groups ignored, the group shows
     * the placed value alone.
     *
     * @return void
     */
    public function test_keep_together_counts_the_members_a_group_keeps(): void {
        $this->resetAfterTest();
        [$course, $groups, $args] = $this->make_course(2, 0);
        $generator = $this->getDataGenerator();
        $names = array_map(fn(\stdClass $group): string => $group->name, $groups);
        foreach (
            [
                ['Fortaleza', [0]],
                ['Recife', [0]],
                ['Recife', [1]],
                ['Natal', [0, 1]],
                ['', [0]],
                ['Fortaleza', []],
            ] as [$city, $in]
        ) {
            $student = $generator->create_and_enrol($course, 'student', ['city' => $city]);
            foreach ($in as $index) {
                $generator->create_group_member(['groupid' => $groups[$index]->id, 'userid' => $student->id]);
            }
        }
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        $args += [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'affinityrules' => [['source' => 'city', 'mode' => 'together']],
        ];

        $result = $this->call($args + ['ignoregrouped' => false]);
        $this->assertSame([1, 0], array_column($result['groups'], 'allocated'), 'The kept member pulls the other');
        $this->assertFalse($result['groups'][0]['rules'][0]['ok']);
        $this->assertSame(get_string('rulestatusvalues', 'local_groupdist', 3), $result['groups'][0]['rules'][0]['text']);
        $report = $result['rulereport'][0];
        $this->assertSame(['Fortaleza', 'Recife'], array_column($report['entries'], 'value'));
        $this->assertSame([2, 2], array_column($report['entries'], 'count'));
        $this->assertSame([$names[0], implode(', ', $names)], array_column($report['entries'], 'groups'));
        $this->assertSame(
            ['', get_string('rulereportsplit', 'local_groupdist', 2)],
            array_column($report['entries'], 'flagtext')
        );
        $this->assertSame(1, $report['novalue']);
        $this->assertSame(get_string('rulereportkept', 'local_groupdist', 5), $report['kepttext']);

        $result = $this->call($args + ['ignoregrouped' => true]);
        $placed = array_values(array_filter($result['groups'], fn(array $group): bool => $group['allocated'] === 1));
        $this->assertTrue($placed[0]['rules'][0]['ok']);
        $this->assertSame('Fortaleza', $placed[0]['rules'][0]['text']);
        $this->assertSame([], $result['rulereport'][0]['entries']);
        $this->assertSame('', $result['rulereport'][0]['kepttext']);
    }

    /**
     * A split cluster is named by what each rule's source shows, the country's
     * name and the group's, never by the stored code or flag.
     *
     * @return void
     */
    public function test_split_warning_words_each_value_as_its_source_does(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        [$course, $groups, $args] = $this->make_course(2, 0);
        $generator = $this->getDataGenerator();
        foreach ($groups as $group) {
            group_handler::create()->instance_form_save((object) [
                'id' => $group->id,
                'customfield_' . fields::SHORTNAME_SEATS => 1,
            ]);
        }
        $source = $generator->create_group(['courseid' => $course->id, 'name' => 'Morning & noon']);
        for ($i = 0; $i < 2; $i++) {
            $student = $generator->create_and_enrol($course, 'student', ['country' => 'BR']);
            $generator->create_group_member(['groupid' => $source->id, 'userid' => $student->id]);
        }
        $result = $this->call($args + [
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'useseats' => true,
            'affinityrules' => [
                ['source' => 'group_' . $source->id, 'mode' => 'together'],
                ['source' => 'country', 'mode' => 'together'],
            ],
        ]);

        $messages = array_column($result['warnings'], 'message', 'type');
        $this->assertSame(get_string('warningsplit', 'local_groupdist', (object) [
            'value' => $this->group_badge($result) . ' / ' . get_string('BR', 'countries'),
            'count' => 2,
        ]), $messages['affinitysplit']);
        $this->assertStringContainsString('Morning & noon', $messages['affinitysplit']);
    }

    /**
     * How the preview words a membership value: the first badge of the first member.
     *
     * @param array $result The preview's response.
     * @return string The badge.
     */
    private function group_badge(array $result): string {
        return $result['groups'][0]['members'][0]['affinities'][0]['value'];
    }
}
