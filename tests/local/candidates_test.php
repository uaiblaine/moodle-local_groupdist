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
 * Candidate query tests.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\local\candidates
 */
final class candidates_test extends \advanced_testcase {
    /**
     * Base options for a course.
     *
     * @param int $courseid The course id.
     * @param array $overrides Option overrides.
     * @return options The options.
     */
    private function make_options(int $courseid, array $overrides = []): options {
        return options::from_array($overrides + [
            'courseid' => $courseid,
            'groupids' => [],
            'allocateby' => options::ALLOCATE_LASTNAME,
            'seed' => 1,
        ]);
    }

    /**
     * Only enrolled users come back; the role filter narrows further.
     */
    public function test_role_filter(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $generator->create_user();

        $this->setAdminUser();
        $all = candidates::fetch($this->make_options($course->id), $context);
        $ids = array_map('intval', array_keys($all));
        $this->assertContains((int) $student->id, $ids);
        $this->assertContains((int) $teacher->id, $ids);
        $this->assertCount(2, $ids);

        $studentrole = current(get_archetype_roles('student'));
        $onlystudents = candidates::fetch(
            $this->make_options($course->id, ['roleid' => (int) $studentrole->id]),
            $context
        );
        $this->assertSame([(int) $student->id], array_map('intval', array_keys($onlystudents)));
    }

    /**
     * Cohort filter keeps cohort members only.
     */
    public function test_cohort_filter(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $inside = $generator->create_and_enrol($course);
        $generator->create_and_enrol($course);
        $cohort = $generator->create_cohort();
        cohort_add_member($cohort->id, $inside->id);

        $this->setAdminUser();
        $result = candidates::fetch($this->make_options($course->id, ['cohortid' => (int) $cohort->id]), $context);
        $this->assertSame([(int) $inside->id], array_map('intval', array_keys($result)));
    }

    /**
     * Suspended enrolments are excluded when onlyactive is on — with a control
     * proving the filter (not an empty course) removed the user.
     */
    public function test_only_active_enrolments(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $active = $generator->create_and_enrol($course);
        $suspended = $generator->create_and_enrol($course, 'student', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);

        $this->setAdminUser();

        // Control: with the filter off the suspended user IS a candidate.
        $without = candidates::fetch($this->make_options($course->id, ['onlyactive' => 0]), $context);
        $this->assertContains((int) $suspended->id, array_map('intval', array_keys($without)));

        $with = candidates::fetch($this->make_options($course->id, ['onlyactive' => 1]), $context);
        $ids = array_map('intval', array_keys($with));
        $this->assertContains((int) $active->id, $ids);
        $this->assertNotContains((int) $suspended->id, $ids);
    }

    /**
     * An editing teacher in the course who may not view suspended users.
     *
     * @param \stdClass $course The course.
     * @param \core\context\course $context Its context.
     * @return \stdClass The teacher, already checked to lack the capability.
     */
    private function teacher_without_viewsuspendedusers(\stdClass $course, \core\context\course $context): \stdClass {
        global $DB;

        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        role_change_permission($roleid, $context, 'moodle/course:viewsuspendedusers', CAP_PROHIBIT);
        // Precondition: the override took, so fetch() really runs without the capability.
        $this->assertFalse(has_capability('moodle/course:viewsuspendedusers', $context, $teacher));
        return $teacher;
    }

