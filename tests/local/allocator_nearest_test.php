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
 * Unit tests for the nearest rule of the allocation engine.
 *
 * Pure, like allocator_test: the distances are given, never measured.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\local\allocator::class)]
final class allocator_nearest_test extends \basic_testcase {
    /**
     * Run the allocator over participants 1..n in the given order.
     *
     * @param array $rules The rules.
     * @param array $values Per rule, user id => value.
     * @param array $distances User id => metres to each group in order, null for a group without a location.
     * @param array $groups The group entries.
     * @param int $count How many participants.
     * @return allocation The result. The nearest rule is the one of $rules that says so.
     */
    private function allocate(array $rules, array $values, array $distances, array $groups, int $count): allocation {
        $nearest = array_search(options::AFFINITY_NEAREST, array_column($rules, 'mode'), true);
        $ids = array_column($groups, 'id');
        return allocator::allocate(range(1, $count), $values, $groups, options::from_array([
            'courseid' => 1,
            'allocateby' => options::ALLOCATE_LASTNAME,
            'affinityrules' => $rules,
            'seed' => 42,
        ]), [$nearest => array_map(fn(array $row): array => array_combine($ids, $row), $distances)]);
    }

    /**
     * A group entry.
     *
     * @param int $id Group id.
     * @param int|null $capacity Free seats (null = unlimited).
     * @param int[] $members Members it already has, who are candidates.
     * @param array $features What it has of the suited rules' features.
     * @return array The entry.
     */
    private function group(int $id, ?int $capacity, array $members = [], array $features = []): array {
        return [
            'id' => $id,
            'capacity' => $capacity,
            'current' => count($members),
            'existing' => array_fill_keys($members, true),
            'features' => $features,
        ];
    }

    /**
     * A nearest rule over profile field 9.
     *
     * @param int $tolerance Kilometres.
     * @return array The rule.
     */
    private function nearest(int $tolerance = 0): array {
        return ['source' => 'profile_9', 'mode' => options::AFFINITY_NEAREST, 'tolerance' => $tolerance];
    }

    /**
     * Everybody goes to the nearest group while it has a seat, and without seats sizes do not matter.
     */
    public function test_everybody_goes_to_the_nearest_group(): void {
        $distances = [1 => [1000, 9000], 2 => [2000, 8000], 3 => [3000, 7000], 4 => [9000, 1000]];
        $result = $this->allocate([$this->nearest()], [], $distances, [$this->group(1, null), $this->group(2, null)], 4);

        $this->assertEqualsCanonicalizing([1, 2, 3], $result->assignments[1]);
        $this->assertSame([4], $result->assignments[2]);
        $this->assertSame([], $result->warnings);
        $this->assertSame([0 => [
            1 => ['measured' => 3, 'metres' => 6000, 'longest' => 3000, 'nearest' => 3],
            2 => ['measured' => 1, 'metres' => 1000, 'longest' => 1000, 'nearest' => 1],
        ]], $result->nearest);
    }

    /**
     * Whoever would lose most is placed first: the first of the list does not send the last across the city.
     *
     * The two differ on the rule below, so that no exchange can repair the order afterwards.
     */
    public function test_who_loses_most_is_placed_first(): void {
        $distances = [1 => [1000, 2000], 2 => [1000, 40000]];
        $rules = [$this->nearest(), ['source' => 'city', 'mode' => options::AFFINITY_BALANCE]];
        $cities = [1 => 'A', 2 => 'B'];
        $groups = [$this->group(1, 1), $this->group(2, 1)];
        $result = $this->allocate($rules, [1 => $cities], $distances, $groups, 2);
        $this->assertSame([1 => [2], 2 => [1]], $result->assignments);

        // A group with no seat left is nobody's second best: the loss is against the third.
        $distances = [1 => [1000, 9000, 9000], 2 => [1000, 1100, 40000]];
        $groups = [$this->group(1, 1), $this->group(2, 0), $this->group(3, 1)];
        $result = $this->allocate($rules, [1 => $cities], $distances, $groups, 2);
        $this->assertSame([1 => [2], 2 => [], 3 => [1]], $result->assignments);
    }

