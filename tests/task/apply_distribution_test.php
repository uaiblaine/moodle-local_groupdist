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

namespace local_groupdist\task;

use local_groupdist\local\distribution;
use local_groupdist\local\options;

/**
 * Adhoc apply task tests, most importantly the fingerprint staleness guard.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\task\apply_distribution
 */
final class apply_distribution_test extends \advanced_testcase {
    /**
     * Prepare a course with one group and users, returning options + fingerprint.
     *
     * @return array [course, context, group, options, fingerprint, runid].
     */
    private function make_plan(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_and_enrol($course);
        $generator->create_and_enrol($course);

        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'seed' => 11,
        ]);
        $distribution = distribution::build($options, $context);
        $runid = \local_groupdist\local\runlog::create($distribution, (int) get_admin()->id, $context);
        return [$course, $context, $group, $options, $distribution->fingerprint, $runid];
    }

    /**
     * A matching fingerprint writes the memberships and fills the task's
     * progress bar.
     */
    public function test_execute_applies_on_matching_fingerprint(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, , $group, $options, $fingerprint, $runid] = $this->make_plan();

        $task = apply_distribution::create($options, $fingerprint, $runid);
        $task->set_userid(get_admin()->id);
        $taskid = \core\task\manager::queue_adhoc_task($task);
        $task->set_id($taskid);
        $task->initialise_progress();

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/applied distribution/');
        $task->execute();

        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
        // The owner is told the background run finished.
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertSame('applyresult', $messages[0]->eventtype);
        // The stored progress bar the status page polls was moved to the end.
        $idnumber = \core\output\stored_progress_bar::convert_to_idnumber(apply_distribution::class, $taskid);
        $this->assertEquals(100, $DB->get_field('stored_progress', 'percentcompleted', ['idnumber' => $idnumber]));
    }

    /**
     * Initialising a queued task's progress stores its bar as pending where
     * core supports a pending bar, so the status page shows it before the task
     * starts; where core has no pending state, no row exists until then.
     *
     * The precondition is that queueing alone stores nothing. Changes that
     * must make it fail: initialise_progress() no longer calling core's
     * initialise_stored_progress() where it exists.
     *
     * @return void
     */
    public function test_initialise_progress_records_a_pending_bar_where_core_can(): void {
        global $DB;
        $this->resetAfterTest();
        [, , , $options, $fingerprint, $runid] = $this->make_plan();

        $task = apply_distribution::create($options, $fingerprint, $runid);
        $task->set_userid(get_admin()->id);
        $taskid = \core\task\manager::queue_adhoc_task($task);
        $task->set_id($taskid);
        $idnumber = \core\output\stored_progress_bar::convert_to_idnumber(apply_distribution::class, $taskid);
        $this->assertFalse($DB->record_exists('stored_progress', ['idnumber' => $idnumber]));

        $task->initialise_progress();

        $this->assertSame(
            method_exists($task, 'initialise_stored_progress'),
            $DB->record_exists('stored_progress', ['idnumber' => $idnumber])
        );
    }

    /**
     * The staleness guard: a fingerprint mismatch writes nothing.
     * test_execute_applies_on_matching_fingerprint() is the control: the same
     * plan does write when nothing changed.
     */
    public function test_execute_refuses_stale_fingerprint(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , $group, $options, $fingerprint, $runid] = $this->make_plan();

        // The world changes after the preview: a new enrolment.
        $this->getDataGenerator()->create_and_enrol($course);

        $task = apply_distribution::create($options, $fingerprint, $runid);
        $task->set_userid(get_admin()->id);
        $taskid = \core\task\manager::queue_adhoc_task($task);
        $task->set_id($taskid);
        $task->initialise_progress();

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/fingerprint mismatch/');
        $task->execute();

        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));
        // The abort is not silent: the owner receives a notification.
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(1, $messages);
        $this->assertSame(get_string('applymessagestalebody', 'local_groupdist'), $messages[0]->fullmessage);
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $this->assertSame(\local_groupdist\local\runlog::STATUS_ABORTED, (int) $run->status);
        $this->assertSame(0, (int) $run->memberswritten);
    }

    /**
     * A retried task that turns stale after an earlier attempt wrote part of
     * the plan keeps those memberships, and says so: the run records them as
     * written and the owner is not told that nothing was written.
     * test_execute_refuses_stale_fingerprint() is the control with no
     * earlier write.
     *
     * @return void
     */
    public function test_execute_abort_reports_an_earlier_attempts_writes(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $context, $group, $options, $fingerprint, $runid] = $this->make_plan();

        // The first attempt wrote one membership, then died.
        $plan = distribution::build($options, $context);
        $firstuser = (int) $plan->allocation->assignments[(int) $group->id][0];
        groups_add_member((int) $group->id, $firstuser, 'local_groupdist', $options->seed);
        // Then the world changes before the retry.
        $this->getDataGenerator()->create_and_enrol($course);

        $task = apply_distribution::create($options, $fingerprint, $runid);
        $task->set_userid(get_admin()->id);
        $taskid = \core\task\manager::queue_adhoc_task($task);
        $task->set_id($taskid);
        $task->initialise_progress();

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/fingerprint mismatch.*1 memberships from an earlier attempt were kept/');
        $task->execute();
        $messages = $sink->get_messages();
        $sink->close();

        // Nothing more was written.
        $this->assertSame(1, $DB->count_records('groups_members', ['groupid' => $group->id]));
        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST);
        $this->assertSame(\local_groupdist\local\runlog::STATUS_ABORTED, (int) $run->status);
        $this->assertSame(1, (int) $run->memberswritten);
        $this->assertSame(
            \local_groupdist\local\runlog::WRITE_WRITTEN,
            (int) $DB->get_field('local_groupdist_run_user', 'writestatus', ['runid' => $runid, 'userid' => $firstuser])
        );
        $this->assertCount(1, $messages);
        $this->assertSame(get_string('applymessagestalepartialbody', 'local_groupdist', 1), $messages[0]->fullmessage);
    }

    /**
     * An interrupted run resumes: its own partial writes (stamped with the
     * seed) are invisible to the recompute, so the fingerprint still matches
     * and the remainder is applied idempotently.
     *
     * Those writes also spend the seed for any new plan, which the task must
     * not consult: the precondition shows the seed is spent, and the run still
     * completes.
     */
    public function test_execute_resumes_after_partial_write(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $context, $group, $options, $fingerprint, $runid] = $this->make_plan();

        // Simulate the first attempt dying after one membership.
        $plan = distribution::build($options, $context);
        $firstuser = $plan->allocation->assignments[(int) $group->id][0];
        groups_add_member((int) $group->id, $firstuser, 'local_groupdist', $options->seed);
        $this->assertTrue(\local_groupdist\local\runlog::is_seed_spent((int) $course->id, $options->seed));

        $task = apply_distribution::create($options, $fingerprint, $runid);
        $task->set_userid(get_admin()->id);
        $taskid = \core\task\manager::queue_adhoc_task($task);
        $task->set_id($taskid);
        $task->initialise_progress();

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/applied distribution/');
        $task->execute();
        $sink->close();

        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
        $this->assertSame(
            \local_groupdist\local\runlog::STATUS_COMPLETED,
            (int) $DB->get_field('local_groupdist_run', 'status', ['id' => $runid])
        );
    }

    /**
     * Queue the task for a plan as a teacher would, progress bar included.
     *
     * @param options $options The options.
     * @param string $fingerprint The previewed fingerprint.
     * @param int $runid The run id.
     * @param int $userid The user who queues it.
     * @return apply_distribution The queued task.
     */
    private function queue(options $options, string $fingerprint, int $runid, int $userid): apply_distribution {
        $task = apply_distribution::create($options, $fingerprint, $runid);
        $task->set_userid($userid);
        $taskid = \core\task\manager::queue_adhoc_task($task);
        $task->set_id($taskid);
        $task->initialise_progress();
        return $task;
    }

    /**
     * A course with one group, two students and a teacher, and a plan the
     * teacher previewed with the given options.
     *
     * @param array $overrides Options to set on top of the defaults.
     * @return array [course, context, group, teacher, options, fingerprint, runid].
     */
    private function make_teacher_plan(array $overrides = []): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_and_enrol($course);
        $generator->create_and_enrol($course);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $options = options::from_array($overrides + [
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'roleid' => (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST),
            'seed' => 23,
        ]);
        $this->setUser($teacher);
        $distribution = distribution::build($options, $context);
        $runid = \local_groupdist\local\runlog::create($distribution, (int) $teacher->id, $context);
        return [$course, $context, $group, $teacher, $options, $distribution->fingerprint, $runid];
    }

    /**
     * A teacher who lost local/groupdist:distribute after queueing the task
     * gets nothing applied: the run is aborted, they are told, and the task
     * ends without throwing (a throw would be retried). Once the capability is
     * back the same task applies (control).
     *
     * Changes that must make it fail: the task no longer asking
     * access::may_apply(), or may_apply() no longer asking the capability.
     *
     * @return void
     */
    public function test_execute_refuses_an_owner_who_lost_the_capability(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context, $group, $teacher, $options, $fingerprint, $runid] = $this->make_teacher_plan();
        $task = $this->queue($options, $fingerprint, $runid, (int) $teacher->id);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('local/groupdist:distribute', CAP_PROHIBIT, $roleid, $context->id, true);
        $this->assertFalse(has_capability('local/groupdist:distribute', $context));

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/may no longer apply.*applied distribution/s');
        $task->execute();
        $messages = $sink->get_messages();
        $sink->clear();

        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));
        $this->assertSame(
            \local_groupdist\local\runlog::STATUS_ABORTED,
            (int) $DB->get_field('local_groupdist_run', 'status', ['id' => $runid])
        );
        $this->assertCount(1, $messages);
        $this->assertSame(get_string('applymessagerefusedbody', 'local_groupdist'), $messages[0]->fullmessage);

        // Control: with the capability back, the same task applies.
        unassign_capability('local/groupdist:distribute', $roleid, $context->id);
        $task->execute();
        $sink->close();
        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
    }

    /**
     * A teacher whose own enrolment was suspended after queueing keeps the
     * role and the capability, yet the task refuses to write for them; with
     * the enrolment active again the same task applies (control).
     *
     * @return void
     */
    public function test_execute_refuses_an_owner_whose_enrolment_was_suspended(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $context, $group, $teacher, $options, $fingerprint, $runid] = $this->make_teacher_plan();
        $task = $this->queue($options, $fingerprint, $runid, (int) $teacher->id);
        $enrolid = (int) $DB->get_field('enrol', 'id', ['courseid' => $course->id, 'enrol' => 'manual'], MUST_EXIST);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['enrolid' => $enrolid, 'userid' => $teacher->id]);
        $this->assertTrue(has_capability('local/groupdist:distribute', $context));
        $this->assertFalse(is_enrolled($context, $teacher, '', true));

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/may no longer apply.*applied distribution/s');
        $task->execute();
        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));
        $this->assertSame(
            \local_groupdist\local\runlog::STATUS_ABORTED,
            (int) $DB->get_field('local_groupdist_run', 'status', ['id' => $runid])
        );

        // Control: with the enrolment active again, the same task applies.
        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, ['enrolid' => $enrolid, 'userid' => $teacher->id]);
        $task->execute();
        $sink->close();
        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
    }

    /**
     * A rule whose source the teacher may no longer read (its cohort was
     * hidden after the preview) is refused when the task runs, without a
     * throw; once the cohort is visible again the same task applies (control).
     *
     * @return void
     */
    public function test_execute_refuses_a_rule_source_no_longer_available(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $cohort = $this->getDataGenerator()->create_cohort(['visible' => 1]);
        [, $context, $group, $teacher, $options, $fingerprint, $runid] = $this->make_teacher_plan([
            'affinityrules' => [['source' => 'cohort_' . $cohort->id, 'mode' => options::AFFINITY_TOGETHER]],
        ]);
        $task = $this->queue($options, $fingerprint, $runid, (int) $teacher->id);
        $DB->set_field('cohort', 'visible', 0, ['id' => $cohort->id]);
        $this->assertFalse(cohort_get_cohort((int) $cohort->id, $context));
        $this->assertTrue(has_capability('local/groupdist:distribute', $context));

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/may no longer apply.*applied distribution/s');
        $task->execute();
        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));
        $this->assertSame(
            \local_groupdist\local\runlog::STATUS_ABORTED,
            (int) $DB->get_field('local_groupdist_run', 'status', ['id' => $runid])
        );

        // Control: the cohort visible again, the same task applies.
        $DB->set_field('cohort', 'visible', 1, ['id' => $cohort->id]);
        $task->execute();
        $sink->close();
        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
    }

    /**
     * A task whose course was deleted after it was queued ends quietly: it
     * neither throws (core would retry it) nor messages anyone.
     *
     * @return void
     */
    public function test_execute_ends_quietly_when_the_course_is_gone(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , , $options, $fingerprint, $runid] = $this->make_plan();
        $task = $this->queue($options, $fingerprint, $runid, (int) get_admin()->id);
        delete_course($course, false);
        $this->assertFalse($DB->record_exists('course', ['id' => $course->id]));

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/no longer exists/');
        $task->execute();
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * A task that cannot take its course's apply lock writes nothing and asks
     * core to run it again later, which core does not count as a failure; it
     * applies once the lock is free (control).
     *
     * Changes that must make it fail: the task no longer taking the lock.
     *
     * @return void
     */
    public function test_execute_waits_for_the_course_lock(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/groupdist/tests/fixtures/refusing_lock_factory.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , $group, $options, $fingerprint, $runid] = $this->make_plan();
        $task = $this->queue($options, $fingerprint, $runid, (int) get_admin()->id);

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/retrying later.*applied distribution/s');
        \local_groupdist\refusing_lock_factory::$asked = [];
        $CFG->lock_factory = '\\' . \local_groupdist\refusing_lock_factory::class;
        try {
            $task->execute();
        } finally {
            unset($CFG->lock_factory);
        }
        $this->assertContains('apply_' . $course->id, \local_groupdist\refusing_lock_factory::$asked);
        if (method_exists($task, 'set_soft_retry_delay')) {
            $this->assertTrue($task->is_adhoc_task_delayed());
            $this->assertSame(apply_distribution::LOCK_RETRY_DELAY, $task->get_soft_retry_delay());
        } else {
            // Moodle 4.5 has no soft retry: a copy of the task is queued for later instead.
            $copies = $DB->get_records_select(
                'task_adhoc',
                'classname = :classname AND id <> :id',
                ['classname' => '\\' . apply_distribution::class, 'id' => $task->get_id()]
            );
            $this->assertCount(1, $copies);
            $copy = reset($copies);
            $this->assertSame($task->get_custom_data_as_string(), $copy->customdata);
            $this->assertSame((int) get_admin()->id, (int) $copy->userid);
            $this->assertGreaterThanOrEqual(time() + apply_distribution::LOCK_RETRY_DELAY - 5, (int) $copy->nextruntime);
        }
        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));
        $this->assertSame(
            \local_groupdist\local\runlog::STATUS_PENDING,
            (int) $DB->get_field('local_groupdist_run', 'status', ['id' => $runid])
        );
        $this->assertCount(0, $sink->get_messages());

        // Control: the lock free, the same task applies.
        $task->execute();
        $sink->close();
        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
    }

    /**
     * The course lookup helper finds only this course's pending task.
     */
    public function test_get_taskid_for_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , , $options, $fingerprint, $runid] = $this->make_plan();
        $othercourse = $this->getDataGenerator()->create_course();

        $this->assertSame(0, apply_distribution::get_taskid_for_course((int) $course->id));

        $task = apply_distribution::create($options, $fingerprint, $runid);
        $taskid = \core\task\manager::queue_adhoc_task($task);

        $this->assertSame($taskid, apply_distribution::get_taskid_for_course((int) $course->id));
        $this->assertSame(0, apply_distribution::get_taskid_for_course((int) $othercourse->id));
        $this->assertInstanceOf(apply_distribution::class, apply_distribution::load($taskid));
    }

    /**
     * A task out of attempts no longer counts as the course's task, although
     * core keeps its row until the failed-task cleanup.
     *
     * The control is the same row with one attempt left. Changes that must
     * make it fail: dropping the attempts filter from get_taskid_for_course(),
     * which would refuse every new apply for the course until the cleanup.
     *
     * @return void
     */
    public function test_get_taskid_for_course_skips_a_task_out_of_attempts(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, , , $options, $fingerprint, $runid] = $this->make_plan();
        $taskid = \core\task\manager::queue_adhoc_task(apply_distribution::create($options, $fingerprint, $runid));

        $DB->set_field('task_adhoc', 'attemptsavailable', 1, ['id' => $taskid]);
        $this->assertSame($taskid, apply_distribution::get_taskid_for_course((int) $course->id));

        $DB->set_field('task_adhoc', 'attemptsavailable', 0, ['id' => $taskid]);
        $this->assertTrue($DB->record_exists('task_adhoc', ['id' => $taskid]));
        $this->assertSame(0, apply_distribution::get_taskid_for_course((int) $course->id));
    }

    /**
     * The owner's notification belongs to the course: core logs its
     * notification_sent event in that course, which the message sink skips,
     * so the events are read with the message sent for real, to an owner who
     * turned every processor off (core then logs it at once, without a send).
     *
     * @return void
     */
    public function test_the_owner_notification_names_the_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_user_preference('message_provider_local_groupdist_applyresult_enabled', 'none');
        [, , , $options, $fingerprint, $runid] = $this->make_plan();
        $task = apply_distribution::create($options, $fingerprint, $runid);
        $task->set_userid(get_admin()->id);
        $task->set_id(\core\task\manager::queue_adhoc_task($task));
        $task->initialise_progress();

        $sink = $this->redirectEvents();
        $this->expectOutputRegex('/applied distribution/');
        $task->execute();
        $sent = array_values(array_filter(
            $sink->get_events(),
            fn(\core\event\base $event): bool => $event instanceof \core\event\notification_sent
        ));
        $sink->close();
        $this->assertCount(1, $sent);
        $this->assertSame((int) $options->courseid, (int) $sent[0]->other['courseid']);
    }

    /**
     * A background run queued before an upgrade that changed the allocator ends
     * as aborted when it resumes: the memberships its interrupted attempt wrote
     * stay, nobody else is placed by a plan the teacher never saw, and the
     * teacher is told. The same run under the fingerprint the plugin computes
     * now places the remaining participant (control).
     *
     * Changes that must make it fail: leaving allocator::VERSION out of the
     * fingerprint.
     *
     * @return void
     */
    public function test_a_run_queued_before_an_allocator_change_is_aborted(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->expectOutputRegex(
            '/fingerprint mismatch.*or the plugin was updated, since the preview.*1 memberships from an earlier attempt were kept'
                . '.*applied distribution/s'
        );

        foreach ([true, false] as $queuedbefore) {
            [, $context, $group, $options, $fingerprint, $runid] = $this->make_plan();
            $plan = distribution::build($options, $context);
            $firstuser = (int) $plan->allocation->assignments[(int) $group->id][0];
            groups_add_member((int) $group->id, $firstuser, 'local_groupdist', $options->seed);
            if ($queuedbefore) {
                $fingerprint = $this->fingerprint_without_version($plan);
            }

            $task = $this->queue($options, $fingerprint, $runid, (int) get_admin()->id);
            $sink = $this->redirectMessages();
            $task->execute();
            $messages = $sink->get_messages();
            $sink->close();

            $this->assertSame($queuedbefore ? 1 : 2, $DB->count_records('groups_members', ['groupid' => $group->id]));
            $this->assertSame(
                $queuedbefore ? \local_groupdist\local\runlog::STATUS_ABORTED : \local_groupdist\local\runlog::STATUS_COMPLETED,
                (int) $DB->get_field('local_groupdist_run', 'status', ['id' => $runid])
            );
            if ($queuedbefore) {
                $this->assertCount(1, $messages);
                $this->assertSame(get_string('applymessagestalepartialbody', 'local_groupdist', 1), $messages[0]->fullmessage);
            }
        }
    }

    /**
     * The fingerprint a plan had before the allocator's version was part of it.
     *
     * @param distribution $distribution The distribution.
     * @return string The sha256 of the inputs alone.
     */
    private function fingerprint_without_version(distribution $distribution): string {
        $users = [];
        foreach ($distribution->users as $user) {
            $part = [(int) $user->id, (string) $user->lastname, (string) $user->firstname, (string) $user->idnumber];
            for ($i = 0; $i < $distribution->options->affinityrules->count(); $i++) {
                $part[] = trim((string) ($user->{'affinity' . $i} ?? ''));
            }
            $users[] = $part;
        }
        $groups = [];
        foreach ($distribution->groups as $group) {
            $existing = array_map('intval', array_keys($group['existing']));
            sort($existing);
            $groups[] = [$group['id'], $group['seats'], $group['current'], $existing];
        }
        return hash('sha256', json_encode([$users, $groups]));
    }
}
