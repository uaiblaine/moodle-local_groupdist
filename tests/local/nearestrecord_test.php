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
 * Tests for what the log keeps of one participant's distance and tells of it, which need none of the optional plugins.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(nearestrecord::class)]
#[CoversClass(nearesttext::class)]
final class nearestrecord_test extends \advanced_testcase {
    /** @var int[] The destination groups in the order of the snapshot: the last one has no location. */
    private const GROUPS = [40, 30, 20, 10];

    /**
     * What a run records of one participant, by where they got a group.
     *
     * @return array Data sets of [tolerance in km, group they got, metres by group, record].
     */
    public static function measured_provider(): array {
        return [
            'in the nearest group' => [2, 40, [40 => 6200, 30 => 9000, 20 => 9000, 10 => null], ['from' => 'home', 'km' => 6]],
            'less than a kilometre away' => [2, 40, [40 => 999, 30 => 1000, 20 => 1000, 10 => null], ['from' => 'home', 'km' => 0]],
            'as near as another' => [2, 40, [40 => 6200, 30 => 6200, 20 => 9000, 10 => null], ['from' => 'home', 'km' => 6]],
            'two groups of one place are nearer' => [
                2, 40, [40 => 6200, 30 => 2900, 20 => 2900, 10 => null],
                ['from' => 'home', 'km' => 6, 'nearestkm' => 3, 'nearer' => [[1, 2]], 'equal' => 0],
            ],
            'one nearer in the same step, one in the step before' => [
                2, 40, [40 => 5900, 30 => 4000, 20 => 3999, 10 => null],
                ['from' => 'home', 'km' => 6, 'nearestkm' => 4, 'nearer' => [[2], [1]], 'equal' => 1],
            ],
            'steps of a hundred metres without a tolerance' => [
                0, 40, [40 => 299, 30 => 200, 20 => 199, 10 => null],
                ['from' => 'home', 'km' => 0, 'nearestkm' => 0, 'nearer' => [[2], [1]], 'equal' => 1],
            ],
            'in the group without a location' => [
                2, 10, [40 => 6200, 30 => 2900, 20 => 6200, 10 => null],
                ['from' => 'home', 'km' => null, 'nearestkm' => 3, 'nearer' => [[1], [0, 2]], 'equal' => 0],
            ],
        ];
    }

    /**
     * Whole kilometres to the group they got and to the nearest, and which groups were nearer: nothing else.
     *
     * @param int $tolerance The rule's tolerance, in kilometres.
     * @param int $groupid The group they got.
     * @param array $metres Their distances, by group.
     * @param array $record What is recorded.
     */
    #[DataProvider('measured_provider')]
    public function test_what_is_recorded_of_a_distance(int $tolerance, int $groupid, array $metres, array $record): void {
        $measure = ['metres' => [7 => $metres], 'arrivals' => [], 'nolocation' => [], 'noarrival' => []];
        $this->assertSame(
            [7 => $record],
            nearestrecord::of_run(['tolerance' => $tolerance], $measure, [$groupid => [7]], self::GROUPS)
        );
    }

    /**
     * Who was measured from an arrival point and who was not measured say so; who got no group has no record.
     */
    public function test_where_each_was_measured_from(): void {
        $metres = [40 => 3000, 30 => 9000, 20 => 9000, 10 => null];
        $measure = [
            'metres' => array_fill_keys([1, 2, 3, 9], $metres),
            'arrivals' => [2 => 'arrivalcity', 3 => 'arrivalstate', 9 => 'arrivalstate'],
            'nolocation' => [4, 8],
            'noarrival' => [5],
        ];
        // Number 6 has a group and no measure at all, as when no group is located.
        $this->assertSame([
            1 => ['from' => nearestrecord::FROM_HOME, 'km' => 3],
            2 => ['from' => nearestrecord::FROM_CITY, 'km' => 3],
            3 => ['from' => nearestrecord::FROM_STATE, 'km' => 3],
            4 => ['from' => nearestrecord::FROM_NOWHERE],
            5 => ['from' => nearestrecord::FROM_NOARRIVAL],
        ], nearestrecord::of_run(['tolerance' => 2], $measure, [40 => [1, 2, 3, 4, 5, 6]], self::GROUPS));
    }

