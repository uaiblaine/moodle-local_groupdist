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
 * Tests for the figures a nearest rule is told by, which need none of the optional plugins.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(nearesttext::class)]
final class nearesttext_test extends \advanced_testcase {
    /**
     * Groups of measured members, and what the run may say of them.
     *
     * Each group is a list of distances in kilometres. The rule: no figure on the page, nor the
     * difference of two of them, is the distance of one person or two.
     *
     * @return array Data sets of [the groups, the sentence].
     */
    public static function verdict_provider(): array {
        return [
            'nobody' => [[], 'No participant was measured.'],
            'one person' => [[[31]], '1 of 1 in their nearest group. Distances are told from 3 participants on.'],
            'two people in two groups' => [
                [[31], [4]],
                '2 of 2 in their nearest group. Distances are told from 3 participants on.',
            ],
            'three people in three groups' => [
                [[31], [4], [1]],
                '12 km on average, 31 km the longest; 3 of 3 in their nearest group.',
            ],
            'a group of three' => [[[2, 4, 6]], '4 km on average, 6 km the longest; 3 of 3 in their nearest group.'],
            'one person beside a group of three' => [
                [[2, 4, 6], [31]],
                '4 km on average, 6 km the longest, without the groups of fewer than 3; 4 of 4 in their nearest group.',
            ],
            'two people beside a group of three' => [
                [[2, 4, 6], [31], [30]],
                '4 km on average, 6 km the longest, without the groups of fewer than 3; 5 of 5 in their nearest group.',
            ],
            'three people in small groups beside a group of three' => [
                [[2, 4, 6], [31], [30, 29]],
                '17 km on average, 31 km the longest; 6 of 6 in their nearest group.',
            ],
        ];
    }

    /**
     * What a run says of its distances.
     *
     * @param array $groups The distances of each group, in kilometres.
     * @param string $expected The sentence.
     */
    #[DataProvider('verdict_provider')]
    public function test_verdict(array $groups, string $expected): void {
        $facts = array_map(fn(array $distances): array => [
            'measured' => count($distances),
            'metres' => 1000 * array_sum($distances),
            'longest' => 1000 * max($distances),
            'nearest' => count($distances),
        ], $groups);
        $this->assertSame($expected, nearesttext::verdict($facts));
    }

    /**
     * A group's own figures, from three members on, and in whole kilometres.
     */
    public function test_the_figures_of_a_group(): void {
        $facts = ['measured' => 2, 'metres' => 9000, 'longest' => 8000];
        $this->assertSame(['', ''], [nearesttext::average($facts), nearesttext::longest($facts)]);
        $facts = ['measured' => 3, 'metres' => 2600, 'longest' => 1400];
        $this->assertSame(['under 1 km', '1 km'], [nearesttext::average($facts), nearesttext::longest($facts)]);
    }

    /**
     * The line about the addresses, and a sentence for each reason that some are missing.
     */
    public function test_the_coverage_in_words(): void {
        $coverage = [
            'people' => ['total' => 460, 'located' => 412, 'city' => 1, 'expired' => 9, 'removed' => 3, 'none' => 35],
            'groups' => ['total' => 12, 'located' => 11],
            'renewable' => 10,
            'canrenew' => true,
        ];
        $this->assertSame('412 of 460 participants located, 11 of 12 groups.', nearesttext::coverage($coverage));
        $this->assertSame([
            '10 locations have expired.',
            '1 address tells only the city, which is not enough to measure.',
            '38 participants have no address that can be located.',
        ], nearesttext::coverage_gaps($coverage));
        $coverage['people'] = ['city' => 2, 'removed' => 1, 'none' => 0] + $coverage['people'];
        $coverage['renewable'] = 1;
        $this->assertSame([
            '1 location has expired.',
            '2 addresses tell only the city, which is not enough to measure.',
            '1 participant has no address that can be located.',
        ], nearesttext::coverage_gaps($coverage));
    }
}
