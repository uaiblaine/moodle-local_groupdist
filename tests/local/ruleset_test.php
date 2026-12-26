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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Ruleset value object tests.
 *
 * Pure: the guardrail maximum is a parameter, so no DB is ever touched.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\local\ruleset::class)]
final class ruleset_test extends \basic_testcase {
    /**
     * A valid list round-trips and preserves priority order.
     */
    public function test_valid_rules_round_trip(): void {
        $rules = [
            ['source' => 'department', 'mode' => options::AFFINITY_TOGETHER],
            ['source' => 'profile_7', 'mode' => options::AFFINITY_APART],
            ['source' => 'cohort_31', 'mode' => options::AFFINITY_APART],
        ];
        $ruleset = ruleset::from_array($rules);

        $this->assertSame(3, $ruleset->count());
        $this->assertFalse($ruleset->is_empty());
        $this->assertSame($rules, $ruleset->get_rules());
        $this->assertSame($rules, $ruleset->to_array());
    }

    /**
     * The empty ruleset is valid and reports itself as such.
     */
    public function test_empty_ruleset(): void {
        $ruleset = ruleset::from_array([]);
        $this->assertTrue($ruleset->is_empty());
        $this->assertSame(0, $ruleset->count());
        $this->assertSame([], $ruleset->to_array());
    }

