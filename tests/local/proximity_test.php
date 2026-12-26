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

use local_groupdist\fixtures\fake_address_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/fake_address_api.php');

/**
 * Tests for the door to the address plugins that need none of them.
 *
 * What a site without them must not notice, and the arithmetic of who is
 * measured from where, over places on a line. {@see nearest_test} has the real plugins.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\local\proximity::class)]
#[CoversClass(\local_groupdist\local\nearesttext::class)]
final class proximity_test extends \advanced_testcase {
    /**
     * Give the real library back.
     */
    protected function tearDown(): void {
        proximity::replace_library(null);
        parent::tearDown();
    }

    /**
     * A nearest rule.
     *
     * @param array $overrides Keys to change.
     * @return array The rule.
     */
    private function rule(array $overrides = []): array {
        return $overrides + [
            'source' => 'profile_9',
            'mode' => options::AFFINITY_NEAREST,
            'tolerance' => 2,
            'far' => 100,
            'arrivalcity' => '1000',
            'arrivalstate' => '9000',
        ];
    }

    /**
     * Compare over places on a line.
     *
     * @param array $rule Keys of the rule to change.
     * @param array $homes User id => the place, or null.
     * @param array|null $groups Group id => the place; group 1 at 0 and group 2 at 10 km, both in SP, when null.
     * @return array What compare() returns.
     */
    private function compare(array $rule, array $homes, ?array $groups = null): array {
        proximity::replace_library(fake_address_api::class);
        return proximity::compare($this->rule($rule), $homes, $groups ?? [
            1 => fake_address_api::place(0, 'SP', 'BR'),
            2 => fake_address_api::place(10000, 'SP', 'BR'),
        ]);
    }

    /**
     * Without the library the rule is not offered nor accepted, no field is made for it, and a plan that holds it
     * all the same measures nobody.
     */
    public function test_a_site_without_the_library(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        proximity::replace_library('\local_address\not_installed');
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);

        $this->assertFalse(proximity::is_available());
        $this->assertFalse(proximity::has_group_field_type());
        $this->assertSame([], proximity::get_sources($context));
        $this->assertFalse(access::may_use_rule($this->rule(['source' => 'profile_1']), $context));

        fields::reset_field_cache();
        fields::ensure_fields_exist();
        $this->assertNotNull(fields::get_seats_field());
        $this->assertFalse($DB->record_exists('customfield_field', ['shortname' => fields::SHORTNAME_ADDRESS]));

        $measure = proximity::measure($this->rule(['source' => 'profile_1']), [5, 6], [1], $context);
        $this->assertSame(
            ['metres' => [], 'located' => [1 => false], 'arrivals' => [], 'nolocation' => [5, 6], 'noarrival' => []],
            $measure
        );
    }

    /**
     * An address field alone, with the library gone, gives no rule even to who reads the field.
     */
    public function test_an_address_field_without_the_library(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $source = $this->create_address_row();
        proximity::replace_library('\local_address\not_installed');
        $context = \core\context\course::instance($this->getDataGenerator()->create_course()->id);

        $this->assertSame([], proximity::get_sources($context));
        $this->assertFalse(access::may_use_rule($this->rule(['source' => $source]), $context));
        // The administrator reads the field, so the library is all that is missing.
        $this->assertSame(proximity::EXACT, proximity::get_precision($source, $context));
    }

    /**
     * An address profile field, as a row. Core opens the file of its type, so a site without it cannot have one.
     *
     * @return string The source key of the field.
     */
    private function create_address_row(): string {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/profile/lib.php');

        if (!\core_component::get_component_directory('profilefield_address')) {
            $this->markTestSkipped('It needs the plugin profilefield_address.');
        }
        return 'profile_' . $DB->insert_record('user_info_field', (object) [
            'shortname' => 'home', 'name' => 'Home address', 'datatype' => 'address', 'categoryid' => 1,
            'visible' => PROFILE_VISIBLE_ALL, 'sortorder' => 1,
        ]);
    }

    /**
     * A library older than what is used here is no library.
     */
    public function test_an_older_library_is_not_used(): void {
        proximity::replace_library(get_class(new class {
            /** @var int The version before the first. */
            public const VERSION = 0;
        }));
        $this->assertFalse(proximity::has_group_field_type());
        $this->assertFalse(proximity::is_available());
    }

    /**
     * The settings page says what the mode needs while it is not available, and only then.
     */
    public function test_the_settings_page_says_what_is_missing(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        $names = fn(): array => array_keys((array) admin_get_root(true, true)->locate('local_groupdist')->settings);
        proximity::replace_library('\local_address\not_installed');
        $this->assertContains('local_groupdistnearestneeds', $names());

        proximity::replace_library(null);
        $this->assertSame(!proximity::is_available(), in_array('local_groupdistnearestneeds', $names(), true));
    }

    /**
     * An address is no value to compare people by: no other mode is offered it or takes it.
     */
    public function test_no_other_mode_reads_an_address(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $fields = [
            'address' => $this->create_address_row(),
            'text' => 'profile_' . $this->getDataGenerator()->create_custom_profile_field([
                'shortname' => 'atext', 'name' => 'Field text', 'datatype' => 'text', 'visible' => PROFILE_VISIBLE_ALL,
            ])->id,
        ];
        $offered = profilefields::get_offered_fields($context);
        $this->assertArrayHasKey($fields['text'], $offered);
        $this->assertArrayNotHasKey($fields['address'], $offered);
        $this->assertTrue(profilefields::may_rule_on($fields['text'], $context));
        $this->assertFalse(profilefields::may_rule_on($fields['address'], $context));
        // A run recorded with it still shows its values to who may read them.
        $this->assertTrue(profilefields::is_allowed($fields['address'], $context));
        // Nor is a nearest rule taken over any other field.
        $this->assertFalse(access::may_use_rule($this->rule(['source' => $fields['text']]), $context));
    }

    /**
     * Everybody located is measured to every located group; the rest is named by its reason.
     */
    public function test_who_is_measured(): void {
        $homes = [
            7 => fake_address_api::place(4000, 'SP', 'BR'),
            8 => fake_address_api::place(null),
            9 => null,
        ];
        $groups = [3 => fake_address_api::place(null), 1 => fake_address_api::place(0), 2 => fake_address_api::place(10000)];
        $result = $this->compare([], $homes, $groups);
        $this->assertSame([7 => [3 => null, 1 => 4000, 2 => 6000]], $result['metres']);
        $this->assertSame([3 => false, 1 => true, 2 => true], $result['located']);
        $this->assertSame([8, 9], $result['nolocation']);
        $this->assertSame([], $result['noarrival']);

        // Without a located group there is nothing to measure to, which is no fault of anybody's address.
        $result = $this->compare([], $homes, [3 => null]);
        $this->assertSame([], $result['metres']);
        $this->assertSame([8, 9], $result['nolocation']);
    }

    /**
     * Whoever lives far from every group is measured from where the people of their city or state arrive.
     */
    public function test_visitors_are_measured_from_where_they_arrive(): void {
        fake_address_api::$asked = [];
        $result = $this->compare([], [
            // 100 km from the nearest group is not more than 100 km.
            1 => fake_address_api::place(110000, 'SP', 'BR'),
            2 => fake_address_api::place(110001, 'SP', 'BR'),
            3 => fake_address_api::place(500000, 'RJ', 'BR'),
            4 => fake_address_api::place(-600000, 'RJ', 'BR'),
        ]);
        $this->assertSame([
            1 => [1 => 110000, 2 => 100000],
            2 => [1 => 1000, 2 => 9000],
            3 => [1 => 9000, 2 => 1000],
            4 => [1 => 9000, 2 => 1000],
        ], $result['metres']);
        $this->assertSame([2 => 'arrivalcity', 3 => 'arrivalstate', 4 => 'arrivalstate'], $result['arrivals']);
        // Each point was located once, however many arrive there.
        $this->assertSame(['1000', '9000'], fake_address_api::$asked);

        // Never far: everybody is measured from home.
        $result = $this->compare(['far' => 0], [3 => fake_address_api::place(500000, 'RJ', 'BR')]);
        $this->assertSame([3 => [1 => 500000, 2 => 490000]], $result['metres']);
    }

    /**
     * A visitor whose arrival point is empty, or that nothing locates, is not measured.
     */
    public function test_visitors_without_an_arrival_point(): void {
        $homes = [1 => fake_address_api::place(500000, 'SP', 'BR'), 2 => fake_address_api::place(500000, 'RJ', 'BR')];
        $result = $this->compare(['arrivalstate' => ''], $homes);
        $this->assertSame([1], array_keys($result['metres']));
        $this->assertSame([2], $result['noarrival']);
        $this->assertSame([], $result['nolocation']);

        $result = $this->compare(['arrivalcity' => 'nowhere', 'arrivalstate' => 'nowhere'], $homes);
        $this->assertSame([], $result['metres']);
        $this->assertSame([1, 2], $result['noarrival']);
    }

    /**
     * Another state is one that is known to be no group's; what is not known is another city.
     *
     * @param string[] $home State and country of the home.
     * @param array $groups State and country of each group.
     * @param bool $elsewhere Whether they arrive as people of another state.
     */
    #[DataProvider('states')]
    public function test_another_city_or_another_state(array $home, array $groups, bool $elsewhere): void {
        $places = [];
        foreach ($groups as $i => $group) {
            $places[$i + 1] = fake_address_api::place(0, ...$group);
        }
        $result = $this->compare([], [1 => fake_address_api::place(900000, ...$home)], $places);
        $this->assertSame($elsewhere ? 9000 : 1000, $result['metres'][1][1]);
    }

    /**
     * Homes and groups, and where the visitor is taken to come from.
     *
     * @return array The cases.
     */
    public static function states(): array {
        return [
            'the state of the groups' => [['SP', 'BR'], [['SP', 'BR']], false],
            'case and accents do not count' => [['sao paulo', 'br'], [['São Paulo', 'BR']], false],
            'another state' => [['RJ', 'BR'], [['SP', 'BR']], true],
            'the state of one group of several' => [['RJ', 'BR'], [['SP', 'BR'], ['RJ', 'BR']], false],
            'another state than all of them' => [['MG', 'BR'], [['SP', 'BR'], ['RJ', 'BR']], true],
            'another country' => [['', 'AR'], [['SP', 'BR']], true],
            'a state of the same letters in another country' => [['PA', 'US'], [['PA', 'BR']], true],
            'a home whose state is not known' => [['', 'BR'], [['SP', 'BR']], false],
            'a group whose state is not known' => [['RJ', 'BR'], [['', 'BR']], false],
            'nothing known at all' => [['', ''], [['', '']], false],
            'one group not known among others' => [['RJ', 'BR'], [['SP', 'BR'], ['', '']], false],
        ];
    }

    /**
     * The rule and its warnings in words, for one and for several.
     */
    public function test_the_words_of_the_rule(): void {
        $context = \core\context\course::instance(SITEID);
        $describe = fn(array $rule): string => nearesttext::describe($this->rule($rule), 'Home & away', $context);
        $this->assertSame(
            'Home & away → nearest group, in steps of 2 km; who lives more than 100 km away is measured from '
                . '"Station & bay" (another city) or "Airport" (another state)',
            $describe(['arrivalcity' => 'Station & bay', 'arrivalstate' => 'Airport'])
        );
        $this->assertStringEndsWith('is measured from "1000" (another city)', $describe(['arrivalstate' => '']));
        $this->assertStringEndsWith('is measured from "9000" (another state)', $describe(['arrivalcity' => '']));
        $this->assertStringEndsWith(
            'away is placed by the other rules',
            $describe(['arrivalcity' => '', 'arrivalstate' => ''])
        );
        $this->assertSame('Home & away → nearest group', $describe(['tolerance' => 0, 'far' => 0]));

        foreach (nearesttext::WARNING_TYPES as $type) {
            $one = nearesttext::warning($type, 1, $this->rule(), 'Home');
            $many = nearesttext::warning($type, 4, $this->rule(), 'Home');
            $masked = nearesttext::masked_warning($type, 'Home');
            $this->assertStringStartsWith('1 ', $one);
            $this->assertStringStartsWith('4 ', $many);
            $this->assertStringStartsWith('Some ', $masked);
            $this->assertDoesNotMatchRegularExpression('/\d/', $masked);
        }

        $this->assertSame('under 1 km', nearesttext::distance(999));
        $this->assertSame('1 km', nearesttext::distance(1000));
        $this->assertSame('2 km', nearesttext::distance(1500));
    }
}
