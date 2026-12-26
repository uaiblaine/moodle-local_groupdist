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

namespace local_groupdist\output;

use core_group\customfield\group_handler;
use local_groupdist\local\bulkedit_columns;
use local_groupdist\local\bulkedit_widths;
use local_groupdist\local\fields;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Bulk edit row context tests.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\output\bulkedit_page::class)]
#[CoversClass(\local_groupdist\local\bulkedit_columns::class)]
#[CoversClass(\local_groupdist\local\bulkedit_widths::class)]
final class bulkedit_page_test extends \advanced_testcase {
    /**
     * Names reach the row context unescaped, because every consumer escapes
     * for itself ({@see bulkedit_page::plain()}).
     *
     * @return void
     */
    public function test_group_names_are_not_pre_escaped(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group([
            'courseid' => $course->id,
            'name' => 'Ana & Bruno',
        ]);

        $row = bulkedit_page::build_row($group, [], [], 0);

        $this->assertSame('Ana & Bruno', $row['name']);
        $this->assertStringNotContainsString('&amp;', $row['name']);
        $this->assertSame('A', $row['initial']);
        /* Both spellings of this name start with A, so
           test_the_initial_comes_from_the_unescaped_name pins the initial with
           a fixture whose first character escaping changes. */
    }

    /**
     * The whole page renders with each name escaped exactly once.
     *
     * Only a real render covers the seats label: it reaches the template as a
     * {{#str}} parameter, which the string helper escapes through a double
     * stash of its own before substituting it, and the helper's return is
     * inserted unescaped. It also catches a template line added later that
     * escapes an already-escaped label.
     *
     * @return void
     */
    public function test_the_rendered_page_escapes_every_name_exactly_once(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group([
            'courseid' => $course->id,
            'name' => 'Ana & Bruno',
        ]);

        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        $DB->set_field('customfield_field', 'name', 'Vagas & Lugares', ['id' => fields::get_seats_field()->get('id')]);
        fields::reset_field_cache();

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $renderer = $PAGE->get_renderer('core');
        $html = $this->render_page($renderer, $course, [$group]);

        $this->assertStringContainsString('Vagas &amp; Lugares', $html);
        $this->assertStringContainsString('Ana &amp; Bruno', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html, 'A name reached the page escaped twice.');
    }

    /**
     * The avatar initial is sliced from the same unescaped name, so it is
     * never the first character of an entity instead of the first character
     * of the name.
     *
     * The fixture leads with a greater-than sign because that is a character
     * whose FIRST-character spelling actually differs: escaping turns it into
     * "&gt;". An ampersand cannot show this — "&" escapes to "&amp;", which
     * still starts with "&" — and a tag-shaped fixture cannot either, since
     * format_string strips tags in both modes.
     *
     * @return void
     */
    public function test_the_initial_comes_from_the_unescaped_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group([
            'courseid' => $course->id,
            'name' => '> Alpha squad',
        ]);

        $row = bulkedit_page::build_row($group, [], [], 0);

