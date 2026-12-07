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

use core_external\external_api;
use local_groupdist\output\bulkedit_page;

/**
 * Tests of the bulk edit column widths: the preference's grammar, its reading
 * against the live catalogue, and each column's default and minimum.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\local\bulkedit_widths
 * @covers     ::xmldb_local_groupdist_uninstall
 */
final class bulkedit_widths_test extends \advanced_testcase {
    /**
     * Create a group custom field.
     *
     * @param string $type The field type.
     * @param string $shortname The field shortname.
     * @return int The field id.
     */
    private function create_group_field(string $type, string $shortname): int {
        $cfgenerator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $cfgenerator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        return (int) $cfgenerator->create_field([
            'categoryid' => $category->get('id'),
            'type' => $type,
            'shortname' => $shortname,
        ])->get('id');
    }

    /**
     * The sizing of one course's catalogue, as the page builds it.
     *
     * @param \stdClass $course The course.
     * @return array The sizing.
     */
    private function sizing(\stdClass $course): array {
        $catalogue = bulkedit_columns::catalogue(\core\context\course::instance($course->id));
        return bulkedit_widths::sizing($catalogue, bulkedit_page::get_field_columns());
    }

    /**
     * Well-formed values the clean callback keeps as they are.
     *
     * @return array Cases.
     */
    public static function well_formed_values_provider(): array {
        return [
            'none' => [''],
            'one entry' => ['group:320'],
            'several' => ['group:200,idnumber:80,members:800'],
            'a custom field' => ['cf12:130'],
        ];
    }

    /**
     * The clean callback is the identity on a well-formed value, through core's own cleaning too.
     *
     * @param string $value The value.
     * @return void
     * @dataProvider well_formed_values_provider
     */
    public function test_well_formed_values_are_kept(string $value): void {
        $this->assertSame($value, bulkedit_widths::clean_preference($value));
        $this->assertSame($value, \core_user::clean_preference($value, bulkedit_widths::PREFERENCE));
    }

    /**
     * Malformed values the clean callback refuses.
     *
     * @return array Cases.
     */
    public static function malformed_values_provider(): array {
        return [
            'upper case key' => ['Group:200'],
            'selector characters' => ['group"]:200'],
            'a key twice' => ['group:200,group:300'],
            'below the minimum' => ['group:79'],
            'above the maximum' => ['group:801'],
            'one digit' => ['group:9'],
            'four digits' => ['group:1000'],
            'leading zero' => ['group:080'],
            'not an integer' => ['group:200.5'],
            'no width' => ['group:'],
            'no key' => [':200'],
            'trailing comma' => ['group:200,'],
            'trailing newline' => ["group:200\n"],
            'too long' => [implode(',', array_map(fn(int $i): string => 'cf' . $i . ':200', range(1000, 1150)))],
        ];
    }

    /**
     * The clean callback refuses a malformed value, through core's own cleaning too.
     *
     * The two closest well-formed values (80 and 800, and two different keys)
     * pass, so each case is refused for its own fault.
     *
     * @param string $value The value.
     * @return void
     * @dataProvider malformed_values_provider
     */
    public function test_malformed_values_are_refused(string $value): void {
        $this->assertSame('group:80,idnumber:800', bulkedit_widths::clean_preference('group:80,idnumber:800'));
        $this->assertNull(bulkedit_widths::clean_preference($value));
        $this->assertNull(\core_user::clean_preference($value, bulkedit_widths::PREFERENCE));
        $this->assertSame([], bulkedit_widths::decode($value));
    }

    /**
     * A value that is not a string is refused, and the longest value the column holds is kept.
     *
     * @return void
     */
    public function test_a_non_string_is_refused_and_the_length_bound_is_exact(): void {
        $this->assertNull(bulkedit_widths::clean_preference(['group:200']));
        $this->assertNull(bulkedit_widths::clean_preference(200));
        $this->assertNull(bulkedit_widths::clean_preference(null));

        $entries = [];
        for ($i = 100000; strlen(implode(',', $entries)) < bulkedit_columns::MAX_LENGTH - 30; $i++) {
            $entries[] = 'c' . $i . ':200';
        }
        $value = implode(',', $entries);
        $value .= ',' . str_repeat('x', bulkedit_columns::MAX_LENGTH - strlen($value) - 5) . ':200';
        $this->assertSame(bulkedit_columns::MAX_LENGTH, strlen($value));
        $this->assertSame($value, bulkedit_widths::clean_preference($value));
        $this->assertNull(bulkedit_widths::clean_preference('y' . $value));
    }

