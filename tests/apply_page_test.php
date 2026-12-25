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

namespace local_groupdist;

use local_groupdist\local\applier;
use local_groupdist\local\distribution;
use local_groupdist\local\options;
use local_groupdist\local\runlog;

/**
 * The apply endpoint (apply.php) run as a request would run it.
 *
 * A page script has no class to cover. Every outcome of apply.php ends in a
 * redirect, which throws under PHPUnit before its message is stored, so these
 * tests judge it by what it wrote.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class apply_page_test extends \advanced_testcase {
    /**
     * Retrying an interrupted inline apply that wrote nothing is applied, and
     * replaying the POST once that run completed records no second run.
     *
     * The retry is the control that the payload is well formed and its
     * fingerprint matches, and that a pending run alone does not refuse: the
     * interrupted apply died before its first membership. Changes that must
     * make it fail: deleting the spent-seed refusal from apply.php, or
     * counting a pending run that wrote nothing as spent.
     *
     * @return void
     */
    public function test_a_replayed_post_is_refused_once_its_run_completed(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_and_enrol($course);
        $generator->create_and_enrol($course);
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'ignoregrouped' => 1,
            'onlyactive' => 1,
            'seed' => 77,
        ]);
        $distribution = distribution::build($options, $context);
        $post = $this->flatten($options) + ['fingerprint' => $distribution->fingerprint];
        $runs = ['courseid' => $course->id, 'seed' => 77];

        // An inline apply interrupted before its first membership: the run is pending and nothing was written.
        runlog::create($distribution, (int) get_admin()->id, $context);
        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));

        $this->post_apply($post);
        $this->assertSame(2, $DB->count_records('local_groupdist_run', $runs), 'The retry was refused.');
        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
        $this->assertSame(1, $DB->count_records('local_groupdist_run', $runs + ['status' => runlog::STATUS_COMPLETED]));

        // The replay: back button and resubmit.
        $this->post_apply($post);
        $this->assertSame(2, $DB->count_records('local_groupdist_run', $runs), 'A replayed POST recorded another run.');
    }

    /**
     * A POST under a seed that already wrote memberships is refused, even
     * while the run that wrote them is still pending.
     *
     * An inline apply placed two participants in different groups and died
     * before sealing its run; a third enrolled afterwards. A plan previewed
     * under the same seed with a keep-together rule still matches its
     * fingerprint, because every recompute hides that seed's own memberships,
     * and would add one of the first two to the other's group, which the
     * precondition shows. The same options under a fresh seed are the
     * control: that POST is applied, places the third participant and nobody
     * twice. Changes that must make it fail: deleting the spent-seed refusal
     * from apply.php, or the membership check of runlog::is_seed_spent().
     *
     * @return void
     */
    public function test_a_post_under_a_seed_that_wrote_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $alpha = (int) $generator->create_group(['courseid' => $course->id, 'name' => 'Alpha'])->id;
        $beta = (int) $generator->create_group(['courseid' => $course->id, 'name' => 'Beta'])->id;
        $first = (int) $generator->create_and_enrol($course, 'student', ['city' => 'Recife'])->id;
        $second = (int) $generator->create_and_enrol($course, 'student', ['city' => 'Recife'])->id;
        $base = [
            'courseid' => $course->id,
            'groupids' => [$alpha, $beta],
            'ignoregrouped' => 1,
            'onlyactive' => 1,
            'seed' => 4242,
        ];

        // The interrupted inline apply wrote both memberships and never sealed its run.
        $distribution = distribution::build(options::from_array($base), $context);
        $runid = runlog::create($distribution, (int) get_admin()->id, $context);
        applier::apply($distribution, null, $runid);
        $third = (int) $generator->create_and_enrol($course, 'student', ['city' => 'Recife'])->id;
        $this->assertSame(runlog::STATUS_PENDING, (int) $DB->get_field('local_groupdist_run', 'status', ['id' => $runid]));
        $this->assertNotSame($this->groups_of($first, [$alpha, $beta]), $this->groups_of($second, [$alpha, $beta]));

        $changed = options::from_array($base + [
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
        ]);
        $stale = distribution::build($changed, $context);
        // Precondition: under the old seed the changed plan writes all three into one group.
        $this->assertSame(3, $stale->allocation->count_memberships());

        $this->post_apply($this->flatten($changed) + ['fingerprint' => $stale->fingerprint]);
        $this->assertCount(1, $this->groups_of($first, [$alpha, $beta]), 'A participant was placed in a second group.');
        $this->assertCount(1, $this->groups_of($second, [$alpha, $beta]), 'A participant was placed in a second group.');
        $this->assertCount(0, $this->groups_of($third, [$alpha, $beta]), 'The POST wrote a membership.');
        $this->assertSame(1, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]), 'The POST recorded a run.');

        $changed->seed = 4343;
        $this->post_apply($this->flatten($changed) + ['fingerprint' => distribution::build($changed, $context)->fingerprint]);
        $this->assertSame(2, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertCount(1, $this->groups_of($third, [$alpha, $beta]), 'The fresh seed was refused.');
        $this->assertCount(1, $this->groups_of($first, [$alpha, $beta]));
        $this->assertCount(1, $this->groups_of($second, [$alpha, $beta]));
    }

    /**
     * A grade rule posted by a teacher who may not read hidden grades is
     * refused before anything is recorded or written; the same POST is applied
     * once the capability is back (control).
     *
     * @return void
     */
    public function test_a_grade_rule_is_refused_to_a_reader_without_viewhidden(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $item = $generator->create_grade_item(['courseid' => $course->id, 'itemname' => 'Midterm']);
        foreach ([70, 90] as $grade) {
            $student = $generator->create_and_enrol($course);
            $generator->create_grade_grade(['itemid' => $item->id, 'userid' => $student->id, 'grade' => $grade]);
        }
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $roleid = (int) current(get_archetype_roles('editingteacher'))->id;
        $options = options::from_array([
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'ignoregrouped' => 1,
            'onlyactive' => 1,
            'affinityrules' => [['source' => 'grade_' . $item->id, 'mode' => options::AFFINITY_BALANCE]],
            'seed' => 91,
        ]);
        $this->setUser($teacher);
        $post = $this->flatten($options) + ['fingerprint' => distribution::build($options, $context)->fingerprint];

        assign_capability('moodle/grade:viewhidden', CAP_PROHIBIT, $roleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->post_apply($post, 'invaliddata');
        $this->assertSame(0, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));

        unassign_capability('moodle/grade:viewhidden', $roleid, $context->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->post_apply($post);
        $this->assertSame(1, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
    }

    /**
     * A course with one group, two students and a teacher, and the POST of a
     * plan for it, previewed by the teacher; the plan places students only.
     *
     * @param array $overrides Options to set on top of the defaults.
     * @return array [course, group, teacher, post].
     */
    private function make_post(array $overrides = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_and_enrol($course, 'student', ['city' => 'Recife']);
        $generator->create_and_enrol($course, 'student', ['city' => 'Olinda']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $options = options::from_array($overrides + [
            'courseid' => $course->id,
            'groupids' => [(int) $group->id],
            'roleid' => (int) current(get_archetype_roles('student'))->id,
            'ignoregrouped' => 1,
            'onlyactive' => 1,
            'seed' => 515,
        ]);
        $this->setUser($teacher);
        $post = $this->flatten($options) + ['fingerprint' => distribution::build($options, $context)->fingerprint];
        return [$course, $group, $teacher, $post];
    }

    /**
     * An apply that cannot take the course's apply lock (another apply of the
     * course holds it) decides nothing: no run is recorded and nothing is
     * written. The same POST is applied once the lock is free (control).
     *
     * Changes that must make it fail: apply.php no longer taking the lock.
     *
     * @return void
     */
    public function test_an_apply_waits_for_the_course_lock(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/groupdist/tests/fixtures/refusing_lock_factory.php');
        $this->resetAfterTest();
        [$course, $group, , $post] = $this->make_post();

        refusing_lock_factory::$asked = [];
        $CFG->lock_factory = '\\' . refusing_lock_factory::class;
        try {
            $this->post_apply($post);
        } finally {
            unset($CFG->lock_factory);
        }
        $this->assertContains('apply_' . $course->id, refusing_lock_factory::$asked);
        $this->assertSame(0, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));

        $this->post_apply($post);
        $this->assertSame(1, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
    }

    /**
     * A role filter the teacher may not see is refused before anything is
     * recorded or written, although the role is assigned in the course; the
     * student role is applied (control).
     *
     * @return void
     */
    public function test_a_role_the_teacher_may_not_see_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $unseen = $generator->create_role(['shortname' => 'unseen']);
        $student = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        [$course, $group, , $post] = $this->make_post(['roleid' => $unseen]);
        $context = \core\context\course::instance($course->id);
        role_assign($unseen, $generator->create_and_enrol($course)->id, $context->id);
        $this->assertArrayHasKey($unseen, get_profile_roles($context));

        $this->post_apply($post, 'invaliddata');
        $this->assertSame(0, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));

        $options = options::from_array(['roleid' => $student] + $this->unflatten($post));
        $this->post_apply($this->flatten($options) + ['fingerprint' => distribution::build($options, $context)->fingerprint]);
        $this->assertSame(1, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(3, $DB->count_records('groups_members', ['groupid' => $group->id]));
    }

    /**
     * A rule on a password profile field is refused before anything is
     * recorded or written; the same rule on a plain text field is applied
     * (control).
     *
     * @return void
     */
    public function test_a_password_field_rule_is_refused(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        $sources = [];
        foreach (['secret' => 1, 'plain' => 0] as $shortname => $ispassword) {
            $field = $this->getDataGenerator()->create_custom_profile_field([
                'shortname' => $shortname,
                'name' => 'Field ' . $shortname,
                'datatype' => 'text',
                'visible' => PROFILE_VISIBLE_ALL,
                'param3' => $ispassword,
            ]);
            $sources[$shortname] = 'profile_' . $field->id;
        }
        $rule = function (string $source): array {
            return ['affinityrules' => [['source' => $source, 'mode' => options::AFFINITY_TOGETHER]]];
        };
        [$course, $group, , $post] = $this->make_post($rule($sources['secret']));
        $context = \core\context\course::instance($course->id);

        $this->post_apply($post, 'invaliddata');
        $this->assertSame(0, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));

        $options = options::from_array($rule($sources['plain']) + $this->unflatten($post));
        $this->post_apply($this->flatten($options) + ['fingerprint' => distribution::build($options, $context)->fingerprint]);
        $this->assertSame(1, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
    }

    /**
     * The options a flattened POST carries, the ruleset left out.
     *
     * @param array $post The flattened POST.
     * @return array Options keyed by property name.
     */
    private function unflatten(array $post): array {
        unset($post['affinityrulesources'], $post['affinityrulemodes'], $post['fingerprint']);
        return $post;
    }

    /**
     * The groups among the given ones that a user belongs to.
     *
     * @param int $userid The user id.
     * @param array $groupids The group ids to look in.
     * @return array The matching group ids, ascending.
     */
    private function groups_of(int $userid, array $groupids): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);
        $found = $DB->get_fieldset_select('groups_members', 'groupid', "userid = :userid AND groupid {$insql}", $params + [
            'userid' => $userid,
        ]);
        $found = array_map('intval', $found);
        sort($found);
        return $found;
    }

    /**
     * The request parameters the preview's apply form posts for a set of options.
     *
     * @param options $options The options.
     * @return array Parameter name => value, the ruleset flattened as the page does.
     */
    private function flatten(options $options): array {
        $post = [];
        foreach ($options->to_array() as $name => $value) {
            if ($name === 'affinityrules') {
                foreach ($value as $i => $rule) {
                    $post['affinityrulesources'][$i] = $rule['source'];
                    $post['affinityrulemodes'][$i] = $rule['mode'];
                }
                continue;
            }
            $post[$name] = $value;
        }
        return $post;
    }

    /**
     * POST to apply.php as the current user and let it run to its redirect.
     *
     * @param array $post The request parameters, sesskey excluded.
     * @param string $expected The error code the page ends with: a redirect, or a refusal.
     * @return void
     */
    private function post_apply(array $post, string $expected = 'redirecterrordetected'): void {
        // The page runs in this method's scope and reads these as its globals.
        global $CFG, $DB, $OUTPUT, $PAGE, $SESSION, $SITE, $USER;

        $PAGE = new \moodle_page();
        $_POST = $post + ['sesskey' => sesskey()];
        try {
            require($CFG->dirroot . '/local/groupdist/apply.php');
            $this->fail('apply.php ended without a redirect.');
        } catch (\moodle_exception $e) {
            // Under PHPUnit, redirect() throws instead of sending a Location header.
            $this->assertSame($expected, $e->errorcode);
        } finally {
            $_POST = [];
        }
    }

    /**
     * A plan previewed before an upgrade that changed the allocator is refused:
     * nothing in the course changed, yet the plan the teacher confirmed is no
     * longer the one the inputs give. The same POST under the fingerprint the
     * plugin computes now is applied (control).
     *
     * Changes that must make it fail: leaving allocator::VERSION out of the
     * fingerprint.
     *
     * @return void
     */
    public function test_a_preview_from_before_an_allocator_change_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $group, , $post] = $this->make_post();
        $options = options::from_array($this->unflatten($post));
        $distribution = distribution::build($options, \core\context\course::instance($course->id));
        $before = $this->fingerprint_without_version($distribution);

        $this->post_apply(['fingerprint' => $before] + $post);
        $this->assertSame(0, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('groups_members', ['groupid' => $group->id]));

        $this->post_apply($post);
        $this->assertSame(1, $DB->count_records('local_groupdist_run', ['courseid' => $course->id]));
        $this->assertSame(2, $DB->count_records('groups_members', ['groupid' => $group->id]));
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