        $this->assertSame('> Alpha squad', $row['name']);
        $this->assertSame('>', $row['initial']);
    }

    /**
     * With formatstringstriptags off, group names and column labels still
     * reach the row context plain
     * ({@see \local_groupdist\local\plaintext::format()}).
     *
     * @return void
     */
    public function test_names_are_plain_with_formatstringstriptags_off(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('formatstringstriptags', 0);
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ampersand = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Ana & Bruno']);
        $angled = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Turma <3 anos']);
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        $DB->set_field('customfield_field', 'name', 'Vagas & Lugares', ['id' => fields::get_seats_field()->get('id')]);
        fields::reset_field_cache();

        $this->assertSame('Ana & Bruno', bulkedit_page::build_row($ampersand, [], [], 0)['name']);
        $this->assertSame('Turma < 3 anos', bulkedit_page::build_row($angled, [], [], 0)['name']);
        $labels = array_column(bulkedit_page::get_field_columns(), 'label', 'shortname');
        $this->assertSame('Vagas & Lugares', $labels[fields::SHORTNAME_SEATS]);
    }

    /**
     * Column headers come from admin-editable field names and carry the same
     * rule.
     *
     * @return void
     */
    public function test_column_labels_are_not_pre_escaped(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();

        $field = fields::get_seats_field();
        $field->set('name', 'Vagas & Lugares');
        $field->save();
        fields::reset_field_cache();

        $columns = bulkedit_page::get_field_columns();
        $labels = array_column($columns, 'label', 'shortname');

        $this->assertArrayHasKey(fields::SHORTNAME_SEATS, $labels);
        $this->assertSame('Vagas & Lugares', $labels[fields::SHORTNAME_SEATS]);
    }

    /**
     * Create a group custom field.
     *
     * @param string $type The field type.
     * @param string $shortname The field shortname.
     * @param array $configdata Field configuration on top of the generator's defaults.
     * @return \core_customfield\field_controller The field.
     */
    private function create_group_field(
        string $type,
        string $shortname,
        array $configdata = []
    ): \core_customfield\field_controller {
        $cfgenerator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $cfgenerator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        return $cfgenerator->create_field([
            'categoryid' => $category->get('id'),
            'type' => $type,
            'shortname' => $shortname,
            'configdata' => $configdata,
        ]);
    }

    /**
     * A number field whose value a provider computes is shown read-only, as
     * core's group form shows it, and a hand-typed number field beside it
     * stays inline-editable.
     *
     * Core's only provider, nofactivities, is offered for course fields alone,
     * so such a group field exists only through a provider another plugin
     * registers with the add_custom_providers hook; the test registers one
     * that way and first checks core offers it for a group field. Changes that
     * must make it fail: dropping the is_editable() check from
     * get_field_columns().
     *
     * @return void
     */
    public function test_a_provider_backed_number_field_is_read_only(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/groupdist/tests/fixtures/group_number_provider.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->redirectHook(
            \customfield_number\hook\add_custom_providers::class,
            static function (\customfield_number\hook\add_custom_providers $hook): void {
                $hook->add_provider(new \local_groupdist\fixtures\group_number_provider($hook->field));
            }
        );
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $typed = $this->create_group_field('number', 'typed', ['decimalplaces' => 0]);

        // Precondition: core offers the hook's provider for a group field, and not its own.
        $offered = array_map('get_class', array_values(\customfield_number\provider_base::get_all_providers($typed)));
        $this->assertSame([\local_groupdist\fixtures\group_number_provider::class], $offered);

        $this->create_group_field('number', 'computed', [
            'fieldtype' => \local_groupdist\fixtures\group_number_provider::class,
            'decimalplaces' => 0,
        ]);
        group_handler::create()->instance_form_save((object) ['id' => $group->id, 'customfield_computed' => 7]);

        $columns = array_column(bulkedit_page::get_field_columns(), null, 'shortname');
        $this->assertTrue($columns['computed']['isreadonly']);
        $this->assertFalse($columns['computed']['isnumber']);
        $this->assertFalse($columns['typed']['isreadonly']);
        $this->assertTrue($columns['typed']['isnumber']);

        $data = group_handler::create()->get_instances_data([(int) $group->id], true);
        $row = bulkedit_page::build_row($group, array_values($columns), $data[(int) $group->id], 0);
        $cells = array_column($row['cells'], null, 'shortname');
        $this->assertSame('7', $cells['computed']['displayvalue']);
        $this->assertSame('', $cells['computed']['value']);
    }

    /**
     * A select field's cell marks the stored option selected, in the row
     * context and in the rendered table, and a group with no value for the
     * field selects no option.
     *
     * Changes that must make it fail: letting the column's own unannotated
     * options win over the annotated ones when build_row() assembles the cell,
     * or comparing the option value with the stored value across types.
     *
     * @return void
     */
    public function test_a_select_cell_selects_the_stored_option(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $evening = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Evening class']);
        $unset = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Unassigned class']);
        $this->create_group_field('select', 'shift', [
            'options' => "Morning\nAfternoon\nEvening",
            'defaultvalue' => '',
        ]);
        group_handler::create()->instance_form_save((object) ['id' => $evening->id, 'customfield_shift' => 3]);

        $columns = bulkedit_page::get_field_columns();
        $data = group_handler::create()->get_instances_data([(int) $evening->id, (int) $unset->id], true);

        // Precondition: the value is stored, so a blank cell can only be the row's doing.
        $stored = array_column(array_map(function ($d): array {
            return [$d->get_field()->get('shortname'), $d->get_value()];
        }, $data[(int) $evening->id]), 1, 0);
        $this->assertSame(3, (int) $stored['shift']);

        $selected = function (array $row): array {
            $cell = array_column($row['cells'], null, 'shortname')['shift'];
            $flags = array_column($cell['options'], 'selected', 'label');
            return array_keys(array_filter($flags));
        };
        $eveningrow = bulkedit_page::build_row($evening, $columns, $data[(int) $evening->id], 0);
        $unsetrow = bulkedit_page::build_row($unset, $columns, $data[(int) $unset->id], 0);
        $this->assertSame(['Evening'], $selected($eveningrow));
        $this->assertSame([], $selected($unsetrow));

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $renderer = $PAGE->get_renderer('core');
        $html = $this->render_page($renderer, $course, [$evening, $unset]);
        $this->assertSame(2, preg_match_all('/<tr data-groupid="(\d+)".*?<\/tr>/s', $html, $rows));
        $byid = array_combine($rows[1], $rows[0]);
        $this->assertSame(['3'], $this->selected_options($byid[$evening->id], 'shift'));
        $this->assertSame([], $this->selected_options($byid[$unset->id], 'shift'));
    }

    /**
     * The values of the selected options inside one field's cell of a rendered row.
     *
     * @param string $rowhtml The rendered table row.
     * @param string $shortname The field shortname.
     * @return array The selected option values, as strings.
     */
    private function selected_options(string $rowhtml, string $shortname): array {
        $cell = '/<td data-colkey="cf\d+" data-shortname="' . preg_quote($shortname, '/') . '"[^>]*>.*?<\/td>/s';
        $this->assertSame(1, preg_match($cell, $rowhtml, $cellmatch), "No cell for {$shortname}.");
        $this->assertSame(1, preg_match('/<select\b[^>]*data-fieldtype="select"[^>]*>.*?<\/select>/s', $cellmatch[0], $select));
        preg_match_all('/<option value="([^"]*)"\s*selected\b/', $select[0], $options);
        return $options[1];
    }

    /**
     * Each number input states the floor the inline save enforces and the
     * step its field allows: seats never below 0 and whole, even with the
     * field's own minimum cleared; another field its configured minimum and
     * any decimals; a field without a minimum no min attribute at all.
     *
     * Each assertion reads the input inside its own cell, never the whole
     * page, since every number input shares the same markup.
     *
     * @return void
     */
    public function test_number_inputs_state_the_bounds_the_save_enforces(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        $seats = fields::get_seats_field();
        group_handler::create()->save_field_configuration($seats, (object) [
            'configdata' => ['minimumvalue' => ''] + $seats->get('configdata'),
        ]);
        fields::reset_field_cache();
        $this->create_group_field('number', 'quota', ['decimalplaces' => 2, 'minimumvalue' => 2]);
        $this->create_group_field('number', 'temperature', ['decimalplaces' => 1, 'minimumvalue' => '']);

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $renderer = $PAGE->get_renderer('core');
        $html = $this->render_page($renderer, $course, [$group]);

        $seatsinput = $this->number_input($html, fields::SHORTNAME_SEATS);
        $this->assertStringContainsString('min="0"', $seatsinput);
        $this->assertStringContainsString('step="1"', $seatsinput);

        $quotainput = $this->number_input($html, 'quota');
        $this->assertStringContainsString('min="2"', $quotainput);
        $this->assertStringContainsString('step="any"', $quotainput);

        $temperatureinput = $this->number_input($html, 'temperature');
        $this->assertStringNotContainsString('min=', $temperatureinput);
        $this->assertStringContainsString('step="any"', $temperatureinput);
    }

    /**
     * The number input inside one field's cell of the rendered table.
     *
     * @param string $html The rendered page.
     * @param string $shortname The field shortname.
     * @return string The input tag.
     */
    private function number_input(string $html, string $shortname): string {
        $cell = '/<td data-colkey="cf\d+" data-shortname="' . preg_quote($shortname, '/') . '"[^>]*>.*?<\/td>/s';
        $this->assertSame(1, preg_match($cell, $html, $cellmatch), "No cell for {$shortname}.");
        $this->assertSame(1, preg_match('/<input type="number"[^>]*>/', $cellmatch[0], $inputmatch));
        return $inputmatch[0];
    }

    /**
     * A text cell whose field is a password field is drawn as a password
     * input that browsers do not fill in; a plain text field beside it stays a
     * text input (control). Both stay inline-editable.
     *
     * @return void
     */
    public function test_a_password_text_field_is_drawn_as_a_password_input(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $secretfield = $this->create_group_field('text', 'secret', ['ispassword' => 1, 'maxlength' => 255]);
        $this->create_group_field('text', 'room', ['ispassword' => 0, 'maxlength' => 255]);
        // A password field is in the page only while its column is shown.
        set_user_preference(
            bulkedit_columns::PREFERENCE,
            'members,' . bulkedit_columns::field_key((int) $secretfield->get('id')) . ';*'
        );

        $columns = array_column(bulkedit_page::get_field_columns(), null, 'shortname');
        $this->assertTrue($columns['secret']['ispassword']);
        $this->assertFalse($columns['secret']['isreadonly']);
        $this->assertFalse($columns['room']['ispassword']);

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $renderer = $PAGE->get_renderer('core');
        $html = $this->render_page($renderer, $course, [$group]);

        $secret = $this->text_input($html, 'secret');
        $this->assertStringContainsString('type="password"', $secret);
        $this->assertStringContainsString('autocomplete="new-password"', $secret);
        $this->assertStringContainsString('data-fieldtype="text"', $secret);

        $room = $this->text_input($html, 'room');
        $this->assertStringContainsString('type="text"', $room);
        $this->assertStringNotContainsString('autocomplete=', $room);
    }

    /**
     * The input inside one field's cell of the rendered table.
     *
     * @param string $html The rendered page.
     * @param string $shortname The field shortname.
     * @return string The input tag.
     */
    private function text_input(string $html, string $shortname): string {
        $cell = '/<td data-colkey="cf\d+" data-shortname="' . preg_quote($shortname, '/') . '"[^>]*>.*?<\/td>/s';
        $this->assertSame(1, preg_match($cell, $html, $cellmatch), "No cell for {$shortname}.");
        $this->assertSame(1, preg_match('/<input\s[^>]*>/s', $cellmatch[0], $inputmatch));
        return $inputmatch[0];
    }

    /**
     * The keys of the plugin's two provisioned fields and of one more text field.
     *
     * @return array Map seats, location, room => [field id, column key].
     */
    private function three_fields(): array {
        fields::reset_field_cache();
        // The same three fields on every site: the optional plugins would add a fourth.
        \local_groupdist\local\proximity::replace_library('\local_address\not_installed');
        fields::ensure_fields_exist();
        \local_groupdist\local\proximity::replace_library(null);
        fields::reset_field_cache();
        $ids = [
            'seats' => (int) fields::get_seats_field()->get('id'),
            'location' => (int) fields::get_location_field()->get('id'),
            'room' => (int) $this->create_group_field('text', 'room', ['maxlength' => 255])->get('id'),
        ];
        return array_map(fn(int $id): array => [$id, bulkedit_columns::field_key($id)], $ids);
    }

    /**
     * The page context of one course's table for the current user.
     *
     * @param \stdClass $course The course.
     * @param array $groups Its groups.
     * @return array The context.
     */
    private function page_context(\stdClass $course, array $groups): array {
        $renderer = (new \moodle_page())->get_renderer('core');
        $context = (new bulkedit_page($course, $groups))->export_for_template($renderer);
        return $context + ['rows' => $this->rows($course, $groups)];
    }

    /**
     * The rows the web service would send: the groups in the page's order,
     * built for the stored column choice.
     *
     * @param \stdClass $course The course.
     * @param array $groups Its groups.
     * @return array The row contexts.
     */
    private function rows(\stdClass $course, array $groups): array {
        $context = \core\context\course::instance($course->id);
        $shown = bulkedit_columns::read(bulkedit_columns::catalogue($context))['shown'];
        return bulkedit_page::build_rows($context, bulkedit_page::sort_groups($groups, $context), $shown);
    }

    /**
     * The page as the browser ends up with it: the shell, then the rows the
     * client draws into it through the row template.
     *
     * @param \renderer_base $renderer The renderer.
     * @param \stdClass $course The course.
     * @param array $groups Its groups.
     * @return string The HTML.
     */
    private function render_page(\renderer_base $renderer, \stdClass $course, array $groups): string {
        $page = new bulkedit_page($course, $groups);
        return $renderer->render_from_template('local_groupdist/bulkedit', $page->export_for_template($renderer))
            . $renderer->render_from_template('local_groupdist/bulkedit_rows', ['rows' => $this->rows($course, $groups)]);
    }

    /**
     * Without a stored choice the table shows the default columns: ID, Members
     * and every custom field, none of them flagged as new.
     *
     * @return void
     */
    public function test_without_a_choice_the_default_columns_show(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $keys = $this->three_fields();

        $context = $this->page_context($course, [$group]);

        $this->assertEqualsCanonicalizing(
            ['group', 'idnumber', 'members', $keys['seats'][1], $keys['location'][1], $keys['room'][1]],
            explode(',', $context['shown'])
        );
        $this->assertSame($context['defaultkeys'], $context['shown']);
        $this->assertTrue($context['isdefault']);
        $this->assertFalse($context['idhidden']);
        $hidden = array_column($context['headings'], 'hidden', 'key');
        $this->assertTrue($hidden['picture']);
        $this->assertFalse($hidden[$keys['room'][1]]);
        $this->assertSame([], array_keys(array_filter(array_column(
            array_merge(...array_column($context['menugroups'], 'items')),
            'isnew',
            'key'
        ))));
    }

    /**
     * Only keys the catalogue holds survive from a stored choice: a forged key
     * and a deleted field's key show nothing, while the offered ones are kept
     * (control), and the Seats column is shown although the choice left it out.
     *
     * @return void
     */
    public function test_a_stored_choice_keeps_only_catalogue_keys(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $keys = $this->three_fields();
        $known = implode(',', array_column($keys, 0));
        set_user_preference(
            bulkedit_columns::PREFERENCE,
            "members,{$keys['room'][1]},cf999999,nosuch,picture;{$known}"
        );

        $context = $this->page_context($course, [$group]);

        $this->assertEqualsCanonicalizing(
            ['group', 'members', $keys['seats'][1], $keys['room'][1], 'picture'],
            explode(',', $context['shown'])
        );
        $this->assertFalse($context['isdefault']);
        $this->assertTrue($context['idhidden']);
        $this->assertFalse($context['membershidden']);
        $hidden = array_column($context['headings'], 'hidden', 'key');
        $this->assertTrue($hidden[$keys['location'][1]]);
        $this->assertFalse($hidden['picture']);
        $cells = array_column($context['rows'][0]['cells'], 'hidden', 'key');
        $this->assertTrue($cells[$keys['location'][1]]);
        $this->assertFalse($cells[$keys['room'][1]]);
        $this->assertFalse($cells[$keys['seats'][1]]);
    }

    /**
     * A custom field created after the user's last choice arrives shown and its
     * menu item says "New"; a field the user had seen and hidden stays hidden
     * (control), so the new one is shown for being new and not by accident.
     *
     * @return void
     */
    public function test_a_field_the_user_has_not_seen_arrives_shown_and_new(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $keys = $this->three_fields();
        set_user_preference(bulkedit_columns::PREFERENCE, "members;{$keys['seats'][0]},{$keys['location'][0]}");

        $context = $this->page_context($course, [$group]);

        $items = array_column(array_column($context['menugroups'], 'items', 'id')['fields'], null, 'key');
        $this->assertTrue($items[$keys['room'][1]]['isnew']);
        $this->assertTrue($items[$keys['room'][1]]['checked']);
        $this->assertFalse($items[$keys['location'][1]]['isnew']);
        $this->assertFalse($items[$keys['location'][1]]['checked']);
        $this->assertSame(
            implode(',', [$keys['seats'][0], $keys['location'][0], $keys['room'][0]]),
            $context['knownids']
        );

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $html = $PAGE->get_renderer('core')->render_from_template('local_groupdist/bulkedit', $context);
        $this->assertSame(1, preg_match(
            '/<button[^>]*data-action="togglecol" data-colkey="' . $keys['room'][1] . '"[^>]*>.*?<\/button>/s',
            $html,
            $item
        ));
        $this->assertStringContainsString('aria-checked="true"', $item[0]);
        $this->assertStringContainsString('local-groupdist-menu-hint-new', $item[0]);
    }

    /**
     * The core cells of one group, by column key.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $group The group, re-read so its record is whole.
     * @return array Map key => cell context.
     */
    private function core_cells(\stdClass $course, \stdClass $group): array {
        global $DB;
        $record = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
        $row = bulkedit_page::build_rows(\core\context\course::instance($course->id), [$record])[0];
        return array_column(array_filter($row['cells'], fn(array $cell): bool => $cell['iscore']), null, 'key');
    }

    /**
     * F-14: the description excerpt is cut as plain text. shorten_text() reads
     * HTML, so a description holding "<...>" pairs (which content_to_text()
     * returns as text) passed its caps and gained a closing tag of its own.
     * Control: a short description is kept whole.
     *
     * @return void
     */
    public function test_the_description_excerpt_is_cut_as_plain_text(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $long = '<' . str_repeat('x', 900) . '> tail <b>';
        $group = $this->getDataGenerator()->create_group([
            'courseid' => $course->id,
            'description' => s($long),
            'descriptionformat' => FORMAT_HTML,
        ]);
        set_user_preference(bulkedit_columns::PREFERENCE, 'description;*');

        $cell = $this->core_cells($course, $group)['description'];
        $this->assertLessThanOrEqual(80, \core_text::strlen($cell['text']));
        $this->assertLessThanOrEqual(500, \core_text::strlen($cell['title']));
        $this->assertStringStartsWith('<xxx', $cell['text']);
        $this->assertStringNotContainsString('</', $cell['title']);

        $DB->set_field('groups', 'description', 'Short &amp; <span>plain</span>', ['id' => $group->id]);
        $cell = $this->core_cells($course, $group)['description'];
        $this->assertSame('Short & plain', $cell['text']);
        $this->assertSame('Short & plain', $cell['title']);
    }

    /**
     * Free seats is seats minus members, in the danger tone below zero; a group
     * with room left is not (control).
     *
     * @return void
     */
    public function test_free_seats_turn_negative_in_the_danger_tone(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $full = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $roomy = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        foreach ([$full, $roomy] as $group) {
            group_handler::create()->instance_form_save((object) [
                'id' => $group->id,
                'customfield_' . fields::SHORTNAME_SEATS => 2,
            ]);
        }
        for ($i = 0; $i < 3; $i++) {
            $user = $this->getDataGenerator()->create_and_enrol($course);
            $this->getDataGenerator()->create_group_member(['groupid' => $full->id, 'userid' => $user->id]);
        }

        $cell = $this->core_cells($course, $full)['freeseats'];
        $this->assertSame('-1', $cell['text']);
        $this->assertTrue($cell['isdanger']);
        $control = $this->core_cells($course, $roomy)['freeseats'];
        $this->assertSame('2', $control['text']);
        $this->assertFalse($control['isdanger']);
    }

    /**
     * Visibility, participation and group messaging editors start from the
     * recorded settings, and the
     * description is a one-line plain excerpt with the full text as its title.
     *
     * @return void
     */
    public function test_core_cells_read_the_recorded_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $talking = $this->getDataGenerator()->create_group([
            'courseid' => $course->id,
            'visibility' => GROUPS_VISIBILITY_MEMBERS,
            'participation' => 0,
            'enablemessaging' => 1,
            'description' => '<p>Room 4 &amp; lab</p><p>Second   floor</p>',
            'descriptionformat' => FORMAT_HTML,
        ]);
        $quiet = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'description' => '']);

        // Precondition: core recorded the conversation, so a Yes can only come from reading it.
        $this->assertNotFalse(\core_message\api::get_conversation_by_area(
            'core_group',
            'groups',
            (int) $talking->id,
            \core\context\course::instance($course->id)->id
        ));

        // An administrator edits the three in place, so the editors carry the recorded values.
        $cells = $this->core_cells($course, $talking);
        $this->assertTrue($cells['visibility']['isselectinput']);
        $this->assertSame((string) GROUPS_VISIBILITY_MEMBERS, $cells['visibility']['value']);
        $selected = array_values(array_filter($cells['visibility']['options'], fn(array $option): bool => $option['selected']));
        $this->assertSame(get_string('visibilitymembers', 'group'), $selected[0]['label']);
        $this->assertFalse($cells['participation']['checked']);
        $this->assertTrue($cells['messaging']['checked']);
        $this->assertSame('Room 4 & lab Second floor', $cells['description']['text']);
        $this->assertSame('Room 4 & lab Second floor', $cells['description']['title']);

        $control = $this->core_cells($course, $quiet);
        $this->assertSame((string) GROUPS_VISIBILITY_ALL, $control['visibility']['value']);
        $this->assertTrue($control['participation']['checked']);
        $this->assertFalse($control['messaging']['checked']);
        $this->assertSame('', $control['description']['text']);

        // A long description is an excerpt in the cell and a capped tooltip.
        $long = $this->getDataGenerator()->create_group([
            'courseid' => $course->id,
            'description' => str_repeat('word ', 400),
            'descriptionformat' => FORMAT_PLAIN,
        ]);
        $cell = $this->core_cells($course, $long)['description'];
        $this->assertLessThanOrEqual(80, \core_text::strlen($cell['text']));
        $this->assertLessThanOrEqual(500, \core_text::strlen($cell['title']));
        $this->assertGreaterThan(\core_text::strlen($cell['text']), \core_text::strlen($cell['title']));
        $this->assertTrue($control['picture']['ismuted']);
    }

    /**
     * Groupings are listed by plain name and escaped exactly once on the page.
     *
     * @return void
     */
    public function test_groupings_are_plain_and_escaped_once(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $alone = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $grouping = $this->getDataGenerator()->create_grouping(['courseid' => $course->id, 'name' => 'Morning & late']);
        $this->getDataGenerator()->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
        set_user_preference(bulkedit_columns::PREFERENCE, 'groupings;*');

        $cell = $this->core_cells($course, $group)['groupings'];
        $this->assertTrue($cell['islabels']);
        $this->assertSame([['name' => 'Morning & late']], $cell['labels']);
        $this->assertFalse($this->core_cells($course, $alone)['groupings']['islabels']);

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $renderer = $PAGE->get_renderer('core');
        $html = $this->render_page($renderer, $course, [$group, $alone]);
        $this->assertStringContainsString('>Morning &amp; late</span>', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * Once a group has members, visibility and participation are text with the
     * lock button, as core freezes them; an empty group's are editors (control).
     *
     * @return void
     */
    public function test_a_group_with_members_draws_locked_settings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $full = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'visibility' => GROUPS_VISIBILITY_MEMBERS]);
        $empty = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $user = $this->getDataGenerator()->create_and_enrol($course);
        $this->getDataGenerator()->create_group_member(['groupid' => $full->id, 'userid' => $user->id]);

        $cells = $this->core_cells($course, $full);
        foreach (['visibility', 'participation'] as $key) {
            $this->assertTrue($cells[$key]['islocked'], $key);
            $this->assertFalse($cells[$key]['iseditor'], $key);
            $this->assertSame($key, $cells[$key]['lockkind']);
            $this->assertSame('', $cells[$key]['field'], $key);
        }
        $this->assertSame(get_string('visibilitymembers', 'group'), $cells['visibility']['text']);
        $this->assertSame(get_string('yes'), $cells['participation']['text']);
        // The lock covers those two only.
        $this->assertTrue($cells['messaging']['iseditor']);

        $control = $this->core_cells($course, $empty);
        $this->assertTrue($control['visibility']['iseditor']);
        $this->assertSame('core_visibility', $control['visibility']['field']);
        $this->assertFalse($control['visibility']['islocked']);
    }

    /**
     * Under a visibility that hides the membership, participation and
     * messaging are drawn disabled and unavailable, as core's form hides them.
     *
     * @return void
     */
    public function test_a_hiding_visibility_disables_participation_and_messaging(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $hidden = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'visibility' => GROUPS_VISIBILITY_NONE]);
        $shown = $this->getDataGenerator()->create_group(['courseid' => $course->id]);

        $cells = $this->core_cells($course, $hidden);
        foreach (['participation', 'messaging'] as $key) {
            $this->assertTrue($cells[$key]['isunavailable'], $key);
            $this->assertTrue($cells[$key]['disabled'], $key);
        }
        $control = $this->core_cells($course, $shown);
        $this->assertFalse($control['participation']['disabled']);
        $this->assertFalse($control['messaging']['disabled']);
    }

    /**
     * The ID number is an editor only for a holder of
     * moodle/course:changeidnumber, and messaging only where core offers it.
     *
     * @return void
     */
    public function test_the_idnumber_and_messaging_editors_follow_core(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'idnumber' => 'G-7']);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $record = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);

        $row = bulkedit_page::build_rows($context, [$record])[0];
        $this->assertTrue($row['idcell']['istextinput']);
        $this->assertSame('G-7', $row['idcell']['value']);
        $this->assertSame('core_idnumber', $row['idcell']['field']);

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:changeidnumber', CAP_PROHIBIT, $roleid, $context->id, true);
        $row = bulkedit_page::build_rows($context, [$record])[0];
        $this->assertFalse($row['idcell']['iseditor']);
        $this->assertSame('G-7', $row['idcell']['text']);
        $this->assertSame('', $row['idcell']['field']);
        // Control: the name stays editable without that capability.
        $this->assertTrue($row['nameeditable']);
        $this->assertSame($group->name, $row['rawname']);
    }

    /**
     * The enrolment key reaches the page only while its column is shown.
     *
     * @return void
     */
    public function test_the_enrolment_key_is_in_the_page_only_while_shown(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $key = 'Secret-Key-91!';
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'enrolmentkey' => $key]);
        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $renderer = $PAGE->get_renderer('core');
        $render = function () use ($course, $group, $renderer): string {
            return $this->render_page($renderer, $course, [$group]);
        };

        set_user_preference(bulkedit_columns::PREFERENCE, 'name,members;*');
        $html = $render();
        $this->assertStringNotContainsString($key, $html);
        $this->assertStringContainsString('data-loadedkeys=""', $html);

        // Control: with the column shown, the key is the editor's value.
        set_user_preference(bulkedit_columns::PREFERENCE, 'name,members,enrolmentkey;*');
        $html = $render();
        $this->assertStringContainsString('value="' . $key . '"', $html);
        $this->assertStringContainsString('type="password"', $html);
    }

    /**
     * A password-type text field is in the rendered page only while its column
     * is shown, as the enrolment key is: hidden, its cell is no editor and
     * carries no value, and "Set a value..." marks it as needing the column.
     * Shown, the page holds it as a password editor (control).
     *
     * Changes that must make it fail: filling the cell whatever the stored
     * choice, or drawing a withheld cell as an editor (the save would then
     * read its empty value as a change).
     *
     * @return void
     */
    public function test_a_password_field_is_in_the_page_only_while_shown(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $pin = $this->create_group_field('text', 'pin', ['ispassword' => 1, 'maxlength' => 255]);
        group_handler::create()->instance_form_save((object) ['id' => $group->id, 'customfield_pin' => 'Pin-Secret-73']);
        $pinkey = bulkedit_columns::field_key((int) $pin->get('id'));
        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $renderer = $PAGE->get_renderer('core');

        $cell = function (string $html): string {
            $this->assertSame(1, preg_match('/<td data-colkey="cf\d+" data-shortname="pin"[^>]*>/', $html, $match));
            return $match[0];
        };

        set_user_preference(bulkedit_columns::PREFERENCE, 'name,members;*');
        $html = $this->render_page($renderer, $course, [$group]);
        $this->assertStringNotContainsString('Pin-Secret-73', $html);
        $this->assertStringNotContainsString('data-field=', $cell($html));
        $this->assertStringContainsString('data-loadedkeys=""', $html);
        $this->assertMatchesRegularExpression(
            '/<option value="cf_pin" data-colkey="' . $pinkey . '" data-secret="1">/',
            $html
        );

        // Control: with the column shown, the password is the editor's value.
        set_user_preference(bulkedit_columns::PREFERENCE, 'name,members,' . $pinkey . ';*');
        $html = $this->render_page($renderer, $course, [$group]);
        $this->assertStringContainsString('value="Pin-Secret-73"', $html);
        $this->assertStringContainsString('data-field="cf_pin"', $cell($html));
        $this->assertStringContainsString('data-loadedkeys="' . $pinkey . '"', $html);
    }

    /**
     * The shell lists the selection in natural name order and carries no row:
     * the rows, the keys among them, come from the web service.
     *
     * Changes that must make it fail: sorting the groups with strcmp().
     *
     * @return void
     */
    public function test_the_shell_orders_the_selection_naturally_and_holds_no_row(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ten = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Group 10']);
        $two = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Group 2']);
        $one = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Group 1']);
        set_user_preference(bulkedit_columns::PREFERENCE, 'name,members,enrolmentkey;*');

        $context = (new bulkedit_page($course, [$ten, $two, $one]))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(implode(',', [$one->id, $two->id, $ten->id]), $context['selectedids']);
        $this->assertSame(3, $context['selectedcount']);
        $this->assertSame(3, $context['allcount']);
        $this->assertSame('selected', $context['scope']);

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $html = $PAGE->get_renderer('core')->render_from_template('local_groupdist/bulkedit', $context);
        $this->assertStringNotContainsString('<tr data-groupid', $html);
        // Control: the rows the client draws carry them, in the same order.
        $rows = $this->rows($course, [$ten, $two, $one]);
        $this->assertSame([(int) $one->id, (int) $two->id, (int) $ten->id], array_column($rows, 'groupid'));
    }

    /**
     * A course without groupings has no Groupings facet: its "No grouping"
     * would hold every group and its search would find nothing. The first
     * grouping brings the facet back.
     *
     * @return void
     */
    public function test_no_groupings_facet_without_a_grouping(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);

        $keys = array_column($this->page_context($course, [$group])['facets'], 'key');
        $this->assertNotContains('grouping', $keys);
        $this->assertContains('picture', $keys);

        $this->getDataGenerator()->create_grouping(['courseid' => $course->id]);
        $this->assertContains('grouping', array_column($this->page_context($course, [$group])['facets'], 'key'));
    }

    /**
     * The Filters panel offers the facets of the brief, the groupings by
     * plain name escaped once, and every custom select and check box field;
     * the headings say which columns sort, never a secret or an image.
     *
     * @return void
     */
    public function test_the_shell_offers_the_facets_and_the_sortable_headings(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_grouping(['courseid' => $course->id, 'name' => 'A & B']);
        $keys = $this->three_fields();
        $shift = bulkedit_columns::field_key((int) $this->create_group_field('select', 'shift', [
            'options' => "Morning\nEvening",
        ])->get('id'));
        $lab = bulkedit_columns::field_key((int) $this->create_group_field('checkbox', 'lab')->get('id'));

        $context = $this->page_context($course, [$group]);
        $facets = array_column($context['facets'], null, 'key');
        $this->assertSame(
            ['seats', 'capacity', 'members', 'visibility', 'grouping', 'picture', 'changes'],
            array_slice(array_keys($facets), 0, 7)
        );
        $this->assertContains('A & B', array_column($facets['grouping']['options'], 'label'));
        $this->assertTrue($facets['visibility']['multi']);
        // Groupings are searched however few they are; a short facet is a row of chips.
        $this->assertCount(3, $facets['grouping']['options']);
        $this->assertTrue($facets['grouping']['searchable']);
        $this->assertFalse($facets['members']['searchable']);
        $this->assertSame(['', '0', '1', '2'], array_column($facets[$shift]['options'], 'value'));
        $this->assertSame(['', '1', '0'], array_column($facets[$lab]['options'], 'value'));
        // A text field is no facet.
        $this->assertArrayNotHasKey($keys['room'][1], $facets);
        $sortable = array_column($context['headings'], 'sortable', 'key');
        foreach (['description', 'picture', 'enrolmentkey'] as $key) {
            $this->assertFalse($sortable[$key], $key);
        }
        foreach (['visibility', 'groupings', 'freeseats', $keys['seats'][1]] as $key) {
            $this->assertTrue($sortable[$key], $key);
        }

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $html = $PAGE->get_renderer('core')->render_from_template('local_groupdist/bulkedit', $context);
        $this->assertStringContainsString('data-region="optionlabel">A &amp; B</span>', $html);
        // Columns draws the columns glyph, not the table icon of a View button (D186).
        $this->assertMatchesRegularExpression('~id="local-groupdist-columnsbutton".*?fa-table-columns~s', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringContainsString('data-region="facetsearch"', $html);
    }

    /**
     * "Set a value..." offers exactly the columns this user edits in place, in
     * the catalogue's order and by the save's field names, so the dialog and
     * the table cannot disagree; the enrolment key is marked as an editor only
     * while the page holds the keys. Each row's box is named after its group,
     * plain in the row and escaped once on the page.
     *
     * Changes that must make it fail: offering a read-only column; offering
     * the ID number without moodle/course:changeidnumber; a label escaped twice.
     *
     * @return void
     */
    public function test_set_a_value_offers_the_columns_edited_in_place(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Ana & Bruno']);
        $keys = $this->three_fields();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $offered = fn(): array => array_column($this->page_context($course, [$group])['bulkfields'], 'field', 'key');
        $editable = fn(): array => array_column(array_filter(
            bulkedit_columns::catalogue($context),
            fn(array $column): bool => $column['editable']
        ), 'key');

        $fields = $offered();
        $this->assertSame($editable(), array_keys($fields));
        $this->assertSame('core_idnumber', $fields['idnumber']);
        $this->assertSame('core_name', $fields['name']);
        $this->assertSame('cf_' . fields::SHORTNAME_SEATS, $fields[$keys['seats'][1]]);
        $this->assertArrayNotHasKey('members', $fields);
        $this->assertArrayNotHasKey('freeseats', $fields);

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:changeidnumber', CAP_PROHIBIT, $roleid, $context->id, true);
        $fields = $offered();
        $this->assertArrayNotHasKey('idnumber', $fields);
        // Control: the name is still offered, and the list still follows the catalogue.
        $this->assertArrayHasKey('name', $fields);
        $this->assertSame($editable(), array_keys($fields));

        $this->assertSame('Select Ana & Bruno', $this->rows($course, [$group])[0]['selectlabel']);
        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context($context);
        $html = $this->render_page($PAGE->get_renderer('core'), $course, [$group]);
        $this->assertStringContainsString('<span class="visually-hidden">Select Ana &amp; Bruno</span>', $html);
        $this->assertMatchesRegularExpression(
            '/<option value="core_enrolmentkey" data-colkey="enrolmentkey" data-secret="1">/',
            $html
        );
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * The shell gives every heading's width: the stored one where the user
     * gave one, else the default, with each column's default and minimum; the
     * row action keeps its width and carries no minimum. "Reset column widths"
     * is disabled with nothing stored and offered once a width is (control).
     * The rendered page escapes the widths and each handle's name once.
     *
     * Changes that must make it fail: reading the stored widths without the
     * catalogue or without each column's minimum, ignoring them, or a reset
     * offered with nothing to reset.
     *
     * @return void
     */
    public function test_the_shell_carries_the_widths_and_the_reset(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        // Renamed before any other field is created: the field generator leaves the handler's fields cached.
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        $seats = fields::get_seats_field();
        $seats->set('name', 'Vagas & Lugares');
        $seats->save();
        fields::reset_field_cache();
        $keys = $this->three_fields();
        $room = $keys['room'][1];

        $before = $this->page_context($course, [$group]);
        $this->assertTrue($before['resetwidthsdisabled']);
        $widths = json_decode($before['widths'], true);
        $this->assertSame(['width' => 280, 'default' => 280, 'min' => 200], $widths['group']);
        $this->assertSame(['width' => 110, 'default' => 110], $widths['actions']);

        // A stored value naming no column of the catalogue leaves nothing to reset.
        set_user_preference(bulkedit_widths::PREFERENCE, 'cf999999:200,nosuch:300');
        $forged = $this->page_context($course, [$group]);
        $this->assertTrue($forged['resetwidthsdisabled']);
        $this->assertSame($before['widths'], $forged['widths']);

        set_user_preference(bulkedit_widths::PREFERENCE, "group:90,{$room}:333,cf999999:200");
        $after = $this->page_context($course, [$group]);
        $this->assertFalse($after['resetwidthsdisabled']);
        $widths = json_decode($after['widths'], true);
        $this->assertSame(['width' => 200, 'default' => 280, 'min' => 200], $widths['group']);
        $this->assertSame(['width' => 333, 'default' => 200, 'min' => 80], $widths[$room]);
        $this->assertSame(['width' => 160, 'default' => 160, 'min' => 80], $widths['idnumber']);
        $this->assertArrayNotHasKey('cf999999', $widths);
        $this->assertArrayNotHasKey('name', $widths);
        // Every heading the shell draws has a width, and nothing else does.
        $this->assertEqualsCanonicalizing(
            array_merge(['group', 'idnumber', 'members', 'actions'], array_column($after['headings'], 'key')),
            array_keys($widths)
        );

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $html = $PAGE->get_renderer('core')->render_from_template('local_groupdist/bulkedit', $after);
        $this->assertStringContainsString('data-widths="' . s($after['widths']) . '"', $html);
        $labels = array_column($after['headings'], 'resizelabel', 'key');
        $this->assertSame('Resize the Vagas & Lugares column', $labels[$keys['seats'][1]]);
        $this->assertStringContainsString('aria-label="Resize the Vagas &amp; Lugares column"', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringContainsString('aria-label="Resize the Group column"', $html);
        $this->assertMatchesRegularExpression('/data-action="resetwidths"\s+aria-disabled="false"/', $html);
    }
}
