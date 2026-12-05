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

/**
 * Tests for the group custom field provisioning and bulk readers.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\local\fields
 */
final class fields_test extends \advanced_testcase {
    /**
     * Provisioning creates both fields exactly once, no matter how often it runs.
     */
    public function test_ensure_fields_exist_is_idempotent(): void {
        global $DB;
        $this->resetAfterTest();

        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();

        $this->assertSame(1, $DB->count_records('customfield_field', ['shortname' => fields::SHORTNAME_SEATS]));
        $this->assertSame(1, $DB->count_records('customfield_field', ['shortname' => fields::SHORTNAME_LOCATION]));
        $this->assertNotNull(fields::get_seats_field());
        $this->assertNotNull(fields::get_location_field());
        $this->assertSame('number', fields::get_seats_field()->get('type'));
        $this->assertSame('text', fields::get_location_field()->get('type'));
    }

    /**
     * Provisioning heals a deleted category on the next run.
     */
    public function test_ensure_fields_exist_recreates_after_deletion(): void {
        $this->resetAfterTest();

        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        fields::delete_provisioned_fields();

        $this->assertNull(fields::get_seats_field());

        fields::ensure_fields_exist();
        fields::reset_field_cache();
        $this->assertNotNull(fields::get_seats_field());
        $this->assertNotNull(fields::get_location_field());
    }

    /**
     * The provisioned names are stored once for the whole site, so they are
     * written in the site's default language, whatever language the request
     * that provisions them is in; the request's own language is restored.
     *
     * The control makes the site language the session's: the names then come
     * out in it, so the first half is not simply always English.
     *
     * @return void
     */
    public function test_fields_are_named_in_the_site_language(): void {
        global $CFG, $SESSION;
        $this->resetAfterTest();

        $langfolder = $CFG->dataroot . '/lang/xx';
        check_dir_exists($langfolder);
        file_put_contents($langfolder . '/langconfig.php', "<?php\n\$string['thislanguage'] = 'XX';\n");
        file_put_contents($langfolder . '/local_groupdist.php', "<?php\n"
            . "\$string['fieldcategory'] = 'Category XX';\n"
            . "\$string['fieldlocation'] = 'Location XX';\n"
            . "\$string['fieldseats'] = 'Seats XX';\n");
        get_string_manager()->reset_caches(true);
        $SESSION->lang = 'xx';
        $this->assertSame('xx', current_language());
        $this->assertSame('Seats XX', get_string('fieldseats', 'local_groupdist'));
        $this->assertSame('en', $CFG->lang);

        $names = function (): array {
            fields::reset_field_cache();
            fields::ensure_fields_exist();
            fields::reset_field_cache();
            $categoryid = (int) get_config('local_groupdist', 'cfcategoryid');
            $category = \core_customfield\category_controller::create($categoryid);
            return [
                fields::get_seats_field()->get('name'),
                fields::get_location_field()->get('name'),
                $category->get('name'),
            ];
        };

        $english = get_string_manager()->get_string('fieldseats', 'local_groupdist', null, 'en');
        $this->assertSame([
            $english,
            get_string_manager()->get_string('fieldlocation', 'local_groupdist', null, 'en'),
            get_string_manager()->get_string('fieldcategory', 'local_groupdist', null, 'en'),
        ], $names());
        $this->assertSame('xx', current_language(), 'The request language was not restored.');

        // Control: with the site language the session's, the same provisioning names them in it.
        fields::delete_provisioned_fields();
        $CFG->lang = 'xx';
        $this->assertSame(['Seats XX', 'Location XX', 'Category XX'], $names());
    }

    /**
     * A shortname another group field already uses is left alone: provisioning
     * creates no second field under it, which would collide in the group form's
     * element names, and still creates the field whose shortname is free.
     *
     * Changes that must make it fail: dropping the uniqueness check from
     * create_field(), or an is_shortname_unique() query that matches nothing.
     */
    public function test_a_taken_shortname_is_not_provisioned_twice(): void {
        global $DB;
        $this->resetAfterTest();

        fields::reset_field_cache();
        fields::delete_provisioned_fields();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $generator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        $generator->create_field([
            'categoryid' => $category->get('id'),
            'type' => 'text',
            'shortname' => fields::SHORTNAME_SEATS,
        ]);

        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();

        $this->assertSame(1, $DB->count_records('customfield_field', ['shortname' => fields::SHORTNAME_SEATS]));
        $this->assertNull(fields::get_seats_field(), 'A text field must not be adopted as the seats field.');
        // Control: provisioning did run, so the free shortname was created.
        $this->assertSame(1, $DB->count_records('customfield_field', ['shortname' => fields::SHORTNAME_LOCATION]));

        $messages = array_map(static fn ($debugging) => $debugging->message, $this->getDebuggingMessages());
        $this->assertNotEmpty(array_filter($messages, static fn ($message) => str_contains($message, 'already taken')));
        $this->resetDebugging();
    }