    /**
     * The square of the distance spares anybody a very long trip, though the total is longer.
     */
    public function test_a_very_long_trip_weighs_more(): void {
        // By the sum of kilometres 1 near and 2 far is better: 0 + 20 against 11 + 10.
        $distances = [1 => [0, 11000], 2 => [10000, 20000]];
        $result = $this->allocate([$this->nearest()], [], $distances, [$this->group(1, 1), $this->group(2, 1)], 2);
        $this->assertSame([1 => [2], 2 => [1]], $result->assignments);
    }

    /**
     * Within the tolerance groups are equally near, and the rule below decides between them.
     */
    public function test_within_the_tolerance_the_next_rule_decides(): void {
        $distances = array_fill_keys(range(1, 4), [2100, 3900]);
        $rules = fn(int $tolerance): array => [
            $this->nearest($tolerance),
            ['source' => 'city', 'mode' => options::AFFINITY_BALANCE],
        ];
        $cities = [1 => 'A', 2 => 'A', 3 => 'B', 4 => 'B'];
        $groups = [$this->group(1, null), $this->group(2, null)];
        $result = $this->allocate($rules(2), [1 => $cities], $distances, $groups, 4);
        foreach ($result->assignments as $members) {
            $this->assertEqualsCanonicalizing(['A', 'B'], array_map(fn(int $id): string => $cities[$id], $members));
        }

        // The control: with a finer step the first group is nearer to them all.
        $result = $this->allocate($rules(1), [1 => $cities], $distances, $groups, 4);
        $this->assertCount(4, $result->assignments[1]);
    }

    /**
     * A group without a location is the last to be used, by anybody measured and at any distance on Earth.
     */
    public function test_a_group_without_a_location_comes_last(): void {
        // In steps of a hundred metres, 20,000 km is the most a distance can cost.
        $distances = [1 => [null, 20000000], 2 => [null, 20000000]];
        $groups = [$this->group(1, null), $this->group(2, 1)];
        $result = $this->allocate([$this->nearest()], [], $distances, $groups, 2);
        $this->assertSame([1 => [2], 2 => [1]], $result->assignments);
        // Who went to it was not measured there, so no figure speaks of them.
        $this->assertSame([2], array_keys($result->nearest[0]));

        // A group the distances do not name reads the same.
        $result = allocator::allocate([1], [], $groups, options::from_array(['affinityrules' => [$this->nearest()]]), [
            [1 => [2 => 500]],
        ]);
        $this->assertSame([1 => [], 2 => [1]], $result->assignments);
    }

    /**
     * Whoever was not measured is placed last, by size, and no rule counts them as without a value.
     */
    public function test_who_was_not_measured_is_placed_last(): void {
        // 1 comes first in the list, and there is one seat near 2.
        $groups = [$this->group(1, 1), $this->group(2, 5)];
        $result = $this->allocate([$this->nearest()], [], [2 => [1000, 9000]], $groups, 2);
        $this->assertSame([1 => [2], 2 => [1]], $result->assignments);
        $this->assertSame([], $result->warnings);
        $this->assertSame([1], array_keys($result->nearest[0]));

        // Nobody measured at all is the fill by size alone.
        $result = $this->allocate([$this->nearest()], [], [], [$this->group(1, null), $this->group(2, null)], 4);
        $this->assertSame([2, 2], array_map('count', array_values($result->assignments)));
        $this->assertSame([0 => []], $result->nearest);
    }