    /**
     * Without the viewsuspendedusers capability, onlyactive is forced on.
     *
     * The admin fetch is the control that the suspended user is otherwise a
     * candidate, and the active user is the control that the forced fetch
     * returns candidates at all.
     */
    public function test_only_active_forced_without_capability(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $active = $generator->create_and_enrol($course);
        $suspended = $generator->create_and_enrol($course, 'student', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $teacher = $this->teacher_without_viewsuspendedusers($course, $context);
        $options = $this->make_options($course->id, ['onlyactive' => 0]);

        $this->setAdminUser();
        $this->assertContains((int) $suspended->id, array_map('intval', array_keys(candidates::fetch($options, $context))));

        $this->setUser($teacher);
        $ids = array_map('intval', array_keys(candidates::fetch($options, $context)));
        $this->assertContains((int) $active->id, $ids);
        $this->assertNotContains((int) $suspended->id, $ids);
    }

    /**
     * The future-start option includes active-but-not-started enrolments while
     * suspended enrolments stay out — with controls on both sides.
     */
    public function test_includefuture_enrolments(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $active = $generator->create_and_enrol($course);
        $future = $generator->create_and_enrol($course, 'student', null, 'manual', time() + WEEKSECS);
        $suspended = $generator->create_and_enrol($course, 'student', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);

        $this->setAdminUser();

        // Control: only-active alone excludes the future-start enrolment.
        $without = candidates::fetch($this->make_options($course->id, ['onlyactive' => 1]), $context);
        $ids = array_map('intval', array_keys($without));
        $this->assertContains((int) $active->id, $ids);
        $this->assertNotContains((int) $future->id, $ids);

        $with = candidates::fetch(
            $this->make_options($course->id, ['onlyactive' => 1, 'includefuture' => 1]),
            $context
        );
        $ids = array_map('intval', array_keys($with));
        $this->assertContains((int) $active->id, $ids);
        $this->assertContains((int) $future->id, $ids);
        // Future-start is not suspended: the suspended user stays out.
        $this->assertNotContains((int) $suspended->id, $ids);
    }

    /**
     * Without viewsuspendedusers the future-start option is forced off, like
     * the only-active filter itself.
     *
     * Controls as in test_only_active_forced_without_capability(): the admin
     * fetch includes the future-start user, and the forced fetch still returns
     * the active one.
     */
    public function test_includefuture_forced_off_without_capability(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $active = $generator->create_and_enrol($course);
        $future = $generator->create_and_enrol($course, 'student', null, 'manual', time() + WEEKSECS);
        $teacher = $this->teacher_without_viewsuspendedusers($course, $context);
        $options = $this->make_options($course->id, ['onlyactive' => 1, 'includefuture' => 1]);

        $this->setAdminUser();
        $this->assertContains((int) $future->id, array_map('intval', array_keys(candidates::fetch($options, $context))));

        $this->setUser($teacher);
        $ids = array_map('intval', array_keys(candidates::fetch($options, $context)));
        $this->assertContains((int) $active->id, $ids);
        $this->assertNotContains((int) $future->id, $ids);
    }

    /**
     * A cohort rule yields the binary membership column: '1' for members,
     * empty for everyone else.
     */
    public function test_cohort_rule_column(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $member = $generator->create_and_enrol($course);
        $outsider = $generator->create_and_enrol($course);
        $cohort = $generator->create_cohort();
        cohort_add_member($cohort->id, $member->id);

        $this->setAdminUser();
        $result = candidates::fetch($this->make_options($course->id, [
            'affinityrules' => [['source' => 'cohort_' . $cohort->id, 'mode' => options::AFFINITY_APART]],
        ]), $context);

        $this->assertSame('1', $result[(int) $member->id]->affinity0);
        $this->assertNull($result[(int) $outsider->id]->affinity0);
    }

    /**
     * A course group rule yields the same binary membership column.
     */
    public function test_group_rule_column(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $member = $generator->create_and_enrol($course);
        $outsider = $generator->create_and_enrol($course);
        $source = $generator->create_group(['courseid' => $course->id, 'name' => 'Lab team']);
        $generator->create_group_member(['groupid' => $source->id, 'userid' => $member->id]);

        $this->setAdminUser();
        $result = candidates::fetch($this->make_options($course->id, [
            'affinityrules' => [['source' => 'group_' . $source->id, 'mode' => options::AFFINITY_APART]],
        ]), $context);

        $this->assertSame('1', $result[(int) $member->id]->affinity0);
        $this->assertNull($result[(int) $outsider->id]->affinity0);
    }

    /**
     * A membership this same run wrote is invisible to the group value column.
     *
     * {@see candidates::fetch()} explains why every recompute skips the rows
     * stamped with this run's seed. The clause can only match when the source
     * group is also a destination, so that is what this fixture seeds.
     */
    public function test_group_rule_column_ignores_this_runs_own_writes(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $ourwrite = $generator->create_and_enrol($course);
        $preexisting = $generator->create_and_enrol($course);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Destination']);

        // One row written by this very run, one that was already there.
        groups_add_member($group->id, $ourwrite->id, 'local_groupdist', 4242);
        groups_add_member($group->id, $preexisting->id);

        $this->setAdminUser();
        /* ignoregrouped off, so both users survive the candidate filter and
           the value column is the only thing under test. */
        $result = candidates::fetch($this->make_options($course->id, [
            'groupids' => [(int) $group->id],
            'ignoregrouped' => false,
            'seed' => 4242,
            'affinityrules' => [['source' => 'group_' . $group->id, 'mode' => options::AFFINITY_APART]],
        ]), $context);

        // The control: a membership this run did not write is still seen, so a
        // failure above is the seed clause and not an empty query.
        $this->assertSame('1', $result[(int) $preexisting->id]->affinity0);
        $this->assertNull($result[(int) $ourwrite->id]->affinity0);

        // ...and under a different seed that same row becomes visible again.
        $other = candidates::fetch($this->make_options($course->id, [
            'groupids' => [(int) $group->id],
            'ignoregrouped' => false,
            'seed' => 99,
            'affinityrules' => [['source' => 'group_' . $group->id, 'mode' => options::AFFINITY_APART]],
        ]), $context);
        $this->assertSame('1', $other[(int) $ourwrite->id]->affinity0);
    }

    /**
     * "Ignore grouped" excludes members of the SELECTED groups only.
     */
    public function test_ignoregrouped_scoped_to_selected_groups(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $selected = $generator->create_group(['courseid' => $course->id]);
        $othergroup = $generator->create_group(['courseid' => $course->id]);
        $inselected = $generator->create_and_enrol($course);
        $inother = $generator->create_and_enrol($course);
        $free = $generator->create_and_enrol($course);
        $generator->create_group_member(['groupid' => $selected->id, 'userid' => $inselected->id]);
        $generator->create_group_member(['groupid' => $othergroup->id, 'userid' => $inother->id]);

        $this->setAdminUser();
        $result = candidates::fetch($this->make_options($course->id, [
            'groupids' => [(int) $selected->id],
            'ignoregrouped' => 1,
        ]), $context);
        $ids = array_map('intval', array_keys($result));

        $this->assertNotContains((int) $inselected->id, $ids);
        // Deliberate deviation from autogroup: membership in a NON-selected
        // group does not exclude a user.
        $this->assertContains((int) $inother->id, $ids);
        $this->assertContains((int) $free->id, $ids);
    }

    /**
     * Native and custom affinity columns ride along with the candidates.
     */
    public function test_affinity_columns(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);

        $user = $generator->create_and_enrol($course);
        $user->city = 'Fortaleza';
        user_update_user($user, false);

        $field = $generator->create_custom_profile_field([
            'shortname' => 'campus',
            'name' => 'Campus',
            'datatype' => 'text',
        ]);
        profile_save_data((object) ['id' => $user->id, 'profile_field_campus' => 'Sobral']);

        $this->setAdminUser();

        $bycity = candidates::fetch(
            $this->make_options($course->id, [
                'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
            ]),
            $context
        );
        $this->assertSame('Fortaleza', $bycity[(int) $user->id]->affinity0);

        $bycustom = candidates::fetch(
            $this->make_options($course->id, [
                'affinityrules' => [['source' => 'profile_' . $field->id, 'mode' => options::AFFINITY_TOGETHER]],
            ]),
            $context
        );
        $this->assertSame('Sobral', $bycustom[(int) $user->id]->affinity0);
    }