    /**
     * Field names reach callers unescaped, because every consumer escapes for
     * itself; a pre-escaped "Vagas & Lugares" would read "Vagas &amp; Lugares"
     * on the bulk edit page.
     *
     * format_string()'s escape flag rewrites & and any < or > that survives
     * strip_tags(), so a bare ampersand is a valid fixture while a tag-shaped
     * one is not: <b>x</b> is stripped identically in both modes.
     *
     * @return void
     */
    public function test_labels_are_not_pre_escaped(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();

        $DB->set_field('customfield_field', 'name', 'Vagas & Lugares', ['id' => fields::get_seats_field()->get('id')]);
        $DB->set_field('customfield_field', 'name', 'Local & Sala', ['id' => fields::get_location_field()->get('id')]);
        fields::reset_field_cache();

        $this->assertSame('Vagas & Lugares', fields::get_seats_label());
        $this->assertSame('Local & Sala', fields::get_location_label());
    }

    /**
     * With formatstringstriptags off the plain labels stay plain
     * ({@see plaintext::format()}), while the escaped seats label keeps the
     * spelling options_form's raw sinks need.
     *
     * Only ampersands make a fixture here: a field name is read through
     * core\persistent::get(), which cleans it as PARAM_TEXT, so a bare "<"
     * and what follows it never reach the formatting.
     *
     * @return void
     */
    public function test_labels_are_plain_with_formatstringstriptags_off(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('formatstringstriptags', 0);
        $this->setAdminUser();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();

        $DB->set_field('customfield_field', 'name', 'Vagas & Lugares', ['id' => fields::get_seats_field()->get('id')]);
        $DB->set_field('customfield_field', 'name', 'Sala & Local', ['id' => fields::get_location_field()->get('id')]);
        fields::reset_field_cache();

        $this->assertSame('Vagas & Lugares', fields::get_seats_label());
        $this->assertSame('Sala & Local', fields::get_location_label());
        // Control: the escaped spelling is for raw sinks, and stays escaped.
        $this->assertSame('Vagas &amp; Lugares', fields::get_seats_label(true));
    }

    /**
     * With no field provisioned the labels fall back to the lang pack, which
     * is never escaped either — so both branches agree.
     *
     * @return void
     */
    public function test_labels_fall_back_to_the_lang_pack(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        fields::reset_field_cache();
        fields::delete_provisioned_fields();
        fields::reset_field_cache();

        $this->assertSame(get_string('fieldseats', 'local_groupdist'), fields::get_seats_label());
        $this->assertSame(get_string('fieldlocation', 'local_groupdist'), fields::get_location_label());
    }

    /**
     * Bulk value reader returns seats and location per group in one shape.
     */
    public function test_get_group_values(): void {
        $this->resetAfterTest();
        // The core handler saves only fields the current user can edit.
        $this->setAdminUser();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        // Store a seats value for group1 only, via the core handler.
        $handler = \core_group\customfield\group_handler::create();
        $handler->instance_form_save((object) [
            'id' => $group1->id,
            'customfield_' . fields::SHORTNAME_SEATS => 12,
            'customfield_' . fields::SHORTNAME_LOCATION => 'Room 101',
        ]);

        $values = fields::get_group_values([(int) $group1->id, (int) $group2->id]);

        $this->assertSame(12, $values[(int) $group1->id]->seats);
        $this->assertSame('Room 101', $values[(int) $group1->id]->location);
        $this->assertNull($values[(int) $group2->id]->seats);
        $this->assertNull($values[(int) $group2->id]->location);
    }

    /**
     * Member counts come back for every requested group, zeros included.
     */
    public function test_get_member_counts(): void {
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        $user1 = $generator->create_and_enrol($course);
        $user2 = $generator->create_and_enrol($course);
        $generator->create_group_member(['groupid' => $group1->id, 'userid' => $user1->id]);
        $generator->create_group_member(['groupid' => $group1->id, 'userid' => $user2->id]);

        $counts = fields::get_member_counts([(int) $group1->id, (int) $group2->id]);

        $this->assertSame(2, $counts[(int) $group1->id]);
        $this->assertSame(0, $counts[(int) $group2->id]);
    }

    /**
     * Member counts can hide the plugin's own writes for one seed — the
     * resume-after-interruption contract.
     */
    public function test_get_member_counts_excluding_own_seed(): void {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        $user1 = $generator->create_and_enrol($course);
        $user2 = $generator->create_and_enrol($course);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user1->id]);
        groups_add_member($group->id, $user2->id, 'local_groupdist', 42);

        $plain = fields::get_member_counts([(int) $group->id]);
        $this->assertSame(2, $plain[(int) $group->id]);

        $excluding = fields::get_member_counts([(int) $group->id], 42);
        $this->assertSame(1, $excluding[(int) $group->id]);

        // A different seed's writes are not excluded (control).
        $other = fields::get_member_counts([(int) $group->id], 43);
        $this->assertSame(2, $other[(int) $group->id]);
    }
}
