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
     * A group that still exists is never reported as deleted merely because
     * the person reading the log cannot see it.
     *
     * groups_get_all_groups() is visibility-filtered, so a live NONE-visibility
     * group is absent from it for any reader without
     * moodle/course:viewhiddengroups, and a marker built on it would claim the
     * run wrote into a deleted group.
     */
    public function test_hidden_group_is_not_reported_deleted(): void {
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

        // Someone entitled to read the log, but not to see hidden groups.
        $auditor = $generator->create_and_enrol($course, 'editingteacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:viewhiddengroups', CAP_PREVENT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($auditor);

        /* Preconditions: the reader may open the report, the group is live, and
           groups_get_all_groups() hides it from this reader, so a marker built
           on that helper would fire. */
        $this->assertTrue(has_capability('local/groupdist:viewauditlog', $context));
        $this->assertFalse(has_capability('moodle/course:viewhiddengroups', $context));
        $this->assertTrue($DB->record_exists('groups', ['id' => $group->id]));
        $this->assertArrayNotHasKey((int) $group->id, groups_get_all_groups($course->id));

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
}