    /**
     * Memberships stamped by the run itself do not disqualify a candidate —
     * that is what lets an interrupted apply resume the identical plan.
     */
    public function test_ignoregrouped_excludes_own_run_writes(): void {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $user = $generator->create_and_enrol($course);

        $this->setAdminUser();
        $options = $this->make_options($course->id, [
            'groupids' => [(int) $group->id],
            'ignoregrouped' => 1,
            'seed' => 77,
        ]);

        // A membership written by this very run (itemid = seed) is invisible...
        groups_add_member($group->id, $user->id, 'local_groupdist', 77);
        $result = candidates::fetch($options, $context);
        $this->assertContains((int) $user->id, array_map('intval', array_keys($result)));

        // ...while a foreign membership excludes the user as usual (control).
        $options->seed = 78;
        $result = candidates::fetch($options, $context);
        $this->assertNotContains((int) $user->id, array_map('intval', array_keys($result)));
    }

    /**
     * A grade rule yields each candidate's final grade as a fixed five-decimal
     * string, whatever the database returns; no grade row, or a row whose
     * final grade is null, yields no value.
     *
     * @return void
     */
    public function test_grade_rule_column(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $item = $generator->create_grade_item(['courseid' => $course->id, 'itemname' => 'Midterm']);

        $graded = $generator->create_and_enrol($course);
        $whole = $generator->create_and_enrol($course);
        $nullgrade = $generator->create_and_enrol($course);
        $nogrades = $generator->create_and_enrol($course);
        $generator->create_grade_grade(['itemid' => $item->id, 'userid' => $graded->id, 'grade' => 78.255]);
        $generator->create_grade_grade(['itemid' => $item->id, 'userid' => $whole->id, 'grade' => 90]);
        $generator->create_grade_grade(['itemid' => $item->id, 'userid' => $nullgrade->id, 'grade' => 10]);
        $DB->set_field('grade_grades', 'finalgrade', null, ['itemid' => $item->id, 'userid' => $nullgrade->id]);

        $this->setAdminUser();
        $result = candidates::fetch($this->make_options($course->id, [
            'affinityrules' => [['source' => 'grade_' . $item->id, 'mode' => options::AFFINITY_BALANCE]],
        ]), $context);

        $this->assertSame('78.25500', $result[(int) $graded->id]->affinity0);
        $this->assertSame('90.00000', $result[(int) $whole->id]->affinity0);
        $this->assertNull($result[(int) $nullgrade->id]->affinity0);
        $this->assertNull($result[(int) $nogrades->id]->affinity0);
    }