    /**
     * A group the reader may not see is left out as if the run had not had it, and its distance with it.
     */
    public function test_a_hidden_group_is_not_told(): void {
        $stored = ['from' => 'home', 'km' => 9, 'nearestkm' => 3, 'nearer' => [[3], [1, 2]], 'equal' => 1];
        $this->assertSame(
            ['from' => 'home', 'km' => 9, 'nearer' => [
                ['groups' => [10], 'equal' => false, 'km' => 3],
                ['groups' => [30, 20], 'equal' => true, 'km' => null],
            ]],
            nearestrecord::read($stored, self::GROUPS)
        );
        $this->assertSame(
            ['from' => 'home', 'km' => 9, 'nearer' => [['groups' => [20], 'equal' => true, 'km' => null]]],
            nearestrecord::read($stored, [0 => 40, 2 => 20])
        );
        $this->assertSame(['from' => 'home', 'km' => 9, 'nearer' => []], nearestrecord::read($stored, [0 => 40]));
    }

    /**
     * What a restored file may hold in the place of a record.
     *
     * @return array Data sets of [what the row holds, what is read].
     */
    public static function damaged_provider(): array {
        $plain = ['from' => 'home', 'km' => 9, 'nearer' => []];
        return [
            'a run without records' => ['', null],
            'nothing' => [null, null],
            'a number' => [6, null],
            'a place that is none' => [['from' => 'work', 'km' => 9], null],
            'a place that is a list' => [['from' => ['home'], 'km' => 9], null],
            'kilometres in words' => [['from' => 'home', 'km' => '<b>9</b>'], null],
            'less than nothing' => [['from' => 'home', 'km' => -1], null],
            'groups that are no list' => [['from' => 'home', 'km' => 9, 'nearer' => 'x'], $plain],
            'places that are no list' => [['from' => 'home', 'km' => 9, 'nearer' => [1, 'x', null]], $plain],
            'positions of no group' => [['from' => 'home', 'km' => 9, 'nearer' => [[99, 'x', [1]]]], $plain],
            'counts that are none' => [
                ['from' => 'home', 'km' => 9, 'nearer' => [[1]], 'equal' => 'x', 'nearestkm' => []],
                ['from' => 'home', 'km' => 9, 'nearer' => [['groups' => [30], 'equal' => false, 'km' => null]]],
            ],
        ];
    }

    /**
     * A row that does not hold a record says nothing, and breaks nothing.
     *
     * @param mixed $stored What the row holds.
     * @param array|null $record What is read.
     */
    #[DataProvider('damaged_provider')]
    public function test_a_damaged_record(mixed $stored, ?array $record): void {
        $this->assertSame($record, nearestrecord::read($stored, self::GROUPS));
    }

