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

namespace local_groupdist\output;

use local_groupdist\local\distribution;
use local_groupdist\local\options;
use local_groupdist\local\runlog;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Audit UI export tests: explanations from stored facts, reader-side masking,
 * pseudonymised participants.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\output\audit_detail::class)]
#[CoversClass(\local_groupdist\output\audit_list::class)]
final class audit_test extends \advanced_testcase {
    /**
     * The page renderer (the exports do not use it, but the contract does).
     *
     * @return \renderer_base The renderer.
     */
    private function renderer(): \renderer_base {
        global $PAGE;
        return $PAGE->get_renderer('core');
    }

    /**
     * Seed a run: city keep-together plus a PRIVATE custom field keep-apart.
     *
     * Two participants share city X and guardian Maria; a third holds Y and
     * Rita. Their names are set rather than generated, because the explanation
     * lines name peers and generated names can collide.
     *
     * @param bool $apartfirst Whether the keep-apart rule outranks the city rule.
     * @return array [course, context, runid, teacherid, participants keyed maria1, maria2 and rita].
     */
    private function seed(bool $apartfirst = false): array {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group1 = $generator->create_group(['courseid' => $course->id, 'name' => 'Alpha']);
        $group2 = $generator->create_group(['courseid' => $course->id, 'name' => 'Beta']);
        $field = $generator->create_custom_profile_field([
            'shortname' => 'guardian',
            'name' => 'Guardian name',
            'datatype' => 'text',
            'visible' => PROFILE_VISIBLE_PRIVATE,
        ]);

        $participants = [];
        $fixtures = [
            'maria1' => ['X', 'Maria', 'Ana'],
            'maria2' => ['X', 'Maria', 'Bia'],
            'rita' => ['Y', 'Rita', 'Caio'],
        ];
        foreach ($fixtures as $key => [$city, $guardian, $firstname]) {
            $user = $generator->create_and_enrol($course, 'student', ['firstname' => $firstname, 'lastname' => 'Souza']);
            $user->city = $city;
            \core\user::update_user($user, false);
            profile_save_data((object) ['id' => $user->id, 'profile_field_guardian' => $guardian]);
            $participants[$key] = $user;
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $rules = [
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            ['source' => 'profile_' . $field->id, 'mode' => options::AFFINITY_APART],
        ];
        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group1->id, (int) $group2->id],
            'affinityrules' => $apartfirst ? array_reverse($rules) : $rules,
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 21,
        ]);
        $distribution = distribution::build($options, $context);
        $runid = runlog::create($distribution, (int) get_admin()->id, $context);
        return [$course, $context, $runid, (int) $teacher->id, $participants];
    }

    /**
     * The explanation lines of the one exported member with a given name.
     *
     * @param array $export The audit_detail export.
     * @param string $name The member's full name.
     * @return array The line texts.
     */
    private function why_lines(array $export, string $name): array {
        $found = [];
        foreach ($export['sections'] as $group) {
            foreach ($group['members'] as $member) {
                if ($member['name'] === $name) {
                    $found[] = array_column($member['why'], 'text');
                }
            }
        }
        $this->assertCount(1, $found, 'Expected exactly one member named ' . $name);
        return $found[0];
    }

    /**
     * Explanations come from the stored facts: the keep-together line names
     * the shared value, and a keep-apart rule the run broke names the peer
     * sharing the group.
     */
    public function test_detail_explanations(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $runid, , $users] = $this->seed();

        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $export = (new audit_detail($run, $context))->export_for_template($this->renderer());

        $this->assertCount(2, $export['rules']);
        $this->assertFalse($export['rules'][0]['masked']);
        $this->assertNotEmpty($export['sections'], 'The first page of sections is server-rendered');

        // City outranks the guardian rule, so both Marias stay in the X cluster:
        // the explanations must include a keep-together line naming the shared value.
        $alltexts = [];
        foreach ($export['sections'] as $group) {
            foreach ($group['members'] as $member) {
                foreach ($member['why'] as $line) {
                    $alltexts[] = $line['text'];
                }
            }
        }
        $together = array_filter($alltexts, function (string $text): bool {
            return str_contains($text, '"X"');
        });
        $this->assertNotEmpty($together, 'Keep-together lines must name the shared value');

        // Precondition for the keep-apart lines below: the Marias share a group.
        $placed = $DB->get_records_menu('local_groupdist_run_user', ['runid' => $runid], '', 'userid, groupid');
        $this->assertSame($placed[$users['maria1']->id], $placed[$users['maria2']->id]);

        // Each Maria's guardian line names the other, with no group: they share it.
        foreach ([['maria1', 'maria2'], ['maria2', 'maria1']] as [$self, $peer]) {
            $this->assertContains(
                get_string('auditwhyapartsame', 'local_groupdist', (object) [
                    'index' => 2,
                    'label' => 'Guardian name',
                    'others' => fullname($users[$peer]),
                ]),
                $this->why_lines($export, fullname($users[$self]))
            );
        }
    }

    /**
     * A keep-apart rule the run kept names each peer it separated a member
     * from, with the group the peer landed in as the snapshot recorded it.
     */
    public function test_detail_names_the_separated_peer_and_its_snapshot_group(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $runid, , $users] = $this->seed(true);

        // Precondition: with the guardian rule first, the Marias land apart.
        $placed = $DB->get_records_menu('local_groupdist_run_user', ['runid' => $runid], '', 'userid, groupid');
        $this->assertNotSame($placed[$users['maria1']->id], $placed[$users['maria2']->id]);

        // Rename the live groups: the line must keep the names the run recorded.
        $recorded = $DB->get_records_menu('groups', ['courseid' => $course->id], '', 'id, name');
        foreach (array_keys($recorded) as $groupid) {
            $DB->set_field('groups', 'name', 'Renamed ' . $groupid, ['id' => $groupid]);
        }

        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $export = (new audit_detail($run, $context))->export_for_template($this->renderer());

        foreach ([['maria1', 'maria2'], ['maria2', 'maria1']] as [$self, $peer]) {
            $this->assertContains(
                get_string('auditwhyapart', 'local_groupdist', (object) [
                    'index' => 1,
                    'label' => 'Guardian name',
                    'others' => fullname($users[$peer]) . ' (' . $recorded[$placed[$users[$peer]->id]] . ')',
                ]),
                $this->why_lines($export, fullname($users[$self]))
            );
        }
    }

    /**
     * Reader-side masking: as admin the private field's facts are visible; as
     * an editing teacher (no viewalldetails) they are masked — the control
     * pair proving the mask is the capability, not missing data.
     */
    public function test_detail_masks_private_field_for_teacher(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $runid, $teacherid] = $this->seed();
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $renderer = $this->renderer();

        $this->setAdminUser();
        $adminexport = (new audit_detail($run, $context))->export_for_template($renderer);
        $this->assertFalse($adminexport['rules'][1]['masked']);

        $this->setUser($teacherid);
        $export = (new audit_detail($run, $context))->export_for_template($renderer);
        $this->assertTrue($export['rules'][1]['masked']);

        $maskedstring = get_string('auditwhymasked', 'local_groupdist', (object) [
            'index' => 2,
            'label' => 'Guardian name',
        ]);
        $this->assertStringNotContainsString(
            $maskedstring,
            json_encode($adminexport['sections']),
            'The masked note must be absent for a viewer who may see the field'
        );
        $found = false;
        foreach ($export['sections'] as $group) {
            foreach ($group['members'] as $member) {
                foreach ($member['why'] as $line) {
                    $this->assertStringNotContainsString('Maria', $line['text']);
                    if ($line['text'] === $maskedstring) {
                        $found = true;
                    }
                }
            }
        }
        $this->assertTrue($found, 'The masked rule must surface as the masked note');
    }

    /**
     * A masked keep-together value must not surface through the warnings
     * either. The split warning names no rule and carries the composite value
     * of every keep-together rule, so it is masked whenever any of them is.
     *
     * The control is the admin export: it must still contain the real value,
     * proving the warning is produced at all and the teacher's absence of it
     * is the mask rather than a missing warning.
     */
    public function test_split_warning_does_not_leak_a_masked_value(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $field = $generator->create_custom_profile_field([
            'shortname' => 'guardian',
            'name' => 'Guardian name',
            'datatype' => 'text',
            'visible' => PROFILE_VISIBLE_PRIVATE,
        ]);
        // Two groups of one seat each, three participants sharing one value:
        // the cluster cannot fit one group, so the allocator splits it.
        // Admin first: the customfield handler silently drops fields the
        // current user may not edit, which would leave the seats unset.
        $this->setAdminUser();
        $groupids = [];
        // Reset both sides: the field id cache is a request-level static, so a
        // provisioning run in an earlier test of the same process would make
        // ensure_fields_exist() a no-op against a database that no longer has
        // the field, and the seats below would be silently dropped.
        \local_groupdist\local\fields::reset_field_cache();
        \local_groupdist\local\fields::ensure_fields_exist();
        \local_groupdist\local\fields::reset_field_cache();
        foreach (['Alpha', 'Beta'] as $name) {
            $group = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
            $groupids[] = (int) $group->id;
            \core_group\customfield\group_handler::create()->instance_form_save((object) [
                'id' => $group->id,
                'customfield_' . \local_groupdist\local\fields::SHORTNAME_SEATS => 1,
            ]);
        }
        for ($i = 0; $i < 3; $i++) {
            $user = $generator->create_and_enrol($course);
            profile_save_data((object) ['id' => $user->id, 'profile_field_guardian' => 'Mariazinha']);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => $groupids,
            'affinityrules' => [['source' => 'profile_' . $field->id, 'mode' => options::AFFINITY_TOGETHER]],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'useseats' => 1,
            'seed' => 5,
        ]);
        $distribution = distribution::build($options, $context);
        $types = array_column($distribution->warnings, 'type');
        $this->assertContains('affinitysplit', $types, 'The fixture must actually provoke a split');

        $runid = runlog::create($distribution, (int) get_admin()->id, $context);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $renderer = $this->renderer();

        $this->setAdminUser();
        $adminwarnings = json_encode(
            (new audit_detail($run, $context))->export_for_template($renderer)['warnings']
        );
        $this->assertStringContainsString('Mariazinha', $adminwarnings);

        $this->setUser($teacher->id);
        $teacherwarnings = json_encode(
            (new audit_detail($run, $context))->export_for_template($renderer)['warnings']
        );
        $this->assertStringNotContainsString('Mariazinha', $teacherwarnings);
    }

    /**
     * Pseudonymised rows render as a deleted or anonymised user.
     */
    public function test_detail_shows_removed_participant(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $runid] = $this->seed();
        $rows = array_values($DB->get_records('local_groupdist_run_user', ['runid' => $runid], 'id'));
        runlog::pseudonymise_user((int) $rows[0]->userid);

        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $this->setAdminUser();
        $export = (new audit_detail($run, $context))->export_for_template($this->renderer());

        $names = [];
        foreach ($export['sections'] as $group) {
            foreach ($group['members'] as $member) {
                $names[] = $member['name'];
            }
        }
        $this->assertContains(get_string('auditremoved', 'local_groupdist'), $names);
    }

    /**
     * The run list exports the rows with status badges and detail links.
     */
    public function test_list_export(): void {
        $this->resetAfterTest();
        [$course, , $runid] = $this->seed();

        $this->setAdminUser();
        $export = (new audit_list((int) $course->id, 0))->export_for_template($this->renderer());

        $this->assertTrue($export['hasruns']);
        $this->assertCount(1, $export['runs']);
        $row = $export['runs'][0];
        $this->assertSame(get_string('auditstatuspending', 'local_groupdist'), $row['status']['label']);
        $this->assertSame(2, $row['rulecount']);
        // Each rule is named by its mode, in the page as in the data: a colour says nothing by itself.
        $modes = array_column($row['rules'], 'mode');
        $this->assertCount(2, $modes);
        foreach ($modes as $i => $mode) {
            $this->assertContains($mode, [
                get_string('modetogether', 'local_groupdist'),
                get_string('modeapart', 'local_groupdist'),
            ]);
            $html = $this->renderer()->render_from_template('local_groupdist/audit_list', $export);
            $this->assertMatchesRegularExpression('/>\s*' . ($i + 1) . ' · ' . preg_quote($mode, '/') . '\s*</u', $html);
        }
        $this->assertStringContainsString('run=' . $runid, $row['detailurl']);
    }

    /**
     * A rule by distance has a chip of its own in the list and in the run, with its name and its colour.
     *
     * The run is read on a site that may have no address plugin: what it recorded is all there is.
     */
    public function test_a_rule_by_distance_has_its_own_chip(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $runid] = $this->seed();
        $DB->set_field('local_groupdist_run', 'rulesjson', json_encode(['v' => 3, 'rules' => [
            ['source' => 'profile_999999', 'label' => 'Home address', 'mode' => 'nearest', 'tolerance' => 2, 'far' => 0,
                'arrivalcity' => '', 'arrivalstate' => ''],
            ['source' => 'city', 'label' => 'City', 'mode' => 'together'],
        ]]), ['id' => $runid]);
        $this->setAdminUser();

        $renderer = $this->renderer();
        $list = (new audit_list((int) $course->id, 0))->export_for_template($renderer);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $detail = (new audit_detail($run, $context))->export_for_template($renderer);
        $this->assertSame([true, false], array_column($list['runs'][0]['rules'], 'nearest'));
        $this->assertSame([true, false], array_column($detail['rules'], 'nearest'));

        $html = $renderer->render_from_template('local_groupdist/audit_list', $list);
        $this->assertStringContainsString('text-bg-secondary">1 · Nearest group</span>', $html);
        $this->assertStringContainsString('text-bg-success">2 · Keep together</span>', $html);
        $html = $renderer->render_from_template('local_groupdist/audit_detail', $detail);
        $this->assertMatchesRegularExpression('/text-bg-secondary">1<\/span>\s*Nearest group: Home address/', $html);
        $this->assertStringContainsString('text-bg-success">2</span>', $html);
    }

    /**
     * An applier whose account is deleted reads as removed in the run list and
     * the run detail, with no profile link: delete_user() keeps the row and
     * its names, so deleted = 1 is the fact to read.
     *
     * The control is the same run read before the flag is set.
     *
     * @return void
     */
    public function test_a_deleted_applier_reads_as_removed(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $runid, $teacherid] = $this->seed();
        $DB->set_field('local_groupdist_run', 'userid', $teacherid, ['id' => $runid]);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $name = fullname(\core_user::get_user($teacherid));
        $removed = get_string('auditremoved', 'local_groupdist');
        $this->setAdminUser();
        $read = function () use ($course, $context, $run): array {
            $list = (new audit_list((int) $course->id, 0))->export_for_template($this->renderer())['runs'][0];
            $detail = (new audit_detail($run, $context))->export_for_template($this->renderer());
            return [$list['byname'], $list['byprofileurl'], $detail['byname'], $detail['byprofileurl']];
        };

        [$listname, $listurl, $detailname, $detailurl] = $read();
        $this->assertSame([$name, $name], [$listname, $detailname]);
        $this->assertNotSame('', $listurl);
        $this->assertNotSame('', $detailurl);

        $DB->set_field('user', 'deleted', 1, ['id' => $teacherid]);
        $this->assertSame([$removed, '', $removed, ''], $read());
    }

    /**
     * The counter of a page that holds part of the groups, or part of a
     * group's members, names the positions it holds; a page that holds them
     * all, or none, gives the plain count. The web service answers with the
     * same positions, from which the script words the same line.
     *
     * @return void
     */
    public function test_the_counter_names_the_positions_of_the_page(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $groupids = [];
        for ($i = 1; $i <= 20; $i++) {
            $groupids[] = (int) $generator->create_group(['courseid' => $course->id, 'name' => sprintf('Group %02d', $i)])->id;
        }
        for ($i = 0; $i < 25; $i++) {
            $generator->create_and_enrol($course, 'student');
        }
        $this->setAdminUser();
        $run = function (array $groupids) use ($DB, $course, $context): \stdClass {
            $distribution = distribution::build(options::from_array([
                'courseid' => $course->id,
                'groupids' => $groupids,
                'roleid' => (int) current(get_archetype_roles('student'))->id,
                'seed' => 21,
            ]), $context);
            return $DB->get_record('local_groupdist_run', [
                'id' => runlog::create($distribution, (int) get_admin()->id, $context),
            ], '*', MUST_EXIST);
        };
        $counter = fn(\stdClass $run, array $params): string
            => (new audit_detail($run, $context, $params))->export_for_template($this->renderer())['counter'];

        $many = $run($groupids);
        $this->assertSame('Showing 1 to 8 of 20 groups · 25 participants', $counter($many, []));
        $this->assertSame('Showing 9 to 16 of 20 groups · 25 participants', $counter($many, ['page' => 1]));
        $this->assertSame('Showing 17 to 20 of 20 groups · 25 participants', $counter($many, ['page' => 2]));
        $this->assertSame('Showing 0 of 20 groups · 25 participants', $counter($many, ['page' => 3]));
        $this->assertSame('Showing 0 of 0 groups · 0 participants', $counter($many, ['groupquery' => 'nothing']));
        $this->assertSame('Showing 1 of 1 groups', explode(' · ', $counter($many, ['groupquery' => 'Group 07']))[0]);

        foreach ([[0, 1, 8], [1, 9, 16], [2, 17, 20]] as [$page, $from, $to]) {
            $data = \local_groupdist\external\get_audit_sections::execute((int) $many->id, (int) $course->id, '', '', $page);
            $this->assertSame($to, $data['shown'], "page {$page}");
            $this->assertSame($from, $data['shown'] - count($data['sections']) + 1, "page {$page}");
        }

        $one = $run([$groupids[0]]);
        $pinned = ['group' => $groupids[0]];
        $this->assertSame('Showing 1 to 20 of 25 participants', $counter($one, $pinned));
        $this->assertSame('Showing 21 to 25 of 25 participants', $counter($one, $pinned + ['memberpage' => 1]));
        // Control: groups and members that fit on one page keep the plain count.
        $this->assertSame('Showing 1 of 1 groups · 25 participants', $counter($one, []));
        $member = $DB->get_record('user', ['id' => $DB->get_field_sql(
            'SELECT MIN(userid) FROM {local_groupdist_run_user} WHERE runid = ?',
            [$one->id]
        )], '*', MUST_EXIST);
        $this->assertSame('Showing 1 of 1 participants', $counter($one, $pinned + ['userquery' => fullname($member)]));
    }

    /**
     * Every section of the page export carries the "show more" label built from its plain count,
     * since the template prints it with a double stash instead of handing the count to a string helper.
     *
     * @return void
     */
    public function test_every_section_carries_its_show_more_label(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $runid] = $this->seed();

        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $export = (new audit_detail($run, $context))->export_for_template($this->renderer());

        $this->assertNotEmpty($export['sections']);
        foreach ($export['sections'] as $section) {
            $this->assertSame(
                get_string('auditshowmoremembers', 'local_groupdist', (int) $section['remaining']),
                $section['remaininglabel']
            );
        }
    }
}