    /**
     * Through the web service a well-formed value is stored as sent, and a
     * malformed one stores no preference: the first write is the control that
     * the second reaches the store at all. Another user's write is refused.
     *
     * @return void
     */
    public function test_the_web_service_stores_only_clean_values_of_ones_own(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        $write = function (string $value, int $userid): array {
            return external_api::call_external_function('core_user_set_user_preferences', [
                'preferences' => [['name' => bulkedit_widths::PREFERENCE, 'value' => $value, 'userid' => $userid]],
            ]);
        };

        $response = $write('group:320,cf4:130', (int) $user->id);
        $this->assertFalse($response['error']);
        $this->assertSame([], $response['data']['warnings']);
        $this->assertSame('group:320,cf4:130', get_user_preferences(bulkedit_widths::PREFERENCE, null, (int) $user->id));

        $write('group:320,group:400', (int) $user->id);
        $this->assertNull(get_user_preferences(bulkedit_widths::PREFERENCE, null, (int) $user->id));

        $response = $write('group:320', (int) $other->id);
        $this->assertSame('nopermission', $response['data']['warnings'][0]['warningcode']);
        $this->assertNull(get_user_preferences(bulkedit_widths::PREFERENCE, null, (int) $other->id));
    }

    /**
     * Each column's default and minimum: the first column carries the row box
     * and is at least 200 px, a date column at least 104, everything else 80;
     * a custom field's default follows its type, Group name draws no column.
     *
     * @return void
     */
    public function test_the_sizing_follows_the_column_kind(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        $seats = bulkedit_columns::field_key((int) fields::get_seats_field()->get('id'));
        $date = bulkedit_columns::field_key($this->create_group_field('date', 'starts'));
        $area = bulkedit_columns::field_key($this->create_group_field('textarea', 'notes'));
        $box = bulkedit_columns::field_key($this->create_group_field('checkbox', 'lab'));

        $sizing = $this->sizing($course);

        $this->assertSame(['default' => 280, 'min' => 200], $sizing['group']);
        $this->assertSame(['default' => 160, 'min' => 80], $sizing['idnumber']);
        $this->assertSame(['default' => 160, 'min' => 104], $sizing['created']);
        $this->assertSame(['default' => 160, 'min' => 104], $sizing['modified']);
        $this->assertSame(['default' => 130, 'min' => 80], $sizing[$seats]);
        $this->assertSame(['default' => 160, 'min' => 104], $sizing[$date]);
        $this->assertSame(['default' => 240, 'min' => 80], $sizing[$area]);
        $this->assertSame(['default' => 120, 'min' => 80], $sizing[$box]);
        $this->assertArrayNotHasKey('name', $sizing);
        $this->assertArrayNotHasKey('actions', $sizing);
    }

    /**
     * Only keys the live catalogue holds are read: a forged key and a deleted
     * field's key give nothing, while an offered one is kept (control). A
     * stored width below its column's own minimum is raised to it, and one
     * above it is kept as stored (control).
     *
     * @return void
     */
    public function test_a_stored_value_is_read_against_the_catalogue(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $date = bulkedit_columns::field_key($this->create_group_field('date', 'starts'));
        set_user_preference(bulkedit_widths::PREFERENCE, "group:90,members:300,{$date}:90,cf999999:200,actions:300,nosuch:200");

        $widths = bulkedit_widths::read($this->sizing($course));

        $this->assertSame(['group' => 200, 'members' => 300, $date => 104], $widths);
    }

    /**
     * A malformed stored value (written past the clean callback) reads as no widths at all.
     *
     * @return void
     */
    public function test_a_malformed_stored_value_reads_as_none(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();

        set_user_preference(bulkedit_widths::PREFERENCE, 'members:300');
        $this->assertSame(['members' => 300], bulkedit_widths::read($this->sizing($course)));

        set_user_preference(bulkedit_widths::PREFERENCE, 'members:300,members:400');
        $this->assertSame([], bulkedit_widths::read($this->sizing($course)));
    }

    /**
     * Uninstalling the plugin deletes its preferences by name, and leaves the
     * preferences of others (the control that the delete is not blind).
     *
     * @return void
     */
    public function test_uninstall_deletes_the_preferences(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/groupdist/db/uninstall.php');
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        set_user_preference(bulkedit_widths::PREFERENCE, 'group:320', $user);
        set_user_preference(bulkedit_columns::PREFERENCE, 'members;', $user);
        set_user_preference(bulkedit_columns::LEGACY_PREFERENCE, 'id', $user);
        set_user_preference('local_groupdistother', 'kept', $user);

        $this->assertTrue(xmldb_local_groupdist_uninstall());

        $this->assertNull(get_user_preferences(bulkedit_widths::PREFERENCE, null, (int) $user->id));
        $this->assertNull(get_user_preferences(bulkedit_columns::PREFERENCE, null, (int) $user->id));
        $this->assertNull(get_user_preferences(bulkedit_columns::LEGACY_PREFERENCE, null, (int) $user->id));
        $this->assertSame('kept', get_user_preferences('local_groupdistother', null, (int) $user->id));
    }
}
