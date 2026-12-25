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

/**
 * Unit tests for the suited rules of the allocation engine.
 *
 * Pure, like allocator_test: the groups and the answers are given, never read.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\local\allocator::class)]
final class allocator_suited_test extends \basic_testcase {
    /** @var int Feature field id used as "Parking spaces", a supply. */
    private const PARKING = 7;

    /** @var int Feature field id used as "Step-free access", a yes or no. */
    private const STEPFREE = 8;

    /**
     * Run the allocator over participants 1..n in the given order.
     *
     * @param array $rules The rules.
     * @param array $answers Per rule, user id => value.
     * @param array $groups The group entries.
     * @param int $count How many participants.
     * @return allocation The result.
     */
    private function allocate(array $rules, array $answers, array $groups, int $count): allocation {
        return allocator::allocate(range(1, $count), $answers, $groups, options::from_array([
            'courseid' => 1,
            'groupids' => [],
            'allocateby' => options::ALLOCATE_LASTNAME,
            'affinityrules' => $rules,
            'seed' => 42,
        ]));
    }

    /**
     * A group entry with what it has left of the two features.
     *
     * @param int $id Group id.
     * @param int|null $capacity Free seats (null = unlimited).
     * @param int $parking Parking spaces left.
     * @param bool $stepfree Whether it has step-free access.
     * @return array The entry.
     */
    private function group(int $id, ?int $capacity, int $parking = 0, bool $stepfree = false): array {
        return [
            'id' => $id,
            'capacity' => $capacity,
            'current' => 0,
            'existing' => [],
            'features' => [
                self::PARKING => ['has' => $parking > 0, 'total' => $parking, 'left' => $parking],
                self::STEPFREE => ['has' => $stepfree, 'total' => null, 'left' => null],
            ],
        ];
    }

    /**
     * A suited rule over profile field 1.
     *
     * @param array $overrides Keys to change.
     * @return array The rule.
     */
    private function rule(array $overrides = []): array {
        return $overrides + [
            'source' => 'profile_1',
            'mode' => options::AFFINITY_SUITED,
            'answer' => 'car',
            'negate' => false,
            'unanswered' => false,
            'feature' => self::PARKING,
            'without' => false,
            'must' => false,
        ];
    }

    /**
     * Whoever drives gets the places with parking, though the others come first in the list.
     */
    public function test_who_needs_the_feature_goes_where_it_is(): void {
        $answers = [1 => 'bus', 2 => 'bus', 3 => 'bus', 4 => 'car', 5 => 'car', 6 => 'car'];
        $result = $this->allocate([$this->rule()], [$answers], [$this->group(1, 3), $this->group(2, 3, 3)], 6);

        $this->assertEqualsCanonicalizing([4, 5, 6], $result->assignments[2]);
        $this->assertEqualsCanonicalizing([1, 2, 3], $result->assignments[1]);
        $this->assertSame([], $result->warnings);
        $this->assertSame([0 => [2 => ['needed' => 3, 'unsuited' => 0]]], $result->suited);
    }

    /**
     * A number is a supply: past it the group stops being suited, and who is left over is counted.
     */
    public function test_a_supply_runs_out(): void {
        $answers = array_fill_keys(range(1, 6), 'car');
        $result = $this->allocate([$this->rule()], [$answers], [$this->group(1, 6, 1), $this->group(2, 6, 2)], 6);

        $this->assertSame(6, $result->count_memberships());
        $this->assertSame([['type' => allocator::WARNING_UNSUITED, 'rule' => 0, 'count' => 3]], $result->warnings);
        $needed = array_sum(array_column($result->suited[0], 'needed'));
        $this->assertSame(6, $needed);
        // One space in group 1 and two in group 2 were used, no more and no fewer.
        foreach ([1 => 1, 2 => 2] as $groupid => $spaces) {
            $facts = $result->suited[0][$groupid];
            $this->assertSame($spaces, $facts['needed'] - $facts['unsuited']);
        }
    }

    /**
     * "Without" sends people to the groups that lack the feature: visitors to the venue with no parking.
     */
    public function test_groups_without_the_feature(): void {
        $rule = $this->rule(['answer' => 'SP', 'negate' => true, 'without' => true]);
        $answers = [1 => 'SP', 2 => 'RJ', 3 => 'SP', 4 => 'BA', 5 => 'SP', 6 => 'CE'];
        $result = $this->allocate([$rule], [$answers], [$this->group(1, 3, 40), $this->group(2, 3)], 6);

        $this->assertEqualsCanonicalizing([2, 4, 6], $result->assignments[2]);
        $this->assertSame([], $result->warnings);
    }

    /**
     * Prefer places a participant anyway; must leaves them without a group although a seat is free.
     */
    public function test_must_refuses_what_prefer_accepts(): void {
        $answers = [1 => 'yes', 2 => 'yes'];
        $groups = [$this->group(1, 1, 0, true), $this->group(2, 5)];
        $rule = ['answer' => 'yes', 'feature' => self::STEPFREE];

        $prefer = $this->allocate([$this->rule($rule)], [$answers], $groups, 2);
        $this->assertSame([1 => [1], 2 => [2]], $prefer->assignments);
        $this->assertSame([['type' => allocator::WARNING_UNSUITED, 'rule' => 0, 'count' => 1]], $prefer->warnings);

        $must = $this->allocate([$this->rule($rule + ['must' => true])], [$answers], $groups, 2);
        $this->assertSame([1 => [1], 2 => []], $must->assignments);
        $this->assertSame([2], $must->unassigned);
        $this->assertSame([
            ['type' => allocator::WARNING_MUST, 'rule' => 0, 'count' => 1],
            ['type' => allocator::WARNING_UNASSIGNED, 'count' => 1],
        ], $must->warnings);
    }

    /**
     * Who must have a feature is placed before a cluster that would fill the only group with it.
     */
    public function test_must_goes_before_a_cluster_that_could_sit_anywhere(): void {
        $rules = [
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            $this->rule(['answer' => 'yes', 'feature' => self::STEPFREE, 'must' => true]),
        ];
        $answers = [[1 => 'A', 2 => 'A', 3 => 'A'], [4 => 'yes']];
        $result = $this->allocate($rules, $answers, [$this->group(1, 3, 0, true), $this->group(2, 3)], 4);

        $this->assertContains(4, $result->assignments[1]);
        $this->assertEqualsCanonicalizing([1, 2, 3], $result->assignments[2]);
        $this->assertSame([], $result->unassigned);
    }

    /**
     * Of two who must be served, the one with a single suited group chooses first.
     */
    public function test_fewest_choices_first(): void {
        $stepfree = $this->rule(['answer' => 'yes', 'feature' => self::STEPFREE, 'must' => true]);
        $parking = $this->rule(['source' => 'profile_2', 'must' => true]);
        // Group 1 has both, group 2 only the step-free access: user 2 fits nowhere else.
        $groups = [$this->group(1, 1, 5, true), $this->group(2, 1, 0, true)];
        $result = $this->allocate([$stepfree, $parking], [[1 => 'yes'], [2 => 'car']], $groups, 2);

        $this->assertSame([1 => [2], 2 => [1]], $result->assignments);
        $this->assertSame([], $result->unassigned);
    }

    /**
     * A cluster follows the member who must have a feature, and lets them go when it does not fit there.
     */
    public function test_a_cluster_and_a_must(): void {
        $rules = [
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            $this->rule(['answer' => 'yes', 'feature' => self::STEPFREE, 'must' => true]),
        ];
        $city = array_fill_keys([1, 2, 3], 'A');

        $whole = $this->allocate($rules, [$city, [3 => 'yes']], [$this->group(1, 9), $this->group(2, 3, 0, true)], 3);
        $this->assertEqualsCanonicalizing([1, 2, 3], $whole->assignments[2]);
        $this->assertSame([], array_column($whole->warnings, 'type', 'type')[allocator::WARNING_SPLIT] ?? []);

        // One space for two drivers of one cluster: no group takes both, so they leave it one by one.
        $driving = [$rules[0], $this->rule(['must' => true])];
        $split = $this->allocate($driving, [$city, [2 => 'car', 3 => 'car']], [$this->group(1, 3, 1), $this->group(2, 3, 1)], 3);
        $this->assertSame([], $split->unassigned);
        $this->assertSame([0, 0], array_column($split->suited[1], 'unsuited'));
        $this->assertContains(allocator::WARNING_SPLIT, array_column($split->warnings, 'type'));
    }

    /**
     * Two rules over one supply: somebody both send there uses one place, and the places are shared.
     */
    public function test_two_rules_share_a_supply(): void {
        $rules = [$this->rule(), $this->rule(['source' => 'profile_2', 'answer' => 'moto'])];
        $answers = [[1 => 'car', 2 => 'car'], [1 => 'moto', 3 => 'moto']];
        $result = $this->allocate($rules, $answers, [$this->group(1, 3, 2)], 3);

        // Users 1 and 2 use the two spaces; user 3 finds none.
        $this->assertSame(['needed' => 2, 'unsuited' => 0], $result->suited[0][1]);
        $this->assertSame(['needed' => 2, 'unsuited' => 1], $result->suited[1][1]);
    }

    /**
     * The rule higher in the list decides between a suited group and a keep-apart one.
     */
    public function test_priority_between_a_suited_rule_and_keep_apart(): void {
        $apart = ['source' => 'city', 'mode' => options::AFFINITY_APART];
        $answers = [1 => 'car', 2 => 'car'];
        $city = [1 => 'A', 2 => 'A'];
        $groups = [$this->group(1, 2, 5), $this->group(2, 2)];

        $suitedfirst = $this->allocate([$this->rule(), $apart], [$answers, $city], $groups, 2);
        $this->assertSame([1, 2], $suitedfirst->assignments[1]);

        $apartfirst = $this->allocate([$apart, $this->rule()], [$city, $answers], $groups, 2);
        $this->assertCount(1, $apartfirst->assignments[1]);
        $this->assertCount(1, $apartfirst->assignments[2]);
    }

    /**
     * Who did not answer is counted, as needing the feature only when the rule says so.
     */
    public function test_unanswered_participants(): void {
        $groups = [$this->group(1, 5), $this->group(2, 5, 5)];

        $ignored = $this->allocate([$this->rule()], [[1 => 'car']], $groups, 3);
        $this->assertSame([['type' => allocator::WARNING_NOVALUE, 'rule' => 0, 'count' => 2]], $ignored->warnings);
        $this->assertSame(1, $ignored->suited[0][2]['needed']);

        $assumed = $this->allocate([$this->rule(['unanswered' => true])], [[1 => 'car']], $groups, 3);
        $this->assertSame([['type' => allocator::WARNING_ASSUMED, 'rule' => 0, 'count' => 2]], $assumed->warnings);
        $this->assertSame(3, $assumed->suited[0][2]['needed']);

        // Seats for one of the three: the first warning is of who was allocated, the second of who the rule was applied to.
        $full = [$this->group(1, 1), $this->group(2, 0, 5)];
        $this->assertSame([], array_filter(
            $this->allocate([$this->rule()], [[1 => 'car']], $full, 3)->warnings,
            fn(array $warning): bool => $warning['type'] === allocator::WARNING_NOVALUE
        ));
        $this->assertContains(
            ['type' => allocator::WARNING_ASSUMED, 'rule' => 0, 'count' => 2],
            $this->allocate([$this->rule(['unanswered' => true])], [[1 => 'car']], $full, 3)->warnings
        );

        // A cohort answers for everybody: outside it is a no, not a missing answer.
        $cohort = $this->allocate([$this->rule(['source' => 'cohort_4'])], [[1 => '1']], $groups, 3);
        $this->assertSame([], $cohort->warnings);
        $this->assertSame(1, $cohort->suited[0][2]['needed']);
    }

    /**
     * The grade swap never moves a driver away from a space.
     */
    public function test_the_grade_swap_keeps_who_is_served(): void {
        $rules = [$this->rule(), ['source' => 'grade_3', 'mode' => options::AFFINITY_BALANCE]];
        $answers = [];
        $grades = [];
        foreach (range(1, 12) as $userid) {
            $answers[$userid] = ($userid % 3 === 0) ? 'car' : 'bus';
            $grades[$userid] = (string) (($userid * 37) % 100);
        }
        $result = $this->allocate($rules, [$answers, $grades], [$this->group(1, 6), $this->group(2, 6, 4)], 12);

        $this->assertEqualsCanonicalizing([3, 6, 9, 12], array_values(array_filter(
            $result->assignments[2],
            fn(int $userid): bool => $answers[$userid] === 'car'
        )));
        $this->assertSame(['needed' => 4, 'unsuited' => 0], $result->suited[0][2]);
    }
}
