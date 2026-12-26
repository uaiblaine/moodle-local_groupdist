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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of the bulk edit column catalogue and the column preference.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(bulkedit_columns::class)]
final class bulkedit_columns_test extends \advanced_testcase {
    /**
     * Create the plugin's fields and one more text field.
     *
     * @return array Map seats, location, room => field id.
     */
    private function fields(): array {
        fields::reset_field_cache();
        // The same three fields on every site: the optional plugins would add a fourth.
        proximity::replace_library('\local_address\not_installed');
        fields::ensure_fields_exist();
        proximity::replace_library(null);
        fields::reset_field_cache();
        $cfgenerator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $cfgenerator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        $room = $cfgenerator->create_field([
            'categoryid' => $category->get('id'),
            'type' => 'text',
            'shortname' => 'room',
            'configdata' => ['maxlength' => 255],
        ]);
        return [
            'seats' => (int) fields::get_seats_field()->get('id'),
            'location' => (int) fields::get_location_field()->get('id'),
            'room' => (int) $room->get('id'),
        ];
    }

    /**
     * The catalogue lists the core columns with the custom fields after Free
     * seats; Group and Seats are the fixed ones, the group's own fields are the
     * editable core columns, and the default set is ID,
     * Members and every custom field.
     *
     * @return void
     */
    public function test_the_catalogue_and_its_default(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ids = $this->fields();

        $catalogue = bulkedit_columns::catalogue(\core\context\course::instance($course->id));
        $keys = array_column($catalogue, 'key');

        $this->assertSame(['group', 'name', 'idnumber', 'members', 'freeseats'], array_slice($keys, 0, 5));
        $this->assertEqualsCanonicalizing(
            array_map([bulkedit_columns::class, 'field_key'], array_values($ids)),
            array_slice($keys, 5, 3)
        );
        $this->assertSame(
            ['description', 'picture', 'enrolmentkey', 'visibility', 'participation', 'messaging', 'groupings', 'created',
                'modified'],
            array_slice($keys, 8)
        );
        $editable = array_filter($catalogue, fn(array $column): bool => $column['core'] && $column['editable']);
        $this->assertSame(
            ['name', 'idnumber', 'enrolmentkey', 'visibility', 'participation', 'messaging'],
            array_values(array_column($editable, 'key'))
        );
        $this->assertSame(['group', bulkedit_columns::field_key($ids['seats'])], array_values($this->fixed_keys($catalogue)));
        $this->assertEqualsCanonicalizing(
            array_merge(['group', 'idnumber', 'members'], array_map([bulkedit_columns::class, 'field_key'], array_values($ids))),
            bulkedit_columns::default_keys($catalogue)
        );
    }

    /**
     * A password-type text field is no default column and does not arrive
     * shown when it is new, as the enrolment key is no default column: its
     * value reaches the page only while its column is named shown. A new plain
     * field arrives shown under the same choice (control).
     *
     * Changes that must make it fail: dropping the secret test from
     * default_keys() or from read()'s new-field arm.
     *
     * @return void
     */
    public function test_a_password_field_is_shown_only_when_chosen(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ids = $this->fields();
        $cfgenerator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $cfgenerator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        $make = fn(string $shortname, int $ispassword): int => (int) $cfgenerator->create_field([
            'categoryid' => $category->get('id'),
            'type' => 'text',
            'shortname' => $shortname,
            'configdata' => ['ispassword' => $ispassword, 'maxlength' => 255],
        ])->get('id');
        $pin = bulkedit_columns::field_key($make('pin', 1));
        $desk = bulkedit_columns::field_key($make('desk', 0));
        $catalogue = bulkedit_columns::catalogue(\core\context\course::instance($course->id));
        $secret = array_column($catalogue, 'secret', 'key');
        $this->assertTrue($secret[$pin]);
        $this->assertTrue($secret['enrolmentkey']);
        $this->assertFalse($secret[$desk]);

        $this->assertNotContains($pin, bulkedit_columns::default_keys($catalogue));
        $this->assertContains($desk, bulkedit_columns::default_keys($catalogue));
        $this->assertNotContains($pin, bulkedit_columns::read($catalogue)['shown']);

        // Both fields are new to a user who knows only the earlier ones.
        set_user_preference(bulkedit_columns::PREFERENCE, 'members;' . implode(',', $ids));
        $read = bulkedit_columns::read($catalogue);
        $this->assertNotContains($pin, $read['shown']);
        $this->assertContains($desk, $read['shown']);

        // Control: named shown, it is shown.
        set_user_preference(bulkedit_columns::PREFERENCE, 'members,' . $pin . ';*');
        $this->assertContains($pin, bulkedit_columns::read($catalogue)['shown']);
    }

