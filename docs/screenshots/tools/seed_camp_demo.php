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
 * Seed the demo data behind the CAMP listing screenshots (development sites only, CLI).
 *
 * Builds the course "Project Management Fundamentals" (shortname GDDEMO) with 36 students
 * (gddemo.s01 to gddemo.s36) and a teacher (gddemo.t01), six groups with seats, location,
 * shift and campus values written through core's group custom field handler (the plugin's own
 * fields helper provisions Seats and Location first), two cohorts of demo
 * students (one to filter a run, one for an affinity rule), a city on every student, a few
 * members placed by hand, and one distribution applied through the plugin's own API so the
 * audit log has a run to show. The teacher has the ID and Shift columns of the bulk edit
 * table collapsed and the course index closed, so the table fits the page in the screenshot.
 *
 * Idempotent and additive: every record is found again by the prefix GDDEMO (course shortname,
 * category, cohort and group idnumbers) or gddemo. (usernames); a second run creates nothing
 * and never changes a record it did not create. Custom field values are written only for a
 * group the run itself creates.
 *
 * Usage, from the host, piped to the stack's PHP so nothing is read from the mount:
 *   docker exec -i -u www-data m503-webserver-1 php < docs/screenshots/tools/seed_camp_demo.php
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/group/lib.php');

use core_group\customfield\group_handler;
use local_groupdist\local\applier;
use local_groupdist\local\bulkedit_columns;
use local_groupdist\local\distribution;
use local_groupdist\local\fields;
use local_groupdist\local\options;
use local_groupdist\local\runlog;

\core\session\manager::set_user(get_admin());
$gen = new testing_data_generator();

/**
 * Print one line for a record the run created or found.
 *
 * @param string $what The kind of record.
 * @param string $name Its name or key.
 * @param bool $created Whether this run created it.
 * @return void
 */
function gddemo_report(string $what, string $name, bool $created): void {
    echo ($created ? 'created ' : 'found   ') . str_pad($what, 9) . $name . "\n";
}

fields::ensure_fields_exist();

// Category and course.
$category = $DB->get_record('course_categories', ['idnumber' => 'GDDEMO']);
if ($category) {
    gddemo_report('category', 'GDDEMO', false);
} else {
    $category = core_course_category::create(['name' => 'Professional Development', 'idnumber' => 'GDDEMO']);
    gddemo_report('category', 'GDDEMO', true);
}
$course = $DB->get_record('course', ['shortname' => 'GDDEMO']);
if ($course) {
    gddemo_report('course', 'GDDEMO', false);
} else {
    $course = $gen->create_course([
        'fullname' => 'Project Management Fundamentals',
        'shortname' => 'GDDEMO',
        'idnumber' => 'GDDEMO',
        'category' => $category->id,
        'summary' => 'Planning, scheduling and delivering projects, with weekly in-person workshops.',
    ]);
    gddemo_report('course', 'GDDEMO', true);
}
$context = \core\context\course::instance($course->id);
$studentroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$teacherroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);

// Users: invented people, usernames carry the prefix.
$names = [
    'Maya Chen', 'Liam Brooks', 'Sofia Alvarez', 'Noah Patel', 'Emma Fischer', 'Oliver Grant',
    'Ava Kowalski', 'Ethan Rossi', 'Mia Johansson', 'Lucas Moreau', 'Isla Murray', 'Henry Tanaka',
    'Zara Ahmed', 'Jack Sullivan', 'Chloe Dubois', 'Leo Novak', 'Grace Okafor', 'Mateo Silva',
    'Nora Lindqvist', 'Samuel Reyes', 'Ella Hartmann', 'Daniel Kim', 'Priya Nair', 'Owen Bennett',
    'Hannah Weber', 'Felix Costa', 'Amara Diallo', 'Jacob Murphy', 'Lena Petrov', 'Adrian Walsh',
    'Ruby Thompson', 'Caleb Ortiz', 'Freya Andersen', 'Theo Marshall', 'Alice Nakamura', 'Ivan Horvat',
];
$userids = [];
foreach ($names as $i => $fullname) {
    $username = sprintf('gddemo.s%02d', $i + 1);
    [$first, $last] = explode(' ', $fullname);
    $cities = ['Boston', 'Chicago', 'Denver', 'Seattle'];
    $n = $i + 1;
    $userids[$n] = gddemo_user($gen, $username, $first, $last, $course, 'student', $cities[($n + intdiv($n, 4)) % 4]);
}
$teacherid = gddemo_user($gen, 'gddemo.t01', 'Rachel', 'Whitfield', $course, 'editingteacher', 'Boston');

/**
 * Find or create a demo user and enrol them in the course.
 *
 * @param testing_data_generator $gen The generator.
 * @param string $username The username (prefixed).
 * @param string $first First name.
 * @param string $last Last name.
 * @param stdClass $course The course.
 * @param string $role The role shortname.
 * @param string $city The city.
 * @return int The user id.
 */
function gddemo_user(
    testing_data_generator $gen,
    string $username,
    string $first,
    string $last,
    stdClass $course,
    string $role,
    string $city
): int {
    global $DB;
    $user = $DB->get_record('user', ['username' => $username, 'deleted' => 0]);
    $created = !$user;
    if ($created) {
        $user = $gen->create_user([
            'username' => $username,
            'firstname' => $first,
            'lastname' => $last,
            'email' => $username . '@example.com',
            'city' => $city,
        ]);
        if ($role === 'editingteacher') {
            // The default columns without ID and the Shift field.
            $shown = ['members'];
            $known = [];
            foreach (group_handler::create()->get_fields() as $field) {
                $known[] = (int) $field->get('id');
                if ($field->get('shortname') !== 'cgdemo_shift') {
                    $shown[] = bulkedit_columns::field_key((int) $field->get('id'));
                }
            }
            set_user_preference(bulkedit_columns::PREFERENCE, bulkedit_columns::encode($shown, $known), $user);
            set_user_preference('drawer-open-index', 0, $user);
        }
    }
    $enrolled = is_enrolled(\core\context\course::instance($course->id), $user->id);
    if (!$enrolled) {
        $gen->enrol_user($user->id, $course->id, $role);
    }
    gddemo_report('user', $username, $created || !$enrolled);
    return (int) $user->id;
}