    /**
     * Records, and the sentence each reader gets.
     *
     * @return array Data sets of [record, full groups, for who may read the address, for who may use a distance].
     */
    public static function why_provider(): array {
        $nothing = 'places by distance whoever could be measured. The log has no distance to show you for this participant.';
        $place = fn(array $groups, ?int $km = null, bool $equal = false): array
            => ['groups' => $groups, 'equal' => $equal, 'km' => $km];
        return [
            'no record' => [null, [], $nothing, $nothing],
            'no known location' => [
                ['from' => 'nowhere', 'km' => null, 'nearer' => []], [],
                'the address has no known location, so the distance did not count.',
                $nothing,
            ],
            'no arrival point' => [
                ['from' => 'noarrival', 'km' => null, 'nearer' => []], [],
                'the address is far from every group and the rule has no located arrival point for it, '
                    . 'so the distance did not count.',
                $nothing,
            ],
            'the nearest' => [
                ['from' => 'home', 'km' => 6, 'nearer' => []], [],
                'this group is about 6 km from the address, and no other is nearer.',
                'no other group is nearer.',
            ],
            'a visitor, very near where they arrive' => [
                ['from' => 'arrivalstate', 'km' => 0, 'nearer' => []], [],
                'this group is under 1 km from where people of another state arrive, and no other is nearer.',
                'no other group is nearer.',
            ],
            'the second nearest, for the first was full' => [
                ['from' => 'arrivalcity', 'km' => 6, 'nearer' => [$place([20], 3)]], [20 => true],
                'this group is about 6 km from where people of another city arrive, number 2 in order of distance. '
                    . 'Nearer, but full: South & sea (about 3 km).',
                'this group is number 2 in order of distance. Nearer, but full: South & sea.',
            ],
            'the third, with several full in two places' => [
                ['from' => 'home', 'km' => 6, 'nearer' => [$place([20, 30], 3), $place([40])]],
                [20 => true, 30 => true, 40 => true],
                'this group is about 6 km from the address, number 3 in order of distance. '
                    . 'Nearer, but full: South & sea (about 3 km) and 2 more.',
                'this group is number 3 in order of distance. Nearer, but full: South & sea and 2 more.',
            ],
            'one of the nearer had a place left' => [
                ['from' => 'home', 'km' => 6, 'nearer' => [$place([20, 30], 3), $place([40])]],
                [20 => true],
                'this group is about 6 km from the address, number 3 in order of distance. '
                    . 'Nearer, with a place left: East (about 3 km) and 1 more. Another rule may have kept this participant here.',
                'this group is number 3 in order of distance. '
                    . 'Nearer, with a place left: East and 1 more. Another rule may have kept this participant here.',
            ],
            'nearer, and as near for the rule' => [
                ['from' => 'home', 'km' => 6, 'nearer' => [$place([20], 5, true)]], [],
                'this group is about 6 km from the address, number 2 in order of distance. '
                    . 'Nearer, but equally near for the rule: South & sea (about 5 km).',
                'this group is number 2 in order of distance. Nearer, but equally near for the rule: South & sea.',
            ],
            'one full, and one as near for the rule' => [
                ['from' => 'home', 'km' => 6, 'nearer' => [$place([20], 2), $place([30], null, true)]], [20 => true],
                'this group is about 6 km from the address, number 3 in order of distance. '
                    . 'Nearer, but full: South & sea (about 2 km).',
                'this group is number 3 in order of distance. Nearer, but full: South & sea.',
            ],
            'in a group without a location' => [
                ['from' => 'home', 'km' => null, 'nearer' => [$place([20], 3)]], [20 => true],
                'this group has no located address, so it counts as the farthest. '
                    . 'Nearer, but full: South & sea (about 3 km).',
                'this group has no located address, so it counts as the farthest. '
                    . 'Nearer, but full: South & sea.',
            ],
        ];
    }

    /**
     * Kilometres, where from and why not are for who may read the address; the order of the groups is for both.
     *
     * @param array|null $record The record, as read.
     * @param bool[] $full The groups with no place left.
     * @param string $exact The sentence for who may read the address.
     * @param string $coarse The sentence for who may only use a distance.
     */
    #[DataProvider('why_provider')]
    public function test_why_a_participant_is_there(?array $record, array $full, string $exact, string $coarse): void {
        $names = [10 => 'North', 20 => 'South & sea', 30 => 'East', 40 => 'West'];
        foreach ([[true, $exact], [false, $coarse]] as [$mayread, $sentence]) {
            $line = nearesttext::why($record, ['index' => 2, 'label' => 'Home'], $names, $full, $mayread);
            $this->assertSame('Rule 2 · Nearest group · Home: ' . $sentence, $line['text']);
            // Quiet where the line has nothing to tell of this participant's place.
            $this->assertSame(!in_array($record['from'] ?? '', ['home', 'arrivalcity', 'arrivalstate'], true), $line['muted']);
        }
        $this->assertDoesNotMatchRegularExpression('/\\d km|from the address|arrive/', $coarse);
    }
}
