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
 * Distribution audit log (course report): run list and run detail.
 *
 * Read-only. Groups, rule labels and rule values come from the run's stored
 * snapshot. Resolved at view time: rule values the viewer may not see are
 * masked, participant names are read from the user table (pseudonymised
 * rows, which deleting a user produces, show as removed), and groups deleted
 * since the run are marked.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/group/lib.php');

$courseid = required_param('id', PARAM_INT);
$runid = optional_param('run', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$memberpage = optional_param('mpage', 0, PARAM_INT);
$userquery = optional_param('uq', '', PARAM_TEXT);
$groupquery = optional_param('gq', '', PARAM_TEXT);
// 0 addresses the real "without a group" section, so absent has to be -1.
$groupid = optional_param('group', \local_groupdist\output\audit_detail::GROUP_ANY, PARAM_INT);

$course = get_course($courseid);
require_login($course);
$context = \core\context\course::instance($course->id);
// The one rule of every audit door: capability, an active way in, the group scope.
\local_groupdist\local\auditaccess::require_read($context);

$urlparams = ['id' => $course->id];
if ($runid) {
    $urlparams['run'] = $runid;
    foreach (['uq' => $userquery, 'gq' => $groupquery] as $key => $value) {
        if (trim($value) !== '') {
            $urlparams[$key] = $value;
        }
    }
    if ($groupid !== \local_groupdist\output\audit_detail::GROUP_ANY) {
        $urlparams['group'] = $groupid;
    }
}
$PAGE->set_url(new moodle_url('/local/groupdist/audit.php', $urlparams));
$PAGE->set_pagelayout('report');
\local_groupdist\local\bootstrap::mark_page();
$PAGE->set_title(get_string('auditlog', 'local_groupdist'));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(
    get_string('auditlog', 'local_groupdist'),
    new moodle_url('/local/groupdist/audit.php', ['id' => $course->id])
);

$detail = null;
if ($runid) {
    /* One query keyed on the run and the course: a missing run and another
       course's run must give the same answer, or the error tells run ids apart. */
    $run = $DB->get_record('local_groupdist_run', ['id' => $runid, 'courseid' => $course->id]);
    if (!$run) {
        throw new moodle_exception('invaliddata', 'error');
    }
    $detail = new \local_groupdist\output\audit_detail($run, $context, [
        'userquery' => $userquery,
        'groupquery' => $groupquery,
        'page' => $page,
        'group' => $groupid,
        'memberpage' => $memberpage,
    ]);
    $PAGE->requires->js_call_amd('local_groupdist/audit', 'init');
}

echo $OUTPUT->header();

if ($detail) {
    echo $OUTPUT->render_from_template('local_groupdist/audit_detail', $detail->export_for_template($OUTPUT));
} else {
    echo $OUTPUT->heading(get_string('auditlog', 'local_groupdist'));
    $list = new \local_groupdist\output\audit_list((int) $course->id, $page);
    echo $OUTPUT->render_from_template('local_groupdist/audit_list', $list->export_for_template($OUTPUT));
    echo $OUTPUT->paging_bar(
        $list->get_total(),
        $page,
        \local_groupdist\output\audit_list::PER_PAGE,
        new moodle_url('/local/groupdist/audit.php', ['id' => $course->id])
    );
}

echo $OUTPUT->footer();
