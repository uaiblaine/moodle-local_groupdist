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
 * Allocator unit tests (pure logic, no database).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\local\allocator::class)]
final class allocator_test extends \basic_testcase {
    /** @var array allocator::VERSION => digest of the plans of test_a_changed_plan_comes_with_a_new_allocator_version(). */
    private const PLAN_DIGESTS = [
        2 => 'd405ec049913c6309b1d12835e80000b23bcf67019d4e1b010a22a8e9f4558b5',
        // The nearest rule changed no plan without one.
        3 => 'd405ec049913c6309b1d12835e80000b23bcf67019d4e1b010a22a8e9f4558b5',
    ];

    /**
     * Build an options object for allocator input.
     *
     * @param array $overrides Option overrides.
     * @return options The options.
     */
    private function make_options(array $overrides = []): options {
        return options::from_array($overrides + [
            'courseid' => 1,
            'groupids' => [],
            'allocateby' => options::ALLOCATE_LASTNAME,
            'seed' => 42,
        ]);
    }

    /**
     * Group state entry helper.
     *
     * @param int $id Group id.
     * @param int|null $capacity Remaining capacity (null = unlimited).
     * @param int $current Current member count.
     * @param array $existing Existing member ids.
     * @return array The group entry.
     */
    private function make_group(int $id, ?int $capacity, int $current = 0, array $existing = []): array {
        return [
            'id' => $id,
            'capacity' => $capacity,
            'current' => $current,
            'existing' => array_fill_keys($existing, true),
        ];
    }