    /**
     * An exchange repairs what the order alone cannot, in the place of each other and with no other rule touched.
     */
    public function test_exchanges_lower_the_distances(): void {
        // The balance above sends 1 and 3 (A) and 2 and 4 (B) to both groups in the order they come.
        $distances = [1 => [9000, 1000], 2 => [9000, 1000], 3 => [1000, 9000], 4 => [1000, 9000]];
        $rules = [['source' => 'city', 'mode' => options::AFFINITY_BALANCE], $this->nearest()];
        $groups = [$this->group(1, 2), $this->group(2, 2)];
        $alike = $this->allocate($rules, [array_fill_keys(range(1, 4), 'A')], $distances, $groups, 4);
        $this->assertEqualsCanonicalizing([3, 4], $alike->assignments[1]);
        $this->assertEqualsCanonicalizing([1, 2], $alike->assignments[2]);
        $this->assertSame(4, array_sum(array_column($alike->nearest[1], 'nearest')));

        // Both of A live by the second group and both of B by the first: an exchange would undo the balance.
        $cities = [1 => 'A', 2 => 'A', 3 => 'B', 4 => 'B'];
        $unlike = $this->allocate($rules, [$cities], $distances, $groups, 4);
        foreach ($unlike->assignments as $members) {
            $this->assertEqualsCanonicalizing(['A', 'B'], array_map(fn(int $id): string => $cities[$id], $members));
        }
    }

    /**
     * Only who holds nothing on the other rules moves to a group with room, and nobody past its seats.
     */
    public function test_a_move_changes_no_other_rule(): void {
        // The apart rule above every distance sends the two of a team to different groups.
        $rules = [['source' => 'city', 'mode' => options::AFFINITY_APART], $this->nearest()];
        $distances = array_fill_keys(range(1, 4), [1000, 9000]);
        $groups = [$this->group(1, null), $this->group(2, null)];
        $result = $this->allocate($rules, [[1 => 'A', 2 => 'A']], $distances, $groups, 4);
        $this->assertNotContains(allocator::WARNING_APART, array_column($result->warnings, 'type'));
        $this->assertCount(1, array_intersect([1, 2], $result->assignments[1]));
        $this->assertCount(1, $result->assignments[2]);
        $this->assertSame([], array_diff([3, 4], $result->assignments[1]));
    }

    /**
     * What an exchange leaves behind is taken: somebody it moved away from a group with room goes there after.
     */
    public function test_a_place_an_exchange_opens_is_used(): void {
        $distances = [1 => [5, 5, 8, 1], 2 => [9, 0, 9, 1], 3 => [1, 8, 2, 2], 4 => [5, 4, 8, 1]];
        $distances = array_map(fn(array $row): array => array_map(fn(int $km): int => $km * 1000, $row), $distances);
        $groups = [$this->group(1, 2), $this->group(2, 1), $this->group(3, 1), $this->group(4, 1)];
        $result = $this->allocate([$this->nearest(1)], [], $distances, $groups, 4);
        // The exchange alone leaves 3 two kilometres away from the third group, with a seat free at one.
        $this->assertEqualsCanonicalizing([3, 4], $result->assignments[1]);
        $this->assertSame(27, $this->cost($result, $distances, 1000));
    }

    /**
     * The sum of the squares of the distances of a plan, in steps.
     *
     * @param allocation $result The plan.
     * @param array $distances The distances, as given.
     * @param int $step Metres of a step.
     * @return int The sum.
     */
    private function cost(allocation $result, array $distances, int $step): int {
        $sum = 0;
        foreach ($result->assignments as $groupid => $members) {
            foreach ($members as $userid) {
                $sum += intdiv($distances[$userid][$groupid - 1], $step) ** 2;
            }
        }
        return $sum;
    }

