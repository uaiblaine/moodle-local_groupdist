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

/**
 * Apply endpoint (step 3): recompute, re-verify the fingerprint, write.
 *
 * Small runs write inline; large runs queue an adhoc task with a stored
 * progress bar shown on status.php.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/group/lib.php');

$courseid = required_param('courseid', PARAM_INT);
$fingerprint = required_param('fingerprint', PARAM_ALPHANUM);
$course = get_course($courseid);
require_login($course);
$context = \core\context\course::instance($course->id);
\local_groupdist\local\access::require_distribute($context);
require_sesskey();

$returnurl = new moodle_url('/group/index.php', ['id' => $course->id]);
$PAGE->set_url(new moodle_url('/local/groupdist/apply.php', ['courseid' => $course->id]));

$options = \local_groupdist\local\options::from_array([
    'courseid' => $course->id,
    'groupids' => optional_param('groupids', '', PARAM_SEQUENCE),
    'roleid' => optional_param('roleid', 0, PARAM_INT),
    'cohortid' => optional_param('cohortid', 0, PARAM_INT),
    'allocateby' => optional_param('allocateby', 'random', PARAM_ALPHA),
    'ignoregrouped' => optional_param('ignoregrouped', 0, PARAM_BOOL),
    'onlyactive' => optional_param('onlyactive', 0, PARAM_BOOL),
    'includefuture' => optional_param('includefuture', 0, PARAM_BOOL),
    'affinityrules' => \local_groupdist\local\options::rules_from_post(),
    'useseats' => optional_param('useseats', 0, PARAM_BOOL),
    'overbook' => optional_param('overbook', 0, PARAM_INT),
    'seed' => optional_param('seed', 0, PARAM_INT),
]);

// Server-side re-validation: never trust the round-tripped fields.
$coursegroups = \local_groupdist\local\distribution::get_destination_groups($context);
$options->groupids = array_values(array_intersect($options->groupids, array_map('intval', array_keys($coursegroups))));
if (!$options->groupids) {
    redirect($returnurl, get_string('errornogroups', 'local_groupdist'), null, \core\output\notification::NOTIFY_ERROR);
}
// The rules, the role and the cohort, by the rule the preview and the adhoc task ask too.
if (!\local_groupdist\local\access::may_apply($options, $context)) {
    throw new moodle_exception('invaliddata', 'error');
}

$statusurl = new moodle_url('/local/groupdist/status.php', ['id' => $course->id]);

/* Everything from the pending-task check to the write (or the queueing of the
   task) decides on state another apply of this course could change, so it runs
   under the course's apply lock. The outcome is only redirected to after the
   lock is released: redirect() ends the request, and a finally block does not
   run on exit. */
$lock = \local_groupdist\local\access::get_apply_lock($course->id);
if (!$lock) {
    redirect($statusurl, get_string('errortaskpending', 'local_groupdist'), null, \core\output\notification::NOTIFY_WARNING);
}
try {
    if (\local_groupdist\task\apply_distribution::get_taskid_for_course($course->id)) {
        // One distribution task per course at a time.
        $outcome = [$statusurl, get_string('errortaskpending', 'local_groupdist'), \core\output\notification::NOTIFY_WARNING];
    } else if (\local_groupdist\local\runlog::is_seed_spent($course->id, $options->seed)) {
        /* Every recompute hides the memberships stamped with this seed, so a POST
           under a seed that already wrote passes the fingerprint check: a replay
           reproduces a finished run's plan, and a plan previewed under the seed
           before an earlier apply wrote can place a participant in a second group.
           Any spent seed is refused (runlog::is_seed_spent()), including an
           interrupted inline apply that wrote some memberships: the teacher starts a
           new distribution, whose fresh seed sees those memberships as ordinary ones.
           One that wrote nothing is not spent and can be retried with the same POST. */
        $refusal = \local_groupdist\local\runlog::is_applied($course->id, $options->seed)
            ? get_string('erroralreadyapplied', 'local_groupdist')
            : get_string('errorpartlyapplied', 'local_groupdist');
        $outcome = [$returnurl, $refusal, \core\output\notification::NOTIFY_WARNING];
    } else {
        $distribution = \local_groupdist\local\distribution::build($options, $context);
        $memberships = $distribution->allocation->count_memberships();
        if ($distribution->fingerprint !== $fingerprint) {
            $outcome = [$returnurl, get_string('errorstale', 'local_groupdist'), \core\output\notification::NOTIFY_ERROR];
        } else if ($memberships === 0) {
            // Repeat the reason the preview gave, so the groups page does not report
            // that nothing was applied without saying why.
            $nothing = trim(get_string('nothingtoapply', 'local_groupdist') . ' ' . $distribution->noop_message());
            $outcome = [$returnurl, $nothing, \core\output\notification::NOTIFY_INFO];
        } else {
            // Every apply is recorded: the snapshot (who, rules with labels, per-user
            // values, planned groups) is written before the first membership.
            $runid = \local_groupdist\local\runlog::create($distribution, (int) $USER->id, $context);

            if ($memberships <= \local_groupdist\local\applier::INLINE_LIMIT) {
                $summary = \local_groupdist\local\applier::apply($distribution, null, $runid);
                \local_groupdist\local\runlog::complete($runid, $summary);
                $outcome = [
                    $returnurl,
                    get_string('appliedsummary', 'local_groupdist', (object) [
                        'added' => $summary['added'],
                        'groups' => count($options->groupids),
                    ]),
                    \core\output\notification::NOTIFY_SUCCESS,
                ];
            } else {
                // Large run: hand off to an adhoc task with stored progress.
                $task = \local_groupdist\task\apply_distribution::create($options, $distribution->fingerprint, $runid);
                $task->set_userid($USER->id);
                $taskid = \core\task\manager::queue_adhoc_task($task, true);
                if ($taskid) {
                    $task->set_id($taskid);
                    $task->initialise_progress();
                }
                $outcome = [$statusurl, '', \core\output\notification::NOTIFY_INFO];
            }
        }
    }
} finally {
    $lock->release();
}
[$outcomeurl, $outcomemessage, $outcometype] = $outcome;
redirect($outcomeurl, $outcomemessage, null, $outcometype);
