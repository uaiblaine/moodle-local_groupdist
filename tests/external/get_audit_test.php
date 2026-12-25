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
use local_groupdist\local\auditreader;
use local_groupdist\local\distribution;
use local_groupdist\local\options;
use local_groupdist\local\runlog;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Audit report web service tests: windows, search, gates and the allowlist.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\external\audit_ws
 * @covers     \local_groupdist\external\get_audit_members
 * @covers     \local_groupdist\external\get_audit_sections
 */
final class get_audit_test extends \externallib_advanced_testcase {
    /**
     * Seed a run.
     *
     * @param int $usercount How many students take part.
     * @param string $city The city value every student holds.
     * @param array $rules Affinity rules, in the options array shape.
     * @return array [course, teacher, run record].
     */
    private function seed(int $usercount = 3, string $city = 'Recife', array $rules = []): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma A']);
        for ($i = 0; $i < $usercount; $i++) {
            $user = $generator->create_and_enrol($course);
            $user->city = $city;
            user_update_user($user, false);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'affinityrules' => $rules,
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 7,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        return [$course, $teacher, $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST)];
    }

    /**
     * Call the sections function through the full external stack.
     *
     * @param array $args The request arguments.
     * @return array The cleaned response.
     */
    private function sections(array $args): array {
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('local_groupdist_get_audit_sections', $args);
        $this->assertFalse($response['error'], $response['exception']->message ?? '');
        return external_api::clean_returnvalue(get_audit_sections::execute_returns(), $response['data']);
    }

    /**
     * Call the members function through the full external stack.
     *
     * @param array $args The request arguments.
     * @return array The cleaned response.
     */
    private function members(array $args): array {
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('local_groupdist_get_audit_members', $args);
        $this->assertFalse($response['error'], $response['exception']->message ?? '');
        return external_api::clean_returnvalue(get_audit_members::execute_returns(), $response['data']);
    }

    /**
     * A teacher gets the run's sections, with the paging bar and the counts.
     */
    public function test_sections_payload(): void {
        $this->resetAfterTest();
        [$course, $teacher, $run] = $this->seed(3);

        $this->setUser($teacher);
        $result = $this->sections([
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ]);

        $this->assertSame(1, $result['total']);
        $this->assertSame(3, $result['matchingmembers']);
        $this->assertCount(1, $result['sections']);
        $this->assertSame('Turma A', $result['sections'][0]['name']);
        $this->assertCount(3, $result['sections'][0]['members']);
        // One page of sections: core renders no bar, and that is the answer
        // the client swaps in — the key must still be there to swap.
        $this->assertArrayHasKey('pagingbar', $result);
    }

    /**
     * A section's link to its own page keeps the participant search.
     *
     * The live search replaces the cards with this payload, so a link built
     * without the search opens the whole group, not the matches on screen,
     * when it is followed outside the page's script (a new tab, a copied
     * link). The control is an empty search, which adds nothing.
     */
    public function test_section_links_keep_the_participant_search(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $run] = $this->seed(3);
        $userid = $DB->get_field_select(
            'local_groupdist_run_user',
            'userid',
            'runid = ? AND userid > 0',
            [(int) $run->id],
            IGNORE_MULTIPLE
        );
        $DB->set_field('user', 'firstname', 'Zuleica', ['id' => $userid]);

        $this->setUser($teacher);
        $args = ['runid' => (int) $run->id, 'courseid' => (int) $course->id, 'groupquery' => '', 'page' => 0];
        $searched = $this->sections($args + ['userquery' => ' Zuleica ']);
        $this->assertCount(1, $searched['sections'], 'The search matched no section, so no link was built.');
        $this->assertSame(1, $searched['matchingmembers']);
        $link = new \moodle_url($searched['sections'][0]['moreurl']);
        // The cleaned term, as audit.php's own links carry it.
        $this->assertSame('Zuleica', $link->get_param('uq'));
        $this->assertSame($searched['sections'][0]['id'], (int) $link->get_param('group'));

        $unsearched = $this->sections($args + ['userquery' => '']);
        $this->assertNull((new \moodle_url($unsearched['sections'][0]['moreurl']))->get_param('uq'));
    }

    /**
     * A rule value carrying markup survives the return allowlist.
     *
     * PARAM_TEXT rejects a value it would have to clean, so an unsanitised
     * explanation sentence makes clean_returnvalue throw — the page would
     * render fine and then die on the first search keystroke.
     */
    public function test_markup_in_a_rule_value_survives_the_allowlist(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $run] = $this->seed(
            2,
            'Recife',
            [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]]
        );

        /* The snapshot is where such a value actually comes from: core cleans
           the native user columns on save, but a textarea custom profile field
           legitimately stores markup and the run recorded whatever it held. */
        $DB->execute(
            'UPDATE {local_groupdist_run_user} SET valuesjson = :values WHERE runid = :runid',
            ['values' => json_encode(['<p>Recife</p>']), 'runid' => (int) $run->id]
        );
        $stored = $DB->get_field_sql(
            'SELECT valuesjson FROM {local_groupdist_run_user} WHERE runid = ?',
            [(int) $run->id],
            IGNORE_MULTIPLE
        );
        $this->assertStringContainsString('<p>', $stored, 'The snapshot must really hold markup');

        $this->setUser($teacher);
        $result = $this->sections([
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ]);

        $texts = [];
        foreach ($result['sections'][0]['members'] as $member) {
            $texts = array_merge($texts, array_column($member['why'], 'text'));
        }
        $this->assertNotEmpty($texts);
        $joined = implode(' ', $texts);
        $this->assertStringContainsString('Recife', $joined);
        $this->assertStringNotContainsString('<p>', $joined);
    }

    /**
     * The member window is offset-addressable and reports the section total.
     */
    public function test_member_window(): void {
        $this->resetAfterTest();
        $total = auditreader::MEMBERS_PER_PAGE + 3;
        [$course, $teacher, $run] = $this->seed($total);

        $this->setUser($teacher);
        $sections = $this->sections([
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ]);
        $groupid = $sections['sections'][0]['id'];
        $this->assertTrue($sections['sections'][0]['hasmore']);

        $window = $this->members([
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'groupid' => $groupid,
            'userquery' => '',
            'limitfrom' => auditreader::MEMBERS_PER_PAGE,
        ]);
        $this->assertSame($total, $window['total']);
        $this->assertCount(3, $window['members']);
        $this->assertSame($total, $window['shown']);
    }

    /**
     * The capability is the gate: a student enrolled in the same course, who
     * can reach the context, is refused. The control is the teacher in
     * test_sections_payload(), who receives the payload from the same call.
     */
    public function test_capability_gate(): void {
        $this->resetAfterTest();
        [$course, , $run] = $this->seed(2);
        $student = $this->getDataGenerator()->create_and_enrol($course);

        $this->setUser($student);
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('local_groupdist_get_audit_sections', [
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ]);
        $this->assertTrue($response['error']);
        $this->assertSame('nopermissions', $response['exception']->errorcode);
    }

    /**
     * A grade rule's values reach the audit web services only for a reader who may read grades.
     *
     * A teacher holding the audit capability but not moodle/grade:viewhidden
     * gets the masked value string in both services and no grade digit
     * anywhere; the control is the same teacher with the capability back, who
     * gets the formatted grade from the same calls.
     */
    public function test_grade_rule_is_masked_for_a_reader_without_viewhidden(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/gradelib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $item = $generator->create_grade_item(['courseid' => $course->id, 'itemname' => 'Midterm', 'decimals' => 1]);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma A']);
        $other = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma B']);
        foreach ([87.3, 41.6] as $grade) {
            $user = $generator->create_and_enrol($course);
            $user->lastname = 'Grader';
            user_update_user($user, false);
            $generator->create_grade_grade(['itemid' => $item->id, 'userid' => $user->id, 'grade' => $grade]);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group->id, (int) $other->id],
            'affinityrules' => [['source' => 'grade_' . $item->id, 'mode' => options::AFFINITY_BALANCE]],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 7,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);

        $request = [
            'runid' => $runid,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ];
        $readall = function () use ($request): string {
            $sections = $this->sections($request);
            $text = json_encode($sections);
            foreach ($sections['sections'] as $section) {
                $text .= json_encode($this->members([
                    'runid' => $request['runid'],
                    'courseid' => $request['courseid'],
                    'groupid' => $section['id'],
                    'userquery' => '',
                    'limitfrom' => 0,
                ]));
            }
            return $text;
        };

        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        $this->setUser($teacher);
        assign_capability('moodle/grade:viewhidden', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $masked = $readall();
        foreach ([format_float(87.3, 1), format_float(41.6, 1)] as $grade) {
            $this->assertStringNotContainsString($grade, $masked, $grade);
        }
        $this->assertStringContainsString(get_string('auditmaskedvalue', 'local_groupdist'), $masked);

        // Control: the capability back, the same calls return the grade.
        unassign_capability('moodle/grade:viewhidden', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $shown = $readall();
        $this->assertStringContainsString(format_float(87.3, 1), $shown);
        $this->assertStringContainsString(format_float(41.6, 1), $shown);
    }

    /**
     * A run of another course is refused even when the caller may read the
     * audit log of the course they name.
     *
     * The error code pins the refusal to the run's course check in
     * {@see audit_ws::resolve_run()}, not to any error the call could raise.
     */
    public function test_run_of_another_course_is_refused(): void {
        $this->resetAfterTest();
        [, , $otherrun] = $this->seed(2);
        [$course, $teacher, $ownrun] = $this->seed(2);

        $this->setUser($teacher);
        $args = [
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ];
        // Control: the same caller reads the audit log of the course they name.
        $this->assertSame(1, $this->sections(['runid' => (int) $ownrun->id] + $args)['total']);

        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function(
            'local_groupdist_get_audit_sections',
            ['runid' => (int) $otherrun->id] + $args
        );
        $this->assertTrue($response['error']);
        $this->assertSame('invaliddata', $response['exception']->errorcode);
    }

    /**
     * An unknown group id is rejected rather than answered with an empty
     * window, so a probe cannot walk group ids through this function.
     *
     * The error code and the debug info pin the refusal to the section check
     * in {@see get_audit_members::execute()}: parameter validation raises the
     * same exception class with a different debug info.
     */
    public function test_unknown_group_is_refused(): void {
        $this->resetAfterTest();
        [$course, $teacher, $run] = $this->seed(2);
        $groupid = (int) json_decode($run->groupsjson, true)[0]['id'];
        $args = [
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'limitfrom' => 0,
        ];

        $this->setUser($teacher);
        // Control: a group the run wrote into is answered.
        $this->assertSame(2, $this->members(['groupid' => $groupid] + $args)['total']);

        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function(
            'local_groupdist_get_audit_members',
            ['groupid' => $groupid + 999999] + $args
        );
        $this->assertTrue($response['error']);
        $this->assertSame('invalidparameter', $response['exception']->errorcode);
        $this->assertStringStartsWith('groupid', $response['exception']->debuginfo);
    }

    /**
     * With formatstringstriptags off, the snapshot group name and the stored
     * rule values still reach both services plain
     * ({@see \local_groupdist\local\plaintext::format()}).
     *
     * format_string() then spells a bare "&" as "&amp;" and a bare "<" as
     * "&lt;", which the report's double stashes would show literally. The
     * snapshot is rewritten after the run, as that is where both strings are
     * read from.
     *
     * @return void
     */
    public function test_names_and_values_are_plain_with_formatstringstriptags_off(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $run] = $this->seed(3, 'Recife', [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]]);
        $groups = json_decode($run->groupsjson, true);
        $groups[0]['name'] = 'Turma A & B';
        $DB->set_field('local_groupdist_run', 'groupsjson', json_encode($groups), ['id' => (int) $run->id]);
        $rows = array_values($DB->get_records('local_groupdist_run_user', ['runid' => (int) $run->id], 'id'));
        $this->assertCount(3, $rows);
        foreach (['Manha & Tarde', 'Manha & Tarde', 'Turno <3 anos'] as $i => $value) {
            $DB->set_field('local_groupdist_run_user', 'valuesjson', json_encode([$value]), ['id' => (int) $rows[$i]->id]);
        }
        set_config('formatstringstriptags', 0);

        $label = json_decode($run->rulesjson, true)['rules'][0]['label'];
        $line = function (string $value, int $count) use ($label): string {
            return get_string('auditwhytogether', 'local_groupdist', (object) [
                'index' => 1,
                'label' => $label,
                'value' => $value,
                'count' => $count,
            ]);
        };
        $expected = [$line('Manha & Tarde', 1), $line('Manha & Tarde', 1), $line('Turno < 3 anos', 0)];
        sort($expected);

        $this->setUser($teacher);
        $sections = $this->sections([
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ]);
        $this->assertSame('Turma A & B', $sections['sections'][0]['name']);
        $members = $this->members([
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'groupid' => (int) $groups[0]['id'],
            'userquery' => '',
            'limitfrom' => 0,
        ])['members'];

        foreach ([$sections['sections'][0]['members'], $members] as $window) {
            $this->assertSame(['Turma A & B'], array_values(array_unique(array_column($window, 'groupname'))));
            $texts = [];
            foreach ($window as $member) {
                $texts = array_merge($texts, array_column($member['why'], 'text'));
            }
            sort($texts);
            $this->assertSame($expected, $texts);
        }
    }

    /**
     * With formatstringstriptags off a rule label, recorded in its plain
     * spelling, is not decoded a second time when the log reads it.
     *
     * @return void
     */
    public function test_a_recorded_label_is_not_decoded_again(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $run] = $this->seed(2, 'Recife', [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]]);
        $rules = json_decode($run->rulesjson, true);
        $rules['rules'][0]['label'] = 'Sala &amp; R&D';
        $DB->set_field('local_groupdist_run', 'rulesjson', json_encode($rules), ['id' => (int) $run->id]);
        set_config('formatstringstriptags', 0);
        \core\di::reset_container();

        $this->setUser($teacher);
        $sections = $this->sections([
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ]);

        $texts = [];
        foreach ($sections['sections'][0]['members'] as $member) {
            $texts = array_merge($texts, array_column($member['why'], 'text'));
        }
        $this->assertNotEmpty($texts);
        foreach ($texts as $text) {
            $this->assertStringContainsString('Sala &amp; R&D', $text);
        }
    }

    /**
     * Call one audit function and return its error code, or null when it answers.
     *
     * @param string $function The function name.
     * @param array $args The request arguments.
     * @return string|null The exception's error code.
     */
    private function refusal(string $function, array $args): ?string {
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function($function, $args);
        return $response['error'] ? $response['exception']->errorcode : null;
    }

    /**
     * Both services refuse a teacher without moodle/site:accessallgroups in a
     * separate-groups course, like a missing capability; the control is the
     * same teacher with the capability back.
     *
     * @return void
     */
    public function test_separate_groups_needs_accessallgroups(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $run] = $this->seed(2);
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $course->id]);
        rebuild_course_cache($course->id, true);
        $context = \core\context\course::instance($course->id);
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $groupid = (int) json_decode($run->groupsjson, true)[0]['id'];
        $sections = [
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ];
        $members = [
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'groupid' => $groupid,
            'userquery' => '',
            'limitfrom' => 0,
        ];

        $this->setUser($teacher);
        $this->assertTrue(has_capability('local/groupdist:viewauditlog', $context));
        $this->assertSame('nopermissions', $this->refusal('local_groupdist_get_audit_sections', $sections));
        $this->assertSame('nopermissions', $this->refusal('local_groupdist_get_audit_members', $members));

        unassign_capability('moodle/site:accessallgroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertNull($this->refusal('local_groupdist_get_audit_sections', $sections));
        $this->assertNull($this->refusal('local_groupdist_get_audit_members', $members));
    }

    /**
     * A run id that does not exist reads like a run of another course, so no
     * caller can tell run ids apart; the control is the course's own run.
     *
     * @return void
     */
    public function test_a_missing_run_reads_like_a_foreign_one(): void {
        $this->resetAfterTest();
        [, , $otherrun] = $this->seed(2);
        [$course, $teacher, $ownrun] = $this->seed(2);
        $args = ['courseid' => (int) $course->id, 'userquery' => '', 'groupquery' => '', 'page' => 0];

        $this->setUser($teacher);
        $this->assertNull($this->refusal('local_groupdist_get_audit_sections', ['runid' => (int) $ownrun->id] + $args));
        $foreign = $this->refusal('local_groupdist_get_audit_sections', ['runid' => (int) $otherrun->id] + $args);
        $missing = $this->refusal('local_groupdist_get_audit_sections', ['runid' => (int) $otherrun->id + 100000] + $args);
        $this->assertSame('invaliddata', $foreign);
        $this->assertSame($foreign, $missing);
    }

    /**
     * A destination the caller may not see is in neither service: the
     * sections leave it out, and its id is refused like an id the run never
     * had. The control is the same caller with viewhiddengroups.
     *
     * @return void
     */
    public function test_a_hidden_destination_is_in_neither_service(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $open = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma aberta']);
        $hidden = $generator->create_group([
            'courseid' => $course->id,
            'name' => 'Turma oculta',
            'visibility' => GROUPS_VISIBILITY_NONE,
        ]);
        for ($i = 0; $i < 4; $i++) {
            $generator->create_and_enrol($course);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setAdminUser();
        $runid = runlog::create(distribution::build(options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $open->id, (int) $hidden->id],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 7,
        ]), $context), (int) get_admin()->id, $context);
        $this->assertSame(2, $DB->count_records('local_groupdist_run_user', ['runid' => $runid, 'groupid' => $hidden->id]));

        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($teacher);
        $request = ['runid' => $runid, 'courseid' => (int) $course->id, 'userquery' => '', 'groupquery' => '', 'page' => 0];
        $result = $this->sections($request);
        $this->assertSame([(int) $open->id], array_column($result['sections'], 'id'));
        $this->assertSame(2, $result['matchingmembers']);
        $this->assertStringNotContainsString('Turma oculta', json_encode($result));
        $members = [
            'runid' => $runid,
            'courseid' => (int) $course->id,
            'groupid' => (int) $hidden->id,
            'userquery' => '',
            'limitfrom' => 0,
        ];
        $this->assertSame('invalidparameter', $this->refusal('local_groupdist_get_audit_members', $members));

        unassign_capability('moodle/course:viewhiddengroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame(4, $this->sections($request)['matchingmembers']);
        $this->assertSame(2, $this->members($members)['total']);
    }

    /**
     * A recorded rule label carrying markup reaches the PARAM_TEXT lines
     * plain, so the allowlist does not throw on it.
     *
     * @return void
     */
    public function test_markup_in_a_rule_label_survives_the_allowlist(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $teacher, $run] = $this->seed(2, 'Recife', [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]]);
        $rules = json_decode($run->rulesjson, true);
        $rules['rules'][0]['label'] = '<b>Cidade</b> & bairro';
        $DB->set_field('local_groupdist_run', 'rulesjson', json_encode($rules), ['id' => (int) $run->id]);

        $this->setUser($teacher);
        $result = $this->sections([
            'runid' => (int) $run->id,
            'courseid' => (int) $course->id,
            'userquery' => '',
            'groupquery' => '',
            'page' => 0,
        ]);
        $texts = implode(' ', array_column($result['sections'][0]['members'][0]['why'], 'text'));
        $this->assertStringContainsString('Cidade & bairro', $texts);
        $this->assertStringNotContainsString('<b>', $texts);
    }
}