    /**
     * Entries may arrive as stdClass (json-decoded adhoc task customdata).
     */
    public function test_accepts_stdclass_entries(): void {
        $entry = new \stdClass();
        $entry->source = 'city';
        $entry->mode = options::AFFINITY_TOGETHER;

        $ruleset = ruleset::from_array([$entry]);
        $this->assertSame([['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]], $ruleset->get_rules());
    }

    /**
     * The versioned JSON envelope round-trips.
     */
    public function test_json_round_trip(): void {
        $ruleset = ruleset::from_array([['source' => 'city', 'mode' => options::AFFINITY_APART]]);
        $json = $ruleset->to_json();

        $this->assertStringContainsString('"v":' . ruleset::VERSION, $json);
        $this->assertSame($ruleset->get_rules(), ruleset::from_json($json)->get_rules());
    }

    /**
     * An unknown envelope version is rejected.
     */
    public function test_json_rejects_unknown_version(): void {
        $this->expectException(\moodle_exception::class);
        ruleset::from_json('{"v":99,"rules":[]}');
    }

    /**
     * The balance mode is accepted for every source kind and round-trips.
     */
    public function test_accepts_balance_mode(): void {
        $rules = [
            ['source' => 'city', 'mode' => options::AFFINITY_BALANCE],
            ['source' => 'profile_7', 'mode' => options::AFFINITY_BALANCE],
            ['source' => 'cohort_31', 'mode' => options::AFFINITY_BALANCE],
            ['source' => 'group_9', 'mode' => options::AFFINITY_BALANCE],
        ];
        $ruleset = ruleset::from_json(ruleset::from_array($rules)->to_json());
        $this->assertSame($rules, $ruleset->to_array());
    }

    /**
     * An invalid mode is rejected.
     */
    public function test_rejects_bad_mode(): void {
        $this->expectException(\moodle_exception::class);
        ruleset::from_array([['source' => 'city', 'mode' => 'sideways']]);
    }

    /**
     * A source outside the grammar (native whitelist, profile_<id>, cohort_<id>, group_<id>) is rejected.
     */
    public function test_rejects_bad_source(): void {
        $this->expectException(\moodle_exception::class);
        ruleset::from_array([['source' => 'email', 'mode' => options::AFFINITY_TOGETHER]]);
    }

    /**
     * The same source may not appear twice.
     */
    public function test_rejects_duplicate_source(): void {
        $this->expectException(\moodle_exception::class);
        ruleset::from_array([
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            ['source' => 'city', 'mode' => options::AFFINITY_APART],
        ]);
    }

    /**
     * Structural keys are rejected: modes must never appear inside a tree node,
     * so an entry carrying an operator is unrepresentable by design.
     */
    public function test_rejects_operator_keys(): void {
        $this->expectException(\moodle_exception::class);
        ruleset::from_array([['source' => 'city', 'mode' => options::AFFINITY_TOGETHER, 'op' => '&']]);
    }

    /**
     * An entry missing a required key is rejected.
     */
    public function test_rejects_incomplete_entry(): void {
        $this->expectException(\moodle_exception::class);
        ruleset::from_array([['source' => 'city']]);
    }

    /**
     * The guardrail maximum is enforced.
     */
    public function test_rejects_too_many_rules(): void {
        $this->expectException(\moodle_exception::class);
        ruleset::from_array([
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            ['source' => 'department', 'mode' => options::AFFINITY_TOGETHER],
            ['source' => 'country', 'mode' => options::AFFINITY_APART],
        ], 2);
    }

    /**
     * Source classification helpers.
     */
    public function test_source_helpers(): void {
        $this->assertSame(ruleset::KIND_NATIVE, ruleset::source_kind('city'));
        $this->assertSame(ruleset::KIND_PROFILE, ruleset::source_kind('profile_12'));
        $this->assertSame(ruleset::KIND_COHORT, ruleset::source_kind('cohort_7'));
        $this->assertSame('', ruleset::source_kind('profile_'));
        $this->assertSame('', ruleset::source_kind(''));

        $this->assertSame(12, ruleset::source_profile_fieldid('profile_12'));
        $this->assertSame(0, ruleset::source_profile_fieldid('cohort_12'));
        $this->assertSame(7, ruleset::source_cohortid('cohort_7'));
        $this->assertSame(0, ruleset::source_cohortid('city'));
    }

    /**
     * A course group is a source kind of its own, and the two id-shaped
     * encodings never bleed into each other.
     *
     * The grouping cases are the point: 'grouping_7' is a plausible future
     * key, and a looser pattern (a 'group' prefix plus a trailing id) would
     * classify it as a group with id 7, which would then be authorized
     * against, and read from, an unrelated group.
     */
    public function test_group_source_helpers(): void {
        $this->assertSame(ruleset::KIND_GROUP, ruleset::source_kind('group_9'));
        $this->assertSame(9, ruleset::source_groupid('group_9'));

        $this->assertSame('', ruleset::source_kind('grouping_7'));
        $this->assertSame(0, ruleset::source_groupid('grouping_7'));
        $this->assertSame('', ruleset::source_kind('group_'));
        $this->assertSame('', ruleset::source_kind('group_7x'));
        $this->assertSame('', ruleset::source_kind('Group_7'));
        $this->assertSame(0, ruleset::source_groupid('cohort_9'));
        $this->assertSame(0, ruleset::source_cohortid('group_9'));
        $this->assertSame(0, ruleset::source_profile_fieldid('group_9'));

        // A group source is accepted by the grammar gate every entry point uses.
        $ruleset = ruleset::from_array([['source' => 'group_9', 'mode' => options::AFFINITY_APART]]);
        $this->assertSame([['source' => 'group_9', 'mode' => options::AFFINITY_APART]], $ruleset->to_array());
    }

    /**
     * Membership sources are the ones whose stored value is a bare '1', so
     * every display path has to substitute the rule label instead.
     */
    public function test_membership_sources(): void {
        $this->assertTrue(ruleset::is_membership_source('cohort_7'));
        $this->assertTrue(ruleset::is_membership_source('group_9'));
        $this->assertFalse(ruleset::is_membership_source('city'));
        $this->assertFalse(ruleset::is_membership_source('profile_12'));
        $this->assertFalse(ruleset::is_membership_source('grouping_7'));
    }

    /**
     * A grade item source is accepted with the balance mode and refused with
     * the two other modes, with the error every other bad rule raises.
     *
     * The accepted call is the control: the same source, only the mode differs.
     */
    public function test_grade_source_is_balance_only(): void {
        $ruleset = ruleset::from_array([['source' => 'grade_15', 'mode' => options::AFFINITY_BALANCE]]);
        $this->assertSame([['source' => 'grade_15', 'mode' => options::AFFINITY_BALANCE]], $ruleset->to_array());

        foreach ([options::AFFINITY_TOGETHER, options::AFFINITY_APART] as $mode) {
            try {
                ruleset::from_array([
                    ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
                    ['source' => 'grade_15', 'mode' => $mode],
                ]);
                $this->fail("A grade source was accepted with the {$mode} mode.");
            } catch (\moodle_exception $exception) {
                $this->assertSame('invalidparameter', $exception->errorcode);
                $this->assertStringContainsString('affinityrules', (string) $exception->debuginfo);
            }
        }
    }

    /**
     * The grade source key is anchored like the others: only grade_<digits>.
     */
    public function test_grade_source_helpers(): void {
        $this->assertSame(ruleset::KIND_GRADE, ruleset::source_kind('grade_15'));
        $this->assertSame(15, ruleset::source_gradeitemid('grade_15'));
        $this->assertTrue(ruleset::is_grade_source('grade_15'));

        foreach (['grade_', 'grade_15x', 'Grade_15', 'gradeitem_15', 'grade_-1', ' grade_15', 'grade_15 '] as $bad) {
            $this->assertSame('', ruleset::source_kind($bad), $bad);
            $this->assertSame(0, ruleset::source_gradeitemid($bad), $bad);
            $this->assertFalse(ruleset::is_grade_source($bad), $bad);
        }
        $this->assertSame(0, ruleset::source_gradeitemid('group_15'));
        $this->assertSame(0, ruleset::source_groupid('grade_15'));
        $this->assertFalse(ruleset::is_membership_source('grade_15'));
        $this->assertFalse(ruleset::is_grade_source('group_15'));

        $this->expectException(\moodle_exception::class);
        ruleset::from_array([['source' => 'grade_15x', 'mode' => options::AFFINITY_BALANCE]]);
    }

    /**
     * A valid suited rule over profile field 7.
     *
     * @param array $overrides Keys to change.
     * @return array The entry.
     */
    private function suited(array $overrides = []): array {
        return $overrides + [
            'source' => 'profile_7',
            'mode' => options::AFFINITY_SUITED,
            'answer' => 'My own car',
            'negate' => false,
            'unanswered' => true,
            'feature' => 31,
            'without' => false,
            'must' => true,
        ];
    }

    /**
     * A suited rule keeps its keys through the ruleset and its JSON, booleans as booleans.
     */
    public function test_a_suited_rule_round_trips(): void {
        $posted = $this->suited(['answer' => '  My own car ', 'must' => '1', 'without' => '0', 'feature' => '31']);
        $ruleset = ruleset::from_json(ruleset::from_array([$posted])->to_json());

        $this->assertSame([$this->suited()], $ruleset->to_array());
    }

    /**
     * An envelope written before suited rules existed is still read.
     */
    public function test_the_first_envelope_version_is_read(): void {
        $rules = [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]];
        $this->assertSame($rules, ruleset::from_json(json_encode(['v' => 1, 'rules' => $rules]))->to_array());

        // So is one written before the nearest rule did.
        $this->assertSame([$this->suited()], ruleset::from_json(json_encode(['v' => 2, 'rules' => [$this->suited()]]))->to_array());
    }

    /**
     * What a suited rule cannot do without, or may not carry, is refused.
     *
     * @param array $entry The entry.
     */
    #[DataProvider('bad_suited_rules')]
    public function test_a_malformed_suited_rule_is_refused(array $entry): void {
        // The control: the same entry, whole, is accepted.
        $this->assertSame(1, ruleset::from_array([$this->suited()])->count());

        $this->expectException(\moodle_exception::class);
        ruleset::from_array([$entry + $this->suited()]);
    }

    /**
     * Malformed suited rules, each differing from a valid one in the keys given.
     *
     * @return array The cases.
     */
    public static function bad_suited_rules(): array {
        return [
            'no feature' => [['feature' => 0]],
            'a feature that is a list' => [['feature' => [31]]],
            'no answer' => [['answer' => '  ']],
            'an answer of nothing but a mark' => [['answer' => "\u{0301}"]],
            'an answer that is a list' => [['answer' => ['My own car']]],
            'an answer longer than what is compared' => [['answer' => str_repeat('a', ruleset::MAX_ANSWER_LENGTH + 1)]],
            'an answer that is not text' => [['answer' => "\xC3\x28"]],
            'a grade item' => [['source' => 'grade_4']],
            'an unknown key' => [['weight' => 3]],
        ];
    }

    /**
     * The keys of a suited rule belong to no other mode.
     */
    public function test_another_mode_carries_no_suited_keys(): void {
        $this->expectException(\moodle_exception::class);
        ruleset::from_array([['source' => 'city', 'mode' => options::AFFINITY_TOGETHER, 'must' => true]]);
    }

    /**
     * One field feeds several suited rules, but the same question is asked once.
     */
    public function test_a_source_repeats_only_for_different_questions(): void {
        $together = ['source' => 'profile_7', 'mode' => options::AFFINITY_TOGETHER];
        $bus = $this->suited(['answer' => 'Bus', 'feature' => 32]);
        $this->assertSame(3, ruleset::from_array([$together, $this->suited(), $bus])->count());

        $this->expectException(\moodle_exception::class);
        ruleset::from_array([$this->suited(), $this->suited(['answer' => 'MY OWN CAR', 'must' => false])]);
    }

    /**
     * Who needs what a rule asks for.
     *
     * @param array $rule Keys of the rule.
     * @param string $value The participant's value.
     * @param bool $expected Whether they need it.
     */
    #[DataProvider('needs_cases')]
    public function test_needs(array $rule, string $value, bool $expected): void {
        $rule = ruleset::from_array([$rule + $this->suited()])->get_rules()[0];
        $this->assertSame($expected, ruleset::needs($rule, $value));
    }

    /**
     * Rules, values and answers to "does this participant need it?".
     *
     * @return array The cases.
     */
    public static function needs_cases(): array {
        $home = '{"uf":"SP","codmunicipio":"3550308","nome":"São Paulo"}';
        return [
            'the answer' => [[], 'My own car', true],
            'another answer' => [[], 'Bus', false],
            'part of the answer is not it' => [[], 'My own', false],
            'case, accents and spaces do not count' => [['answer' => 'são paulo'], ' SAO PAULO ', true],
            'a mark of another script does' => [['answer' => 'कि'], 'क', false],
            'is not: another answer' => [['answer' => 'SP', 'negate' => true], 'RJ', true],
            'is not: the answer' => [['answer' => 'SP', 'negate' => true], 'SP', false],
            'no answer, counted' => [['unanswered' => true], '', true],
            'no answer, not counted' => [['unanswered' => false], ' ', false],
            'is not: no answer follows its own setting' => [['negate' => true, 'unanswered' => false], '', false],
            'the state of a composite value' => [['answer' => 'sp'], $home, true],
            'the city of a composite value' => [['answer' => 'Sao Paulo'], $home, true],
            'is not: another state' => [['answer' => 'RJ', 'negate' => true], $home, true],
            'a brace that is no composite value' => [['answer' => '{SP'], '{sp', true],
            'a member of the cohort' => [['source' => 'cohort_4', 'answer' => ''], '1', true],
            'outside the cohort' => [['source' => 'cohort_4', 'answer' => ''], '', false],
            'is not a member' => [['source' => 'group_4', 'answer' => '', 'negate' => true], '', true],
        ];
    }

    /**
     * Whose value a rule's answer is: read as the rule reads it, whatever it asks of them.
     *
     * An answer erased from the log is nobody's, not even that of somebody who left a part of a
     * composite value blank, and the rule still sends whoever "is not" it.
     */
    public function test_whose_value_the_answer_is(): void {
        $rule = ruleset::from_array([['answer' => 'sao paulo', 'negate' => true, 'unanswered' => true] + $this->suited()]);
        $rule = $rule->get_rules()[0];
        $this->assertTrue(ruleset::holds_answer($rule, '{"uf":"SP","nome":"São Paulo"}'));
        $this->assertFalse(ruleset::holds_answer($rule, 'Recife'));
        $this->assertFalse(ruleset::holds_answer($rule, ''));
        $this->assertFalse(ruleset::holds_answer(['source' => 'cohort_4', 'answer' => '1'] + $rule, '1'));
        $this->assertFalse(ruleset::holds_answer(['answer' => ['Recife']] + $rule, 'Recife'));

        $erased = ['answer' => ''] + $rule;
        $blank = '{"uf":"SP","nome":""}';
        $this->assertFalse(ruleset::holds_answer($erased, $blank));
        $this->assertTrue(ruleset::needs($erased, $blank));
        $this->assertFalse(ruleset::needs(['negate' => false] + $erased, $blank));
    }

    /**
     * A valid nearest rule over profile field 9.
     *
     * @param array $overrides Keys to change.
     * @return array The entry.
     */
    private function nearest(array $overrides = []): array {
        return $overrides + [
            'source' => 'profile_9',
            'mode' => options::AFFINITY_NEAREST,
            'tolerance' => 5,
            'far' => 60,
            'arrivalcity' => 'Coach station, 10',
            'arrivalstate' => '-23.432, -46.533',
        ];
    }

    /**
     * A nearest rule keeps its keys through the ruleset and its JSON, numbers as numbers and texts on one line.
     */
    public function test_a_nearest_rule_round_trips(): void {
        $posted = $this->nearest(['tolerance' => '5', 'far' => ' 60 ', 'arrivalcity' => "  Coach\n station,  10 "]);
        $ruleset = ruleset::from_json(ruleset::from_array([$posted])->to_json());

        $this->assertSame([$this->nearest()], $ruleset->to_array());
    }

    /**
     * A nearest rule that says nothing takes the defaults, and both ends of each range are in it.
     */
    public function test_the_parameters_of_a_nearest_rule(): void {
        $bare = ['source' => 'profile_9', 'mode' => options::AFFINITY_NEAREST];
        $this->assertSame(
            [$bare + ['tolerance' => 2, 'far' => 100, 'arrivalcity' => '', 'arrivalstate' => '']],
            ruleset::from_array([$bare])->to_array()
        );
        foreach ([['tolerance' => 0, 'far' => 0], ['tolerance' => 50, 'far' => 2000]] as $ends) {
            $rule = ruleset::from_array([$this->nearest($ends)])->get_rules()[0];
            $this->assertSame($ends, array_intersect_key($rule, $ends));
        }
    }

    /**
     * What a nearest rule may not carry is refused.
     *
     * @param array $entry The entry.
     */
    #[DataProvider('bad_nearest_rules')]
    public function test_a_malformed_nearest_rule_is_refused(array $entry): void {
        // The control: the same entry, whole, is accepted.
        $this->assertSame(1, ruleset::from_array([$this->nearest()])->count());

        $this->expectException(\moodle_exception::class);
        ruleset::from_array([$entry + $this->nearest()]);
    }

    /**
     * Malformed nearest rules, each differing from a valid one in the keys given.
     *
     * @return array The cases.
     */
    public static function bad_nearest_rules(): array {
        return [
            'a column of the user table' => [['source' => 'city']],
            'a cohort' => [['source' => 'cohort_4']],
            'a grade item' => [['source' => 'grade_4']],
            'a tolerance past the limit' => [['tolerance' => 51]],
            'a negative tolerance' => [['tolerance' => -1]],
            'half a kilometre' => [['tolerance' => '2.5']],
            'an empty tolerance' => [['tolerance' => '']],
            'a distance past the limit' => [['far' => 2001]],
            'a negative distance' => [['far' => '-1']],
            'a distance that is a list' => [['far' => [100]]],
            'an arrival point that is a list' => [['arrivalcity' => ['Station']]],
            'an arrival point longer than an address' => [
                ['arrivalstate' => str_repeat('a', ruleset::MAX_ARRIVAL_LENGTH + 1)],
            ],
            'an arrival point that is not text' => [['arrivalcity' => "\xC3\x28"]],
            'a key of a suited rule' => [['must' => true]],
        ];
    }

    /**
     * A participant lives in one place: a ruleset measures from one address field.
     */
    public function test_one_nearest_rule_per_ruleset(): void {
        $city = ['source' => 'city', 'mode' => options::AFFINITY_BALANCE];
        $this->assertSame(2, ruleset::from_array([$this->nearest(), $city])->count());

        $this->expectException(\moodle_exception::class);
        ruleset::from_array([$this->nearest(), $city, $this->nearest(['source' => 'profile_10'])]);
    }

    /**
     * The keys of a nearest rule belong to no other mode.
     */
    public function test_another_mode_carries_no_nearest_keys(): void {
        $this->expectException(\moodle_exception::class);
        ruleset::from_array([['source' => 'city', 'mode' => options::AFFINITY_TOGETHER, 'far' => 100]]);
    }
}
