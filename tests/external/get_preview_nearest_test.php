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

namespace local_groupdist\external;

use core_external\external_api;
use local_groupdist\fixtures\address_course;
use local_groupdist\local\options;
use local_groupdist\output\preview_page;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/address_course.php');

/**
 * Tests for what the preview tells of a nearest rule, through the full external stack.
 *
 * They are skipped without the optional address plugins; nearesttext_test holds the figures everywhere.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\external\get_preview::class)]
#[CoversClass(\local_groupdist\output\preview_page::class)]
final class get_preview_nearest_test extends \advanced_testcase {
    use address_course;

    /**
     * Call the preview with one nearest rule, as the current user.
     *
     * @param array $rule Keys of the rule to change.
     * @param string[] $groups The names of the destination groups.
     * @return array The response.
     */
    private function call(array $rule = [], array $groups = ['north', 'south']): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('local_groupdist_get_preview', [
            'courseid' => (int) $this->course->id,
            'groupids' => implode(',', array_intersect_key($this->groups, array_flip($groups))),
            'allocateby' => options::ALLOCATE_LASTNAME,
            'affinityrules' => [$rule + ['source' => 'profile_' . $this->fieldid, 'mode' => options::AFFINITY_NEAREST]],
            'seed' => 7,
        ]);
    }

    /**
     * The preview's data.
     *
     * @param array $rule Keys of the rule to change.
     * @param string[] $groups The names of the destination groups.
     * @return array The data.
     */
    private function preview(array $rule = [], array $groups = ['north', 'south']): array {
        $response = $this->call($rule, $groups);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        return $response['data'];
    }

    /**
     * The rows of the rule's table, by group name.
     *
     * @param array $data The preview's data.
     * @return array The rows.
     */
    private function rows(array $data): array {
        return array_column($data['rulereport'][0]['distance']['rows'], null, 'name');
    }

    /**
     * Three measured members tell their average and longest distance, and two do not, to anybody.
     */
    public function test_a_group_tells_its_distances_from_three_members_on(): void {
        foreach (['-23.411', '-23.422', '-23.433'] as $latitude) {
            $this->enrol($latitude);
        }
        $this->enrol('-23.611');
        $this->enrol('-23.690');

        // The administrator reads every address, and is told no more than anybody.
        $data = $this->preview();
        $rows = $this->rows($data);
        $this->assertSame([
            'name' => 'north', 'measured' => 3, 'innearest' => 3, 'average' => '2 km', 'longest' => '4 km', 'note' => '',
        ], $rows['north']);
        $this->assertSame([
            'name' => 'south', 'measured' => 2, 'innearest' => 2, 'average' => '', 'longest' => '',
            'note' => 'fewer than 3 participants',
        ], $rows['south']);
        // What the run's figures leave once those of north are taken away would be of two people.
        $this->assertSame(
            '2 km on average, 4 km the longest, without the groups of fewer than 3; 5 of 5 in their nearest group.',
            $data['rulereport'][0]['distance']['verdict']
        );
        $badges = array_column(array_column($data['groups'], 'rules', 'name'), 0);
        $this->assertSame(['2 km on average', ''], array_column($badges, 'text'));
        $this->assertStringNotContainsString('10 km', json_encode($data));

        // Control: one more member and the group speaks, the run with it.
        $this->enrol('-23.620');
        $data = $this->preview();
        $this->assertSame(['4 km', '10 km', ''], array_values(array_slice($this->rows($data)['south'], 3)));
        $this->assertSame(
            '3 km on average, 10 km the longest; 6 of 6 in their nearest group.',
            $data['rulereport'][0]['distance']['verdict']
        );
    }

    /**
     * A run with fewer than three measured participants tells how many are in their nearest group, and no distance.
     */
    public function test_a_small_run_tells_no_distance(): void {
        $this->enrol('-23.411');
        $this->enrol('-23.422');
        $verdict = fn(): string => $this->preview()['rulereport'][0]['distance']['verdict'];
        $this->assertSame('2 of 2 in their nearest group. Distances are told from 3 participants on.', $verdict());
        $this->enrol('-23.433');
        $this->assertStringStartsWith('2 km on average, 4 km the longest', $verdict());
    }

    /**
     * The rule and its warnings in words, and nothing of an address in the whole answer.
     */
    public function test_the_rule_and_its_warnings_are_worded(): void {
        $this->enrol('-23.411');
        $this->enrol(null);
        $this->enrol('-27.000');
        $data = $this->preview(['tolerance' => 5, 'arrivalstate' => '-23.410, -46.600'], ['north', 'lost']);

        $report = $data['rulereport'][0];
        $label = 'Home & address → nearest group, in steps of 5 km; who lives more than 100 km away is measured from '
            . '"-23.410, -46.600" (another state)';
        $this->assertSame(['Nearest group', $label, true, false], [
            $report['mode'], $report['label'], $report['nearest'], $report['suited'],
        ]);
        $this->assertSame('2 participants not measured', $report['novaluetext']);
        $this->assertSame('no located address', $this->rows($data)['lost']['note']);
        // The first is of the seats, which nobody filled in.
        $this->assertSame([
            '1 participant has no known location in "Home & address" and was allocated by the other rules and by group size.',
            '1 participant lives more than 100 km from every group, with no located arrival point to measure from, '
                . 'and was allocated by the other rules and by group size.',
            '1 selected group has no located address: by the rule on "Home & address" it is used only when the others are full.',
        ], array_column(array_slice($data['warnings'], 1), 'message'));

        $told = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (['Rua Secreta', 'Campus', '23.411', '-27', 'ChIJ'] as $secret) {
            $this->assertStringNotContainsString($secret, $told);
        }
        foreach (array_merge(...array_column($data['groups'], 'members')) as $member) {
            $this->assertSame([], $member['affinities']);
        }
    }

    /**
     * Whoever may not read the address is refused; with the right to a distance they get a coarse one.
     */
    public function test_the_preview_follows_the_right_to_the_address(): void {
        // Three homes some 700 metres from each other's ends, in one cell.
        foreach (['-23.4111', '-23.4142', '-23.4183'] as $latitude) {
            $this->enrol($latitude);
        }
        $this->hide_field();
        $this->setUser($this->staff());
        $refused = $this->call();
        $this->assertTrue($refused['error']);
        $this->assertSame('invalidparameter', $refused['exception']->errorcode);

        $this->setUser($this->staff(['local/address:usedistance']));
        $coarse = $this->preview([], ['north']);
        $this->assertSame(3, $this->rows($coarse)['north']['measured']);
        // From the centre of one cell the three are as far, so the longest is the average.
        $this->assertSame($this->rows($coarse)['north']['average'], $this->rows($coarse)['north']['longest']);
        $this->assertStringStartsWith('Home & address', $coarse['rulereport'][0]['label']);

        $this->setUser($this->staff(['moodle/user:viewalldetails']));
        $exact = $this->preview([], ['north']);
        $this->assertNotSame($exact['fingerprint'], $coarse['fingerprint']);
    }

    /**
     * An arrival point with markup is plain text in the answer and on the page, and does not fail it.
     */
    public function test_an_arrival_point_is_text(): void {
        global $PAGE;

        $this->enrol('-23.411');
        $rule = ['arrivalcity' => 'Coach <b>station</b> & <3'];
        $data = $this->preview($rule);
        $this->assertStringContainsString('measured from "Coach station & ', $data['rulereport'][0]['label']);

        $PAGE->set_url('/local/groupdist/distribute.php');
        $PAGE->set_context($this->context);
        $renderer = $PAGE->get_renderer('core');
        $page = new preview_page($this->options($rule), $this->context, []);
        $html = $renderer->render_from_template('local_groupdist/preview', $page->export_for_template($renderer));
        $this->assertStringContainsString('1 · Nearest group: Home &amp; address → nearest group, in steps of 2 km', $html);
        $this->assertStringContainsString('measured from &quot;Coach station &amp; ', $html);
        $this->assertStringNotContainsString('Coach <b>', $html);
    }

    /**
     * The report's table prints the distances, and the note across both columns where they are not told.
     */
    public function test_the_table_is_drawn(): void {
        global $PAGE;

        foreach (['-23.411', '-23.422', '-23.433', '-23.611'] as $latitude) {
            $this->enrol($latitude);
        }
        $PAGE->set_context($this->context);
        $data = $this->preview();
        $html = $PAGE->get_renderer('core')->render_from_template(
            'local_groupdist/preview_rulereport',
            ['rules' => $data['rulereport']]
        );
        $html = preg_replace('/\s+/', ' ', $html);
        $this->assertStringContainsString('<td class="text-end">2 km</td> <td class="text-end">4 km</td>', $html);
        $this->assertStringContainsString('colspan="2">fewer than 3 participants</td>', $html);
        $this->assertStringContainsString('<span class="badge rounded-pill text-bg-secondary">1</span>', $html);
    }
}