    /**
     * Group messaging is offered only where core lets the user manage group
     * conversations: not with site messaging off, and then the Access set
     * leaves it out. With messaging on it is offered (control).
     *
     * @return void
     */
    public function test_group_messaging_is_offered_only_where_core_offers_it(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \core\context\course::instance($this->getDataGenerator()->create_course()->id);

        $this->assertContains('messaging', array_column(bulkedit_columns::catalogue($context), 'key'));

        set_config('messaging', 0);
        $catalogue = bulkedit_columns::catalogue($context);
        $this->assertNotContains('messaging', array_column($catalogue, 'key'));
        $access = array_column(bulkedit_columns::sets($catalogue), 'keys', 'key')['access'];
        $this->assertSame(
            ['enrolmentkey', 'visibility', 'participation'],
            array_values(array_diff($access, $this->fixed_keys($catalogue)))
        );
    }

    /**
     * A teacher who may manage groups but not create group conversations is
     * not offered Group messaging; an editing teacher with the capability is
     * (control), so the column follows the capability and not the role.
     *
     * @return void
     */
    public function test_group_messaging_follows_the_conversation_capability(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $allowed = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $refused = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $teacherrole = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/course:managegroups', CAP_ALLOW, $teacherrole, $context->id, true);
        assign_capability('moodle/course:creategroupconversations', CAP_PROHIBIT, $teacherrole, $context->id, true);

        $this->setUser($refused);
        $this->assertTrue(has_capability('moodle/course:managegroups', $context));
        $this->assertNotContains('messaging', array_column(bulkedit_columns::catalogue($context), 'key'));

        $this->setUser($allowed);
        $this->assertContains('messaging', array_column(bulkedit_columns::catalogue($context), 'key'));
    }

    /**
     * The keys of a catalogue's fixed columns.
     *
     * @param array $catalogue The catalogue.
     * @return string[] The keys.
     */
    private function fixed_keys(array $catalogue): array {
        return array_column(array_filter($catalogue, fn(array $column): bool => $column['fixed']), 'key');
    }

    /**
     * Each set holds the fixed columns and its own, in catalogue order; a set
     * whose own columns are all missing is dropped, and one with some left is
     * kept (control).
     *
     * @return void
     */
    public function test_the_sets(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \core\context\course::instance($this->getDataGenerator()->create_course()->id);
        $ids = $this->fields();
        $seats = bulkedit_columns::field_key($ids['seats']);
        $location = bulkedit_columns::field_key($ids['location']);

        $sets = array_column(bulkedit_columns::sets(bulkedit_columns::catalogue($context)), 'keys', 'key');
        $this->assertSame(['distribution', 'access', 'identity'], array_keys($sets));
        $this->assertSame('group,members,freeseats', implode(',', array_diff($sets['distribution'], [$seats, $location])));
        $this->assertContains($location, $sets['distribution']);
        $this->assertSame(['group', 'name', 'idnumber', $seats, 'description', 'picture'], $sets['identity']);

        $catalogue = array_values(array_filter(
            bulkedit_columns::catalogue($context),
            fn(array $column): bool => !in_array(
                $column['key'],
                ['enrolmentkey', 'visibility', 'participation', 'messaging'],
                true
            )
        ));
        $this->assertSame(['distribution', 'identity'], array_column(bulkedit_columns::sets($catalogue), 'key'));
    }

    /**
     * Every value encode() writes passes the clean callback unchanged.
     *
     * @return void
     */
    public function test_encoded_values_are_clean(): void {
        foreach ([[null, []], [null, [4, 7]], [['group', 'members', 'cf4'], [4]], [[], []]] as [$shown, $known]) {
            $value = bulkedit_columns::encode($shown, $known);
            $this->assertSame($value, bulkedit_columns::clean_preference($value));
            $this->assertSame($shown, bulkedit_columns::decode($value)['shown']);
            $this->assertSame($known, bulkedit_columns::decode($value)['known']);
        }
    }

    /**
     * A value whose known list would pass the column's length keeps the shown
     * columns and marks every field known; shown keys past it fall back to the
     * default columns. Both stay within the column.
     *
     * @return void
     */
    public function test_an_overflowing_value_falls_back(): void {
        $manyids = range(1000000, 1000000 + 200);
        $value = bulkedit_columns::encode(['members'], $manyids);
        $this->assertSame('members;*', $value);
        $this->assertNull(bulkedit_columns::decode($value)['known']);

        $manykeys = array_map(fn(int $id): string => 'cf' . $id, $manyids);
        $this->assertSame('default;*', bulkedit_columns::encode($manykeys, [1]));

        $fits = bulkedit_columns::encode(['members'], range(1, 10));
        $this->assertSame('members;1,2,3,4,5,6,7,8,9,10', $fits);
    }

    /**
     * Malformed values the clean callback refuses.
     *
     * @return array Cases.
     */
    public static function malformed_values_provider(): array {
        return [
            'no separator' => ['members'],
            'selector characters' => ['members,"],x[data-colkey="id;'],
            'upper case' => ['Members;'],
            'empty key' => ['members,,idnumber;'],
            'trailing comma' => ['members,;'],
            'letters in known' => ['members;4,x'],
            'two separators' => ['members;4;5'],
            'star with ids' => ['members;*,4'],
            'trailing newline' => ["members;4\n"],
            'too long' => [str_repeat('a', bulkedit_columns::MAX_LENGTH) . ';'],
        ];
    }

