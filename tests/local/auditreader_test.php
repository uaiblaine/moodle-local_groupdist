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
 * Paged audit reader: windows, searches and the explanations they carry.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\local\auditreader
 */
final class auditreader_test extends \advanced_testcase {
    /**
     * Seed a run over the given groups and users.
     *
     * @param array $groupnames Names of the groups to distribute into.
     * @param array $users One entry per user: [lastname, city].
     * @param array $rules Affinity rules, in the options array shape.
     * @return array [course, context, run record].
     */
    private function seed(array $groupnames, array $users, array $rules = []): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $groupids = [];
        foreach ($groupnames as $name) {
            $group = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
            $groupids[] = (int) $group->id;
        }
        foreach ($users as [$lastname, $city]) {
            $user = $generator->create_and_enrol($course);
            $user->lastname = $lastname;
            $user->city = $city;
            user_update_user($user, false);
        }

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => $groupids,
            'affinityrules' => $rules,
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        return [$course, $context, $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST)];
    }

    /**
     * A list of [lastname, city] pairs.
     *
     * @param int $count How many.
     * @param string $city The city every one of them holds.
     * @param string $prefix Lastname prefix.
     * @return array The user specs.
     */
    private function users(int $count, string $city = 'Recife', string $prefix = 'Aluno'): array {
        $users = [];
        for ($i = 0; $i < $count; $i++) {
            $users[] = [$prefix . str_pad((string) $i, 2, '0', STR_PAD_LEFT), $city];
        }
        return $users;
    }

    /**
     * Sections are windowed: a run over more groups than fit on a page
     * reports the full total but hands back only one page of them.
     */
    public function test_sections_are_paged(): void {
        $this->resetAfterTest();
        $names = [];
        for ($i = 0; $i < 10; $i++) {
            $names[] = 'Turma ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        }
        [, $context, $run] = $this->seed($names, $this->users(4));
        $reader = new auditreader($run, $context);

        $first = $reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(10, $first['total']);
        $this->assertCount(auditreader::SECTIONS_PER_PAGE, $first['sections']);

        $second = $reader->get_sections('', '', 1, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(10, $second['total']);
        $this->assertCount(10 - auditreader::SECTIONS_PER_PAGE, $second['sections']);
        // The two pages must be disjoint, or paging is showing the same rows.
        $this->assertEmpty(array_intersect(
            array_column($first['sections'], 'id'),
            array_column($second['sections'], 'id')
        ));
    }

    /**
     * A group longer than one card opens with a preview, reports the full
     * count, and serves the remainder a full window at a time.
     *
     * MEMBERS_PREVIEW and MEMBERS_PER_PAGE differ on purpose
     * ({@see auditreader::MEMBERS_PREVIEW}); the first assertion fails if they
     * are made equal.
     */
    public function test_member_window_reports_the_full_total(): void {
        $this->resetAfterTest();
        $this->assertLessThan(
            auditreader::MEMBERS_PER_PAGE,
            auditreader::MEMBERS_PREVIEW,
            'A card is meant to open with less than a full window.'
        );
        $total = auditreader::MEMBERS_PREVIEW + auditreader::MEMBERS_PER_PAGE + 5;
        [, $context, $run] = $this->seed(['Turma unica'], $this->users($total));
        $reader = new auditreader($run, $context);

        $sections = $reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        $section = $sections['sections'][0];
        $this->assertSame($total, $section['membertotal']);
        $this->assertCount(auditreader::MEMBERS_PREVIEW, $section['members']);
        $this->assertTrue($section['hasmore']);

        // What "show more" asks for: a full window from the preview's end.
        $more = $reader->get_members(
            $section['id'],
            '',
            auditreader::MEMBERS_PREVIEW,
            auditreader::MEMBERS_PER_PAGE
        );
        $this->assertSame($total, $more['total']);
        $this->assertCount(auditreader::MEMBERS_PER_PAGE, $more['members']);

        $rest = $reader->get_members(
            $section['id'],
            '',
            auditreader::MEMBERS_PREVIEW + auditreader::MEMBERS_PER_PAGE,
            auditreader::MEMBERS_PER_PAGE
        );
        $this->assertCount(5, $rest['members']);
    }

    /**
     * The outcome badge marks only the outcomes worth painting.
     *
     * "written" is what every row says on a run that worked, so the report
     * suppresses it; the four that need attention stay.
     */
    public function test_only_exceptional_outcomes_are_notable(): void {
        $this->assertFalse(auditreader::outcome_badge(runlog::WRITE_WRITTEN)['notable']);
        $exceptional = [
            runlog::WRITE_FAILED,
            runlog::WRITE_UNASSIGNED,
            runlog::WRITE_SKIPPED,
            runlog::WRITE_PLANNED,
        ];
        foreach ($exceptional as $status) {
            $this->assertTrue(auditreader::outcome_badge($status)['notable'], "status $status");
        }
    }

    /**
     * The keep-together count is a fact about the whole run, not about the
     * window it is read through.
     *
     * The control is the window itself: the second window holds 5 rows, so a
     * page-local computation would claim 4 and this test would fail.
     */
    public function test_together_count_is_runwide_not_windowwide(): void {
        $this->resetAfterTest();
        $total = auditreader::MEMBERS_PER_PAGE + 5;
        [, $context, $run] = $this->seed(
            ['Turma unica'],
            $this->users($total, 'Recife'),
            [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]]
        );
        $reader = new auditreader($run, $context);
        $sections = $reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        $groupid = $sections['sections'][0]['id'];

        $window = $reader->get_members($groupid, '', auditreader::MEMBERS_PER_PAGE, auditreader::MEMBERS_PER_PAGE);
        $this->assertCount(5, $window['members'], 'The window must be smaller than the run for this to prove anything');

        $expected = get_string('auditwhytogether', 'local_groupdist', (object) [
            'index' => 1,
            'label' => get_string('city'),
            'value' => 'Recife',
            'count' => $total - 1,
        ]);
        $texts = array_column($window['members'][0]['why'], 'text');
        $this->assertContains($expected, $texts);
    }

    /**
     * The participant search narrows both the sections listed and the members
     * inside them, and leaves nothing behind when nothing matches.
     */
    public function test_participant_search(): void {
        $this->resetAfterTest();
        $users = $this->users(6, 'Recife', 'Comum');
        $users[] = ['Singularissimo', 'Recife'];
        [, $context, $run] = $this->seed(['Turma A', 'Turma B'], $users);
        $reader = new auditreader($run, $context);

        $all = $reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(2, $all['total']);
        $this->assertSame(7, $all['matchingmembers']);

        $found = $reader->get_sections('', 'Singularissimo', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(1, $found['total'], 'Only the section holding the match may survive');
        $this->assertSame(1, $found['matchingmembers']);
        $this->assertCount(1, $found['sections'][0]['members']);
        $this->assertStringContainsString('Singularissimo', $found['sections'][0]['members'][0]['name']);

        $none = $reader->get_sections('', 'Ninguemcomesse', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(0, $none['total']);
        $this->assertSame([], $none['sections']);
    }

    /**
     * The group search matches the name as it was stored, including a name
     * that format_string() would entity-encode on the way to the screen.
     */
    public function test_group_search_matches_the_stored_name(): void {
        $this->resetAfterTest();
        [, $context, $run] = $this->seed(['R&D', 'Turma B'], $this->users(4));
        $reader = new auditreader($run, $context);

        $match = $reader->get_sections('r&d', '', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(1, $match['total']);

        $other = $reader->get_sections('turma', '', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(1, $other['total']);

        $nothing = $reader->get_sections('zzz', '', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(0, $nothing['total']);
        $this->assertSame(0, $nothing['matchingmembers']);

        /* The participant count describes the sections being listed, not the
           run: the control is the unfiltered read, which must report more. */
        $everything = $reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(4, $everything['matchingmembers']);
        $this->assertLessThan($everything['matchingmembers'], $match['matchingmembers']);
        $this->assertGreaterThan(0, $match['matchingmembers']);
    }

    /**
     * A keep-apart line never names the participant it explains — including in
     * the no-group bucket, where "different group" and "my own group" are the
     * same bucket and self-exclusion is the only thing separating them.
     *
     * The control is the peer: the same line must name the other unassigned
     * participant, so a test that simply found no names would fail.
     */
    public function test_apart_line_excludes_the_participant_itself(): void {
        global $DB;
        $this->resetAfterTest();

        // No groups at all: every candidate lands in the no-group bucket.
        [, $context, $run] = $this->seed(
            [],
            [['Primeiro', 'Recife'], ['Segundo', 'Recife']],
            [['source' => 'city', 'mode' => options::AFFINITY_APART]]
        );
        $rows = $DB->get_records('local_groupdist_run_user', ['runid' => $run->id]);
        $this->assertCount(2, $rows, 'Both candidates must be recorded for this to prove anything');
        foreach ($rows as $row) {
            $this->assertSame(0, (int) $row->groupid);
        }

        $reader = new auditreader($run, $context);
        $window = $reader->get_members(0, '', 0, auditreader::MEMBERS_PER_PAGE);
        $this->assertCount(2, $window['members']);

        foreach ($window['members'] as $member) {
            $lines = implode(' ', array_column($member['why'], 'text'));
            $this->assertStringNotContainsString(
                $member['name'],
                $lines,
                'A participant must never be listed among their own keep-apart peers'
            );
        }
        $first = $window['members'][0];
        $second = $window['members'][1];
        $this->assertStringContainsString(
            $second['name'],
            implode(' ', array_column($first['why'], 'text')),
            'The peer must still be named, or the assertion above passes vacuously'
        );
    }

    /**
     * Every participant with an account still there gets a profile link;
     * a pseudonymised row gets none and renders as removed.
     */
    public function test_profile_links(): void {
        $this->resetAfterTest();
        [$course, $context, $run] = $this->seed(['Turma A'], $this->users(3));
        $reader = new auditreader($run, $context);

        $section = $reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE)['sections'][0];
        foreach ($section['members'] as $member) {
            $this->assertFalse($member['removed']);
            $this->assertStringContainsString('/user/view.php', $member['profileurl']);
            $this->assertStringContainsString('course=' . $course->id, $member['profileurl']);
        }

        global $DB;
        $row = $DB->get_record('local_groupdist_run_user', ['runid' => $run->id], '*', IGNORE_MULTIPLE);
        runlog::pseudonymise_user((int) $row->userid);

        $after = (new auditreader($run, $context))
            ->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE)['sections'][0];
        $removed = array_values(array_filter($after['members'], function (array $member): bool {
            return $member['removed'];
        }));
        $this->assertCount(1, $removed);
        $this->assertSame('', $removed[0]['profileurl']);
        $this->assertSame(get_string('auditremoved', 'local_groupdist'), $removed[0]['name']);
    }

    /**
     * A NONE-visibility destination is left out for a reader who may not see
     * it, and is never reported as deleted to one who may.
     *
     * groups_get_all_groups() is visibility-filtered (and fails open on a cold
     * cache), so the deleted marker reads {groups} directly; whether the reader
     * sees the section at all is the snapshot's recorded visibility.
     */
    public function test_hidden_group_is_left_out_and_not_reported_deleted(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group([
            'courseid' => $course->id,
            'name' => 'Turma reservada',
            'visibility' => GROUPS_VISIBILITY_NONE,
        ]);
        for ($i = 0; $i < 3; $i++) {
            $generator->create_and_enrol($course);
        }

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $this->assertSame(GROUPS_VISIBILITY_NONE, json_decode($run->groupsjson, true)[0]['visibility']);

        // Someone entitled to read the log, but not to see hidden groups.
        $auditor = $generator->create_and_enrol($course, 'editingteacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($auditor);
        $this->assertTrue(has_capability('local/groupdist:viewauditlog', $context));
        $this->assertFalse(has_capability('moodle/course:viewhiddengroups', $context));
        $this->assertTrue($DB->record_exists('groups', ['id' => $group->id]));

        $reader = new auditreader($run, $context);
        $this->assertSame([], $reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE)['sections']);
        $this->assertFalse($reader->has_section((int) $group->id));

        // The same reader allowed to see hidden groups gets the live group, not deleted.
        unassign_capability('moodle/course:viewhiddengroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $sections = (new auditreader($run, $context))
            ->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE)['sections'];
        $this->assertCount(1, $sections);
        $this->assertSame((int) $group->id, $sections[0]['id']);
        $this->assertFalse($sections[0]['deleted']);

        /* Control: the marker still has to fire for a group that really is
           gone, or asserting false above would prove nothing. */
        groups_delete_group($group->id);
        $after = (new auditreader($run, $context))
            ->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE)['sections'];
        $this->assertTrue($after[0]['deleted']);
    }

    /**
     * The run totals a reader sees leave out the participants of groups
     * hidden from them, on the run page and in the run list: otherwise the
     * stored total minus the visible sections would give the hidden groups'
     * size. Control: a reader who may see hidden groups gets the stored totals.
     *
     * @return void
     */
    public function test_totals_leave_out_hidden_groups(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $open = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma aberta']);
        $hidden = $generator->create_group([
            'courseid' => $course->id,
            'name' => 'Turma reservada',
            'visibility' => GROUPS_VISIBILITY_NONE,
        ]);
        for ($i = 0; $i < 6; $i++) {
            $generator->create_and_enrol($course);
        }

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $open->id, (int) $hidden->id],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $inhidden = $DB->count_records('local_groupdist_run_user', ['runid' => $runid, 'groupid' => $hidden->id]);
        $this->assertSame(6, (int) $run->memberstotal);
        $this->assertGreaterThan(0, $inhidden);

        $auditor = $generator->create_and_enrol($course, 'editingteacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($auditor);

        $totals = (new auditreader($run, $context))->get_totals();
        $this->assertSame(6 - $inhidden, $totals['total']);
        $renderer = $PAGE->get_renderer('core');
        $list = (new \local_groupdist\output\audit_list((int) $course->id, 0))->export_for_template($renderer);
        $this->assertSame(6 - $inhidden, $list['runs'][0]['total']);

        // Control: allowed to see hidden groups, the same reader gets the stored totals.
        unassign_capability('moodle/course:viewhiddengroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame(6, (new auditreader($run, $context))->get_totals()['total']);
        $list = (new \local_groupdist\output\audit_list((int) $course->id, 0))->export_for_template($renderer);
        $this->assertSame(6, $list['runs'][0]['total']);
    }

    /**
     * A stored group rule renders its snapshot label, never the raw '1'.
     *
     * The reader keys this on the rule's source kind
     * ({@see ruleset::is_membership_source()}), not on the value, so any stored
     * value of a membership rule shows the label stored at apply time. The
     * control proves the same run renders a real value for a field rule, so a
     * failure is the membership branch and not an empty why-list.
     */
    public function test_group_rule_renders_its_snapshot_label(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $destination = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma 01']);
        $source = $generator->create_group(['courseid' => $course->id, 'name' => 'Lab team 2026.1']);

        foreach (['Alpha', 'Beta', 'Gamma'] as $lastname) {
            $user = $generator->create_and_enrol($course);
            $user->lastname = $lastname;
            $user->city = 'Recife';
            user_update_user($user, false);
            $generator->create_group_member(['groupid' => $source->id, 'userid' => $user->id]);
        }

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $destination->id],
            'affinityrules' => [
                ['source' => 'group_' . $source->id, 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            ],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);

        $reader = new auditreader($run, $context);
        $sections = $reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        $lines = [];
        foreach ($sections['sections'] as $section) {
            foreach ($section['members'] as $member) {
                foreach ($member['why'] as $why) {
                    $lines[] = $why['text'];
                }
            }
        }
        $this->assertNotEmpty($lines, 'No "why here?" lines were built at all.');

        $joined = implode(' | ', $lines);
        $this->assertStringContainsString('Lab team 2026.1', $joined);
        $this->assertStringNotContainsString('"1"', $joined, 'The raw membership flag reached the audit output.');
        // Control: a plain field rule still shows its real value in the same run.
        $this->assertStringContainsString('Recife', $joined);
    }

    /**
     * A checkbox field rule reads Yes in the audit log, never the stored '1'.
     *
     * The run records the checkbox flag in its snapshot and the reader maps
     * the value from it. Changes that must make it fail: not recording the
     * flag, or not mapping on it.
     */
    public function test_checkbox_rule_reads_yes_and_no(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $destination = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma 01']);
        $field = $generator->create_custom_profile_field([
            'shortname' => 'needsaccess',
            'name' => 'Needs accessibility support',
            'datatype' => 'checkbox',
            'visible' => PROFILE_VISIBLE_ALL,
        ]);
        foreach ([1, 1, 0] as $checked) {
            $user = $generator->create_and_enrol($course);
            profile_save_data((object) ['id' => $user->id, 'profile_field_needsaccess' => $checked]);
        }

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $destination->id],
            'affinityrules' => [['source' => 'profile_' . $field->id, 'mode' => options::AFFINITY_TOGETHER]],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $this->assertTrue(json_decode($run->rulesjson, true)['rules'][0]['checkbox']);

        $lines = [];
        $sections = (new auditreader($run, $context))->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        foreach ($sections['sections'] as $section) {
            foreach ($section['members'] as $member) {
                foreach ($member['why'] as $why) {
                    $lines[] = $why['text'];
                }
            }
        }
        $joined = implode(' | ', $lines);
        $this->assertStringContainsString(get_string('yes'), $joined);
        $this->assertStringNotContainsString('"1"', $joined, 'The stored checkbox value reached the audit output.');
    }

    /**
     * A balance rule explains each placement with its group's count and the ideal.
     *
     * The page holds one group of three, but the ideal (7 holders over 3
     * groups) comes from every group of the run: reading only the window's
     * groups would make it 1.0 or 0.7.
     */
    public function test_balance_rule_names_the_count_and_the_ideal(): void {
        $this->resetAfterTest();
        $users = array_merge($this->users(7, 'Fortaleza', 'Fort'), $this->users(2, 'Recife', 'Reci'));
        [, $context, $run] = $this->seed(['Turma 01', 'Turma 02', 'Turma 03'], $users, [
            ['source' => 'city', 'mode' => options::AFFINITY_BALANCE],
        ]);
        $reader = new auditreader($run, $context);
        $label = $reader->get_rule_info()[0]['label'];
        $this->assertTrue($reader->get_rule_info()[0]['balance']);

        $sections = $reader->get_sections('', '', 0, 1);
        $this->assertCount(1, $sections['sections']);
        $members = $sections['sections'][0]['members'];
        $holders = count(array_filter($members, function (array $member): bool {
            return str_contains($member['name'], 'Fort');
        }));
        $this->assertGreaterThan(0, $holders);
        $expected = get_string('auditwhybalance', 'local_groupdist', (object) [
            'index' => 1,
            'label' => $label,
            'value' => 'Fortaleza',
            'count' => $holders,
            'ideal' => format_float(7 / 3, 1),
        ]);
        foreach ($members as $member) {
            if (str_contains($member['name'], 'Fort')) {
                $this->assertSame([$expected], array_column($member['why'], 'text'));
            }
        }
    }

    /**
     * A native identity field is masked for a viewer who may not see it.
     *
     * Department is shown by core only when showuseridentity lists it, so a
     * teacher reading a run ruled on department sees the masked line until
     * the site lists the field; the second reader over the same run is the
     * control that the value is really in the snapshot.
     */
    public function test_identity_field_value_is_masked_for_the_viewer(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma 01']);
        foreach (['Alpha', 'Beta'] as $lastname) {
            $user = $generator->create_and_enrol($course);
            $user->lastname = $lastname;
            $user->department = 'Engenharia';
            user_update_user($user, false);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'affinityrules' => [['source' => 'department', 'mode' => options::AFFINITY_TOGETHER]],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);

        $whylines = static function (auditreader $reader): string {
            $lines = [];
            foreach ($reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE)['sections'] as $section) {
                foreach ($section['members'] as $member) {
                    foreach ($member['why'] as $why) {
                        $lines[] = $why['text'];
                    }
                }
            }
            return implode(' | ', $lines);
        };

        $this->setUser($teacher);
        set_config('showuseridentity', 'email');
        $masked = $whylines(new auditreader($run, $context));
        $this->assertStringNotContainsString('Engenharia', $masked);
        $this->assertStringContainsString(get_string('auditmaskedvalue', 'local_groupdist'), $masked);

        set_config('showuseridentity', 'email,department');
        $this->assertStringContainsString('Engenharia', $whylines(new auditreader($run, $context)));
    }

    /**
     * Seed a run balanced by one manual grade item over two groups.
     *
     * Each student's lastname carries the grade ("G90"; "Gnone" without one),
     * so a test finds a member's line by name.
     *
     * @param array $grades One grade per student, null for none.
     * @return array [course, context, run record, grade item record].
     */
    private function seed_grades(array $grades): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $item = $generator->create_grade_item(['courseid' => $course->id, 'itemname' => 'Midterm', 'decimals' => 1]);
        $groupids = [];
        foreach (['Turma 01', 'Turma 02'] as $name) {
            $groupids[] = (int) $generator->create_group(['courseid' => $course->id, 'name' => $name])->id;
        }
        foreach ($grades as $grade) {
            $user = $generator->create_and_enrol($course);
            $user->lastname = 'G' . ($grade === null ? 'none' : $grade);
            user_update_user($user, false);
            if ($grade !== null) {
                $generator->create_grade_grade(['itemid' => $item->id, 'userid' => $user->id, 'grade' => $grade]);
            }
        }

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => $groupids,
            'affinityrules' => [['source' => 'grade_' . $item->id, 'mode' => options::AFFINITY_BALANCE]],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        return [$course, $context, $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST), $item];
    }

    /**
     * Every why line of a run's first page, keyed by member name.
     *
     * @param auditreader $reader The reader.
     * @return array Member name => list of why texts.
     */
    private function why_by_name(auditreader $reader): array {
        $lines = [];
        foreach ($reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE)['sections'] as $section) {
            foreach ($section['members'] as $member) {
                $lines[$member['name']] = array_column($member['why'], 'text');
            }
        }
        return $lines;
    }

    /**
     * A grade rule explains a placement with the grade, the group's average
     * and the run's overall average, both from every row of the run.
     *
     * 90, 60 and 50 land in Turma 01 (average 66.7), 80, 70 and 40 in Turma 02;
     * overall 65.0. The participant without a grade gets no grade line.
     *
     * @return void
     */
    public function test_grade_rule_names_the_grade_and_both_averages(): void {
        $this->resetAfterTest();
        [, $context, $run] = $this->seed_grades([90, 80, 70, 60, 50, 40, null]);
        $reader = new auditreader($run, $context);
        $info = $reader->get_rule_info()[0];
        $this->assertFalse($info['masked']);
        $this->assertSame(['decimals' => 1, 'scale' => []], json_decode($run->rulesjson, true)['rules'][0]['grade']);

        $lines = [];
        foreach ($this->why_by_name($reader) as $name => $why) {
            $lines[preg_replace('/^.* /', '', $name)] = $why;
        }
        $this->assertSame([get_string('auditwhybalancegrade', 'local_groupdist', (object) [
            'index' => 1,
            'label' => $info['label'],
            'value' => format_float(90, 1),
            'average' => format_float(200 / 3, 1),
            'overall' => format_float(65, 1),
        ])], $lines['G90']);
        $this->assertSame([get_string('auditwhybalancegrade', 'local_groupdist', (object) [
            'index' => 1,
            'label' => $info['label'],
            'value' => format_float(40, 1),
            'average' => format_float(190 / 3, 1),
            'overall' => format_float(65, 1),
        ])], $lines['G40']);
        $this->assertSame([get_string('auditwhynone', 'local_groupdist')], $lines['Gnone']);
    }

    /**
     * A grade rule is masked by the reader's grade capabilities alone.
     *
     * A teacher without viewhidden gets the masked line where the grade would
     * be; with the capability back, the grade shows (control). Deleting the
     * grade item afterwards masks nothing: a later deletion does not hide a
     * recorded run from a reader who may read grades.
     *
     * @return void
     */
    public function test_grade_rule_masking_follows_the_capabilities_only(): void {
        $this->resetAfterTest();
        [$course, $context, $run, $item] = $this->seed_grades([90, 80]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        $this->setUser($teacher);

        assign_capability('moodle/grade:viewhidden', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $masked = implode(' | ', array_merge(...array_values($this->why_by_name(new auditreader($run, $context)))));
        $this->assertStringContainsString(get_string('auditwhymasked', 'local_groupdist', (object) [
            'index' => 1,
            'label' => get_string('gradesourcelabel', 'local_groupdist', 'Midterm'),
        ]), $masked);
        $this->assertStringNotContainsString(format_float(90, 1), $masked);

        unassign_capability('moodle/grade:viewhidden', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $shown = implode(' | ', array_merge(...array_values($this->why_by_name(new auditreader($run, $context)))));
        $this->assertStringContainsString(format_float(90, 1), $shown);

        \grade_item::fetch(['id' => $item->id])->delete();
        $this->assertFalse((new auditreader($run, $context))->get_rule_info()[0]['masked']);
    }

    /**
     * The log's no-grade warning reads in the singular for one participant
     * and in the plural for two.
     *
     * @return void
     */
    public function test_grade_rule_warning_counts_one_in_the_singular(): void {
        $this->resetAfterTest();
        $a = (object) ['count' => 1, 'field' => get_string('gradesourcelabel', 'local_groupdist', 'Midterm')];

        [, $context, $run] = $this->seed_grades([90, 80, null]);
        $messages = array_column((new auditreader($run, $context))->get_warnings(), 'message');
        $this->assertSame([get_string('warningnogradeone', 'local_groupdist', $a)], $messages);

        [, $context, $run] = $this->seed_grades([90, 80, null, null]);
        $a->count = 2;
        $messages = array_column((new auditreader($run, $context))->get_warnings(), 'message');
        $this->assertSame([get_string('warningnograde', 'local_groupdist', $a)], $messages);
    }

    /**
     * The log's no-value warning of a categorical rule reads in the singular
     * for one participant and in the plural for two.
     *
     * @return void
     */
    public function test_value_rule_warning_counts_one_in_the_singular(): void {
        $this->resetAfterTest();
        $rules = [['source' => 'city', 'mode' => options::AFFINITY_BALANCE]];
        foreach ([1, 2] as $missing) {
            $users = array_merge([['Ana', 'Fortaleza'], ['Bia', 'Recife']], array_fill(0, $missing, ['Caio', '']));
            [, $context, $run] = $this->seed(['Turma 01', 'Turma 02'], $users, $rules);
            $reader = new auditreader($run, $context);
            $a = (object) ['count' => $missing, 'field' => $reader->get_rule_info()[0]['label']];
            $messages = array_column($reader->get_warnings(), 'message');
            $warning = ($missing === 1)
                ? get_string('warningnovalueone', 'local_groupdist', $a)
                : get_string('warningnovalue', 'local_groupdist', $a);
            $this->assertSame([$warning], $messages);
        }
    }

    /**
     * Seed a keep-apart run over four destinations, one per visibility.
     *
     * Eight students share one city, so the apart rule spreads them two per
     * group and every member's line names peers in the other groups.
     *
     * @return array [course, context, run record, teacher, group ids keyed all, members, own, none].
     */
    private function seed_visibility(): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $groups = [];
        foreach (
            [
                'all' => ['Turma aberta', GROUPS_VISIBILITY_ALL],
                'members' => ['Turma de membros', GROUPS_VISIBILITY_MEMBERS],
                'own' => ['Turma propria', GROUPS_VISIBILITY_OWN],
                'none' => ['Turma oculta', GROUPS_VISIBILITY_NONE],
            ] as $key => [$name, $visibility]
        ) {
            $groups[$key] = (int) $generator->create_group([
                'courseid' => $course->id,
                'name' => $name,
                'visibility' => $visibility,
            ])->id;
        }
        for ($i = 0; $i < 8; $i++) {
            $generator->create_and_enrol($course, 'student', ['lastname' => 'Pessoa' . $i, 'city' => 'Recife']);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => array_values($groups),
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_APART]],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);

        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        return [$course, $context, $run, $teacher, $groups];
    }

    /**
     * The full names of the run's participants placed in one group.
     *
     * @param \stdClass $run The run record.
     * @param int $groupid The group id.
     * @return array The full names.
     */
    private function names_in_group(\stdClass $run, int $groupid): array {
        global $DB;
        $names = [];
        foreach ($DB->get_records('local_groupdist_run_user', ['runid' => $run->id, 'groupid' => $groupid]) as $row) {
            $names[] = fullname(\core_user::get_user((int) $row->userid));
        }
        return $names;
    }

    /**
     * A destination the reader may not see is left out with its participants:
     * no section, no window, no count, no search hit and no peer line names it.
     *
     * The reader holds the audit capability and not viewhiddengroups. The
     * MEMBERS group appears once the reader is a member; the control is the
     * same reader with viewhiddengroups, who reads all four groups and peer
     * lines naming them.
     *
     * @return void
     */
    public function test_hidden_destination_groups_are_left_out(): void {
        $this->resetAfterTest();
        [$course, $context, $run, $teacher, $groups] = $this->seed_visibility();
        $hiddennames = array_merge(
            $this->names_in_group($run, $groups['members']),
            $this->names_in_group($run, $groups['own']),
            $this->names_in_group($run, $groups['none'])
        );
        $this->assertCount(6, $hiddennames, 'Two participants per group is the premise');
        $recorded = array_column(json_decode($run->groupsjson, true), 'visibility', 'id');
        $this->assertSame(GROUPS_VISIBILITY_OWN, $recorded[$groups['own']]);

        $this->setUser($teacher);
        $reader = new auditreader($run, $context);
        $page = $reader->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame([$groups['all']], array_column($page['sections'], 'id'));
        $this->assertSame(1, $page['total']);
        $this->assertSame(2, $page['matchingmembers']);
        $text = json_encode($page, JSON_UNESCAPED_UNICODE);
        foreach (array_merge($hiddennames, ['Turma de membros', 'Turma propria', 'Turma oculta']) as $hidden) {
            $this->assertStringNotContainsString($hidden, $text, $hidden);
        }
        foreach (['members', 'own', 'none'] as $key) {
            $this->assertFalse($reader->has_section($groups[$key]), $key);
            $this->assertSame(['total' => 0, 'members' => []], $reader->get_members($groups[$key], '', 0, 20), $key);
        }
        $lastname = preg_replace('/^.* /', '', $hiddennames[0]);
        $this->assertSame(0, $reader->get_sections('', $lastname, 0, auditreader::SECTIONS_PER_PAGE)['matchingmembers']);

        // A MEMBERS group appears to its members, and only that one.
        $this->getDataGenerator()->create_group_member(['groupid' => $groups['members'], 'userid' => $teacher->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groups['own'], 'userid' => $teacher->id]);
        $member = (new auditreader($run, $context))->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertEqualsCanonicalizing([$groups['all'], $groups['members']], array_column($member['sections'], 'id'));

        // Control: with viewhiddengroups the same reader reads every group and its peers.
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        unassign_capability('moodle/course:viewhiddengroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $all = (new auditreader($run, $context))->get_sections('', '', 0, auditreader::SECTIONS_PER_PAGE);
        $this->assertSame(4, $all['total']);
        $this->assertSame(8, $all['matchingmembers']);
        // Every peer of an open-group member is in another group, so the line names one.
        $this->assertMatchesRegularExpression(
            '/Turma (de membros|propria|oculta)/',
            json_encode(array_column($all['sections'][0]['members'], 'why'), JSON_UNESCAPED_UNICODE)
        );
        $this->assertSame(1, (new auditreader($run, $context))->get_sections('', $lastname, 0, 8)['matchingmembers']);
    }

    /**
     * A run recorded before the snapshot carried visibility reads the live
     * group's; a group gone since has nothing to read and is left out.
     *
     * The control is a reader with viewhiddengroups, who still reads the
     * deleted group, marked deleted.
     *
     * @return void
     */
    public function test_a_run_without_recorded_visibility_reads_the_live_group(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run, $teacher, $groups] = $this->seed_visibility();
        $snapshot = json_decode($run->groupsjson, true);
        foreach ($snapshot as $i => $group) {
            unset($snapshot[$i]['visibility']);
        }
        $DB->set_field('local_groupdist_run', 'groupsjson', json_encode($snapshot), ['id' => $run->id]);
        $run = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);

        $this->setUser($teacher);
        $ids = function () use ($run, $context): array {
            return array_column((new auditreader($run, $context))->get_sections('', '', 0, 8)['sections'], 'id');
        };
        $this->assertSame([$groups['all']], $ids());

        groups_delete_group($groups['all']);
        $this->assertSame([], $ids());

        $this->setAdminUser();
        $sections = (new auditreader($run, $context))->get_sections('', '', 0, 8)['sections'];
        $this->assertCount(4, $sections);
        $deleted = array_column($sections, 'deleted', 'id');
        $this->assertTrue($deleted[$groups['all']]);
    }

    /**
     * A group or cohort rule the reader may not see is shown with a generic
     * label everywhere (chips, why lines, warnings), and its warnings carry no
     * count: the participants without the bare '1', beside the run's total,
     * would give the hidden group's or cohort's size.
     *
     * The control is the admin, who reads both names and the counts.
     *
     * @return void
     */
    public function test_masked_group_and_cohort_rules_name_nothing(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $destination = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma 01']);
        $secretgroup = $generator->create_group([
            'courseid' => $course->id,
            'name' => 'Equipe secreta',
            'visibility' => GROUPS_VISIBILITY_NONE,
        ]);
        $cohort = $generator->create_cohort(['name' => 'Coorte secreta', 'visible' => 0]);
        for ($i = 0; $i < 4; $i++) {
            $user = $generator->create_and_enrol($course);
            if ($i < 2) {
                $generator->create_group_member(['groupid' => $secretgroup->id, 'userid' => $user->id]);
                cohort_add_member($cohort->id, $user->id);
            }
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $destination->id],
            'affinityrules' => [
                ['source' => 'group_' . $secretgroup->id, 'mode' => options::AFFINITY_APART],
                ['source' => 'cohort_' . $cohort->id, 'mode' => options::AFFINITY_TOGETHER],
            ],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $types = array_column(json_decode($run->warningsjson, true), 'type');
        foreach (['novalue', 'apartinfeasible', 'affinitycontradiction'] as $type) {
            $this->assertContains($type, $types, 'The fixture must provoke ' . $type);
        }

        $read = function () use ($run, $context): array {
            $reader = new auditreader($run, $context);
            return [
                'info' => $reader->get_rule_info(),
                'warnings' => array_column($reader->get_warnings(), 'message'),
                'text' => json_encode(
                    [$reader->get_rule_info(), $reader->get_warnings(), $reader->get_sections('', '', 0, 8)],
                    JSON_UNESCAPED_UNICODE
                ),
            ];
        };

        // Control: the admin reads both names and the counts.
        $admin = $read();
        $this->assertStringContainsString('Equipe secreta', $admin['text']);
        $this->assertStringContainsString('Coorte secreta', $admin['text']);
        $this->assertMatchesRegularExpression('/\d/', implode(' ', $admin['warnings']));

        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($teacher);
        $masked = $read();
        $grouplabel = get_string('auditmaskedgrouplabel', 'local_groupdist');
        $cohortlabel = get_string('auditmaskedcohortlabel', 'local_groupdist');
        $this->assertTrue($masked['info'][0]['masked']);
        $this->assertTrue($masked['info'][1]['masked']);
        $this->assertSame($grouplabel, $masked['info'][0]['label']);
        $this->assertSame($cohortlabel, $masked['info'][1]['label']);
        $this->assertStringNotContainsString('Equipe secreta', $masked['text']);
        $this->assertStringNotContainsString('Coorte secreta', $masked['text']);
        $this->assertContains(get_string('warningnovaluemasked', 'local_groupdist', $grouplabel), $masked['warnings']);
        $this->assertContains(get_string('warningnovaluemasked', 'local_groupdist', $cohortlabel), $masked['warnings']);
        $this->assertContains(get_string('warningapartmasked', 'local_groupdist', $grouplabel), $masked['warnings']);
        $this->assertContains(get_string('warningcontradictionmasked', 'local_groupdist', $grouplabel), $masked['warnings']);
        $this->assertDoesNotMatchRegularExpression('/\d/', implode(' ', $masked['warnings']));
    }

    /**
     * A rule a restore could not resolve is masked for every reader, the
     * administrator included; the control is the same rule without the mark.
     *
     * @return void
     */
    public function test_an_unresolved_rule_is_masked_for_every_reader(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run] = $this->seed(
            ['Turma A'],
            $this->users(2),
            [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]]
        );
        $this->assertFalse((new auditreader($run, $context))->get_rule_info()[0]['masked']);

        $rules = json_decode($run->rulesjson, true);
        $rules['rules'][0]['unresolved'] = true;
        $DB->set_field('local_groupdist_run', 'rulesjson', json_encode($rules), ['id' => $run->id]);
        $run = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);
        $reader = new auditreader($run, $context);
        $this->assertTrue($reader->get_rule_info()[0]['masked']);
        $this->assertStringNotContainsString('Recife', json_encode($reader->get_sections('', '', 0, 8), JSON_UNESCAPED_UNICODE));
    }

    /**
     * A rule on a password text field is masked for every reader, the
     * administrator included, even when the run was recorded before the
     * field became a password: the snapshot holds the plaintext.
     *
     * The run rules on two text fields that are both plain when it is
     * recorded; only one is then turned into a password. The other is the
     * control: same reader, same run, its values stay visible.
     *
     * @return void
     */
    public function test_a_password_field_rule_is_masked_for_every_reader(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Turma 01']);
        $fields = [];
        foreach (['secretword' => 'Secret word', 'nickname' => 'Nickname'] as $shortname => $name) {
            $fields[$shortname] = $generator->create_custom_profile_field([
                'shortname' => $shortname,
                'name' => $name,
                'datatype' => 'text',
                'visible' => PROFILE_VISIBLE_ALL,
            ]);
        }
        foreach (['Alpha', 'Beta'] as $lastname) {
            $user = $generator->create_and_enrol($course, 'student', ['lastname' => $lastname]);
            profile_save_data((object) [
                'id' => $user->id,
                'profile_field_secretword' => 'Swordfish',
                'profile_field_nickname' => 'Tiger',
            ]);
        }

        $this->setAdminUser();
        $runid = runlog::create(distribution::build(options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'affinityrules' => [
                ['source' => 'profile_' . $fields['secretword']->id, 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'profile_' . $fields['nickname']->id, 'mode' => options::AFFINITY_TOGETHER],
            ],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]), $context), (int) get_admin()->id, $context);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);

        // Precondition: while both fields are plain, the administrator reads both values.
        $before = json_encode((new auditreader($run, $context))->get_sections('', '', 0, 8), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Swordfish', $before);
        $this->assertStringContainsString('Tiger', $before);

        $DB->set_field('user_info_field', 'param3', 1, ['id' => $fields['secretword']->id]);
        $reader = new auditreader($run, $context);
        $info = $reader->get_rule_info();
        $this->assertTrue($info[0]['masked']);
        $this->assertFalse($info[1]['masked'], 'A plain text field is masked as well.');
        $after = json_encode($reader->get_sections('', '', 0, 8), JSON_UNESCAPED_UNICODE)
            . json_encode($reader->get_members((int) $group->id, '', 0, 20), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Swordfish', $after);
        $this->assertStringContainsString('Tiger', $after);
    }

    /**
     * The recorded label is formatted at read time: a restored snapshot can
     * carry markup, which a PARAM_TEXT field would refuse.
     *
     * @return void
     */
    public function test_a_recorded_label_is_read_plain(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run] = $this->seed(
            ['Turma A'],
            $this->users(2),
            [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]]
        );
        $rules = json_decode($run->rulesjson, true);
        $rules['rules'][0]['label'] = '<b>Cidade</b> & bairro';
        $DB->set_field('local_groupdist_run', 'rulesjson', json_encode($rules), ['id' => $run->id]);
        $run = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);

        $label = (new auditreader($run, $context))->get_rule_info()[0]['label'];
        $this->assertSame('Cidade & bairro', $label);
    }

    /**
     * Stored warnings are read as data: an unknown type is dropped, never
     * echoed, a rule index the snapshot lacks drops its warning, numbers are
     * cast, and a split value is formatted like any stored value.
     *
     * The control is the known 'unassigned' entry of the same list, which reads.
     *
     * @return void
     */
    public function test_stored_warnings_are_allowlisted(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run] = $this->seed(
            ['Turma A'],
            $this->users(2),
            [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]]
        );
        $DB->set_field('local_groupdist_run', 'warningsjson', json_encode([
            ['type' => '<b>Injected</b>'],
            ['type' => 'unassigned', 'count' => '3'],
            ['type' => 'apartinfeasible', 'rule' => 7, 'value' => 'Fora', 'count' => 1],
            ['type' => 'affinitysplit', 'value' => '<b>Maria</b> & Co', 'count' => 2],
        ]), ['id' => $run->id]);
        $run = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);

        $messages = array_column((new auditreader($run, $context))->get_warnings(), 'message');
        $this->assertSame([
            get_string('warningunassigned', 'local_groupdist', 3),
            get_string('warningsplit', 'local_groupdist', (object) ['value' => 'Maria & Co', 'count' => 2]),
        ], $messages);
    }

    /**
     * A keep-apart warning counts one placement in the singular, and a value
     * erased with its last holder gets a sentence of its own: the word for the
     * removal never stands in the quotes where a value is read.
     *
     * Control: the same warnings with a value and a count of two read the
     * plural sentence quoting the value.
     *
     * @return void
     */
    public function test_apart_and_split_warnings_read_their_count_and_erasure(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run] = $this->seed(
            ['Turma A'],
            $this->users(2),
            [['source' => 'city', 'mode' => options::AFFINITY_APART]]
        );
        $DB->set_field('local_groupdist_run', 'warningsjson', json_encode([
            ['type' => 'apartinfeasible', 'rule' => 0, 'value' => 'Recife', 'count' => 2],
            ['type' => 'apartinfeasible', 'rule' => 0, 'value' => 'Recife', 'count' => 1],
            ['type' => 'apartinfeasible', 'rule' => 0, 'value' => '', 'erased' => true, 'count' => 2],
            ['type' => 'apartinfeasible', 'rule' => 0, 'value' => '', 'erased' => true, 'count' => 1],
            ['type' => 'affinitysplit', 'value' => '', 'erased' => true, 'count' => 3],
        ]), ['id' => $run->id]);
        $run = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);
        $reader = new auditreader($run, $context);
        $field = $reader->get_rule_info()[0]['label'];

        $this->assertSame([
            get_string('warningapart', 'local_groupdist', (object) ['value' => 'Recife', 'field' => $field, 'count' => 2]),
            get_string('warningapartone', 'local_groupdist', (object) ['value' => 'Recife', 'field' => $field, 'count' => 1]),
            get_string('warningaparterased', 'local_groupdist', (object) ['field' => $field, 'count' => 2]),
            get_string('warningaparterasedone', 'local_groupdist', (object) ['field' => $field, 'count' => 1]),
            get_string('warningspliterased', 'local_groupdist', 3),
        ], array_column($reader->get_warnings(), 'message'));
        $this->assertStringContainsString('1 placement repeats', get_string('warningapartone', 'local_groupdist', (object) [
            'value' => 'Recife', 'field' => $field, 'count' => 1,
        ]));
    }

    /**
     * A deleted account keeps its {user} row and names, so the reader treats
     * deleted = 1 as removed: no name, no profile link, no search hit and no
     * peer line naming it, even before the observer pseudonymises the rows.
     *
     * The control is the same participant read before the flag is set.
     *
     * @return void
     */
    public function test_a_deleted_account_reads_as_removed(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run] = $this->seed(
            ['Turma A', 'Turma B'],
            [['Apagavel', 'Recife'], ['Restante', 'Recife']],
            [['source' => 'city', 'mode' => options::AFFINITY_APART]]
        );
        $userid = (int) $DB->get_field('user', 'id', ['lastname' => 'Apagavel']);
        $name = fullname(\core_user::get_user($userid));
        $text = function () use ($run, $context): string {
            return json_encode((new auditreader($run, $context))->get_sections('', '', 0, 8), JSON_UNESCAPED_UNICODE);
        };

        // Control: before the flag the name shows, in its row and the peer's line.
        $this->assertSame(2, substr_count($text(), $name));
        $this->assertSame(1, (new auditreader($run, $context))->get_sections('', 'Apagavel', 0, 8)['matchingmembers']);

        $DB->set_field('user', 'deleted', 1, ['id' => $userid]);
        $this->assertStringNotContainsString($name, $text());
        $reader = new auditreader($run, $context);
        $this->assertSame(0, $reader->get_sections('', 'Apagavel', 0, 8)['matchingmembers']);
        $removed = [];
        foreach ($reader->get_sections('', '', 0, 8)['sections'] as $section) {
            foreach ($section['members'] as $member) {
                if ($member['removed']) {
                    $removed[] = $member;
                }
            }
        }
        $this->assertCount(1, $removed);
        $this->assertSame(get_string('auditremoved', 'local_groupdist'), $removed[0]['name']);
        $this->assertSame('', $removed[0]['profileurl']);
    }

    /**
     * A group's visibility is the more restrictive of the snapshot's and the
     * live group's: a group hidden since the run is hidden, and a group opened
     * since keeps the snapshot's restriction.
     *
     * Control: the same reader with viewhiddengroups reads all four groups.
     *
     * @return void
     */
    public function test_the_more_restrictive_visibility_wins(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run, $teacher, $groups] = $this->seed_visibility();
        $this->setUser($teacher);
        $ids = function () use ($run, $context): array {
            return array_column((new auditreader($run, $context))->get_sections('', '', 0, 8)['sections'], 'id');
        };
        $this->assertSame([$groups['all']], $ids());

        // Opened since the run: the snapshot's NONE still holds.
        $DB->set_field('groups', 'visibility', GROUPS_VISIBILITY_ALL, ['id' => $groups['none']]);
        $this->assertSame([$groups['all']], $ids());

        // Hidden since the run: the live NONE wins over the snapshot's ALL.
        $DB->set_field('groups', 'visibility', GROUPS_VISIBILITY_NONE, ['id' => $groups['all']]);
        $this->assertSame([], $ids());

        // Control: allowed to see hidden groups.
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        unassign_capability('moodle/course:viewhiddengroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertCount(4, $ids());
    }

    /**
     * A recorded visibility outside core's four (a restored or edited
     * snapshot) reads as NONE, whatever the live group says.
     *
     * Control: the same snapshot with the value set back to ALL.
     *
     * @return void
     */
    public function test_an_unknown_recorded_visibility_reads_as_hidden(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run, $teacher, $groups] = $this->seed_visibility();
        $this->setUser($teacher);
        $read = function ($visibility) use ($DB, $run, $context, $groups): array {
            $snapshot = json_decode($run->groupsjson, true);
            foreach ($snapshot as $i => $group) {
                if ((int) $group['id'] === $groups['all']) {
                    $snapshot[$i]['visibility'] = $visibility;
                }
            }
            $DB->set_field('local_groupdist_run', 'groupsjson', json_encode($snapshot), ['id' => $run->id]);
            $fresh = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);
            return array_column((new auditreader($fresh, $context))->get_sections('', '', 0, 8)['sections'], 'id');
        };
        foreach ([-1, 7, 'open', null, []] as $unknown) {
            $this->assertSame([], $read($unknown), json_encode($unknown));
        }
        $this->assertSame([$groups['all']], $read(GROUPS_VISIBILITY_ALL));
    }

    /**
     * A snapshot naming one group twice (an edited backup) keeps the more
     * restrictive of its entries, whichever comes last.
     *
     * Control: both entries ALL, the group shows.
     *
     * @return void
     */
    public function test_a_duplicated_snapshot_entry_keeps_the_more_restrictive_visibility(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run, $teacher, $groups] = $this->seed_visibility();
        $this->setUser($teacher);
        $read = function (int $first) use ($DB, $run, $context, $groups): array {
            $snapshot = json_decode($run->groupsjson, true);
            foreach ($snapshot as $i => $group) {
                if ((int) $group['id'] === $groups['all']) {
                    $snapshot[$i]['visibility'] = $first;
                    $snapshot[] = ['visibility' => GROUPS_VISIBILITY_ALL] + $group;
                }
            }
            $DB->set_field('local_groupdist_run', 'groupsjson', json_encode($snapshot), ['id' => $run->id]);
            $fresh = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);
            return array_column((new auditreader($fresh, $context))->get_sections('', '', 0, 8)['sections'], 'id');
        };
        $this->assertNotContains($groups['all'], $read(GROUPS_VISIBILITY_NONE));
        $this->assertContains($groups['all'], $read(GROUPS_VISIBILITY_ALL));
    }

    /**
     * A group named twice in the snapshot is one section: the reader who sees
     * every group gets the sections and the participant count of the snapshot
     * without the duplicate.
     *
     * Control: the same reads before the snapshot is edited.
     *
     * @return void
     */
    public function test_a_duplicated_snapshot_entry_is_one_section(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run, , $groups] = $this->seed_visibility();
        $this->setAdminUser();
        $read = function () use ($DB, $run, $context): array {
            $fresh = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);
            $page = (new auditreader($fresh, $context))->get_sections('', '', 0, 8);
            return [$page['total'], $page['matchingmembers'], array_column($page['sections'], 'id')];
        };
        $before = $read();
        $this->assertSame(4, $before[0]);

        $snapshot = json_decode($run->groupsjson, true);
        foreach ($snapshot as $group) {
            if ((int) $group['id'] === $groups['all']) {
                $snapshot[] = $group;
            }
        }
        $DB->set_field('local_groupdist_run', 'groupsjson', json_encode($snapshot), ['id' => $run->id]);

        $after = $read();
        $this->assertSame($before, $after);
        $this->assertSame(array_unique($after[2]), $after[2]);
    }

    /**
     * A reader's recounted total counts the planned memberships, as the stored
     * total does, never the rows left without a group: otherwise this reader's
     * total would not equal the stored total minus the hidden groups' rows.
     *
     * Control: a reader who sees every group gets the stored total.
     *
     * @return void
     */
    public function test_a_recounted_total_leaves_out_rows_without_a_group(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $run, $teacher, $groups] = $this->seed_visibility();
        $this->assertSame(8, (int) $run->memberstotal);
        $hiddenrows = 0;
        foreach (['members', 'own', 'none'] as $key) {
            $hiddenrows += $DB->count_records('local_groupdist_run_user', ['runid' => $run->id, 'groupid' => $groups[$key]]);
        }
        foreach ([runlog::WRITE_UNASSIGNED, runlog::WRITE_UNASSIGNED] as $status) {
            $user = $this->getDataGenerator()->create_and_enrol($course);
            $DB->insert_record('local_groupdist_run_user', (object) [
                'runid' => $run->id,
                'userid' => $user->id,
                'valuesjson' => json_encode(['Recife']),
                'groupid' => 0,
                'writestatus' => $status,
            ]);
        }

        $this->setUser($teacher);
        $this->assertSame(8 - $hiddenrows, (new auditreader($run, $context))->get_totals()['total']);

        // Control: allowed to see hidden groups, the stored total.
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        unassign_capability('moodle/course:viewhiddengroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame(8, (new auditreader($run, $context))->get_totals()['total']);
    }

    /**
     * Where a destination is hidden from the reader, the participants the run
     * kept where they were (already in a selected group, so perhaps in the
     * hidden one) are left out of the no-group section; those it could not
     * place stay.
     *
     * Control: a reader who sees every group reads both.
     *
     * @return void
     */
    public function test_rows_kept_where_they_were_are_left_out_with_a_hidden_group(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $run, $teacher] = $this->seed_visibility();
        $names = [];
        foreach (['Mantida' => runlog::WRITE_SKIPPED, 'Sobrando' => runlog::WRITE_UNASSIGNED] as $lastname => $status) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => $lastname]);
            $names[$lastname] = fullname($user);
            $DB->insert_record('local_groupdist_run_user', (object) [
                'runid' => $run->id,
                'userid' => $user->id,
                'valuesjson' => json_encode(['Recife']),
                'groupid' => 0,
                'writestatus' => $status,
            ]);
        }

        $this->setUser($teacher);
        $nogroup = (new auditreader($run, $context))->get_members(0, '', 0, 20);
        $this->assertSame(1, $nogroup['total']);
        $text = json_encode($nogroup, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString($names['Sobrando'], $text);
        $this->assertStringNotContainsString($names['Mantida'], $text);

        // Control: allowed to see hidden groups, both rows.
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        unassign_capability('moodle/course:viewhiddengroups', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $all = (new auditreader($run, $context))->get_members(0, '', 0, 20);
        $this->assertSame(2, $all['total']);
        $this->assertStringContainsString($names['Mantida'], json_encode($all, JSON_UNESCAPED_UNICODE));
    }

    /**
     * A snapshot name or a stored value that is not a scalar (an edited or
     * restored row) reads as empty instead of failing the page.
     *
     * Control: the scalar spellings read as given.
     *
     * @return void
     */
    public function test_non_scalar_stored_values_read_as_empty(): void {
        global $DB;
        $this->resetAfterTest();
        // A together line prints the member's value, so a cast of the array would show.
        [, $context, $run] = $this->seed(['Turma A'], $this->users(2), [
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
        ]);
        $snapshot = json_decode($run->groupsjson, true);
        $snapshot[0]['name'] = ['nested' => 'Turma A'];
        $DB->set_field('local_groupdist_run', 'groupsjson', json_encode($snapshot), ['id' => $run->id]);
        $rows = $DB->get_records('local_groupdist_run_user', ['runid' => $run->id], 'id');
        $first = reset($rows);
        $DB->set_field('local_groupdist_run_user', 'valuesjson', json_encode([['Recife']]), ['id' => $first->id]);
        $run = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);

        $reader = new auditreader($run, $context);
        $page = $reader->get_sections('', '', 0, 8);
        $this->assertCount(1, $page['sections']);
        $this->assertStringNotContainsString('nested', json_encode($page));
        // A cast of the array would print PHP's word for it.
        $members = $reader->get_members((int) $page['sections'][0]['id'], '', 0, auditreader::MEMBERS_PER_PAGE);
        $this->assertStringNotContainsString('Array', json_encode([$page, $members]));
        // Control: the other member's scalar value is printed in the same window.
        $this->assertStringContainsString('Recife', json_encode($members));

        // Control: the scalar name reads as given.
        $snapshot[0]['name'] = 'Turma A';
        $DB->set_field('local_groupdist_run', 'groupsjson', json_encode($snapshot), ['id' => $run->id]);
        $run = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);
        $this->assertStringContainsString('Turma A', json_encode((new auditreader($run, $context))->get_sections('', '', 0, 8)));
    }

    /**
     * A split cluster is named by what each rule's source shows; parts that
     * are not a value of a keep-together rule of the run are read as absent,
     * and the stored text stands, as in a run logged before parts were stored.
     *
     * @return void
     */
    public function test_split_warning_words_each_value_as_its_source_does(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $run] = $this->seed(
            ['Turma A'],
            $this->users(2),
            [
                ['source' => 'country', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'department', 'mode' => options::AFFINITY_APART],
            ]
        );
        $good = [['rule' => 0, 'value' => 'BR'], ['rule' => 1, 'value' => 'Recife']];
        $brazil = get_string('BR', 'countries');
        foreach (
            [
                [$good, $brazil . ' / Recife'],
                [[$good[0]], $brazil],
                [null, 'BR / Recife'],
                [[], 'BR / Recife'],
                ['BR', 'BR / Recife'],
                [[['rule' => 2, 'value' => 'Staff']], 'BR / Recife'],
                [[['rule' => 9, 'value' => 'BR']], 'BR / Recife'],
                [[['rule' => 0, 'value' => ['BR']]], 'BR / Recife'],
                [[$good[0], 'Recife'], 'BR / Recife'],
            ] as [$parts, $expected]
        ) {
            $warning = ['type' => 'affinitysplit', 'value' => 'BR / Recife', 'count' => 2];
            $DB->set_field('local_groupdist_run', 'warningsjson', json_encode([
                $warning + ($parts === null ? [] : ['parts' => $parts]),
            ]), ['id' => $run->id]);
            $run = $DB->get_record('local_groupdist_run', ['id' => $run->id], '*', MUST_EXIST);
            $this->assertSame(
                [get_string('warningsplit', 'local_groupdist', (object) ['value' => $expected, 'count' => 2])],
                array_column((new auditreader($run, $context))->get_warnings(), 'message'),
                json_encode($parts)
            );
        }
    }
}