    /**
     * What a "must" asks goes before any distance, and an exchange respects it.
     */
    public function test_a_must_goes_before_the_distance(): void {
        $lift = [7 => ['has' => true, 'total' => null, 'left' => null]];
        $none = [7 => ['has' => false, 'total' => null, 'left' => null]];
        $rules = [$this->nearest(), [
            'source' => 'profile_1',
            'mode' => options::AFFINITY_SUITED,
            'answer' => 'Yes',
            'feature' => 7,
            'must' => true,
        ]];
        // The one with a lift is far from who needs it, and near everybody else.
        $distances = [1 => [1000, 9000], 2 => [1000, 9000], 3 => [9000, 1000]];
        $groups = [$this->group(1, 1, [], $lift), $this->group(2, 5, [], $none)];
        $result = $this->allocate($rules, [1 => [1 => 'No', 2 => 'No', 3 => 'Yes']], $distances, $groups, 3);
        $this->assertSame([1 => [3], 2 => [1, 2]], $result->assignments);
        $this->assertSame([], $result->warnings);
        $this->assertSame([1 => [1 => ['needed' => 1, 'unsuited' => 0]]], $result->suited);
    }

    /**
     * Two people alike in needing a feature are exchanged whatever words they answered with.
     */
    public function test_answers_that_ask_for_nothing_are_alike(): void {
        $none = [7 => ['has' => false, 'total' => null, 'left' => null]];
        $rules = [
            ['source' => 'profile_1', 'mode' => options::AFFINITY_SUITED, 'answer' => 'Yes', 'feature' => 7],
            ['source' => 'city', 'mode' => options::AFFINITY_BALANCE],
            $this->nearest(),
        ];
        // The first of the list takes the seat that the second would travel far without.
        $distances = [1 => [1000, 2000], 2 => [1000, 40000]];
        $groups = [$this->group(1, 1, [], $none), $this->group(2, 1, [], $none)];
        $cities = [1 => 'A', 2 => 'A'];
        $result = $this->allocate($rules, [[1 => 'No', 2 => 'Never'], $cities], $distances, $groups, 2);
        $this->assertSame([1 => [2], 2 => [1]], $result->assignments);

        // The control: one who needs it is not exchanged for one who does not.
        $result = $this->allocate($rules, [[1 => 'Yes', 2 => 'Never'], $cities], $distances, $groups, 2);
        $this->assertSame([1 => [1], 2 => [2]], $result->assignments);
    }