    /**
     * Balanced fill spreads users evenly and keeps alphabetical runs contiguous.
     */
    public function test_balanced_contiguous_chunks(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null), $this->make_group(3, null)];
        $result = allocator::allocate([1, 2, 3, 4, 5, 6, 7], [], $groups, $this->make_options());

        // Same shape as core autogroup: floor(7/3) each, remainder to the
        // earliest groups — and alphabetical runs stay contiguous.
        $this->assertSame([1, 2, 3], $result->assignments[1]);
        $this->assertSame([4, 5], $result->assignments[2]);
        $this->assertSame([6, 7], $result->assignments[3]);
        $this->assertSame([], $result->unassigned);
        $this->assertSame([], $result->warnings);
    }

    /**
     * Balanced fill equalises final sizes when groups start unequal.
     */
    public function test_balanced_counts_existing_members(): void {
        // Group 1 already has 4 members; group 2 none. 6 users: 1 + 5 split.
        $groups = [$this->make_group(1, null, 4), $this->make_group(2, null, 0)];
        $result = allocator::allocate([1, 2, 3, 4, 5, 6], [], $groups, $this->make_options());

        $this->assertCount(1, $result->assignments[1]);
        $this->assertCount(5, $result->assignments[2]);
    }

    /**
     * Capacity caps assignments and reports the unplaceable remainder.
     */
    public function test_capacity_overflow_reports_unassigned(): void {
        $groups = [$this->make_group(1, 2), $this->make_group(2, 1)];
        $result = allocator::allocate([1, 2, 3, 4, 5], [], $groups, $this->make_options());

        $this->assertCount(2, $result->assignments[1]);
        $this->assertCount(1, $result->assignments[2]);
        $this->assertCount(2, $result->unassigned);
        $this->assertSame(allocator::WARNING_UNASSIGNED, $result->warnings[0]['type']);
        $this->assertSame(2, $result->warnings[0]['count']);
    }

    /**
     * Random order is deterministic for a seed and differs between seeds.
     */
    public function test_random_deterministic_by_seed(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $userids = range(1, 40);
        $options = $this->make_options(['allocateby' => options::ALLOCATE_RANDOM, 'seed' => 7]);

        $first = allocator::allocate($userids, [], $groups, $options);
        $second = allocator::allocate($userids, [], $groups, $options);
        $this->assertSame($first->assignments, $second->assignments);

        $other = allocator::allocate(
            $userids,
            [],
            $groups,
            $this->make_options(['allocateby' => options::ALLOCATE_RANDOM, 'seed' => 8])
        );
        $this->assertNotSame($first->assignments, $other->assignments);
    }

    /**
     * Keep-together puts every holder of a value in one group.
     */
    public function test_together_keeps_values_in_one_group(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $affinity = [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'B', 5 => 'B', 6 => 'B'];
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
        ]);
        $result = allocator::allocate([1, 2, 3, 4, 5, 6], [$affinity], $groups, $options);

        foreach (['A' => [1, 2, 3], 'B' => [4, 5, 6]] as $members) {
            $ingroup1 = array_intersect($result->assignments[1], $members);
            $ingroup2 = array_intersect($result->assignments[2], $members);
            $this->assertTrue(count($ingroup1) === 0 || count($ingroup2) === 0);
        }
        $this->assertSame([], $result->warnings);
    }

    /**
     * A bucket larger than any group's capacity splits with a warning.
     */
    public function test_together_splits_oversized_bucket(): void {
        $groups = [$this->make_group(1, 2), $this->make_group(2, 2)];
        $affinity = [1 => 'A', 2 => 'A', 3 => 'A'];
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
        ]);
        $result = allocator::allocate([1, 2, 3], [$affinity], $groups, $options);

        $this->assertSame(3, count($result->assignments[1]) + count($result->assignments[2]));
        $types = array_column($result->warnings, 'type');
        $this->assertContains(allocator::WARNING_SPLIT, $types);
    }

    /**
     * Users without a value are placed and reported.
     */
    public function test_together_reports_users_without_value(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $affinity = [1 => 'A', 2 => '', 3 => null];
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
        ]);
        $result = allocator::allocate([1, 2, 3], [$affinity], $groups, $options);

        $this->assertSame(3, $result->count_memberships());
        $novalue = array_values(array_filter($result->warnings, function (array $warning): bool {
            return $warning['type'] === allocator::WARNING_NOVALUE;
        }));
        $this->assertCount(1, $novalue);
        $this->assertSame(2, $novalue[0]['count']);
    }

    /**
     * The warning says the participants without a value were allocated, so it
     * counts the ones who got a group and not the ones the seats ran out for;
     * with none of them placed there is no such warning.
     *
     * Control: with seats for everybody it counts all of them.
     *
     * @param string $source The rule's source.
     * @param string $mode The rule's mode.
     * @param string $value The value of the only participant who has one.
     * @return void
     */
    #[DataProvider('novalue_rules_provider')]
    public function test_the_novalue_warning_counts_who_got_a_group(string $source, string $mode, string $value): void {
        $options = $this->make_options(['affinityrules' => [['source' => $source, 'mode' => $mode]]]);
        $affinity = [1 => $value, 2 => '', 3 => null, 4 => ''];
        foreach ([[2, 1], [1, 0], [null, 3]] as [$capacity, $count]) {
            $result = allocator::allocate([1, 2, 3, 4], [$affinity], [$this->make_group(1, $capacity)], $options);
            $this->assertContains(1, $result->assignments[1]);
            $this->assertCount(3 - $count, $result->unassigned);
            $this->assertSame(
                $count ? [['type' => allocator::WARNING_NOVALUE, 'rule' => 0, 'count' => $count]] : [],
                $this->warnings_of($result, allocator::WARNING_NOVALUE)
            );
        }
    }

    /**
     * One rule of each kind a value can be missing for.
     *
     * @return array Name => [source, mode, a value].
     */
    public static function novalue_rules_provider(): array {
        return [
            'keep together' => ['city', options::AFFINITY_TOGETHER, 'A'],
            'keep apart' => ['city', options::AFFINITY_APART, 'A'],
            'balance' => ['city', options::AFFINITY_BALANCE, 'A'],
            'balance a grade' => ['grade_7', options::AFFINITY_BALANCE, '80'],
        ];
    }

    /**
     * Keep-apart spreads holders of one value over distinct groups.
     */
    public function test_apart_spreads_values(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null), $this->make_group(3, null)];
        $affinity = [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'B', 5 => 'B', 6 => 'C'];
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_APART]],
        ]);
        $result = allocator::allocate([1, 2, 3, 4, 5, 6], [$affinity], $groups, $options);

        // Each of A's three holders sits in a different group.
        foreach ($result->assignments as $userids) {
            $holders = array_intersect($userids, [1, 2, 3]);
            $this->assertLessThanOrEqual(1, count($holders));
        }
        $this->assertSame([], $result->warnings);
    }

    /**
     * Pigeonhole: more holders than groups is infeasible and reported per value.
     */
    public function test_apart_pigeonhole_reports_infeasible(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $affinity = [1 => 'A', 2 => 'A', 3 => 'A'];
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_APART]],
        ]);
        $result = allocator::allocate([1, 2, 3], [$affinity], $groups, $options);

        $this->assertSame(3, $result->count_memberships());
        $apart = array_values(array_filter($result->warnings, function (array $warning): bool {
            return $warning['type'] === allocator::WARNING_APART;
        }));
        $this->assertCount(1, $apart);
        $this->assertSame('A', $apart[0]['value']);
        $this->assertSame(1, $apart[0]['count']);
    }

    /**
     * The warnings of one type.
     *
     * @param allocation $result The allocation.
     * @param string $type One of the allocator WARNING_* constants.
     * @return array The matching warnings, reindexed.
     */
    private function warnings_of(allocation $result, string $type): array {
        return array_values(array_filter($result->warnings, function (array $warning) use ($type): bool {
            return $warning['type'] === $type;
        }));
    }

    /**
     * Every user assigned anywhere in a result.
     *
     * @param allocation $result The allocation.
     * @return array The user ids, sorted.
     */
    private function assigned_users(allocation $result): array {
        $users = array_merge(...array_values($result->assignments));
        sort($users);
        return $users;
    }

    /**
     * A candidate already in a selected group stays there and counts as placed.
     *
     * With the ignore-grouped filter off such users are candidates. They are
     * written nowhere, never left unassigned, and take no capacity (the group's
     * current count already includes them); the others are placed as usual,
     * with contiguous runs.
     */
    public function test_existing_members_stay_put_in_balanced_mode(): void {
        $groups = [
            $this->make_group(1, 3, 2, [1, 2]),
            $this->make_group(2, 3, 2, [3, 4]),
        ];
        $result = allocator::allocate([1, 2, 3, 4, 5, 6, 7, 8], [], $groups, $this->make_options());

        $this->assertSame([5, 6, 7, 8], $this->assigned_users($result));
        $this->assertSame([], $result->unassigned);
        $this->assertSame([5, 6], $result->assignments[1]);
        $this->assertSame([7, 8], $result->assignments[2]);
    }

    /**
     * A member of two selected groups is not placed a third time, rules or no rules.
     */
    public function test_a_member_of_several_selected_groups_stays_in_all_of_them(): void {
        $groups = [
            $this->make_group(1, null, 1, [1]),
            $this->make_group(2, null, 1, [1]),
            $this->make_group(3, null),
        ];
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_APART]],
        ]);
        $result = allocator::allocate([1, 2], [[1 => 'A', 2 => 'B']], $groups, $options);

        $this->assertSame([2], $this->assigned_users($result));
        $this->assertSame([], $result->unassigned);
    }

    /**
     * A together cluster goes to the group where a kept member with its value is.
     *
     * The control drops that membership: the same cluster then lands in group 1,
     * the first group, so the pull is what moved it.
     */
    public function test_a_together_cluster_joins_its_kept_member(): void {
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
        ]);
        $city = [1 => 'A', 2 => 'A', 3 => 'A'];

        $groups = [$this->make_group(1, null), $this->make_group(2, null, 1, [1])];
        $result = allocator::allocate([1, 2, 3], [$city], $groups, $options);
        $this->assertSame([2, 3], $result->assignments[2]);
        $this->assertSame([], $result->assignments[1]);

        $groups = [$this->make_group(1, null), $this->make_group(2, null, 1)];
        $result = allocator::allocate([2, 3], [$city], $groups, $options);
        $this->assertSame([2, 3], $result->assignments[1]);
    }

    /**
     * A kept member's apart value is held by its group, so a newcomer sharing it goes elsewhere.
     *
     * Group 1 is the smaller one, so without the kept member user 2 would go there
     * (the control); with it, group 1 already holds X and user 2 goes to group 2,
     * with no violation counted.
     */
    public function test_a_kept_member_holds_its_apart_value(): void {
        $options = $this->make_options([
            'affinityrules' => [['source' => 'department', 'mode' => options::AFFINITY_APART]],
        ]);
        $dept = [1 => 'X', 2 => 'X'];

        $groups = [$this->make_group(1, null, 1, [1]), $this->make_group(2, null, 2)];
        $result = allocator::allocate([1, 2], [$dept], $groups, $options);
        $this->assertSame([2], $result->assignments[2]);
        $this->assertSame([], $result->assignments[1]);
        $this->assertSame([], $this->warnings_of($result, allocator::WARNING_APART));

        $groups = [$this->make_group(1, null, 1), $this->make_group(2, null, 2)];
        $result = allocator::allocate([2], [$dept], $groups, $options);
        $this->assertSame([2], $result->assignments[1]);
    }

    /**
     * The pull of a kept member yields to a higher-priority apart rule, and wins over a lower one.
     *
     * User 1 sits in group 2 with city C and dept X; user 2 shares both. With the
     * apart rule first, group 2 would break it, so user 2 goes to group 1. With
     * the together rule first, user 2 joins group 2 and the apart violation is
     * counted.
     */
    public function test_a_kept_members_pull_follows_rule_priority(): void {
        $dept = [1 => 'X', 2 => 'X'];
        $city = [1 => 'C', 2 => 'C'];
        $groups = [$this->make_group(1, null), $this->make_group(2, null, 1, [1])];

        $apartfirst = $this->make_options(['affinityrules' => [
            ['source' => 'department', 'mode' => options::AFFINITY_APART],
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
        ]]);
        $result = allocator::allocate([1, 2], [$dept, $city], $groups, $apartfirst);
        $this->assertSame([2], $result->assignments[1]);

        $togetherfirst = $this->make_options(['affinityrules' => [
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            ['source' => 'department', 'mode' => options::AFFINITY_APART],
        ]]);
        $result = allocator::allocate([1, 2], [$city, $dept], $groups, $togetherfirst);
        $this->assertSame([2], $result->assignments[2]);
        $apart = $this->warnings_of($result, allocator::WARNING_APART);
        $this->assertCount(1, $apart);
        $this->assertSame('X', $apart[0]['value']);
    }

    /**
     * Two together rules AND-combine into composite keys: users cluster only
     * when they match on every together rule.
     */
    public function test_composite_key_and(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $city = [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'A'];
        $dept = [1 => 'P', 2 => 'P', 3 => 'Q', 4 => 'Q'];
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'department', 'mode' => options::AFFINITY_TOGETHER],
            ],
        ]);
        $result = allocator::allocate([1, 2, 3, 4], [$city, $dept], $groups, $options);

        // Same city alone is not enough: the department split separates them.
        $this->assertSame([1, 2], $result->assignments[1]);
        $this->assertSame([3, 4], $result->assignments[2]);
        $this->assertSame([], $result->warnings);
    }

    /**
     * Two apart rules are enforced simultaneously: no two users sharing either
     * value land in one group.
     */
    public function test_two_apart_rules_enforced_simultaneously(): void {
        $groups = [
            $this->make_group(1, null),
            $this->make_group(2, null),
            $this->make_group(3, null),
            $this->make_group(4, null),
        ];
        $city = [1 => 'A', 2 => 'A', 3 => 'B', 4 => 'B'];
        $dept = [1 => 'P', 2 => 'Q', 3 => 'P', 4 => 'Q'];
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_APART],
                ['source' => 'department', 'mode' => options::AFFINITY_APART],
            ],
        ]);
        $result = allocator::allocate([1, 2, 3, 4], [$city, $dept], $groups, $options);

        foreach ($result->assignments as $userids) {
            foreach ($userids as $a) {
                foreach ($userids as $b) {
                    if ($a >= $b) {
                        continue;
                    }
                    $this->assertNotSame($city[$a], $city[$b]);
                    $this->assertNotSame($dept[$a], $dept[$b]);
                }
            }
        }
        $this->assertSame([], $result->warnings);
    }

    /**
     * Contradiction, apart rule on top: the pair is separated and the
     * contradiction is charged to the winning (apart) rule.
     */
    public function test_contradiction_apart_priority_wins(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $dept = [1 => 'D', 2 => 'D'];
        $city = [1 => 'X', 2 => 'X'];
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'department', 'mode' => options::AFFINITY_APART],
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            ],
        ]);
        $result = allocator::allocate([1, 2], [$dept, $city], $groups, $options);

        $this->assertContains(1, $result->assignments[1]);
        $this->assertContains(2, $result->assignments[2]);
        $contradictions = array_values(array_filter($result->warnings, function (array $warning): bool {
            return $warning['type'] === allocator::WARNING_CONTRADICTION;
        }));
        $this->assertCount(1, $contradictions);
        $this->assertSame(0, $contradictions[0]['rule']);
        $this->assertSame(1, $contradictions[0]['count']);
        // The apart rule was honoured, so no apart violation is counted.
        $this->assertSame([], array_filter($result->warnings, function (array $warning): bool {
            return $warning['type'] === allocator::WARNING_APART;
        }));
    }

    /**
     * Contradiction, together rule on top: the pair stays together and the
     * inevitable apart violation is counted against the losing rule. Together
     * with the previous test this proves list position decides the winner.
     */
    public function test_contradiction_together_priority_wins(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $city = [1 => 'X', 2 => 'X'];
        $dept = [1 => 'D', 2 => 'D'];
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'department', 'mode' => options::AFFINITY_APART],
            ],
        ]);
        $result = allocator::allocate([1, 2], [$city, $dept], $groups, $options);

        $this->assertSame([1, 2], $result->assignments[1]);
        $contradictions = array_values(array_filter($result->warnings, function (array $warning): bool {
            return $warning['type'] === allocator::WARNING_CONTRADICTION;
        }));
        $this->assertCount(1, $contradictions);
        $this->assertSame(0, $contradictions[0]['rule']);
        $apart = array_values(array_filter($result->warnings, function (array $warning): bool {
            return $warning['type'] === allocator::WARNING_APART;
        }));
        $this->assertCount(1, $apart);
        $this->assertSame(1, $apart[0]['rule']);
        $this->assertSame('D', $apart[0]['value']);
        $this->assertSame(1, $apart[0]['count']);
    }

    /**
     * When a violation is unavoidable it lands so that other rules stay
     * clean: three holders of one city into two groups violates the city rule
     * exactly once and the department rule never.
     */
    public function test_violation_spares_other_rules(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $city = [1 => 'A', 2 => 'A', 3 => 'A'];
        $dept = [1 => 'P', 2 => 'Q', 3 => 'R'];
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_APART],
                ['source' => 'department', 'mode' => options::AFFINITY_APART],
            ],
        ]);
        $result = allocator::allocate([1, 2, 3], [$city, $dept], $groups, $options);

        $apart = array_values(array_filter($result->warnings, function (array $warning): bool {
            return $warning['type'] === allocator::WARNING_APART;
        }));
        $this->assertCount(1, $apart);
        $this->assertSame(0, $apart[0]['rule']);
        $this->assertSame('A', $apart[0]['value']);
        $this->assertSame(1, $apart[0]['count']);
    }

    /**
     * Partial values keep users clustered on the composite (empty component
     * included); only users empty on every together rule fall to the pool.
     */
    public function test_partial_empty_composite(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $city = [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'A', 5 => ''];
        $dept = [1 => 'P', 2 => 'P', 3 => '', 4 => '', 5 => ''];
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'department', 'mode' => options::AFFINITY_TOGETHER],
            ],
        ]);
        $result = allocator::allocate([1, 2, 3, 4, 5], [$city, $dept], $groups, $options);

        // Tuples (A, P) and (A, '') are distinct composites; user 5 is unconstrained.
        $this->assertSame(5, $result->count_memberships());
        $together = function (array $assignments, array $pair): bool {
            foreach ($assignments as $userids) {
                if (count(array_intersect($userids, $pair)) === count($pair)) {
                    return true;
                }
            }
            return false;
        };
        $this->assertTrue($together($result->assignments, [1, 2]));
        $this->assertTrue($together($result->assignments, [3, 4]));
        $this->assertFalse($together($result->assignments, [1, 3]));

        $novalue = array_values(array_filter($result->warnings, function (array $warning): bool {
            return $warning['type'] === allocator::WARNING_NOVALUE;
        }));
        $this->assertCount(2, $novalue);
        $this->assertSame(0, $novalue[0]['rule']);
        $this->assertSame(1, $novalue[0]['count']);
        $this->assertSame(1, $novalue[1]['rule']);
        $this->assertSame(3, $novalue[1]['count']);
    }

    /**
     * Multi-rule runs replay bit-identically for the same seed.
     */
    public function test_multi_rule_deterministic_replay(): void {
        $groups = [$this->make_group(1, 5), $this->make_group(2, 5), $this->make_group(3, 5)];
        $userids = range(1, 12);
        $city = [];
        $dept = [];
        foreach ($userids as $userid) {
            $city[$userid] = 'C' . ($userid % 3);
            $dept[$userid] = 'D' . ($userid % 2);
        }
        $options = $this->make_options([
            'allocateby' => options::ALLOCATE_RANDOM,
            'seed' => 314,
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'department', 'mode' => options::AFFINITY_APART],
            ],
        ]);

        $first = allocator::allocate($userids, [$city, $dept], $groups, $options);
        $second = allocator::allocate($userids, [$city, $dept], $groups, $options);
        $this->assertSame($first->assignments, $second->assignments);
        $this->assertSame($first->warnings, $second->warnings);
    }

    /**
     * A clustered member who already sits in a selected group is neither added
     * nor reported unplaced.
     *
     * So candidates == memberships + unassigned does not hold once "ignore
     * users already in the selected groups" is off, which is why
     * distribution::NOOP_ALLPLACED is a no-op reason of its own. Changes that
     * must make it fail: placing the users keep_existing() keeps.
     *
     * @return void
     */
    public function test_cluster_members_already_in_the_target_are_skipped_not_unassigned(): void {
        // One group that already holds 1 and 2; user 3 shares their value.
        $groups = [$this->make_group(1, null, 2, [1, 2])];
        $affinity = [1 => 'A', 2 => 'A', 3 => 'A'];
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
        ]);
        $result = allocator::allocate([1, 2, 3], [$affinity], $groups, $options);

        // Control: without it this would pass on an allocator that places nobody.
        $this->assertSame([3], $result->assignments[1]);
        $this->assertSame(1, $result->count_memberships());

        // 1 and 2 are in neither bucket, and nothing is reported about them.
        $this->assertSame([], $result->unassigned);
        $this->assertSame([], $result->warnings);
    }

    /**
     * Empty inputs produce an empty allocation.
     */
    public function test_empty_inputs(): void {
        $result = allocator::allocate([], [], [$this->make_group(1, null)], $this->make_options());
        $this->assertSame(0, $result->count_memberships());

        $result = allocator::allocate([1], [], [], $this->make_options());
        $this->assertSame([], $result->assignments);
        $this->assertSame(0, $result->count_memberships());
    }

    /**
     * How many holders of a value each group got, largest first.
     *
     * @param allocation $result The allocation.
     * @param array $values The rule's value map (userid => value).
     * @param string $value The value to count.
     * @return array The per-group counts, sorted descending.
     */
    private function spread_of(allocation $result, array $values, string $value): array {
        $counts = [];
        foreach ($result->assignments as $userids) {
            $counts[] = count(array_filter($userids, function (int $userid) use ($values, $value): bool {
                return ($values[$userid] ?? '') === $value;
            }));
        }
        rsort($counts);
        return $counts;
    }

    /**
     * A balance rule spreads a value in proportion, where keep apart follows group size.
     *
     * Thirty holders of one city and ten of another go into eight groups, four
     * of them empty and four already holding four members the filters left
     * out. Keep apart, the control, gives every group one holder and then
     * falls back to the smallest group of the moment, so the empty groups
     * soak up the value; the balance rule spreads it by its own count.
     */
    public function test_balance_spreads_a_value_in_proportion(): void {
        $city = [];
        foreach (range(1, 40) as $userid) {
            $city[$userid] = ($userid <= 30) ? 'Fortaleza' : 'Recife';
        }
        $groups = array_map(function (int $id): array {
            return $this->make_group($id, null, ($id > 4) ? 4 : 0);
        }, range(1, 8));

        $balance = allocator::allocate(array_keys($city), [$city], $groups, $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_BALANCE]],
        ]));
        $this->assertSame([4, 4, 4, 4, 4, 4, 3, 3], $this->spread_of($balance, $city, 'Fortaleza'));
        $this->assertSame(40, $balance->count_memberships());
        $this->assertSame([], $balance->warnings);

        $apart = allocator::allocate(array_keys($city), [$city], $groups, $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_APART]],
        ]));
        $this->assertSame([6, 6, 6, 6, 2, 2, 1, 1], $this->spread_of($apart, $city, 'Fortaleza'));
        $this->assertNotEmpty($this->warnings_of($apart, allocator::WARNING_APART));
    }

    /**
     * A balance rule has no failure state: past the pigeonhole it warns nothing.
     */
    public function test_balance_is_never_infeasible(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $city = [1 => 'A', 2 => 'A', 3 => 'A'];
        $result = allocator::allocate([1, 2, 3], [$city], $groups, $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_BALANCE]],
        ]));

        $this->assertSame([2, 1], $this->spread_of($result, $city, 'A'));
        $this->assertSame([], $result->warnings);
    }

    /**
     * Capacity stays the only hard constraint under a balance rule.
     */
    public function test_balance_respects_capacity(): void {
        $groups = [$this->make_group(1, 1), $this->make_group(2, 5)];
        $city = [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'A'];
        $result = allocator::allocate([1, 2, 3, 4], [$city], $groups, $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_BALANCE]],
        ]));

        $this->assertCount(1, $result->assignments[1]);
        $this->assertCount(3, $result->assignments[2]);
        $this->assertSame([], $result->unassigned);
    }

    /**
     * A member kept in its group counts toward the balance of its value.
     *
     * Both groups hold one member already; only group 1's holds the value. The
     * first new holder therefore goes to group 2, where without the kept
     * member's count the tie would have sent it to group 1.
     */
    public function test_balance_counts_a_kept_member(): void {
        $groups = [$this->make_group(1, null, 1, [100]), $this->make_group(2, null, 1)];
        $city = [100 => 'A', 1 => 'A', 2 => 'A'];
        $result = allocator::allocate([100, 1, 2], [$city], $groups, $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_BALANCE]],
        ]));

        $this->assertSame([2], $result->assignments[1]);
        $this->assertSame([1], $result->assignments[2]);
    }

    /**
     * A together cluster is placed whole and its members count toward the balance.
     */
    public function test_balance_counts_a_cluster_placed_whole(): void {
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $department = [1 => 'X', 2 => 'X', 3 => 'X'];
        $city = [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'A', 5 => 'A'];
        $result = allocator::allocate([1, 2, 3, 4, 5], [$department, $city], $groups, $this->make_options([
            'affinityrules' => [
                ['source' => 'department', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'city', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]));

        $this->assertSame([1, 2, 3], $result->assignments[1]);
        $this->assertSame([4, 5], $result->assignments[2]);
        $this->assertSame([], $this->warnings_of($result, allocator::WARNING_CONTRADICTION));
    }

    /**
     * List position decides: a keep-apart rule above a balance rule holds first.
     *
     * Four mentors over four groups take one group each, and the city balance
     * ranks the groups only among those the apart rule leaves equal.
     */
    public function test_keep_apart_above_balance_holds_first(): void {
        $groups = array_map(function (int $id): array {
            return $this->make_group($id, null);
        }, range(1, 4));
        $mentor = [1 => '1', 2 => '1', 3 => '1', 4 => '1'];
        $city = [];
        foreach (range(1, 12) as $userid) {
            $city[$userid] = ($userid % 3 === 0) ? 'B' : 'A';
        }
        $result = allocator::allocate(range(1, 12), [$mentor, $city], $groups, $this->make_options([
            'affinityrules' => [
                ['source' => 'cohort_5', 'mode' => options::AFFINITY_APART],
                ['source' => 'city', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]));

        $this->assertSame([1, 1, 1, 1], $this->spread_of($result, $mentor, '1'));
        $this->assertSame([2, 2, 2, 2], $this->spread_of($result, $city, 'A'));
        $this->assertSame([1, 1, 1, 1], $this->spread_of($result, $city, 'B'));
        $this->assertSame([], $this->warnings_of($result, allocator::WARNING_APART));
    }

    /**
     * Grades in the canonical form candidates::fetch() gives them.
     *
     * @param array $grades Userid => grade (number), or null for no grade.
     * @return array Userid => five-decimal string, or null.
     */
    private function grades(array $grades): array {
        return array_map(function ($grade): ?string {
            return $grade === null ? null : sprintf('%.5F', $grade);
        }, $grades);
    }

    /**
     * Each group's sum of the given grades, keyed by group id.
     *
     * @param allocation $result The allocation.
     * @param array $grades Userid => number (null for none).
     * @return array Group id => sum of its new members' grades.
     */
    private function sums_of(allocation $result, array $grades): array {
        $sums = [];
        foreach ($result->assignments as $groupid => $userids) {
            $sums[$groupid] = 0;
            foreach ($userids as $userid) {
                $sums[$groupid] += $grades[$userid] ?? 0;
            }
        }
        return $sums;
    }

    /**
     * A grade rule equalises group averages: highest grade first, to the group
     * with the fewest graded members, ties to the lowest running sum, then the
     * swap pass.
     *
     * The design record's trace: nine grades into three groups end the greedy
     * with sums 217, 220 and 224 (averages 72.3, 73.3 and 74.7). The pass then
     * exchanges the 77 of the third group for the 74 of the second, ending at
     * 217, 223 and 221, whatever order the candidates arrive in.
     *
     * @return void
     */
    public function test_grade_balances_group_averages(): void {
        $raw = [1 => 92, 2 => 85, 3 => 81, 4 => 77, 5 => 74, 6 => 70, 7 => 66, 8 => 61, 9 => 55];
        $groups = [$this->make_group(1, null), $this->make_group(2, null), $this->make_group(3, null)];
        $result = allocator::allocate([5, 2, 9, 1, 7, 3, 8, 4, 6], [$this->grades($raw)], $groups, $this->make_options([
            'affinityrules' => [['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE]],
        ]));

        $this->assertSame([1, 6, 9], $result->assignments[1]);
        $this->assertSame([2, 4, 8], $result->assignments[2]);
        $this->assertSame([3, 5, 7], $result->assignments[3]);
        $this->assertSame([1 => 217, 2 => 223, 3 => 221], $this->sums_of($result, $raw));
        // A grade rule records no violation and no categorical count.
        $this->assertSame([], $result->warnings);
    }

    /**
     * Participants without a grade are placed after every graded one, by
     * group size alone, and count in no group's grade facts.
     *
     * Graded first: 90 to group 1, 80 and 70 to group 2 (fewer graded members,
     * then the lower sum). The two without a grade then fill group 1, the
     * smaller one, even though they came first in the candidate order. The
     * swap pass then trades the 90 for the 80: averages 90 and 75 become 80
     * and 80, and the group sizes stay 3 and 2.
     *
     * @return void
     */
    public function test_participants_without_a_grade_are_placed_last(): void {
        $raw = [1 => 90, 2 => 80, 3 => 70, 4 => null, 5 => null];
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $result = allocator::allocate([4, 1, 5, 2, 3], [$this->grades($raw)], $groups, $this->make_options([
            'affinityrules' => [['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE]],
        ]));

        $this->assertSame([2, 4, 5], $result->assignments[1]);
        $this->assertSame([1, 3], $result->assignments[2]);
        $this->assertSame(
            [['type' => allocator::WARNING_NOVALUE, 'rule' => 0, 'count' => 2]],
            $result->warnings
        );
    }

    /**
     * Capacity stays the only hard constraint under a grade rule.
     *
     * The greedy fills the one seat of group 1 with the 90; the swap pass
     * trades it for the 80 (averages 80 and 80), one for one, so the seat
     * count holds.
     *
     * @return void
     */
    public function test_grade_rule_respects_capacity(): void {
        $raw = [1 => 90, 2 => 80, 3 => 70];
        $groups = [$this->make_group(1, 1), $this->make_group(2, null)];
        $result = allocator::allocate([1, 2, 3], [$this->grades($raw)], $groups, $this->make_options([
            'affinityrules' => [['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE]],
        ]));

        $this->assertSame([2], $result->assignments[1]);
        $this->assertSame([1, 3], $result->assignments[2]);
        $this->assertSame([], $result->unassigned);
    }

    /**
     * A member kept in its group counts its grade from the start.
     *
     * Group 1 already holds a 95. Without that, 90 would open group 1 (a tie
     * at no graded member); with it, 90 and then 50 go to group 2, which has
     * fewer graded members and then the lower sum.
     *
     * @return void
     */
    public function test_grade_rule_counts_a_kept_member(): void {
        $raw = [100 => 95, 1 => 90, 2 => 50];
        $groups = [$this->make_group(1, null, 1, [100]), $this->make_group(2, null)];
        $result = allocator::allocate([100, 1, 2], [$this->grades($raw)], $groups, $this->make_options([
            'affinityrules' => [['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE]],
        ]));

        $this->assertSame([], $result->assignments[1]);
        $this->assertSame([1, 2], $result->assignments[2]);
    }

    /**
     * A together cluster is placed whole, and its graded members count.
     *
     * The pair 90 and 80 lands in group 1; the 85 then goes to group 2, and so
     * does the 60 (one graded member against two).
     *
     * @return void
     */
    public function test_grade_rule_counts_a_cluster_placed_whole(): void {
        $department = [1 => 'X', 2 => 'X'];
        $raw = [1 => 90, 2 => 80, 3 => 85, 4 => 60];
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $result = allocator::allocate([1, 2, 3, 4], [$department, $this->grades($raw)], $groups, $this->make_options([
            'affinityrules' => [
                ['source' => 'department', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]));

        $this->assertSame([1, 2], $result->assignments[1]);
        $this->assertSame([3, 4], $result->assignments[2]);
        $this->assertSame([], $this->warnings_of($result, allocator::WARNING_CONTRADICTION));
    }

    /**
     * List position decides between a keep-apart rule and a grade rule.
     *
     * Two mentors (90 and 85) and a 95. With keep apart first the mentors are
     * processed first and separated, and the 95 joins the lower sum. With the
     * grade rule first (the control), the 95 opens group 1, the 90 takes
     * group 2 and the 85 follows the lower sum into group 2, beside the other
     * mentor, which the apart warning records.
     *
     * @return void
     */
    public function test_keep_apart_above_a_grade_rule_holds_first(): void {
        $mentor = [1 => '1', 2 => '1'];
        $raw = [1 => 90, 2 => 85, 3 => 95];
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $apartfirst = allocator::allocate([3, 1, 2], [$mentor, $this->grades($raw)], $groups, $this->make_options([
            'affinityrules' => [
                ['source' => 'cohort_5', 'mode' => options::AFFINITY_APART],
                ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]));
        $this->assertSame([1], $apartfirst->assignments[1]);
        $this->assertSame([2, 3], $apartfirst->assignments[2]);
        $this->assertSame([], $this->warnings_of($apartfirst, allocator::WARNING_APART));

        $gradefirst = allocator::allocate([3, 1, 2], [$this->grades($raw), $mentor], $groups, $this->make_options([
            'affinityrules' => [
                ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE],
                ['source' => 'cohort_5', 'mode' => options::AFFINITY_APART],
            ],
        ]));
        $this->assertSame([3], $gradefirst->assignments[1]);
        $this->assertSame([1, 2], $gradefirst->assignments[2]);
        $this->assertCount(1, $this->warnings_of($gradefirst, allocator::WARNING_APART));
    }

    /**
     * Inside a value bucket of a categorical rule, members are placed highest
     * grade first, ties in candidate order.
     *
     * One city, three groups: the bucket is ordered 90, 80, 80, 70 (the two 80s
     * in candidate order), so the 90 opens group 1, the 80s groups 2 and 3, and
     * the 70 joins group 2 (the lowest sum, tied with group 3 and first in
     * group order); the swap pass then trades the 90 for the first 80, which
     * leaves every average at 80. Candidate order alone would have opened
     * group 1 with the 70 and ended with the 70 and the 90 in group 1.
     *
     * @return void
     */
    public function test_grades_order_a_categorical_bucket(): void {
        $city = [1 => 'A', 2 => 'A', 3 => 'A', 4 => 'A'];
        $raw = [1 => 70, 2 => 80, 3 => 90, 4 => 80];
        $groups = [$this->make_group(1, null), $this->make_group(2, null), $this->make_group(3, null)];
        $result = allocator::allocate([1, 2, 3, 4], [$city, $this->grades($raw)], $groups, $this->make_options([
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_BALANCE],
                ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]));

        $this->assertSame([2], $result->assignments[1]);
        $this->assertSame([3, 1], $result->assignments[2]);
        $this->assertSame([4], $result->assignments[3]);
    }

    /**
     * A grade rule's plan is a function of its inputs and the seed alone.
     *
     * @return void
     */
    public function test_grade_rule_is_deterministic(): void {
        $raw = [];
        foreach (range(1, 40) as $userid) {
            $raw[$userid] = ($userid % 7 === 0) ? null : (($userid * 37) % 101);
        }
        $groups = array_map(function (int $id): array {
            return $this->make_group($id, 6);
        }, range(1, 6));
        $options = $this->make_options([
            'allocateby' => options::ALLOCATE_RANDOM,
            'affinityrules' => [['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE]],
        ]);
        $first = allocator::allocate(array_keys($raw), [$this->grades($raw)], $groups, $options);
        $second = allocator::allocate(array_keys($raw), [$this->grades($raw)], $groups, $options);

        $this->assertSame($first->assignments, $second->assignments);
        $this->assertSame($first->unassigned, $second->unassigned);
        $this->assertSame(36, $first->count_memberships());
        $this->assertCount(4, $first->unassigned);
    }

    /**
     * Each group's average of the given grades (its kept members' grades
     * included) and the overall average, over the graded members only.
     *
     * @param allocation $result The allocation.
     * @param array $grades Userid => number (null for none).
     * @param array $kept Group id => grades of members kept in it.
     * @return array [group id => average or null, overall average].
     */
    private function averages_of(allocation $result, array $grades, array $kept = []): array {
        $averages = [];
        $total = 0;
        $count = 0;
        foreach ($result->assignments as $groupid => $userids) {
            $values = $kept[$groupid] ?? [];
            foreach ($userids as $userid) {
                if (($grades[$userid] ?? null) !== null) {
                    $values[] = $grades[$userid];
                }
            }
            $averages[$groupid] = $values ? array_sum($values) / count($values) : null;
            $total += array_sum($values);
            $count += count($values);
        }
        return [$averages, $total / $count];
    }

    /**
     * The swap pass repairs averages the greedy leaves apart when the groups
     * end with different graded counts.
     *
     * Measured on a real site: twelve candidates, one without a grade, into
     * three empty groups. The greedy ends with sums 268, 263 and 225 over 4, 4
     * and 3 graded members (averages 67.00, 65.75 and 75.00 against an overall
     * 68.73, 6.27 away at worst): the two lowest grades could reach only two of
     * the groups. The pass ends with 68.25, 68.75 and 69.33, every group within
     * 0.61 of the overall average, and the groups below are its result.
     * Removing the pass fails both the bound and the groups.
     *
     * @return void
     */
    public function test_swap_pass_brings_the_measured_averages_together(): void {
        $raw = [1 => 95, 2 => 88, 3 => 82, 4 => 77, 5 => 74, 6 => 70, 7 => 66, 8 => 61, 9 => 55, 10 => 48, 11 => 40, 12 => null];
        $groups = [$this->make_group(1, null), $this->make_group(2, null), $this->make_group(3, null)];
        $options = $this->make_options([
            'affinityrules' => [['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE]],
        ]);
        $result = allocator::allocate(array_keys($raw), [$this->grades($raw)], $groups, $options);

        $this->assertSame([2, 3, 9, 10], $result->assignments[1]);
        $this->assertSame([1, 5, 7, 11], $result->assignments[2]);
        $this->assertSame([8, 4, 6, 12], $result->assignments[3]);
        [$averages, $overall] = $this->averages_of($result, $raw);
        foreach ($averages as $groupid => $average) {
            $this->assertLessThanOrEqual(1.0, abs($average - $overall), "group $groupid");
        }

        // The same inputs give the same plan, and so does any candidate order:
        // the grades are distinct and only one participant has none.
        $this->assertSame(
            $result->assignments,
            allocator::allocate(array_keys($raw), [$this->grades($raw)], $groups, $options)->assignments
        );
        foreach ([array_reverse(array_keys($raw)), [7, 12, 3, 10, 1, 8, 5, 11, 2, 9, 4, 6]] as $order) {
            $this->assertSame(
                $result->assignments,
                allocator::allocate($order, [$this->grades($raw)], $groups, $options)->assignments
            );
        }
    }

    /**
     * The swap pass exchanges only participants who hold the same value on
     * every other rule, so no other rule's counts change.
     *
     * The measured grades again, with a balance rule below the grade rule.
     * With a department of their own each, nobody may be exchanged and the
     * greedy's groups stand (averages 67.00, 65.75 and 75.00). With three
     * cities only two participants of one city may be exchanged: the pass
     * trades the 82 for the 70 (both from city C), and every group keeps its
     * city counts.
     *
     * @return void
     */
    public function test_swap_pass_never_exchanges_participants_who_differ_on_another_rule(): void {
        $raw = [1 => 95, 2 => 88, 3 => 82, 4 => 77, 5 => 74, 6 => 70, 7 => 66, 8 => 61, 9 => 55, 10 => 48, 11 => 40, 12 => null];
        $groups = [$this->make_group(1, null), $this->make_group(2, null), $this->make_group(3, null)];
        $department = [];
        $city = [];
        foreach (array_keys($raw) as $userid) {
            $department[$userid] = 'D' . $userid;
            $city[$userid] = ['A', 'B', 'C'][($userid - 1) % 3];
        }

        $result = allocator::allocate(array_keys($raw), [$this->grades($raw), $department], $groups, $this->make_options([
            'affinityrules' => [
                ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE],
                ['source' => 'department', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]));
        $this->assertSame([1, 6, 9, 10], $result->assignments[1]);
        $this->assertSame([2, 5, 8, 11], $result->assignments[2]);
        $this->assertSame([3, 4, 7, 12], $result->assignments[3]);

        $result = allocator::allocate(array_keys($raw), [$this->grades($raw), $city], $groups, $this->make_options([
            'affinityrules' => [
                ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE],
                ['source' => 'city', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]));
        // The greedy's groups are [1, 6, 9, 10], [2, 5, 8, 11, 12] and [3, 4, 7].
        $this->assertSame([1, 3, 9, 10], $result->assignments[1]);
        $this->assertSame([2, 5, 8, 11, 12], $result->assignments[2]);
        $this->assertSame([6, 4, 7], $result->assignments[3]);
        $counts = [];
        foreach ($result->assignments as $groupid => $userids) {
            $counts[$groupid] = array_count_values(array_map(function (int $userid) use ($city): string {
                return $city[$userid];
            }, $userids));
            ksort($counts[$groupid]);
        }
        $this->assertSame([1 => ['A' => 2, 'C' => 2], 2 => ['B' => 4, 'C' => 1], 3 => ['A' => 2, 'C' => 1]], $counts);
        $this->assertSame([], $this->warnings_of($result, allocator::WARNING_APART));
    }

    /**
     * The swap pass never moves a member kept in its group nor a member of a
     * together cluster.
     *
     * Group 1 keeps a 95. The pair 90 and 40 shares a department and lands
     * whole in group 2, as the greedy places it; the greedy's averages are
     * 72.33, 60.25 and 74.33 (the kept 95 included). The pass reaches 67.67,
     * 69.00 and 67.33 by exchanging participants placed one by one only.
     *
     * @return void
     */
    public function test_swap_pass_moves_neither_kept_nor_clustered_members(): void {
        $raw = [100 => 95, 1 => 90, 2 => 40, 3 => 85, 4 => 80, 5 => 72, 6 => 66, 7 => 58, 8 => 50, 9 => 45];
        $department = [1 => 'X', 2 => 'X'];
        $groups = [$this->make_group(1, null, 1, [100]), $this->make_group(2, null), $this->make_group(3, null)];
        $result = allocator::allocate(array_keys($raw), [$department, $this->grades($raw)], $groups, $this->make_options([
            'affinityrules' => [
                ['source' => 'department', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]));

        // The greedy's groups are [5, 8], [1, 2, 6, 9] and [3, 4, 7].
        $this->assertSame([7, 8], $result->assignments[1]);
        $this->assertSame([1, 2, 6, 4], $result->assignments[2]);
        $this->assertSame([3, 5, 9], $result->assignments[3]);
        $this->assertNotContains(100, array_merge(...array_values($result->assignments)));
        [$averages] = $this->averages_of($result, $raw, [1 => [95]]);
        $this->assertEqualsWithDelta([1 => 203 / 3, 2 => 69.0, 3 => 202 / 3], $averages, 0.001);
    }

    /**
     * The swap pass stays fast on a large course and keeps every other fact.
     *
     * 3,000 candidates (every twentieth without a grade, the others spread over
     * 0 to 100 by a fixed formula, five cities) into 40 groups of 80 seats.
     * Measured at about 0.2 s on the development machines; the bound is
     * generous so a loaded CI host does not fail it. Every group gets 75
     * participants and 15 of each city, as the greedy gives them, and every
     * average ends within 1 of the overall one (2.64 at worst without the pass).
     *
     * @return void
     */
    public function test_swap_pass_scales_to_thousands_of_participants(): void {
        $raw = [];
        $city = [];
        foreach (range(1, 3000) as $userid) {
            $raw[$userid] = ($userid % 20 === 0) ? null : (($userid * 7919) % 10001) / 100;
            $city[$userid] = 'C' . (($userid * 31) % 5);
        }
        $groups = array_map(function (int $id): array {
            return $this->make_group($id, 80);
        }, range(1, 40));
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_BALANCE],
                ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]);

        $start = microtime(true);
        $result = allocator::allocate(array_keys($raw), [$city, $this->grades($raw)], $groups, $options);
        $this->assertLessThan(3.0, microtime(true) - $start);

        $this->assertSame([], $result->unassigned);
        $cities = ['C0' => 15, 'C1' => 15, 'C2' => 15, 'C3' => 15, 'C4' => 15];
        foreach ($result->assignments as $groupid => $userids) {
            $this->assertCount(75, $userids, "group $groupid");
            $counts = array_count_values(array_map(function (int $userid) use ($city): string {
                return $city[$userid];
            }, $userids));
            ksort($counts);
            $this->assertSame($cities, $counts, "group $groupid");
        }
        [$averages, $overall] = $this->averages_of($result, $raw);
        foreach ($averages as $groupid => $average) {
            $this->assertLessThanOrEqual(1.0, abs($average - $overall), "group $groupid");
        }
        $this->assertSame(
            $result->assignments,
            allocator::allocate(array_keys($raw), [$city, $this->grades($raw)], $groups, $options)->assignments
        );
    }

    /**
     * The members of each group by cluster value, for a one-value-per-user map.
     *
     * @param allocation $result The allocation.
     * @param array $values User id => value.
     * @return array Group id => sorted distinct values of its new members.
     */
    private function clusters_of(allocation $result, array $values): array {
        return array_map(function (array $userids) use ($values): array {
            $found = array_values(array_unique(array_intersect_key($values, array_flip($userids))));
            sort($found);
            return $found;
        }, $result->assignments);
    }

    /**
     * Keep together spreads its clusters over the groups that can take them
     * whole, whether or not a group has a seat limit: a group without one is
     * not chosen over the others for its endless room.
     *
     * Six clusters of five over one group without seats and two with twenty
     * land two in each. The control is the same input with twenty seats in
     * all three. Changes that must make it fail: ranking the groups by
     * remaining capacity while the cluster fits.
     *
     * @return void
     */
    public function test_together_spreads_clusters_when_a_group_has_no_seat_limit(): void {
        $city = [];
        foreach (range(1, 30) as $userid) {
            $city[$userid] = 'C' . intdiv($userid - 1, 5);
        }
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
        ]);
        foreach ([20, null] as $capacity) {
            $groups = [$this->make_group(1, $capacity), $this->make_group(2, 20), $this->make_group(3, 20)];
            $result = allocator::allocate(range(1, 30), [$city], $groups, $options);

            $this->assertSame([], $result->warnings);
            $this->assertSame([1 => 2, 2 => 2, 3 => 2], array_map('count', $this->clusters_of($result, $city)));
        }
    }

    /**
     * Groups that all take the cluster are ranked by their final size, so
     * members a group already has count, as they do without rules.
     *
     * One group starts with thirty members and none has a seat limit: the six
     * clusters go to the two empty groups. Changes that must make it fail:
     * dropping the final size from the ranking.
     *
     * @return void
     */
    public function test_together_fills_the_smaller_groups_first(): void {
        $city = [];
        foreach (range(1, 30) as $userid) {
            $city[$userid] = 'C' . intdiv($userid - 1, 5);
        }
        $groups = [$this->make_group(1, null, 30), $this->make_group(2, null), $this->make_group(3, null)];
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
        ]);
        $result = allocator::allocate(range(1, 30), [$city], $groups, $options);

        $this->assertSame([1 => 0, 2 => 15, 3 => 15], array_map('count', $result->assignments));
    }

    /**
     * A cluster goes whole to a group that can take it although a smaller
     * group has seats left, and one no group can take starts in the group with
     * the most room, so it is split into as few parts as possible.
     *
     * Changes that must make it fail: ranking by final size alone, with the
     * fit left out; dropping the remaining capacity from the ranking of the
     * groups that cannot take the cluster.
     *
     * @return void
     */
    public function test_together_splits_only_what_no_group_can_take(): void {
        $options = $this->make_options([
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]],
        ]);

        // The empty group has two seats left; the cluster of four fits in the one with ten members.
        $city = array_fill_keys(range(1, 4), 'A');
        $groups = [$this->make_group(1, 2), $this->make_group(2, 6, 10)];
        $result = allocator::allocate(range(1, 4), [$city], $groups, $options);
        $this->assertSame([1 => 0, 2 => 4], array_map('count', $result->assignments));
        $this->assertSame([], $result->warnings);

        // Seven do not fit anywhere: six in the larger group and one in another, two parts.
        $city = array_fill_keys(range(1, 7), 'A');
        $groups = [$this->make_group(1, 2), $this->make_group(2, 2), $this->make_group(3, 6, 10)];
        $result = allocator::allocate(range(1, 7), [$city], $groups, $options);
        $this->assertSame([1 => 1, 2 => 0, 3 => 6], array_map('count', $result->assignments));
        $this->assertSame(2, $this->warnings_of($result, allocator::WARNING_SPLIT)[0]['count']);
    }

    /**
     * A split warning names each value with the rule it comes from, so the
     * preview and the log can word it as that rule's source does; a rule the
     * cluster has no value in names none.
     *
     * @return void
     */
    public function test_a_split_warning_names_the_rule_of_each_value(): void {
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'department', 'mode' => options::AFFINITY_BALANCE],
                ['source' => 'country', 'mode' => options::AFFINITY_TOGETHER],
            ],
        ]);
        $groups = [$this->make_group(1, 1), $this->make_group(2, 1)];
        $cases = [
            'BR' => [['rule' => 0, 'value' => 'Olinda'], ['rule' => 2, 'value' => 'BR']],
            '' => [['rule' => 0, 'value' => 'Olinda']],
        ];
        foreach ($cases as $country => $parts) {
            $affinity = [[1 => 'Olinda', 2 => 'Olinda'], [1 => 'X', 2 => 'X'], [1 => $country, 2 => $country]];
            $split = $this->warnings_of(allocator::allocate([1, 2], $affinity, $groups, $options), allocator::WARNING_SPLIT);
            $this->assertSame('Olinda / ' . $country, $split[0]['value']);
            $this->assertSame($parts, $split[0]['parts']);
        }
    }

    /**
     * A value is a person's own text and may hold any character, the ones the
     * allocator joins values with included: it fails nothing, reaches the
     * warning as it is, and two combinations that read alike once joined stay
     * two clusters.
     *
     * Changes that must make it fail: reading the values back from the joined
     * key; joining them without escaping the separator or the escape itself.
     *
     * @return void
     */
    public function test_a_value_may_hold_the_characters_that_join_values(): void {
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'department', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'institution', 'mode' => options::AFFINITY_TOGETHER],
            ],
        ]);
        foreach (
            [
                [["A\x1FB", 'C'], ['A', "B\x1FC"]],
                [["A\x1E2B", 'C'], ["A\x1FB", 'C']],
                [["A\x1E1", 'C'], ["A\x1E", 'C']],
            ] as $case => [$one, $other]
        ) {
            $affinity = [
                [1 => $one[0], 2 => $other[0], 3 => $one[0], 4 => $other[0]],
                [1 => $one[1], 2 => $other[1], 3 => $one[1], 4 => $other[1]],
            ];
            $groups = [$this->make_group(1, 2), $this->make_group(2, 2)];
            $result = allocator::allocate([1, 2, 3, 4], $affinity, $groups, $options);
            $this->assertSame([], $result->warnings, "case $case");
            $pairs = array_values($result->assignments);
            sort($pairs);
            $this->assertSame([[1, 3], [2, 4]], $pairs, "case $case");

            $groups = [$this->make_group(1, 1), $this->make_group(2, 1)];
            $split = $this->warnings_of(
                allocator::allocate([1, 3], $affinity, $groups, $options),
                allocator::WARNING_SPLIT
            );
            $this->assertSame(implode(' / ', $one), $split[0]['value'], "case $case");
            $this->assertSame(
                [['rule' => 0, 'value' => $one[0]], ['rule' => 1, 'value' => $one[1]]],
                $split[0]['parts'],
                "case $case"
            );
        }
    }

    /**
     * The swap pass takes two participants for alike by their values, not by
     * how those read once joined: an exchange between the two departments here
     * would bring the averages closer, and is not made.
     *
     * @return void
     */
    public function test_swap_pass_tells_apart_values_that_join_alike(): void {
        $options = $this->make_options([
            'affinityrules' => [
                ['source' => 'department', 'mode' => options::AFFINITY_BALANCE],
                ['source' => 'institution', 'mode' => options::AFFINITY_BALANCE],
                ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE],
            ],
        ]);
        $department = [1 => "X\x1F", 2 => "X\x1F", 3 => 'X', 4 => 'X'];
        $institution = [1 => 'Y', 2 => 'Y', 3 => "\x1FY", 4 => "\x1FY"];
        $grades = $this->grades([1 => 100, 2 => 0, 3 => 60, 4 => 50]);
        $groups = [$this->make_group(1, null), $this->make_group(2, null)];
        $result = allocator::allocate([1, 2, 3, 4], [$department, $institution, $grades], $groups, $options);

        foreach ($result->assignments as $groupid => $userids) {
            $this->assertCount(1, array_intersect([1, 2], $userids), "group $groupid");
            $this->assertCount(1, array_intersect([3, 4], $userids), "group $groupid");
        }
    }

    /**
     * A rule below keep together does not split a cluster a group can take
     * whole: placing two members costs a lower rule less than placing four,
     * and that must not send the cluster to the group with two seats.
     *
     * Control: with that rule above keep together, it decides, and the cluster
     * is split. Changes that must make it fail: asking whether the cluster fits
     * after the rules below keep together.
     *
     * @return void
     */
    public function test_a_rule_below_together_does_not_split_a_cluster_that_fits(): void {
        $together = ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER];
        $values = array_fill_keys(range(1, 4), 'A');
        $groups = [$this->make_group(1, 2), $this->make_group(2, 6, 10)];
        foreach ([options::AFFINITY_BALANCE, options::AFFINITY_APART] as $mode) {
            $lower = ['source' => 'department', 'mode' => $mode];
            $options = $this->make_options(['affinityrules' => [$together, $lower]]);
            $result = allocator::allocate(range(1, 4), [$values, $values], $groups, $options);
            $this->assertSame([1 => 0, 2 => 4], array_map('count', $result->assignments), $mode);
            $this->assertSame([], $this->warnings_of($result, allocator::WARNING_SPLIT), $mode);
        }

        $options = $this->make_options(['affinityrules' => [
            ['source' => 'department', 'mode' => options::AFFINITY_BALANCE],
            $together,
        ]]);
        $result = allocator::allocate(range(1, 4), [$values, $values], $groups, $options);
        $this->assertSame([1 => 2, 2 => 2], array_map('count', $result->assignments));
    }

    /**
     * A cluster no group can take whole is split into as few parts as it can
     * be, whatever a rule below keep together would rather have.
     *
     * @return void
     */
    public function test_a_rule_below_together_does_not_split_a_cluster_further(): void {
        $values = array_fill_keys(range(1, 7), 'A');
        $groups = [$this->make_group(1, 2), $this->make_group(2, 2), $this->make_group(3, 6, 10)];
        $options = $this->make_options(['affinityrules' => [
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            ['source' => 'department', 'mode' => options::AFFINITY_BALANCE],
        ]]);
        $result = allocator::allocate(range(1, 7), [$values, $values], $groups, $options);
        $this->assertSame([1 => 1, 2 => 0, 3 => 6], array_map('count', $result->assignments));
    }

    /**
     * The group of a kept member pulls its cluster even when it cannot take
     * all of it: who fits joins the member, and the others stay together
     * elsewhere.
     *
     * @return void
     */
    public function test_a_kept_members_pull_outranks_a_group_that_takes_the_whole_cluster(): void {
        $city = array_fill_keys(range(1, 4), 'A');
        $groups = [$this->make_group(1, null), $this->make_group(2, 1, 1, [1])];
        $options = $this->make_options(['affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_TOGETHER]]]);
        $result = allocator::allocate(range(1, 4), [$city], $groups, $options);
        $this->assertSame([1 => [3, 4], 2 => [2]], $result->assignments);
    }

    /**
     * The plans the allocator gives today, under the version it declares.
     *
     * The apply step recomputes the plan a person confirmed, minutes or an
     * upgrade later, and the fingerprint covers the inputs alone: it can tell
     * a changed allocator only by allocator::VERSION. When this test fails
     * because a plan changed on purpose, raise that constant and store the new
     * digest under it.
     *
     * @return void
     */
    public function test_a_changed_plan_comes_with_a_new_allocator_version(): void {
        $city = [];
        $team = [];
        $grade = [];
        foreach (range(1, 60) as $userid) {
            $city[$userid] = ($userid % 11 === 0) ? '' : 'C' . (($userid * 7) % 5);
            $team[$userid] = ($userid % 4 === 0) ? '' : 'T' . (($userid * 13) % 9);
            $grade[$userid] = ($userid % 9 === 0) ? '' : (string) (($userid * 7919) % 101);
        }
        $together = ['source' => 'profile_1', 'mode' => options::AFFINITY_TOGETHER];
        $apart = ['source' => 'city', 'mode' => options::AFFINITY_APART];
        $balance = ['source' => 'city', 'mode' => options::AFFINITY_BALANCE];
        $numeric = ['source' => 'grade_7', 'mode' => options::AFFINITY_BALANCE];
        $roomy = [
            $this->make_group(1, 14, 3, [1, 2]),
            $this->make_group(2, null, 9),
            $this->make_group(3, 20),
            $this->make_group(4, 16, 1, [2]),
        ];
        // Seats for fewer than the participants, and a group smaller than a cluster.
        $tight = [
            $this->make_group(1, 4),
            $this->make_group(2, 13, 3, [1, 2]),
            $this->make_group(3, 21),
            $this->make_group(4, 17),
        ];
        $plans = [];
        foreach (
            [
                [[], []],
                [[$together], [$team]],
                [[$apart], [$city]],
                [[$balance, $numeric], [$city, $grade]],
                [[$together, $balance], [$team, $city]],
                [[$balance, $together, $numeric], [$city, $team, $grade]],
                [[$apart, $together], [$city, $team]],
            ] as [$rules, $affinity]
        ) {
            foreach ([$roomy, $tight] as $groups) {
                foreach ([options::ALLOCATE_LASTNAME, options::ALLOCATE_RANDOM] as $allocateby) {
                    $result = allocator::allocate(range(1, 60), $affinity, $groups, $this->make_options([
                        'affinityrules' => $rules,
                        'allocateby' => $allocateby,
                    ]));
                    $plans[] = [$result->assignments, $result->unassigned];
                }
            }
        }

        $this->assertSame(
            self::PLAN_DIGESTS[allocator::VERSION] ?? 'no digest for this version',
            hash('sha256', json_encode($plans)),
            'The allocator gives other plans for the same input: raise allocator::VERSION and store the new digest under it.'
        );
    }
}
