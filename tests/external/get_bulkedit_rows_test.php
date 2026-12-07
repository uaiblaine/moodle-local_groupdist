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
use local_groupdist\local\bulkedit_columns;
use local_groupdist\local\fields;
use local_groupdist\output\bulkedit_page;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Bulk edit rows web service tests: the refusals first, each with its control.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\external\get_bulkedit_rows
 * @covers     \local_groupdist\output\bulkedit_page
 */
final class get_bulkedit_rows_test extends \externallib_advanced_testcase {
    /**
     * A course with groups, the provisioned fields and an editing teacher.
     *
     * @param array $names The groups' names.
     * @return array [course, groups (list), teacher].
     */
    private function make_course(array $names = ['Group A', 'Group B']): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $groups = [];
        foreach ($names as $name) {
            $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        return [$course, $groups, $teacher];
    }

    /**
     * Call the function through the full external stack.
     *
     * @param int $courseid The course id.
     * @param string $scope The scope.
     * @param array $groupids The ids.
     * @return array The raw response.
     */
    private function call(int $courseid, string $scope, array $groupids = []): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function(
            'local_groupdist_get_bulkedit_rows',
            ['courseid' => $courseid, 'scope' => $scope, 'groupids' => $groupids]
        );
    }

    /**
     * The group ids of a successful response, in its order.
     *
     * @param array $response The raw response.
     * @return int[] The ids.
     */
    private function ids(array $response): array {
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? ''));
        return array_map(fn(array $row): int => (int) $row['groupid'], $response['data']['rows']);
    }

    /**
     * Assert a refusal as invalid parameters, with its reason.
     *
     * @param array $response The raw response.
     * @param string $reason Part of the debug info.
     * @return void
     */
    private function assert_invalid_parameter(array $response, string $reason): void {
        $this->assertTrue($response['error']);
        $this->assertSame('invalidparameter', $response['exception']->errorcode);
        $this->assertStringContainsString($reason, $response['exception']->debuginfo ?? '');
    }

    /**
     * A posted id of another course's group is dropped; the course's own is
     * returned (control).
     *
     * Changes that must make it fail: building the selected scope from the posted ids
     * instead of intersecting them with the destination groups.
     *
     * @return void
     */
    public function test_a_foreign_group_id_is_dropped(): void {
        $this->resetAfterTest();
        [$course, $groups, $teacher] = $this->make_course();
        $other = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_group(['courseid' => $other->id]);
        $this->setUser($teacher);

        $ids = $this->ids($this->call((int) $course->id, 'selected', [(int) $foreign->id, (int) $groups[1]->id]));
        $this->assertSame([(int) $groups[1]->id], $ids);
    }

    /**
     * A hidden group is dropped for a teacher without viewhiddengroups, in both
     * scopes and on a cold cache; a holder of it gets it (control).
     *
     * @return void
     */
    public function test_a_hidden_group_is_dropped(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $groups, $teacher] = $this->make_course();
        $hidden = $this->getDataGenerator()->create_group([
            'courseid' => $course->id,
            'name' => 'Group C',
            'visibility' => GROUPS_VISIBILITY_NONE,
        ]);
        $context = \core\context\course::instance($course->id);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $roleid, $context->id, true);
        $this->setUser($teacher);

        \cache_helper::purge_by_definition('core', 'coursehiddengroups');
        $selected = $this->ids($this->call((int) $course->id, 'selected', [(int) $hidden->id, (int) $groups[0]->id]));
        $this->assertSame([(int) $groups[0]->id], $selected);
        \cache_helper::purge_by_definition('core', 'coursehiddengroups');
        $all = $this->ids($this->call((int) $course->id, 'all'));
        $this->assertSame([(int) $groups[0]->id, (int) $groups[1]->id], $all);

        // Control: a viewhiddengroups holder gets the hidden group in both scopes.
        $this->setAdminUser();
        $this->assertContains((int) $hidden->id, $this->ids($this->call((int) $course->id, 'selected', [(int) $hidden->id])));
        $this->assertContains((int) $hidden->id, $this->ids($this->call((int) $course->id, 'all')));
    }

    /**
     * A teacher without moodle/course:managegroups is refused; with it, the
     * same call answers (control).
     *
     * @return void
     */
    public function test_a_teacher_without_managegroups_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $groups, $teacher] = $this->make_course();
        $this->setUser($teacher);
        $this->assertCount(2, $this->ids($this->call((int) $course->id, 'all')));

        $context = \core\context\course::instance($course->id);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:managegroups', CAP_PROHIBIT, $roleid, $context->id, true);
        $response = $this->call((int) $course->id, 'selected', [(int) $groups[0]->id]);
        $this->assertTrue($response['error']);
        $this->assertSame('nopermissions', $response['exception']->errorcode);
    }

    /**
     * The enrolment key travels only while the stored choice shows its column.
     *
     * Changes that must make it fail: loading the keys whatever the stored choice.
     *
     * @return void
     */
    public function test_the_key_travels_only_while_its_column_is_stored_as_shown(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course] = $this->make_course([]);
        $key = 'Secret-Key-91!';
        $this->getDataGenerator()->create_group(['courseid' => $course->id, 'enrolmentkey' => $key]);

        set_user_preference(bulkedit_columns::PREFERENCE, 'name,members;*');
        $response = $this->call((int) $course->id, 'all');
        $this->assertFalse($response['error']);
        $this->assertStringNotContainsString($key, json_encode($response['data']));

        // Control: with the column stored as shown, the key is the editor's value.
        set_user_preference(bulkedit_columns::PREFERENCE, 'name,members,enrolmentkey;*');
        $response = $this->call((int) $course->id, 'all');
        $cells = array_column($response['data']['rows'][0]['cells'], null, 'key');
        $this->assertSame($key, $cells['enrolmentkey']['value']);
        $this->assertTrue($cells['enrolmentkey']['ispasswordinput']);
    }

    /**
     * A password-type text field's value travels only while the stored choice
     * shows its column, as the enrolment key does: not under the default
     * columns, which leave such a field out, nor under a choice that hides it.
     * A plain text field beside it travels under the same calls (control), and
     * so does the password once its column is stored as shown.
     *
     * Changes that must make it fail: filling a password cell whatever the
     * stored choice, or putting password fields back in the default columns.
     *
     * @return void
     */
    public function test_a_password_field_travels_only_while_its_column_is_stored_as_shown(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $groups] = $this->make_course(['Group A']);
        $cfgenerator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $cfgenerator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        $pin = $cfgenerator->create_field([
            'categoryid' => $category->get('id'),
            'type' => 'text',
            'shortname' => 'pin',
            'configdata' => ['ispassword' => 1, 'maxlength' => 255],
        ]);
        $room = $cfgenerator->create_field([
            'categoryid' => $category->get('id'),
            'type' => 'text',
            'shortname' => 'room',
            'configdata' => ['ispassword' => 0, 'maxlength' => 255],
        ]);
        group_handler::create()->instance_form_save((object) [
            'id' => $groups[0]->id,
            'customfield_pin' => 'Pin-Secret-73',
            'customfield_room' => 'Room-Plain-41',
        ]);
        $pinkey = bulkedit_columns::field_key((int) $pin->get('id'));
        $roomkey = bulkedit_columns::field_key((int) $room->get('id'));
        $cells = function (array $response): array {
            $this->assertFalse($response['error'], json_encode($response['exception'] ?? ''));
            return array_column($response['data']['rows'][0]['cells'], null, 'key');
        };

        // The default columns: the plain field travels, the password does not.
        unset_user_preference(bulkedit_columns::PREFERENCE);
        $response = $this->call((int) $course->id, 'all');
        $this->assertStringNotContainsString('Pin-Secret-73', json_encode($response['data']));
        $this->assertSame('Room-Plain-41', $cells($response)[$roomkey]['value']);
        $this->assertTrue($cells($response)[$pinkey]['withheld']);

        // A choice that hides it, with the field known.
        set_user_preference(bulkedit_columns::PREFERENCE, 'members,' . $roomkey . ';*');
        $response = $this->call((int) $course->id, 'all');
        $this->assertStringNotContainsString('Pin-Secret-73', json_encode($response['data']));
        $this->assertSame('Room-Plain-41', $cells($response)[$roomkey]['value']);

        // Control: with the column stored as shown, the password is the editor's value.
        set_user_preference(bulkedit_columns::PREFERENCE, 'members,' . $roomkey . ',' . $pinkey . ';*');
        $response = $this->call((int) $course->id, 'all');
        $this->assertSame('Pin-Secret-73', $cells($response)[$pinkey]['value']);
        $this->assertFalse($cells($response)[$pinkey]['withheld']);
    }

    /**
     * An unknown scope is refused before anything is read; both known ones answer (control).
     *
     * Changes that must make it fail: dropping the scope allowlist (an unknown scope then reads as "selected").
     *
     * @return void
     */
    public function test_an_unknown_scope_is_refused(): void {
        $this->resetAfterTest();
        [$course, $groups, $teacher] = $this->make_course();
        $this->setUser($teacher);

        $this->assert_invalid_parameter($this->call((int) $course->id, 'everything', [(int) $groups[0]->id]), 'Unknown scope');
        $this->assertCount(1, $this->ids($this->call((int) $course->id, 'selected', [(int) $groups[0]->id])));
        $this->assertCount(2, $this->ids($this->call((int) $course->id, 'all')));
    }

    /**
     * More ids than the cap are refused; exactly the cap is accepted (control).
     *
     * Changes that must make it fail: dropping the cap check.
     *
     * @return void
     */
    public function test_too_many_ids_are_refused(): void {
        $this->resetAfterTest();
        [$course, $groups, $teacher] = $this->make_course();
        $this->setUser($teacher);
        $ids = range(1, bulkedit_page::MAX_GROUPIDS + 1);

        $this->assert_invalid_parameter($this->call((int) $course->id, 'selected', $ids), 'Too many groups in one call');
        $exactly = array_slice($ids, 0, bulkedit_page::MAX_GROUPIDS - 1);
        $exactly[] = (int) $groups[0]->id;
        $this->assertContains((int) $groups[0]->id, $this->ids($this->call((int) $course->id, 'selected', $exactly)));
    }

    /**
     * The rows come in natural name order: "Group 2" before "Group 10", ties by id.
     *
     * Changes that must make it fail: sorting with strcmp().
     *
     * @return void
     */
    public function test_the_rows_are_in_natural_order(): void {
        $this->resetAfterTest();
        [$course, $groups, $teacher] = $this->make_course(['Group 10', 'Group 2', 'Group 1', 'Group 2']);
        $this->setUser($teacher);

        $ids = $this->ids($this->call((int) $course->id, 'all'));
        $this->assertSame(
            [(int) $groups[2]->id, (int) $groups[1]->id, (int) $groups[3]->id, (int) $groups[0]->id],
            $ids
        );
    }

    /**
     * Fill a course with groups: seats, a member, a grouping each.
     *
     * @param \stdClass $course The course.
     * @param int $count How many groups.
     * @return void
     */
    private function populate(\stdClass $course, int $count): void {
        $generator = $this->getDataGenerator();
        $user = $generator->create_and_enrol($course);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        for ($i = 1; $i <= $count; $i++) {
            $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Team ' . $i]);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
            group_handler::create()->instance_form_save((object) [
                'id' => $group->id,
                'customfield_' . fields::SHORTNAME_SEATS => $i,
            ]);
        }
    }

    /**
     * The reads do not grow with the groups: 3 and 30 groups cost the same
     * number of queries, every column shown.
     *
     * @return void
     */
    public function test_the_reads_do_not_grow_with_the_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$small] = $this->make_course([]);
        [$large] = $this->make_course([]);
        $this->populate($small, 3);
        $this->populate($large, 30);
        $catalogue = bulkedit_columns::catalogue(\core\context\course::instance($small->id));
        set_user_preference(bulkedit_columns::PREFERENCE, implode(',', array_column($catalogue, 'key')) . ';*');

        $reads = [];
        foreach ([$small, $large, $small, $large] as $index => $course) {
            $before = $DB->perf_get_reads();
            $rows = get_bulkedit_rows::execute((int) $course->id, 'all', []);
            $reads[$index] = $DB->perf_get_reads() - $before;
            $this->assertCount($course === $small ? 3 : 30, $rows['rows']);
        }
        // The first two calls warm the caches; the warm ones must cost the same.
        $this->assertSame($reads[2], $reads[3], json_encode($reads));
    }

    /**
     * The key sets of a builder value and the payload's, recursively.
     *
     * @param mixed $built The builder's value.
     * @param mixed $sent The payload's value.
     * @param string $path Where in the row.
     * @return void
     */
    private function assert_same_keys($built, $sent, string $path): void {
        if (!is_array($built)) {
            return;
        }
        $this->assertIsArray($sent, $path);
        $this->assertEqualsCanonicalizing(array_keys($built), array_keys($sent), $path);
        foreach ($built as $key => $value) {
            $this->assert_same_keys($value, $sent[$key], $path . '/' . $key);
        }
    }

    /**
     * The returns keep every key the builder writes (an allowlist strips a key
     * it lacks), and a row rendered from the payload is the row the builder's
     * context renders, names escaped once.
     *
     * @return void
     */
    public function test_the_payload_is_the_builder_row(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $groups] = $this->make_course(['Ana & <b>Bruno</b>', 'Empty']);
        $generator = $this->getDataGenerator();
        $user = $generator->create_and_enrol($course);
        $generator->create_group_member(['groupid' => $groups[0]->id, 'userid' => $user->id]);
        $grouping = $generator->create_grouping(['courseid' => $course->id, 'name' => 'A & B']);
        $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $groups[0]->id]);
        $cfgenerator = $generator->get_plugin_generator('core_customfield');
        $category = $cfgenerator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        $specs = [
            ['select', 'room', ['options' => "North\nSouth"]],
            ['checkbox', 'lab', []],
            ['text', 'pin', ['ispassword' => 1]],
        ];
        foreach ($specs as [$type, $shortname, $configdata]) {
            $cfgenerator->create_field([
                'categoryid' => $category->get('id'),
                'type' => $type,
                'shortname' => $shortname,
                'configdata' => $configdata,
            ]);
        }
        $context = \core\context\course::instance($course->id);
        $catalogue = bulkedit_columns::catalogue($context);
        set_user_preference(bulkedit_columns::PREFERENCE, implode(',', array_column($catalogue, 'key')) . ';*');
        $shown = bulkedit_columns::read($catalogue)['shown'];

        $built = bulkedit_page::build_rows($context, bulkedit_page::scope_groups($context, 'all', []), $shown);
        $response = $this->call((int) $course->id, 'all');
        $this->assertFalse($response['error']);
        $sent = $response['data']['rows'];
        $this->assertCount(2, $sent);
        foreach ($built as $index => $row) {
            $this->assert_same_keys($row, $sent[$index], 'row ' . $index);
        }

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context($context);
        $renderer = $PAGE->get_renderer('core');
        $html = $renderer->render_from_template('local_groupdist/bulkedit_rows', ['rows' => $sent]);
        $this->assertSame($renderer->render_from_template('local_groupdist/bulkedit_rows', ['rows' => $built]), $html);
        $this->assertStringContainsString('>Ana &amp; Bruno</span>', $html);
        $this->assertStringContainsString('>A &amp; B</span>', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }
}