    /**
     * People kept together go where they are nearest as a whole, and stay together.
     */
    public function test_a_cluster_weighs_everybody_in_it(): void {
        // Two of three live by the second group; the third would rather have the first.
        $distances = [1 => [1000, 4000], 2 => [6000, 1000], 3 => [6000, 1000]];
        foreach ([[1, 0], [0, 1]] as [$together, $nearest]) {
            $rules = [];
            $rules[$together] = ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER];
            $rules[$nearest] = $this->nearest();
            ksort($rules);
            $groups = [$this->group(1, 5), $this->group(2, 5)];
            $result = $this->allocate($rules, [$together => array_fill_keys([1, 2, 3], 'A')], $distances, $groups, 3);
            $this->assertSame([1 => [], 2 => [1, 2, 3]], $result->assignments);
            // A far group with one seat does not look near because it takes one of them.
            $far = array_fill_keys([1, 2, 3], [5000, 7000]);
            $groups = [$this->group(1, 5), $this->group(2, 1)];
            $result = $this->allocate($rules, [$together => array_fill_keys([1, 2, 3], 'A')], $far, $groups, 3);
            $this->assertSame([1 => [1, 2, 3], 2 => []], $result->assignments);
            $this->assertSame([], $result->warnings);
        }
    }

    /**
     * Whoever a group keeps stays, is not measured, and takes no part in an exchange.
     */
    public function test_a_kept_member_is_not_moved(): void {
        // 1 is already in the far group; 2 and 3 are placed.
        $distances = [1 => [1000, 9000], 2 => [1000, 9000], 3 => [2000, 9000]];
        $groups = [$this->group(1, 1), $this->group(2, null, [1])];
        $result = $this->allocate([$this->nearest()], [], $distances, $groups, 3);
        $this->assertSame([1 => [2], 2 => [3]], $result->assignments);
        $this->assertSame(2, array_sum(array_column($result->nearest[0], 'measured')));
    }

    /**
     * The pass of a grade rule leaves the distances as they are.
     */
    public function test_a_grade_exchange_respects_the_distance(): void {
        $rules = [$this->nearest(), ['source' => 'grade_1', 'mode' => options::AFFINITY_BALANCE]];
        // The high grades live by the first group and the low ones by the second.
        $grades = [1 => '90', 2 => '80', 3 => '20', 4 => '10'];
        $distances = [1 => [1000, 9000], 2 => [1000, 9000], 3 => [9000, 1000], 4 => [9000, 1000]];
        $groups = [$this->group(1, 2), $this->group(2, 2)];
        $result = $this->allocate($rules, [1 => $grades], $distances, $groups, 4);
        $this->assertEqualsCanonicalizing([1, 2], $result->assignments[1]);

        // The control: equally near to both, the grades are spread.
        $result = $this->allocate($rules, [1 => $grades], array_fill_keys(range(1, 4), [1000, 1000]), $groups, 4);
        $this->assertCount(1, array_intersect([1, 2], $result->assignments[1]));
    }

    /**
     * Against the best possible plan, found by trying them all, for many small scenes; and twice the same.
     */
    public function test_small_scenes_come_close_to_the_best_plan(): void {
        mt_srand(20261226);
        $ours = 0;
        $best = 0;
        $greedy = 0;
        for ($scene = 0; $scene < 60; $scene++) {
            $capacities = [2, 2, 3];
            $distances = [];
            foreach (range(1, 6) as $userid) {
                $distances[$userid] = [mt_rand(0, 40000), mt_rand(0, 40000), mt_rand(0, 40000)];
            }
            $groups = [$this->group(1, 2), $this->group(2, 2), $this->group(3, 3)];
            $result = $this->allocate([$this->nearest(1)], [], $distances, $groups, 6);
            $again = $this->allocate([$this->nearest(1)], [], $distances, $groups, 6);
            $this->assertSame($result->assignments, $again->assignments);
            $this->assertSame(6, $result->count_memberships());
            $mine = $this->cost($result, $distances, 1000);
            $least = $this->least_cost(array_values($distances), $capacities);
            $this->assertGreaterThanOrEqual($least, $mine);
            $ours += $mine;
            $best += $least;
            $greedy += $this->list_order_cost($distances, $capacities);
        }
        // The greedy by itself is far from it, so the bound says something.
        $this->assertGreaterThan(1.2, $greedy / $best);
        $this->assertLessThan(1.03, $ours / $best);
    }

    /**
     * The least sum of squares of any plan.
     *
     * @param array $distances Metres per group, one list per participant.
     * @param int[] $capacities Free seats per group.
     * @return int The sum.
     */
    private function least_cost(array $distances, array $capacities): int {
        if (!$distances) {
            return 0;
        }
        $row = array_shift($distances);
        $least = PHP_INT_MAX;
        foreach ($capacities as $group => $free) {
            if ($free > 0) {
                $rest = $this->least_cost($distances, array_replace($capacities, [$group => $free - 1]));
                $least = min($least, intdiv($row[$group], 1000) ** 2 + $rest);
            }
        }
        return $least;
    }

    /**
     * The sum of squares when each takes the nearest group left, in list order.
     *
     * @param array $distances Metres per group, one list per participant.
     * @param int[] $capacities Free seats per group.
     * @return int The sum.
     */
    private function list_order_cost(array $distances, array $capacities): int {
        $sum = 0;
        foreach ($distances as $row) {
            $row = array_intersect_key($row, array_filter($capacities));
            asort($row);
            $capacities[array_key_first($row)]--;
            $sum += intdiv(reset($row), 1000) ** 2;
        }
        return $sum;
    }
}
