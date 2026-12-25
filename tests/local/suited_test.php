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

use local_groupdist\external\get_preview;
use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the suited rules from the group fields to the preview and the log.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\local\features::class)]
#[CoversClass(\local_groupdist\local\suitedtext::class)]
#[CoversClass(\local_groupdist\local\distribution::class)]
#[CoversClass(\local_groupdist\local\access::class)]
#[CoversClass(\local_groupdist\local\runlog::class)]
final class suited_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \core\context\course Its context. */
    private \core\context\course $context;

    /** @var int[] The group ids by name: 'none' has nothing, 'some' has 2 parking spaces and step-free access. */
    private array $groups = [];

    /** @var int[] The feature field ids by preset key. */
    private array $features = [];

    /** @var int The "How will you get there?" profile field. */
    private int $fieldid;

    /**
     * A course with two groups, the feature fields and the profile field.
     */
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->dirroot . '/cohort/lib.php');

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->context = \core\context\course::instance($this->course->id);
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        set_config('featurefields', 'parking,stepfree', 'local_groupdist');
        fields::create_chosen_features();
        foreach (features::get_offered($this->context) as $id => $feature) {
            $this->features[$feature['type'] === 'number' ? 'parking' : 'stepfree'] = $id;
        }
        foreach (['none', 'some'] as $name) {
            $this->groups[$name] = (int) $generator->create_group(['courseid' => $this->course->id, 'name' => $name])->id;
        }
        $this->save_group('some', ['groupdist_parking' => 2, 'groupdist_stepfree' => 1]);
        $this->fieldid = (int) $generator->create_custom_profile_field([
            'shortname' => 'transport',
            'name' => 'How will you get there?',
            'datatype' => 'menu',
            'param1' => "My own car\nBus & train",
            'defaultdata' => '',
            'visible' => PROFILE_VISIBLE_ALL,
        ])->id;
    }

    /**
     * Save custom field values of a group, as its form does.
     *
     * @param string $name The group.
     * @param array $values Shortname => value.
     */
    private function save_group(string $name, array $values): void {
        $data = ['id' => $this->groups[$name]];
        foreach ($values as $shortname => $value) {
            $data['customfield_' . $shortname] = $value;
        }
        \core_group\customfield\group_handler::create()->instance_form_save((object) $data);
    }

    /**
     * Enrol participants with an answer.
     *
     * @param array $answers One answer per participant, '' for none.
     * @return int[] Their ids, in order; their last names keep it.
     */
    private function enrol(array $answers): array {
        $ids = [];
        foreach ($answers as $answer) {
            $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
                'lastname' => sprintf('P%03d', count($ids)),
                'profile_field_transport' => $answer,
            ]);
            $ids[] = (int) $user->id;
        }
        return $ids;
    }

    /**
     * The distribution options with one suited rule over the profile field.
     *
     * @param array $rule Keys of the rule to change.
     * @param array $overrides Options to change.
     * @return array The raw options.
     */
    private function options(array $rule = [], array $overrides = []): array {
        return $overrides + [
            'courseid' => (int) $this->course->id,
            'groupids' => implode(',', $this->groups),
            'roleid' => 0,
            'cohortid' => 0,
            'allocateby' => options::ALLOCATE_LASTNAME,
            'ignoregrouped' => true,
            'onlyactive' => true,
            'includefuture' => false,
            'affinityrules' => [$rule + [
                'source' => 'profile_' . $this->fieldid,
                'mode' => options::AFFINITY_SUITED,
                'answer' => 'My own car',
                'negate' => false,
                'unanswered' => false,
                'feature' => $this->features['parking'],
                'without' => false,
                'must' => false,
            ]],
            'useseats' => false,
            'overbook' => 0,
            'seed' => 7,
        ];
    }

    /**
     * The chosen fields are created once, named in the site's language, and seats is no feature.
     */
    public function test_the_chosen_fields_are_created_once(): void {
        global $DB;

        $offered = features::get_offered($this->context);
        $this->assertSame(['number', 'checkbox'], array_column($offered, 'type'));
        $this->assertSame(['Parking spaces', 'Step-free access'], array_column($offered, 'label'));

        $before = $DB->count_records('customfield_field');
        fields::create_chosen_features();
        $this->assertSame($before, $DB->count_records('customfield_field'));

        // One the administrator deletes stays deleted while a distribution page provisions its own two fields.
        \core_customfield\api::delete_field_configuration(
            \core_customfield\field_controller::create($this->features['stepfree'])
        );
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        $this->assertSame(['number'], array_column(features::get_offered($this->context), 'type'));
    }

    /**
     * Saving the settings page creates the ticked fields, in the site's language whoever saves it.
     */
    public function test_saving_the_setting_creates_the_fields(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        $this->assertCount(2, features::get_offered($this->context));
        admin_get_root(true, true);
        admin_write_settings((object) ['s_local_groupdist_featurefields' => ['parking' => '1', 'visitors' => '1']]);

        $this->assertSame('parking,visitors', get_config('local_groupdist', 'featurefields'));
        $labels = array_column(features::get_offered($this->context), 'label');
        // Step-free access was unticked, which deletes nothing.
        $this->assertSame(['Parking spaces', 'Step-free access', 'For visitors'], $labels);
    }

    /**
     * A group nobody saved counts with the field's default, and an empty number is none.
     */
    public function test_values_of_a_group_never_saved(): void {
        $values = features::get_values(array_values($this->groups), array_values($this->features));

        $this->assertSame(['has' => true, 'total' => 2], $values[$this->groups['some']][$this->features['parking']]);
        $this->assertSame(['has' => false, 'total' => 0], $values[$this->groups['none']][$this->features['parking']]);
        $this->assertSame(['has' => true, 'total' => null], $values[$this->groups['some']][$this->features['stepfree']]);
        $this->assertSame(['has' => false, 'total' => null], $values[$this->groups['none']][$this->features['stepfree']]);

        // A field that is gone reads as absent instead of failing the preview of a rule that names it.
        $gone = features::get_values([$this->groups['some']], [999999]);
        $this->assertSame(['has' => false, 'total' => null], $gone[$this->groups['some']][999999]);
    }

    /**
     * The members a group already has use its supply, candidates or not; this run's own writes do not.
     */
    public function test_current_members_use_the_supply(): void {
        global $DB;

        [$driver, $rider] = $this->enrol(['My own car', 'Bus & train']);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher', [
            'profile_field_transport' => 'My own car',
        ]);
        $left = function (array $overrides = []): int {
            $options = options::from_array($this->options([], $overrides));
            $distribution = distribution::build($options, $this->context);
            $bygroup = array_column($distribution->groups, 'features', 'id');
            return $bygroup[$this->groups['some']][$this->features['parking']]['left'];
        };
        $this->assertSame(2, $left());

        // A rider takes a seat, not a space.
        $this->getDataGenerator()->create_group_member(['groupid' => $this->groups['some'], 'userid' => $rider]);
        $this->assertSame(2, $left());

        // The teacher parks there too, though a role filter keeps them out of the run.
        $student = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        $this->getDataGenerator()->create_group_member(['groupid' => $this->groups['some'], 'userid' => $teacher->id]);
        $this->assertSame(1, $left(['roleid' => $student]));

        // A membership this very run wrote is invisible, or a resumed background apply would see another plan.
        groups_add_member($this->groups['some'], $driver, 'local_groupdist', 7);
        $this->assertSame(1, $left());
        $this->assertSame(0, $left(['seed' => 8]));
    }

    /**
     * A change to what a group has makes the previewed plan stale.
     */
    public function test_the_fingerprint_covers_the_features(): void {
        $this->enrol(['My own car']);
        $fingerprint = fn(array $rule = []): string => distribution::build(
            options::from_array($this->options($rule)),
            $this->context
        )->fingerprint;

        $before = $fingerprint();
        $this->assertSame($before, $fingerprint());
        $this->save_group('some', ['groupdist_parking' => 1]);
        $this->assertNotSame($before, $fingerprint());
    }

    /**
     * The feature of a rule is checked like its source: by what the builder offers this user.
     */
    public function test_a_rule_asks_only_for_what_its_user_may_read(): void {
        global $DB;

        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $may = fn(array $rule = []): bool => access::may_apply(options::from_array($this->options($rule)), $this->context);

        $this->assertTrue($may());
        // The seats field, a field of courses and one that does not exist are no feature.
        $coursefield = $this->getDataGenerator()->create_custom_field([
            'categoryid' => $this->getDataGenerator()->create_custom_field_category([])->get('id'),
            'type' => 'checkbox',
            'shortname' => 'online',
        ]);
        foreach ([(int) fields::get_seats_field()->get('id'), (int) $coursefield->get('id'), 999999] as $fieldid) {
            $this->assertFalse($may(['feature' => $fieldid]));
        }

        // Without core's right to see the groups' custom fields the rule would tell what they hold.
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:managegroups', CAP_PROHIBIT, $roleid, $this->context->id);
        $this->assertTrue(has_capability('local/groupdist:distribute', $this->context));
        $this->assertFalse($may());
        $this->assertSame([], features::get_offered($this->context));
    }

    /**
     * The preview words the rule, says what each group had and who is not served.
     */
    public function test_the_preview_shows_the_offer(): void {
        $this->enrol(['My own car', 'My own car', 'My own car', 'Bus & train', '']);
        $_POST['sesskey'] = sesskey();
        $args = $this->options(['unanswered' => true]) + ['limitfrom' => 0, 'limitnum' => 5];
        $response = external_api::call_external_function('local_groupdist_get_preview', $args);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? ''));

        $report = $response['data']['rulereport'][0];
        $this->assertTrue($report['suited']);
        $this->assertSame('How will you get there?: "My own car" → groups with Parking spaces', $report['label']);
        $this->assertSame(
            ['none' => 'None', 'some' => '2 of 2 left'],
            array_column($report['offer']['rows'], 'offer', 'name')
        );
        $this->assertSame(4, array_sum(array_column($report['offer']['rows'], 'needed')));
        $this->assertSame(2, array_sum(array_column($report['offer']['rows'], 'unsuited')));
        $this->assertFalse($report['offer']['verdictok']);
        $this->assertSame(
            '2 of 4 participants who should go to groups with Parking spaces are there.',
            $report['offer']['verdict']
        );
        $messages = array_column($response['data']['warnings'], 'message', 'type');
        $this->assertStringStartsWith('1 participant has no answer in "How will', $messages[allocator::WARNING_ASSUMED]);
        $this->assertStringStartsWith('2 participants who should go to groups', $messages[allocator::WARNING_UNSUITED]);

        // The other modes carry the empty offer, and an answer with an ampersand reads as it was typed.
        $args['affinityrules'] = [
            ['source' => 'profile_' . $this->fieldid, 'mode' => options::AFFINITY_BALANCE],
            ['answer' => 'Bus & train'] + $args['affinityrules'][0],
        ];
        $response = external_api::call_external_function('local_groupdist_get_preview', $args);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? ''));
        $this->assertFalse($response['data']['rulereport'][0]['suited']);
        $this->assertSame([], $response['data']['rulereport'][0]['offer']['rows']);
        $this->assertStringContainsString('"Bus & train"', $response['data']['rulereport'][1]['label']);
    }

    /**
     * A participant a must leaves out is in the report's verdict.
     */
    public function test_the_verdict_counts_who_stays_without_a_group(): void {
        $this->enrol(['My own car', 'My own car', 'My own car']);
        $_POST['sesskey'] = sesskey();
        $args = $this->options(['must' => true]) + ['limitfrom' => 0, 'limitnum' => 5];
        $response = external_api::call_external_function('local_groupdist_get_preview', $args);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? ''));

        $this->assertSame(1, $response['data']['totals']['unassigned']);
        $offer = $response['data']['rulereport'][0]['offer'];
        $this->assertSame('2 of 3 participants who should go to groups with Parking spaces are there.', $offer['verdict']);
        $this->assertSame(0, array_sum(array_column($offer['rows'], 'unsuited')));
    }

    /**
     * Record a run of one suited rule and read it back.
     *
     * @param array $rule Keys of the rule to change.
     * @return auditreader The reader, for the current user.
     */
    private function record(array $rule = []): auditreader {
        global $DB, $USER;

        $distribution = distribution::build(options::from_array($this->options($rule)), $this->context);
        $runid = runlog::create($distribution, (int) $USER->id, $this->context);
        return new auditreader($DB->get_record('local_groupdist_run', ['id' => $runid]), $this->context);
    }

    /**
     * The "Why here?" lines of a section, one per participant.
     *
     * @param auditreader $reader The reader.
     * @param int $groupid The section.
     * @return string[] The lines.
     */
    private function why(auditreader $reader, int $groupid): array {
        $lines = [];
        foreach ($reader->get_members($groupid, '', 0, 50)['members'] as $member) {
            foreach ($member['why'] as $line) {
                $lines[] = $line['text'];
            }
        }
        return $lines;
    }

    /**
     * The log explains a placement from what was recorded, whatever happens to the fields later.
     */
    public function test_the_log_explains_each_outcome(): void {
        $this->enrol(['My own car', 'Bus & train']);
        $served = $this->record();
        \core_customfield\api::delete_field_configuration(
            \core_customfield\field_controller::create($this->features['parking'])
        );

        $this->assertSame(
            'How will you get there?: "My own car" → groups with Parking spaces',
            $served->get_rule_info()[0]['details']
        );
        $this->assertContains(
            'Rule 1 (How will you get there?): goes to groups with Parking spaces, and this is one of them.',
            $this->why($served, $this->groups['some'])
        );
        $this->assertSame(['No rule constrained this participant.'], $this->why($served, $this->groups['none']));
    }

    /**
     * A supply that ran out, an unsuited group and a must each have their own line.
     */
    public function test_the_log_tells_a_shortage(): void {
        $this->enrol(['My own car', 'My own car', 'My own car']);

        // Nobody else to seat in the group with spaces: the third driver goes to the other one.
        $reader = $this->record();
        $this->assertStringContainsString(
            'should go to groups with Parking spaces, and is here for lack of a place there',
            implode("\n", $this->why($reader, $this->groups['none']))
        );
        $this->assertStringContainsString(
            '1 participant who should go to groups with Parking spaces',
            implode("\n", array_column($reader->get_warnings(), 'message'))
        );

        $must = $this->record(['must' => true]);
        $this->assertStringContainsString(
            'must go to groups with Parking spaces, and no group the rules allow had a place left.',
            implode("\n", $this->why($must, 0))
        );

        // One group alone serves two of three.
        $only = $this->groups;
        $this->groups = ['some' => $only['some']];
        $partly = $this->record();
        $this->assertStringContainsString(
            'This group had 2 left for 3 participants of this run.',
            implode("\n", $this->why($partly, $only['some']))
        );
    }

    /**
     * A reader who may not see the groups' custom fields, or the source, learns nothing from the rule.
     */
    public function test_the_log_masks_the_rule(): void {
        global $DB;

        $this->enrol(['My own car', 'My own car', 'My own car', '']);
        $run = $this->record(['unanswered' => true])->get_run();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($teacher);
        $details = fn(): string => (new auditreader($run, $this->context))->get_rule_info()[0]['details'];

        $this->assertFalse(has_capability('moodle/course:managegroups', $this->context));
        $reader = new auditreader($run, $this->context);
        $this->assertSame('', $details());
        $told = json_encode([
            $reader->get_warnings(),
            $this->why($reader, $this->groups['some']),
            $this->why($reader, $this->groups['none']),
        ]);
        $this->assertStringNotContainsString('Parking', $told);
        $this->assertStringNotContainsString('My own car', $told);

        // The control: the right to see the fields is all that was missing.
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/course:managegroups', CAP_ALLOW, $roleid, $this->context->id);
        $this->assertStringContainsString('Parking spaces', $details());
    }

    /**
     * Enrol participants of some cities.
     *
     * @param string[] $cities One city per participant.
     * @return \stdClass[] The participants, in order.
     */
    private function enrol_from(array $cities): array {
        return array_map(function (string $city): \stdClass {
            return $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['city' => $city]);
        }, $cities);
    }

    /**
     * The whole stored row of a run, as one text: no column may keep what was erased.
     *
     * @param int $runid The run.
     * @return string The row, in lower case.
     */
    private function stored(int $runid): string {
        global $DB;

        return \core_text::strtolower(json_encode($DB->get_record('local_groupdist_run', ['id' => $runid], '*', MUST_EXIST)));
    }

    /**
     * The log keeps a rule's answer while a participant of the run has it, and drops it from the whole
     * record with the last one, whoever asks for the deletion. The rest of the rule stays readable.
     *
     * The two holders write the city in different ways, as the rule itself reads it.
     *
     * @param string $path How the holders are deleted.
     */
    #[DataProvider('deletion_paths')]
    public function test_an_answer_is_erased_with_its_last_holder(string $path): void {
        global $DB;

        $holders = $this->enrol_from(['Olinda', 'OLÍNDA', 'Recife']);
        $runid = (int) $this->record(['source' => 'city', 'answer' => 'olinda'])->get_run()->id;
        $delete = function (\stdClass $user) use ($path): void {
            match ($path) {
                'account' => delete_user($user),
                'request' => runlog::pseudonymise_user_in_course((int) $user->id, (int) $this->course->id),
                'list' => \local_groupdist\privacy\provider::delete_data_for_users(
                    new \core_privacy\local\request\approved_userlist($this->context, 'local_groupdist', [(int) $user->id])
                ),
            };
        };
        $details = function () use ($DB, $runid): string {
            $run = $DB->get_record('local_groupdist_run', ['id' => $runid]);
            return (new auditreader($run, $this->context))->get_rule_info()[0]['details'];
        };
        // The answer is in the rule, in its label and in the options.
        $this->assertSame(3, substr_count($this->stored($runid), 'olinda'));

        // The control: somebody who has it remains, and nothing is written.
        $before = $this->stored($runid);
        $delete($holders[0]);
        $this->assertSame($before, $this->stored($runid));
        $this->assertStringContainsString('"olinda" → groups with Parking spaces', $details());

        $delete($holders[1]);
        $this->assertStringNotContainsString('olinda', $this->stored($runid));
        $this->assertSame('City/town: (answer removed from the log) → groups with Parking spaces', $details());
        $rule = json_decode($DB->get_field('local_groupdist_run', 'rulesjson', ['id' => $runid]), true)['rules'][0];
        $this->assertSame($this->features['parking'], $rule['feature']);
    }

    /**
     * The ways a participant's data leaves the log.
     *
     * @return array The cases.
     */
    public static function deletion_paths(): array {
        return ['the account' => ['account'], 'a data request' => ['request'], 'a request for a list' => ['list']];
    }

    /**
     * An answer no participant of the run had is nobody's value: deleting one of them leaves the rule whole.
     *
     * The control: the same record without that fact, as an edited backup may bring it, loses the answer.
     */
    public function test_an_answer_nobody_had_stays(): void {
        global $DB;

        $users = $this->enrol_from(['Olinda', 'Recife', 'Recife']);
        $rule = ['source' => 'city', 'answer' => 'Natal', 'negate' => true];
        $runid = (int) $this->record($rule)->get_run()->id;
        $before = $this->stored($runid);
        delete_user($users[0]);
        $this->assertSame($before, $this->stored($runid));
        $this->assertStringContainsString('natal', $before);

        $envelope = json_decode($DB->get_field('local_groupdist_run', 'rulesjson', ['id' => $runid]), true);
        unset($envelope['rules'][0]['held']);
        $DB->set_field('local_groupdist_run', 'rulesjson', json_encode($envelope), ['id' => $runid]);
        delete_user($users[1]);
        $this->assertStringNotContainsString('natal', $this->stored($runid));

        // Whoever is left still reads why they are where they are: nobody left has the erased answer.
        $reader = new auditreader($DB->get_record('local_groupdist_run', ['id' => $runid]), $this->context);
        $this->assertSame(
            'City/town: not (answer removed from the log) → groups with Parking spaces',
            $reader->get_rule_info()[0]['details']
        );
        $lines = implode("\n", array_merge(
            $this->why($reader, $this->groups['some']),
            $this->why($reader, $this->groups['none'])
        ));
        $this->assertStringContainsString('groups with Parking spaces', $lines);
    }

    /**
     * Only the rule whose last holder left loses its answer, and a rule about a cohort has none to lose.
     */
    public function test_the_other_rules_keep_their_answers(): void {
        global $DB;

        $users = $this->enrol_from(['Olinda', 'Recife']);
        $cohort = $this->getDataGenerator()->create_cohort(['contextid' => $this->context->get_parent_context()->id]);
        cohort_add_member($cohort->id, $users[0]->id);
        $rule = $this->options()['affinityrules'][0];
        $options = $this->options([], ['affinityrules' => [
            ['source' => 'city', 'answer' => 'Olinda'] + $rule,
            ['source' => 'city', 'answer' => 'Recife'] + $rule,
            ['source' => 'cohort_' . $cohort->id, 'answer' => ''] + $rule,
        ]]);
        $runid = runlog::create(distribution::build(options::from_array($options), $this->context), 2, $this->context);
        $answers = function (string $column, string $key) use ($DB, $runid): array {
            $stored = json_decode($DB->get_field('local_groupdist_run', $column, ['id' => $runid]), true);
            return array_column($stored[$key], 'answer');
        };
        $this->assertSame(['Olinda', 'Recife', '1'], $answers('rulesjson', 'rules'));

        delete_user($users[0]);
        $this->assertSame(['', 'Recife', '1'], $answers('rulesjson', 'rules'));
        $this->assertSame(['', 'Recife', '1'], $answers('optionsjson', 'affinityrules'));
    }

    /**
     * A snapshot from another site's file that does not read explains nothing and breaks nothing.
     */
    public function test_the_log_survives_a_malformed_rule(): void {
        $this->enrol(['My own car']);
        $run = $this->record()->get_run();
        foreach (
            [
                ['feature' => 'x'],
                ['answer' => ['My own car']],
                ['featurelabel' => ['a'], 'answerlabel' => null],
            ] as $damage
        ) {
            $damaged = clone $run;
            $envelope = json_decode($run->rulesjson, true);
            $envelope['rules'][0] = $damage + $envelope['rules'][0];
            $damaged->rulesjson = json_encode($envelope);
            $groups = json_decode($run->groupsjson, true);
            foreach (array_keys($groups) as $i) {
                $groups[$i]['suited'] = 'nothing';
            }
            $damaged->groupsjson = json_encode($groups);
            $reader = new auditreader($damaged, $this->context);
            $this->assertCount(1, $reader->get_rule_info());
            $this->assertNotEmpty($this->why($reader, $this->groups['some']));
        }
    }

    /**
     * A field type that stores its parts as JSON is shown in its own words.
     */
    public function test_a_composite_value_is_shown_by_its_type(): void {
        $this->assertSame('Bus & train', profilefields::display_stored('profile_' . $this->fieldid, 'Bus & train'));
        $this->assertSame('city', profilefields::display_stored('city', 'city'));
    }
}