    /**
     * A grade rule reads its item within the course: another course's item
     * yields no value for anybody, while the course's own item (the control,
     * with the same user and grade) yields it.
     *
     * @return void
     */
    public function test_grade_rule_ignores_another_courses_item(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $elsewhere = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $own = $generator->create_grade_item(['courseid' => $course->id, 'itemname' => 'Own']);
        $foreign = $generator->create_grade_item(['courseid' => $elsewhere->id, 'itemname' => 'Foreign']);

        $user = $generator->create_and_enrol($course);
        $generator->create_grade_grade(['itemid' => $own->id, 'userid' => $user->id, 'grade' => 55]);
        $generator->create_grade_grade(['itemid' => $foreign->id, 'userid' => $user->id, 'grade' => 99]);

        $this->setAdminUser();
        $fetch = fn(int $itemid) => candidates::fetch($this->make_options($course->id, [
            'affinityrules' => [['source' => 'grade_' . $itemid, 'mode' => options::AFFINITY_BALANCE]],
        ]), $context);

        $this->assertSame('55.00000', $fetch((int) $own->id)[(int) $user->id]->affinity0);
        $this->assertNull($fetch((int) $foreign->id)[(int) $user->id]->affinity0);
    }

    /**
     * Every per-user lookup gives the same answer in chunks as in one IN list:
     * with chunks of two ids, five candidates cross two boundaries in each of
     * the profile field, cohort, group and grade lookups and the
     * future-enrolment marker, and every column still carries a value.
     *
     * @return void
     */
    public function test_chunked_lookups_give_the_unchunked_answer(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->dirroot . '/user/profile/lib.php');
        require_once($CFG->dirroot . '/local/groupdist/tests/fixtures/small_chunk_candidates.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $field = $generator->create_custom_profile_field(['shortname' => 'team', 'name' => 'Team', 'datatype' => 'text']);
        $cohort = $generator->create_cohort();
        $source = $generator->create_group(['courseid' => $course->id]);
        $item = $generator->create_grade_item(['courseid' => $course->id, 'itemname' => 'Midterm']);

        for ($i = 0; $i < 5; $i++) {
            $user = $generator->create_and_enrol($course);
            profile_save_custom_fields($user->id, ['team' => 'T' . ($i % 2)]);
            if ($i % 2) {
                cohort_add_member($cohort->id, $user->id);
                groups_add_member($source->id, $user->id);
            }
            $generator->create_grade_grade(['itemid' => $item->id, 'userid' => $user->id, 'grade' => 50 + $i]);
        }
        $future = $generator->create_user();
        $generator->enrol_user($future->id, $course->id, 'student', 'manual', time() + DAYSECS);

        $this->setAdminUser();
        $options = $this->make_options($course->id, [
            'onlyactive' => 1,
            'includefuture' => 1,
            'affinityrules' => [
                ['source' => 'profile_' . $field->id, 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'cohort_' . $cohort->id, 'mode' => options::AFFINITY_APART],
                ['source' => 'group_' . $source->id, 'mode' => options::AFFINITY_APART],
                ['source' => 'grade_' . $item->id, 'mode' => options::AFFINITY_BALANCE],
            ],
        ]);

        $before = $DB->perf_get_queries();
        $whole = candidates::fetch($options, $context);
        $single = $DB->perf_get_queries() - $before;
        $before = $DB->perf_get_queries();
        $chunked = small_chunk_candidates::fetch($options, $context);
        $this->assertGreaterThan($single, $DB->perf_get_queries() - $before, 'The lookups did not run in chunks.');

        $this->assertCount(6, $whole);
        $this->assertEquals($whole, $chunked);
        foreach (['affinity0', 'affinity1', 'affinity2', 'affinity3'] as $column) {
            $this->assertNotEmpty(array_filter(array_column($whole, $column)), "The {$column} column is empty.");
        }
        $this->assertSame(1, count(array_filter(array_column($whole, 'futurestart'))));
    }
}