// Cohorts of demo students, the source of the affinity rules.
$cohortmembers = [
    'GDDEMO-SPR' => ['Spring 2026 enrolment', [1, 2, 3, 4, 6, 7, 8, 10, 11, 12, 14, 15, 16, 18, 19, 20, 22]],
    'GDDEMO-OPS' => ['Operations team, 2026 intake', [5, 9, 13, 17, 21, 25, 29]],
];
$cohortids = [];
foreach ($cohortmembers as $idnumber => [$cohortname, $members]) {
    $cohort = $DB->get_record('cohort', ['idnumber' => $idnumber]);
    if ($cohort) {
        gddemo_report('cohort', $idnumber, false);
        $cohortids[$idnumber] = (int) $cohort->id;
        continue;
    }
    $cohortids[$idnumber] = (int) $gen->create_cohort([
        'name' => $cohortname,
        'idnumber' => $idnumber,
        'contextid' => \core\context\system::instance()->id,
    ])->id;
    foreach ($members as $number) {
        cohort_add_member($cohortids[$idnumber], $userids[$number]);
    }
    gddemo_report('cohort', $idnumber, true);
}

// Groups and their custom field values.
$shiftfield = $DB->get_record('customfield_field', ['shortname' => 'cgdemo_shift']);
$shiftoptions = $shiftfield ? array_flip(array_map('trim', explode("\n", json_decode($shiftfield->configdata)->options))) : [];
$groupdefs = [
    'GDDEMO-G1' => ['Monday evening - Room 204', 8, 'Room 204, Main building', 'Evening', 'City centre'],
    'GDDEMO-G2' => ['Tuesday morning - Room 101', 6, 'Room 101, Main building', 'Morning', 'City centre'],
    'GDDEMO-G3' => ['Wednesday afternoon - Lab B', 6, 'Lab B, Science wing', 'Afternoon', 'North campus'],
    'GDDEMO-G4' => ['Thursday evening - Room 204', 8, 'Room 204, Main building', 'Evening', 'City centre'],
    'GDDEMO-G5' => ['Friday morning - Room 101', 6, 'Room 101, Main building', 'Morning', 'City centre'],
    'GDDEMO-G6' => ['Saturday workshop - Main hall', 10, 'Main hall, North campus', 'Morning', 'North campus'],
];
$handler = group_handler::create();
$groupids = [];
foreach ($groupdefs as $idnumber => [$name, $seats, $location, $shift, $campus]) {
    $group = $DB->get_record('groups', ['courseid' => $course->id, 'idnumber' => $idnumber]);
    if ($group) {
        gddemo_report('group', $idnumber, false);
        $groupids[$idnumber] = (int) $group->id;
        continue;
    }
    $group = $gen->create_group(['courseid' => $course->id, 'name' => $name, 'idnumber' => $idnumber]);
    $values = [
        'id' => $group->id,
        'customfield_' . fields::SHORTNAME_SEATS => $seats,
        'customfield_' . fields::SHORTNAME_LOCATION => $location,
    ];
    if ($shiftfield && isset($shiftoptions[$shift])) {
        $values['customfield_cgdemo_shift'] = $shiftoptions[$shift] + 1;
    }
    if ($DB->record_exists('customfield_field', ['shortname' => 'cgdemo_campus'])) {
        $values['customfield_cgdemo_campus'] = $campus;
    }
    $handler->instance_form_save((object) $values);
    $groupids[$idnumber] = (int) $group->id;
    gddemo_report('group', $idnumber, true);
}

// A few members placed by hand, only on a first run of this group set.
if (!$DB->record_exists('groups_members', ['groupid' => $groupids['GDDEMO-G1']])) {
    $manual = ['GDDEMO-G1' => [33, 34], 'GDDEMO-G2' => [35], 'GDDEMO-G4' => [36]];
    foreach ($manual as $idnumber => $numbers) {
        foreach ($numbers as $number) {
            groups_add_member($groupids[$idnumber], $userids[$number]);
        }
    }
    gddemo_report('members', 'placed by hand', true);
}

// One distribution applied through the plugin's own API, so the audit log has a run.
if ($DB->record_exists('local_groupdist_run', ['courseid' => $course->id])) {
    gddemo_report('run', 'audit log', false);
} else {
    $options = options::from_array([
        'courseid' => $course->id,
        'groupids' => [$groupids['GDDEMO-G1'], $groupids['GDDEMO-G2'], $groupids['GDDEMO-G3']],
        'roleid' => $studentroleid,
        'cohortid' => $cohortids['GDDEMO-SPR'],
        'allocateby' => options::ALLOCATE_RANDOM,
        'ignoregrouped' => 1,
        'onlyactive' => 1,
        'affinityrules' => [
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
        ],
        'useseats' => 1,
        'overbook' => 0,
        'seed' => 20261202,
    ]);
    $distribution = distribution::build($options, $context);
    $runid = runlog::create($distribution, (int) get_admin()->id, $context);
    $summary = applier::apply($distribution, null, $runid);
    runlog::complete($runid, $summary);
    gddemo_report('run', 'audit log run ' . $runid . ', added ' . $summary['added'], true);
}

echo "course id {$course->id}; groups " . implode(',', $groupids) . "\n";
