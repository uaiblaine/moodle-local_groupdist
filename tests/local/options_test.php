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
 * Options value object tests around the affinity ruleset integration.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\local\options::class)]
final class options_test extends \advanced_testcase {
    /**
     * The canonical array shape round-trips including the ruleset and the
     * future-enrolments flag.
     */
    public function test_to_array_round_trip(): void {
        $options = options::from_array([
            'courseid' => 7,
            'groupids' => [3, 5],
            'allocateby' => options::ALLOCATE_LASTNAME,
            'includefuture' => 1,
            'affinityrules' => [['source' => 'city', 'mode' => options::AFFINITY_APART]],
            'seed' => 99,
        ]);

        $exported = $options->to_array();
        $this->assertSame([['source' => 'city', 'mode' => options::AFFINITY_APART]], $exported['affinityrules']);
        $this->assertSame(1, $exported['includefuture']);

        $reimported = options::from_array($exported);
        $this->assertSame($options->to_array(), $reimported->to_array());
    }

    /**
     * Multiple rules round-trip; the guardrail still rejects a flood.
     */
    public function test_multiple_rules_accepted(): void {
        $this->resetAfterTest();
        $options = options::from_array([
            'seed' => 1,
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'department', 'mode' => options::AFFINITY_APART],
            ],
        ]);
        $this->assertSame(2, $options->affinityrules->count());

        // Guardrail: a site setting below the request's rule count rejects it.
        set_config('maxaffinityrules', 2, 'local_groupdist');
        $this->expectException(\moodle_exception::class);
        options::from_array([
            'seed' => 1,
            'affinityrules' => [
                ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
                ['source' => 'department', 'mode' => options::AFFINITY_APART],
                ['source' => 'country', 'mode' => options::AFFINITY_APART],
            ],
        ]);
    }

    /**
     * The flattened POST transport (parallel scalar arrays) pairs back up by
     * shared index.
     */
    public function test_rules_from_post(): void {
        $this->resetAfterTest();
        $_POST['affinityrulesources'] = ['0' => 'city'];
        $_POST['affinityrulemodes'] = ['0' => options::AFFINITY_APART];

        $this->assertSame(
            [['source' => 'city', 'mode' => options::AFFINITY_APART]],
            options::rules_from_post()
        );

        // A number is read as it was typed, or nobody would be told that it is not one.
        $_POST['affinityrulemodes'] = ['0' => options::AFFINITY_NEAREST];
        $_POST['affinityruletolerances'] = ['0' => '2.5'];
        $this->assertSame('2.5', options::rules_from_post()[0]['tolerance']);
        $this->assertArrayNotHasKey('far', options::rules_from_post()[0]);

        unset($_POST['affinityrulesources'], $_POST['affinityrulemodes'], $_POST['affinityruletolerances']);
        $this->assertSame([], options::rules_from_post());
    }

    /**
     * What the preview's footer posts is what the next request reads, the rules with parameters included.
     */
    public function test_the_rules_survive_the_post(): void {
        $this->resetAfterTest();
        $rules = [
            ['source' => 'city', 'mode' => options::AFFINITY_TOGETHER],
            [
                'source' => 'profile_7',
                'mode' => options::AFFINITY_SUITED,
                'answer' => 'Car & <van>',
                'negate' => true,
                'unanswered' => false,
                'feature' => 31,
                'without' => true,
                'must' => false,
            ],
            ['source' => 'department', 'mode' => options::AFFINITY_BALANCE],
            [
                'source' => 'profile_9',
                'mode' => options::AFFINITY_NEAREST,
                'tolerance' => 0,
                'far' => 60,
                'arrivalcity' => 'Coach station & <bay>, 10',
                'arrivalstate' => '',
            ],
        ];
        $options = options::from_array(['seed' => 1, 'affinityrules' => $rules]);
        foreach ($options->rules_to_post() as $field) {
            $this->assertSame(1, preg_match('/^(\w+)\[(\d+)\]$/', $field['name'], $matches));
            $_POST[$matches[1]][$matches[2]] = (string) $field['value'];
            $posted[] = $matches[1];
        }
        try {
            $this->assertSame($rules, options::from_array([
                'seed' => 1,
                'affinityrules' => options::rules_from_post(),
            ])->affinityrules->to_array());
        } finally {
            foreach (array_unique($posted) as $name) {
                unset($_POST[$name]);
            }
        }
    }
}
