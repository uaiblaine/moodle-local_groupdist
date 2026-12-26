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

namespace local_groupdist\backup;

use local_groupdist\local\applier;
use local_groupdist\local\distribution;
use local_groupdist\local\options;
use local_groupdist\local\runlog;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
// Core loads a plugin's own two classes only while it builds a plan, and some tests here read them without one.
require_once($CFG->dirroot . '/local/groupdist/backup/moodle2/backup_local_groupdist_plugin.class.php');
require_once($CFG->dirroot . '/local/groupdist/backup/moodle2/restore_local_groupdist_plugin.class.php');

/**
 * Audit log backup/restore round trip: the settings gate, the id remapping
 * and the pseudonymisation of rows whose user did not travel.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_local_groupdist_plugin
 * @covers     \restore_local_groupdist_plugin
 * @covers     ::local_groupdist_restore_group_member
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Seed a course with two groups, four participants and one completed run.
     *
     * The applier is the admin (not enrolled), which exercises the user
     * annotation: without it the applier would not travel in the backup.
     *
     * @return array [course record, run id, participant user ids].
     */
    private function seed(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group1 = $generator->create_group(['courseid' => $course->id, 'name' => 'Alpha']);
        $group2 = $generator->create_group(['courseid' => $course->id, 'name' => 'Beta']);

        $userids = [];
        foreach (['X', 'X', 'Y', 'Y'] as $city) {
            $user = $generator->create_and_enrol($course, 'student', ['city' => $city]);
            $userids[] = (int) $user->id;
        }

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group1->id, (int) $group2->id],
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            ],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $distribution = distribution::build($options, $context);
        $runid = runlog::create($distribution, (int) get_admin()->id, $context);
        runlog::complete($runid, ['added' => 4, 'failed' => 0]);
        return [$course, (int) $runid, $userids];
    }

    /**
     * Back the course up (its temp directory is what restore_course() reads).
     *
     * Import mode is the quick default, and carries no enrolment: a test about
     * group memberships, which need one, asks for MODE_SAMESITE.
     *
     * @param \stdClass $course The course.
     * @param bool $logs Value for the root logs setting.
     * @param bool $anonymize Value for the root anonymize setting.
     * @param int $mode The backup mode.
     * @return string The backup id (also the temp directory name).
     */
    private function backup_course(
        \stdClass $course,
        bool $logs = true,
        bool $anonymize = false,
        int $mode = \backup::MODE_IMPORT
    ): string {
        global $CFG, $USER;

        // Turn off file logging, otherwise it can't delete the file (Windows).
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        // Outside import mode core clears the directory the restore reads.
        $CFG->keeptempdirectoriesonbackup = true;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $mode,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value(true);
        $bc->get_plan()->get_setting('logs')->set_value($logs);
        $bc->get_plan()->get_setting('anonymize')->set_value($anonymize);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        return $backupid;
    }

    /**
     * Restore a backup into a fresh course.
     *
     * @param string $backupid The backup id.
     * @param \stdClass $course The source course (names the copy).
     * @param string $suffix Shortname suffix for the new course.
     * @param bool $logs Value for the restore-side logs setting.
     * @param bool $groups Value for the restore-side groups setting.
     * @return int The new course id.
     */
    private function restore_course(
        string $backupid,
        \stdClass $course,
        string $suffix,
        bool $logs = true,
        bool $groups = true
    ): int {
        global $USER;

        $newcourseid = \restore_dbops::create_new_course(
            $course->fullname . $suffix,
            $course->shortname . $suffix,
            $course->category
        );
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value(true);
        $rc->get_plan()->get_setting('logs')->set_value($logs);
        $rc->get_plan()->get_setting('groups')->set_value($groups);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return (int) $newcourseid;
    }

    /**
     * The generated course.xml of a backup.
     *
     * @param string $backupid The backup id.
     * @return string The XML.
     */
    private function course_xml(string $backupid): string {
        global $CFG;
        return file_get_contents($CFG->backuptempdir . '/' . $backupid . '/course/course.xml');
    }

    /**
     * Full round trip: the run is recreated in the target course with the
     * applier and participants remapped, the group references (row and
     * snapshot alike) pointing at the restored groups, and the restored flag
     * set; everything else is byte-identical to the source snapshot.
     */
    public function test_roundtrip_restores_the_audit_snapshot(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $runid, $userids] = $this->seed();

        $backupid = $this->backup_course($course);
        $newcourseid = $this->restore_course($backupid, $course, '_rt');

        $runs = $DB->get_records('local_groupdist_run', ['courseid' => $newcourseid]);
        $this->assertCount(1, $runs);
        $run = reset($runs);
        $oldrun = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);

        $this->assertSame(1, (int) $run->restored);
        // The applier is not enrolled: only the annotation carries them over.
        $this->assertSame((int) get_admin()->id, (int) $run->userid);
        $this->assertSame($oldrun->fingerprint, $run->fingerprint);
        $this->assertSame((int) $oldrun->seed, (int) $run->seed);
        $this->assertSame((int) $oldrun->status, (int) $run->status);
        $this->assertSame((int) $oldrun->memberstotal, (int) $run->memberstotal);
        $this->assertSame((int) $oldrun->memberswritten, (int) $run->memberswritten);
        $this->assertSame((int) $oldrun->timecreated, (int) $run->timecreated);
        // A native-field rule names no id: nothing to remap, so the text is untouched.
        $this->assertSame($oldrun->rulesjson, $run->rulesjson);
        $this->assertSame($oldrun->optionsjson, $run->optionsjson);

        // The snapshot keys moved to the restored groups' ids, names intact.
        $newbyname = [];
        foreach (groups_get_all_groups($newcourseid) as $group) {
            $newbyname[$group->name] = (int) $group->id;
        }
        $snapshot = json_decode($run->groupsjson, true);
        $oldsnapshot = json_decode($oldrun->groupsjson, true);
        $this->assertCount(2, $snapshot);
        foreach ($snapshot as $i => $group) {
            $this->assertSame($newbyname[$group['name']], (int) $group['id']);
            $this->assertNotEquals((int) $oldsnapshot[$i]['id'], (int) $group['id']);
            $this->assertSame($oldsnapshot[$i]['name'], $group['name']);
            $this->assertSame($oldsnapshot[$i]['current'], $group['current']);
        }

        // Participant rows: same users (samesite match), values and outcomes
        // preserved, planned group remapped consistently with the snapshot.
        $oldbyname = [];
        foreach (groups_get_all_groups((int) $course->id) as $group) {
            $oldbyname[(int) $group->id] = $group->name;
        }
        $oldrows = array_values($DB->get_records('local_groupdist_run_user', ['runid' => $runid], 'id'));
        $rows = array_values($DB->get_records('local_groupdist_run_user', ['runid' => $run->id], 'id'));
        $this->assertCount(count($oldrows), $rows);
        $this->assertCount(4, $rows);
        foreach ($rows as $i => $row) {
            $this->assertSame((int) $oldrows[$i]->userid, (int) $row->userid);
            $this->assertContains((int) $row->userid, $userids);
            $this->assertSame($oldrows[$i]->valuesjson, $row->valuesjson);
            $this->assertSame((int) $oldrows[$i]->writestatus, (int) $row->writestatus);
            $oldgroupname = $oldbyname[(int) $oldrows[$i]->groupid];
            $this->assertSame($newbyname[$oldgroupname], (int) $row->groupid);
        }

        // The source course keeps its own run untouched.
        $this->assertSame(1, $DB->count_records('local_groupdist_run', ['courseid' => (int) $course->id]));
    }

    /**
     * The backup gate: with the logs setting off the audit never enters the
     * backup file. The same backup with logs on does contain the plugin subtree
     * (asserted by test_restore_without_logs_skips_the_audit()).
     */
    public function test_backup_without_logs_excludes_the_audit(): void {
        global $DB;
        $this->resetAfterTest();
        [$course] = $this->seed();

        $backupid = $this->backup_course($course, false);
        $this->assertStringNotContainsString('plugin_local_groupdist_course', $this->course_xml($backupid));

        $newcourseid = $this->restore_course($backupid, $course, '_nl');
        // Control: the restore pipeline itself ran — the groups arrived.
        $this->assertCount(2, groups_get_all_groups($newcourseid));
        $this->assertSame(0, $DB->count_records('local_groupdist_run', ['courseid' => $newcourseid]));
    }

    /**
     * The anonymize gate: an anonymised backup carries no audit even with
     * logs on — the snapshot values would deanonymise the participants.
     */
    public function test_anonymised_backup_excludes_the_audit(): void {
        global $DB;
        $this->resetAfterTest();
        [$course] = $this->seed();

        $backupid = $this->backup_course($course, true, true);
        $this->assertStringNotContainsString('plugin_local_groupdist_course', $this->course_xml($backupid));

        $newcourseid = $this->restore_course($backupid, $course, '_an');
        // Control: the restore pipeline itself ran — the groups arrived.
        $this->assertCount(2, groups_get_all_groups($newcourseid));
        $this->assertSame(0, $DB->count_records('local_groupdist_run', ['courseid' => $newcourseid]));
    }

    /**
     * The restore-side gate: the backup carries the audit (asserted at the
     * XML level, so the skip is the restore's doing), but a restore with logs
     * off skips it.
     */
    public function test_restore_without_logs_skips_the_audit(): void {
        global $DB;
        $this->resetAfterTest();
        [$course] = $this->seed();

        $backupid = $this->backup_course($course);
        $coursexml = $this->course_xml($backupid);
        $this->assertStringContainsString('plugin_local_groupdist_course', $coursexml);
        $this->assertStringContainsString('<runuser id=', $coursexml);

        $newcourseid = $this->restore_course($backupid, $course, '_rg', false);
        $this->assertCount(2, groups_get_all_groups($newcourseid));
        $this->assertSame(0, $DB->count_records('local_groupdist_run', ['courseid' => $newcourseid]));
    }

    /**
     * Apply a run to a seeded course and add one membership by hand.
     *
     * @return array [course record, run id, seed, userid of the hand-made membership].
     */
    private function seed_applied(): array {
        global $DB;
        [$course, , $userids] = $this->seed();
        $context = \core\context\course::instance($course->id);
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => array_map('intval', array_keys(groups_get_all_groups($course->id))),
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 4242,
        ]);
        $distribution = distribution::build($options, $context);
        $runid = runlog::create($distribution, (int) get_admin()->id, $context);
        runlog::complete($runid, applier::apply($distribution, null, $runid));
        $manual = $this->getDataGenerator()->create_and_enrol($course, 'student');
        groups_add_member((int) current(groups_get_all_groups($course->id))->id, $manual->id);

        $written = $DB->count_records('groups_members', ['component' => 'local_groupdist', 'itemid' => 4242]);
        $this->assertSame(count($userids), $written);
        return [$course, (int) $runid, 4242, (int) $manual->id];
    }

    /**
     * The memberships of a course as "group name/user id" => "component/itemid".
     *
     * @param int $courseid The course id.
     * @return array The memberships, sorted by key.
     */
    private function memberships(int $courseid): array {
        global $DB;
        $rows = $DB->get_records_sql(
            'SELECT gm.id, g.name, gm.userid, gm.component, gm.itemid
               FROM {groups_members} gm
               JOIN {groups} g ON g.id = gm.groupid
              WHERE g.courseid = :courseid',
            ['courseid' => $courseid]
        );
        $memberships = [];
        foreach ($rows as $row) {
            $memberships[$row->name . '/' . (int) $row->userid] = $row->component . '/' . (int) $row->itemid;
        }
        ksort($memberships);
        return $memberships;
    }

    /**
     * The memberships a run wrote come back with their stamp, with the log or without it.
     *
     * @param bool $logs Whether the restore brings the distribution log.
     * @dataProvider restore_logs_provider
     */
    public function test_restore_keeps_the_memberships_a_run_wrote(bool $logs): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $seed, $manualid] = $this->seed_applied();
        $before = $this->memberships((int) $course->id);
        $this->assertCount(5, $before);
        $this->assertCount(4, array_keys($before, 'local_groupdist/' . $seed, true));

        $backupid = $this->backup_course($course, $logs, false, \backup::MODE_SAMESITE);
        $newcourseid = $this->restore_course($backupid, $course, '_gm', $logs);

        $this->assertSame($before, $this->memberships($newcourseid));
        // The hand-made membership is the control: core restores it on its own.
        $this->assertTrue($DB->record_exists_select(
            'groups_members',
            "userid = :userid AND component = '' AND groupid IN (SELECT id FROM {groups} WHERE courseid = :courseid)",
            ['userid' => $manualid, 'courseid' => $newcourseid]
        ));
        // The log follows its own setting, and the seed is spent in the copy either way.
        $this->assertSame($logs ? 2 : 0, $DB->count_records('local_groupdist_run', ['courseid' => $newcourseid]));
        $this->assertTrue(runlog::is_seed_spent($newcourseid, $seed));
    }

    /**
     * Data provider: the restore with and without course logs.
     *
     * @return array The cases.
     */
    public static function restore_logs_provider(): array {
        return [
            'with the log' => [true],
            'without the log' => [false],
        ];
    }

    /**
     * The callback core asks answers a strict boolean: core reads null as "restored".
     */
    public function test_the_restore_callback_reports_what_it_did(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        $enrolled = $generator->create_and_enrol($course, 'student');
        $outsider = $generator->create_user();
        $step = $this->createStub(\restore_groups_members_structure_step::class);
        $answer = fn(\stdClass $user): mixed => component_callback('local_groupdist', 'restore_group_member', [
            $step,
            (object) ['groupid' => $group->id, 'userid' => $user->id, 'component' => 'local_groupdist', 'itemid' => '77'],
        ], 'core default');

        $this->assertTrue($answer($enrolled));
        $row = $DB->get_record('groups_members', ['groupid' => $group->id, 'userid' => $enrolled->id], '*', MUST_EXIST);
        $this->assertSame('local_groupdist', $row->component);
        $this->assertSame(77, (int) $row->itemid);

        // Not enrolled in the target: nothing is written, and core is told so.
        $this->assertFalse($answer($outsider));
        $this->assertFalse($DB->record_exists('groups_members', ['groupid' => $group->id, 'userid' => $outsider->id]));
    }

    /**
     * Rows pseudonymised before the backup stay pseudonymised through the
     * round trip: userid 0 maps to nothing and the values stay blanked.
     */
    public function test_roundtrip_keeps_pseudonymised_rows(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $userids] = $this->seed();
        runlog::pseudonymise_user($userids[0]);

        $backupid = $this->backup_course($course);
        $newcourseid = $this->restore_course($backupid, $course, '_ps');

        $runs = $DB->get_records('local_groupdist_run', ['courseid' => $newcourseid]);
        $run = reset($runs);
        $rows = array_values($DB->get_records('local_groupdist_run_user', ['runid' => $run->id], 'id'));
        $this->assertCount(4, $rows);
        $pseudonymised = array_values(array_filter($rows, function (\stdClass $row): bool {
            return (int) $row->userid === 0;
        }));
        $this->assertCount(1, $pseudonymised);
        $this->assertSame('', $pseudonymised[0]->valuesjson);
        // The other participants still map to their users.
        foreach ($rows as $row) {
            if ((int) $row->userid !== 0) {
                $this->assertContains((int) $row->userid, $userids);
                $this->assertNotSame('', $row->valuesjson);
            }
        }
    }

    /**
     * Seed a course whose run carries one rule of each id-bearing kind.
     *
     * Rules: a course group ("Lab", not a destination), a grade item, a custom
     * profile field, a cohort, and the city as the native control.
     *
     * @return array [course record, run id].
     */
    private function seed_rule_kinds(): array {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        require_once($CFG->dirroot . '/user/profile/lib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $destination = $generator->create_group(['courseid' => $course->id, 'name' => 'Alpha']);
        $lab = $generator->create_group(['courseid' => $course->id, 'name' => 'Lab']);
        $item = $generator->create_grade_item(['courseid' => $course->id, 'itemname' => 'Midterm']);
        $field = $generator->create_custom_profile_field([
            'shortname' => 'shift',
            'name' => 'Shift',
            'datatype' => 'text',
            'visible' => PROFILE_VISIBLE_ALL,
        ]);
        $cohort = $generator->create_cohort(['name' => 'Bolsistas']);
        foreach ([80, 60, 40, 20] as $i => $grade) {
            $user = $generator->create_and_enrol($course, 'student', ['city' => 'Recife']);
            $generator->create_grade_grade(['itemid' => $item->id, 'userid' => $user->id, 'grade' => $grade]);
            profile_save_data((object) ['id' => $user->id, 'profile_field_shift' => 'Noite']);
            if ($i < 2) {
                $generator->create_group_member(['groupid' => $lab->id, 'userid' => $user->id]);
                cohort_add_member($cohort->id, $user->id);
            }
        }

        $this->setAdminUser();
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $destination->id],
            'affinityrules' => [
                ['source' => 'group_' . $lab->id, 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'grade_' . $item->id, 'mode' => options::AFFINITY_BALANCE],
                ['source' => 'profile_' . $field->id, 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'cohort_' . $cohort->id, 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            ],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'seed' => 42,
        ]);
        $runid = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        runlog::complete($runid, ['added' => 4, 'failed' => 0]);
        return [$course, (int) $runid];
    }

    /**
     * The restored run's rules and an admin reader over them.
     *
     * @param int $courseid The restored course id.
     * @return array [rules, rule info as the admin reads it].
     */
    private function restored_rules(int $courseid): array {
        global $DB;
        $runs = $DB->get_records('local_groupdist_run', ['courseid' => $courseid]);
        $this->assertCount(1, $runs);
        $run = reset($runs);
        $reader = new \local_groupdist\local\auditreader($run, \core\context\course::instance($courseid));
        return [json_decode($run->rulesjson, true)['rules'], $reader->get_rule_info()];
    }

    /**
     * A same-site restore points a group rule at the restored group, keeps
     * the site's profile field and cohort rules, and marks the grade item rule
     * unresolved (masked for every reader, the admin included).
     *
     * The control is the source run, where the admin reads every rule.
     *
     * @return void
     */
    public function test_a_same_site_restore_remaps_rule_sources(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $runid] = $this->seed_rule_kinds();
        $oldrun = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $oldinfo = (new \local_groupdist\local\auditreader($oldrun, \core\context\course::instance($course->id)))
            ->get_rule_info();
        $this->assertSame([false, false, false, false, false], array_column($oldinfo, 'masked'));

        $newcourseid = $this->restore_course($this->backup_course($course), $course, '_ss');
        [$rules, $info] = $this->restored_rules($newcourseid);
        $newlab = (int) $DB->get_field('groups', 'id', ['courseid' => $newcourseid, 'name' => 'Lab'], MUST_EXIST);
        $this->assertSame('group_' . $newlab, $rules[0]['source']);
        $this->assertArrayNotHasKey('unresolved', $rules[0]);
        $this->assertTrue($rules[1]['unresolved']);
        $this->assertStringStartsWith('grade_', $rules[1]['source']);
        foreach ([2, 3, 4] as $i) {
            $this->assertArrayNotHasKey('unresolved', $rules[$i], (string) $i);
        }
        $this->assertSame([false, true, false, false, false], array_column($info, 'masked'));
        $this->assertSame(get_string('groupsourcelabel', 'local_groupdist', 'Lab'), $info[0]['label']);
    }

    /**
     * A restore from another site marks the profile field and cohort rules
     * unresolved too: their ids name the other site's objects. The cohort
     * rule's label, which names that cohort, reads generically; the profile
     * field keeps its name. The native city rule stays resolved (control).
     *
     * @return void
     */
    public function test_a_restore_from_another_site_masks_site_objects(): void {
        global $CFG;
        $this->resetAfterTest();
        [$course] = $this->seed_rule_kinds();

        $backupid = $this->backup_course($course);
        $file = $CFG->backuptempdir . '/' . $backupid . '/moodle_backup.xml';
        $xml = file_get_contents($file);
        $count = 0;
        $xml = preg_replace(
            '~<original_site_identifier_hash>[^<]*</original_site_identifier_hash>~',
            '<original_site_identifier_hash>' . md5('another site') . '</original_site_identifier_hash>',
            $xml,
            -1,
            $count
        );
        $this->assertSame(1, $count);
        file_put_contents($file, $xml);

        $newcourseid = $this->restore_course($backupid, $course, '_os');
        [$rules, $info] = $this->restored_rules($newcourseid);
        $this->assertTrue($rules[2]['unresolved']);
        $this->assertTrue($rules[3]['unresolved']);
        $this->assertArrayNotHasKey('unresolved', $rules[4]);
        $this->assertSame([false, true, true, true, false], array_column($info, 'masked'));
        $this->assertSame('Shift', $info[2]['label']);
        $this->assertSame(get_string('auditmaskedcohortlabel', 'local_groupdist'), $info[3]['label']);
    }

    /**
     * Groups the restore did not carry get negative stand-in ids, the same in
     * the snapshot and in every row, below the page's -1 sentinel, and a group
     * rule left without its group is unresolved (its source keeps its kind).
     * The reader shows the section as since deleted, with its members.
     *
     * The control is test_a_same_site_restore_remaps_rule_sources(), where the
     * groups travel and the same rule maps to the restored group.
     *
     * @return void
     */
    public function test_groups_left_behind_get_stand_in_ids(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $runid] = $this->seed_rule_kinds();
        $oldrun = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $oldids = array_column(json_decode($oldrun->groupsjson, true), 'id');
        $oldsource = json_decode($oldrun->rulesjson, true)['rules'][0]['source'];

        $newcourseid = $this->restore_course($this->backup_course($course), $course, '_ng', true, false);
        $this->assertCount(0, groups_get_all_groups($newcourseid));
        [$rules, $info] = $this->restored_rules($newcourseid);
        $this->assertSame($oldsource, $rules[0]['source']);
        $this->assertTrue($rules[0]['unresolved']);
        $this->assertTrue($info[0]['masked']);

        $runs = $DB->get_records('local_groupdist_run', ['courseid' => $newcourseid]);
        $run = reset($runs);
        $newids = array_column(json_decode($run->groupsjson, true), 'id');
        $this->assertSame([-2], $newids);
        $standin = array_combine($oldids, $newids);

        $oldrows = array_values($DB->get_records('local_groupdist_run_user', ['runid' => $runid], 'id'));
        $rows = array_values($DB->get_records('local_groupdist_run_user', ['runid' => $run->id], 'id'));
        $this->assertCount(4, $rows);
        foreach ($rows as $i => $row) {
            $this->assertSame($standin[(int) $oldrows[$i]->groupid], (int) $row->groupid);
        }

        $sections = (new \local_groupdist\local\auditreader($run, \core\context\course::instance($newcourseid)))
            ->get_sections('', '', 0, 8)['sections'];
        $this->assertSame([-2], array_column($sections, 'id'));
        $this->assertTrue($sections[0]['deleted']);
        $this->assertSame(4, $sections[0]['membertotal']);
    }

    /**
     * A restore plugin over a task whose root settings are the given ones.
     *
     * @param array $settings Setting name => value; a name left out does not exist.
     * @return \restore_local_groupdist_plugin The plugin.
     */
    private function plugin_with_settings(array $settings): \restore_local_groupdist_plugin {
        $task = $this->createMock(\restore_task::class);
        $task->method('setting_exists')->willReturnCallback(fn(string $name): bool => array_key_exists($name, $settings));
        $task->method('get_setting_value')->willReturnCallback(fn(string $name) => $settings[$name]);
        $step = $this->createMock(\restore_structure_step::class);
        $step->method('get_task')->willReturn($task);
        return new \restore_local_groupdist_plugin('local', 'groupdist', $step);
    }

    /**
     * The audit rows name participants, so a restore brings them only with the
     * users, whatever the logs setting says. Core makes logs depend on users in
     * its own plan; the plugin asks both, as its backup side does.
     *
     * Control: both settings on.
     *
     * @return void
     */
    public function test_the_audit_needs_the_users_setting_too(): void {
        $method = new \ReflectionMethod(\restore_local_groupdist_plugin::class, 'include_audit');
        $this->assertFalse($method->invoke($this->plugin_with_settings(['logs' => true, 'users' => false])));
        $this->assertFalse($method->invoke($this->plugin_with_settings(['logs' => true])));
        $this->assertFalse($method->invoke($this->plugin_with_settings(['logs' => false, 'users' => true])));
        $this->assertTrue($method->invoke($this->plugin_with_settings(['logs' => true, 'users' => true])));
    }

    /**
     * A restored snapshot keeps only core's four visibility values; anything
     * else, from whatever site made the backup, is stored as NONE.
     *
     * Control: a known value and a snapshot entry without the key pass unchanged.
     *
     * @return void
     */
    public function test_a_restored_snapshot_keeps_only_core_visibilities(): void {
        $method = new \ReflectionMethod(\restore_local_groupdist_plugin::class, 'remap_groupsjson');
        $plugin = $this->plugin_with_settings([]);
        $snapshot = [
            ['id' => 0, 'name' => 'a', 'visibility' => 9],
            ['id' => 0, 'name' => 'b', 'visibility' => 'open'],
            ['id' => 0, 'name' => 'c', 'visibility' => -1],
            ['id' => 0, 'name' => 'd', 'visibility' => GROUPS_VISIBILITY_MEMBERS],
            ['id' => 0, 'name' => 'e'],
        ];
        $restored = json_decode($method->invoke($plugin, json_encode($snapshot)), true);
        $this->assertSame(
            [GROUPS_VISIBILITY_NONE, GROUPS_VISIBILITY_NONE, GROUPS_VISIBILITY_NONE, GROUPS_VISIBILITY_MEMBERS],
            array_column($restored, 'visibility')
        );
        $this->assertArrayNotHasKey('visibility', $restored[4]);
    }

    /**
     * A restored run whose participants did not all travel loses the warning
     * values only they held, as a deletion would: a backup made before
     * deletions erased them still carries them.
     *
     * Control: a run of the same backup whose holders travelled keeps its value.
     *
     * @return void
     */
    public function test_a_restore_erases_values_no_restored_participant_holds(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $groupids = [];
        foreach (['Alpha', 'Beta'] as $name) {
            $groupids[] = (int) $generator->create_group(['courseid' => $course->id, 'name' => $name])->id;
        }
        for ($i = 0; $i < 3; $i++) {
            $generator->create_and_enrol($course, 'student', ['city' => 'Olinda']);
        }
        $this->setAdminUser();
        $runids = [];
        foreach ([42, 43] as $seed) {
            $options = options::from_array([
                'courseid' => $course->id,
                'groupids' => $groupids,
                'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_APART]],
                'roleid' => (int) current(get_archetype_roles('student'))->id,
                'seed' => $seed,
            ]);
            $runids[$seed] = runlog::create(distribution::build($options, $context), (int) get_admin()->id, $context);
        }
        // The first run's participants pseudonymised the way earlier versions did: warnings untouched.
        $DB->set_field('local_groupdist_run_user', 'userid', 0, ['runid' => $runids[42]]);
        $DB->set_field('local_groupdist_run_user', 'valuesjson', '', ['runid' => $runids[42]]);

        $newcourseid = $this->restore_course($this->backup_course($course), $course, '_wv');
        $values = [];
        foreach ($DB->get_records('local_groupdist_run', ['courseid' => $newcourseid], 'seed') as $run) {
            $apart = array_filter(
                json_decode($run->warningsjson, true),
                fn(array $warning): bool => $warning['type'] === \local_groupdist\local\allocator::WARNING_APART
            );
            $values[(int) $run->seed] = array_column($apart, 'value');
        }
        $this->assertSame([42 => [''], 43 => ['Olinda']], $values);
    }
}