    /**
     * The clean callback refuses a malformed value, through core's own cleaning too.
     *
     * @param string $value The value.
     * @return void
     */
    #[DataProvider('malformed_values_provider')]
    public function test_malformed_values_are_refused(string $value): void {
        $this->assertNull(bulkedit_columns::clean_preference($value));
        $this->assertNull(\core_user::clean_preference($value, bulkedit_columns::PREFERENCE));
        $this->assertNull(bulkedit_columns::decode($value));
    }

    /**
     * Through the web service a well-formed value is stored as sent, and a
     * malformed one stores no preference (the default columns): the first
     * write is the control that the second reaches the store at all.
     *
     * @return void
     */
    public function test_the_web_service_stores_only_clean_values(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        $write = function (string $value) use ($user): array {
            return external_api::call_external_function('core_user_set_user_preferences', [
                'preferences' => [['name' => bulkedit_columns::PREFERENCE, 'value' => $value, 'userid' => $user->id]],
            ]);
        };

        $response = $write('members,cf4;4');
        $this->assertFalse($response['error']);
        $this->assertSame([], $response['data']['warnings']);
        $this->assertSame('members,cf4;4', get_user_preferences(bulkedit_columns::PREFERENCE, null, (int) $user->id));

        $write('members,"],x[data-colkey="id;');
        $this->assertNull(get_user_preferences(bulkedit_columns::PREFERENCE, null, (int) $user->id));
    }

    /**
     * Another user cannot write the preference for somebody else.
     *
     * @return void
     */
    public function test_another_user_cannot_write_the_preference(): void {
        $this->resetAfterTest();
        $owner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $this->setUser($other);
        $_POST['sesskey'] = sesskey();

        $response = external_api::call_external_function('core_user_set_user_preferences', [
            'preferences' => [['name' => bulkedit_columns::PREFERENCE, 'value' => 'members;', 'userid' => $owner->id]],
        ]);

        $this->assertSame('nopermission', $response['data']['warnings'][0]['warningcode']);
        $this->assertNull(get_user_preferences(bulkedit_columns::PREFERENCE, null, (int) $owner->id));
    }

    /**
     * The legacy hidden columns become the default minus those, Seats and
     * unknown keys left out; a user with nothing hidden keeps "default"; a user
     * who already has the new preference keeps it. Every legacy row is gone.
     * A password field is no default column, so the hider does not get it shown.
     *
     * @return void
     */
    public function test_the_legacy_preference_is_migrated(): void {
        global $DB;
        $this->resetAfterTest();
        $ids = $this->fields();
        $cfgenerator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $cfgenerator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        $ids['pin'] = (int) $cfgenerator->create_field([
            'categoryid' => $category->get('id'),
            'type' => 'text',
            'shortname' => 'pin',
            'configdata' => ['ispassword' => 1, 'maxlength' => 255],
        ])->get('id');
        $hider = $this->getDataGenerator()->create_user();
        $nothing = $this->getDataGenerator()->create_user();
        $chosen = $this->getDataGenerator()->create_user();
        $bystander = $this->getDataGenerator()->create_user();
        set_user_preference(
            bulkedit_columns::LEGACY_PREFERENCE,
            'id,cf_' . fields::SHORTNAME_SEATS . ',cf_room,cf_gone,bogus',
            (int) $hider->id
        );
        set_user_preference(bulkedit_columns::LEGACY_PREFERENCE, '', (int) $nothing->id);
        set_user_preference(bulkedit_columns::LEGACY_PREFERENCE, 'members', (int) $chosen->id);
        set_user_preference(bulkedit_columns::PREFERENCE, 'members;*', (int) $chosen->id);

        $this->assertSame(3, bulkedit_columns::migrate_legacy_preferences());

        $hidden = bulkedit_columns::decode(get_user_preferences(bulkedit_columns::PREFERENCE, null, (int) $hider->id));
        $this->assertEqualsCanonicalizing(
            ['members', bulkedit_columns::field_key($ids['seats']), bulkedit_columns::field_key($ids['location'])],
            $hidden['shown']
        );
        $this->assertEqualsCanonicalizing(array_values($ids), $hidden['known']);
        $none = bulkedit_columns::decode(get_user_preferences(bulkedit_columns::PREFERENCE, null, (int) $nothing->id));
        $this->assertNull($none['shown']);
        $this->assertEqualsCanonicalizing(array_values($ids), $none['known']);
        $this->assertSame('members;*', get_user_preferences(bulkedit_columns::PREFERENCE, null, (int) $chosen->id));
        $this->assertNull(get_user_preferences(bulkedit_columns::PREFERENCE, null, (int) $bystander->id));
        $this->assertSame(0, $DB->count_records('user_preferences', ['name' => bulkedit_columns::LEGACY_PREFERENCE]));
    }
}
