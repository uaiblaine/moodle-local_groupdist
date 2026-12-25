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

namespace local_groupdist\form;

/**
 * Group settings modal tests: parity with core's group edit form.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\form\group_settings_form
 */
final class group_settings_form_test extends \advanced_testcase {
    /** @var array Every element core's group_form.php offers for an existing group. */
    private const CORE_ELEMENTS = [
        'name',
        'idnumber',
        'description_editor',
        'enrolmentkey',
        'visibility',
        'participation',
        'currentpicture',
        'deletepicture',
        'imagefile',
    ];

    /**
     * Build the modal form for one group, as the web service does.
     *
     * @param int $groupid The group id.
     * @param array $submitted Extra submitted values; when non-empty the form
     *   is built as a submission rather than a fresh render.
     * @return group_settings_form The form.
     */
    private function make_form(int $groupid, array $submitted = []): group_settings_form {
        $data = ['groupid' => $groupid] + $submitted;
        if ($submitted) {
            // The confirm_sesskey() call reads the superglobal, never the ajax payload.
            $_POST['sesskey'] = sesskey();
            $data['sesskey'] = sesskey();
            $data['_qf__local_groupdist_form_group_settings_form'] = 1;
        }
        return new group_settings_form(null, null, 'post', '', [], true, $data, true);
    }

    /**
     * The form's inner MoodleQuickForm.
     *
     * @param group_settings_form $form The form.
     * @return \MoodleQuickForm The quickform instance.
     */
    private function mform(group_settings_form $form): \MoodleQuickForm {
        $property = new \ReflectionProperty(\moodleform::class, '_form');
        return $property->getValue($form);
    }

    /**
     * A course with one group and an admin session.
     *
     * @return array [course, group].
     */
    private function setup_course(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        return [$course, $group];
    }

    /**
     * Every element of core's group edit form is offered by the modal.
     *
     * @return void
     */
    public function test_definition_covers_every_core_element(): void {
        [, $group] = $this->setup_course();
        $mform = $this->mform($this->make_form((int) $group->id));

        foreach (self::CORE_ELEMENTS as $name) {
            $this->assertTrue($mform->elementExists($name), "Element '$name' is missing from the modal.");
        }
    }

    /**
     * The visibility menu offers core's four values, not a subset.
     *
     * @return void
     */
    public function test_visibility_offers_every_core_value(): void {
        [, $group] = $this->setup_course();
        $mform = $this->mform($this->make_form((int) $group->id));

        $options = $mform->getElement('visibility')->_options;
        $values = array_map(static function ($option) {
            return (int) $option['attr']['value'];
        }, $options);
        $expected = [
            GROUPS_VISIBILITY_ALL,
            GROUPS_VISIBILITY_MEMBERS,
            GROUPS_VISIBILITY_OWN,
            GROUPS_VISIBILITY_NONE,
        ];
        $this->assertSame($expected, $values);
    }

    /**
     * An empty group's visibility and participation stay editable.
     *
     * @return void
     */
    public function test_visibility_editable_while_the_group_is_empty(): void {
        [, $group] = $this->setup_course();
        $form = $this->make_form((int) $group->id);
        $form->definition_after_data();
        $mform = $this->mform($form);

        $this->assertFalse($mform->getElement('visibility')->isFrozen());
        $this->assertFalse($mform->getElement('participation')->isFrozen());
    }

    /**
     * Core forbids changing either one once the group has members, and the
     * modal must honour that. The empty-group case above is the control: if
     * the freeze were unconditional both tests could not pass together.
     *
     * @return void
     */
    public function test_visibility_frozen_once_the_group_has_members(): void {
        [$course, $group] = $this->setup_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        groups_add_member($group->id, $user->id);

        $form = $this->make_form((int) $group->id);
        $form->definition_after_data();
        $mform = $this->mform($form);

        $this->assertTrue($mform->getElement('visibility')->isFrozen());
        $this->assertTrue($mform->getElement('participation')->isFrozen());
    }

    /**
     * The lock buttons of the two frozen settings, by element name.
     *
     * @param \MoodleQuickForm $mform The form.
     * @return array Element name => how many elements carry it.
     */
    private function lock_elements(\MoodleQuickForm $mform): array {
        $names = array_map(fn($element): string => (string) $element->getName(), $mform->_elements);
        return array_intersect_key(array_count_values($names), array_flip(['visibilitylock', 'participationlock']));
    }

    /**
     * What the form prints for one element: the row core's renderer builds around it, so a lock
     * that is not in the element's own row is not in this string.
     *
     * @param \moodleform $form The form.
     * @param string $name The element name.
     * @return string The element's row HTML.
     */
    private function row_html(\moodleform $form, string $name): string {
        // The modal's own order: the stored values first, then the render, which finalises the definition.
        $form->set_data_for_dynamic_submission();
        $html = $form->render();
        // A row starts at its "mb-3 row" container and holds its own control, found by the control's name.
        foreach (explode('<div class="mb-3 row', $html) as $chunk) {
            if (str_contains($chunk, ' name="' . $name . '"')) {
                return $chunk;
            }
        }
        $this->fail('The row of ' . $name . ' is not printed.');
    }

    /**
     * A frozen visibility and participation each carry the table's lock
     * button, in the frozen setting's own form row beside its value, and only
     * while frozen: the same group read again after its last member leaves
     * has neither. No row of its own is added for a lock.
     *
     * @return void
     */
    public function test_lock_buttons_only_while_the_settings_are_frozen(): void {
        [$course, $group] = $this->setup_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        groups_add_member($group->id, $user->id);

        $form = $this->make_form((int) $group->id);
        $visibility = $this->row_html($form, 'visibility');
        $this->assertSame([], $this->lock_elements($this->mform($form)), 'A lock has no row of its own.');
        $this->assertStringContainsString('data-action="explainlock"', $visibility);
        $this->assertStringContainsString('data-lockkind="visibility"', $visibility);
        $this->assertStringNotContainsString('data-lockkind="participation"', $visibility);
        $this->assertStringContainsString('data-groupid="' . $group->id . '"', $visibility);
        $this->assertStringContainsString('data-members="1"', $visibility);
        // After the value text, and the frozen value still posts as the frozen select did.
        $valuetext = get_string('visibilityall', 'group');
        $this->assertGreaterThan(strpos($visibility, $valuetext), strpos($visibility, 'data-action="explainlock"'));
        $this->assertStringContainsString('type="hidden" name="visibility" value="' . GROUPS_VISIBILITY_ALL . '"', $visibility);

        $participation = $this->row_html($form, 'participation');
        $this->assertStringContainsString('data-lockkind="participation"', $participation);
        $this->assertStringNotContainsString('data-lockkind="visibility"', $participation);
        // Not inside the element that carries the checkbox's text (its label, or its description where core
        // prints one): the lock's name would become part of the setting's own name.
        $text = '~<(label) for="id_participation[^"]*">(.*?)</label>|<(span) id="id_participation[^"]*_description">(.*?)</span>~s';
        $this->assertSame(1, preg_match($text, $participation, $found));
        $printed = $found[2] . ($found[4] ?? '');
        $this->assertStringContainsString(get_string('participation', 'group'), $printed);
        $this->assertStringNotContainsString('explainlock', $printed);

        groups_remove_member($group->id, $user->id);
        $form = $this->make_form((int) $group->id);
        $this->assertStringNotContainsString('explainlock', $this->row_html($form, 'visibility'));
        $this->assertFalse($this->mform($form)->getElement('visibility')->isFrozen());
        $this->assertStringNotContainsString('explainlock', $this->row_html($form, 'participation'));
    }

    /**
     * The lock button is named after its setting and its group, the name plain
     * in the string and escaped once by the template, as the table's lock is:
     * an ampersand shows the difference, and formatstringstriptags off keeps
     * format_string() from doing the escaping for us.
     *
     * @return void
     */
    public function test_lock_button_names_the_group_escaped_once(): void {
        [$course] = $this->setup_course();
        set_config('formatstringstriptags', 0);
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Ana & Bruno']);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        groups_add_member($group->id, $user->id);

        $form = $this->make_form((int) $group->id);

        $visibility = $this->row_html($form, 'visibility');
        $label = get_string('lockbuttonvisibility', 'local_groupdist', 'Ana & Bruno');
        $this->assertStringContainsString('aria-label="' . s($label) . '"', $visibility);
        $this->assertStringContainsString('data-groupname="Ana &amp; Bruno"', $visibility);
        $this->assertStringNotContainsString('&amp;amp;', $visibility);
        $label = get_string('lockbuttonparticipation', 'local_groupdist', 'Ana & Bruno');
        $this->assertStringContainsString('aria-label="' . s($label) . '"', $this->row_html($form, 'participation'));
    }

    /**
     * Without a picture there is nothing to delete, so core drops the
     * checkbox and says so in the static row.
     *
     * @return void
     */
    public function test_delete_picture_row_disappears_without_a_picture(): void {
        [, $group] = $this->setup_course();
        $form = $this->make_form((int) $group->id);
        $form->definition_after_data();
        $mform = $this->mform($form);

        $this->assertFalse($mform->elementExists('deletepicture'));
        $this->assertStringContainsString(get_string('none'), $mform->getElement('currentpicture')->toHtml());
    }

    /**
     * A picture is shown, and shown without a link — following one from
     * inside the modal would discard the unsaved form.
     *
     * @return void
     */
    public function test_current_picture_is_rendered_unlinked(): void {
        global $DB;
        [$course, $group] = $this->setup_course();
        $this->make_group_picture($course, $group);

        $form = $this->make_form((int) $group->id);
        $form->definition_after_data();
        $mform = $this->mform($form);

        $picture = $mform->getElement('currentpicture')->toHtml();
        $this->assertStringContainsString('local-groupdist-curpic', $picture);
        $this->assertStringNotContainsString('<a ', $picture);
        $this->assertTrue($mform->elementExists('deletepicture'));
        $this->assertGreaterThan(0, (int) $DB->get_field('groups', 'picture', ['id' => $group->id]));
    }

    /**
     * With formatstringstriptags off the picture's alt and title still carry
     * the group name escaped exactly once: the template's double stash does
     * the escaping, so the name reaches it plain
     * ({@see \local_groupdist\local\plaintext::format()}).
     *
     * @return void
     */
    public function test_current_picture_names_the_group_once_with_formatstringstriptags_off(): void {
        [$course] = $this->setup_course();
        set_config('formatstringstriptags', 0);

        foreach (['Ana & Bruno' => 'Ana &amp; Bruno', 'Turma <3 anos' => 'Turma &lt; 3 anos'] as $name => $attribute) {
            $group = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => $name]);
            $this->make_group_picture($course, $group);

            $form = $this->make_form((int) $group->id);
            $form->definition_after_data();
            $picture = $this->mform($form)->getElement('currentpicture')->toHtml();

            $this->assertStringContainsString('alt="' . $attribute . '"', $picture);
            $this->assertStringContainsString('title="' . $attribute . '"', $picture);
        }
    }

    /**
     * Give a group a picture, the way groups_update_group_icon() does.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $group The group.
     * @return void
     */
    private function make_group_picture(\stdClass $course, \stdClass $group): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gdlib.php');
        $context = \core\context\course::instance($course->id);
        $source = $CFG->dirroot . '/lib/tests/fixtures/gd-logo.png';
        $rev = process_new_icon($context, 'group', 'icon', $group->id, $source);
        $DB->set_field('groups', 'picture', $rev, ['id' => $group->id]);
        $group->picture = $rev;
    }

    /**
     * An enrolment key already used by another group in the course is
     * rejected, as it is on core's own form.
     *
     * @return void
     */
    public function test_duplicate_enrolment_key_is_rejected(): void {
        global $CFG;
        [$course, $group] = $this->setup_course();
        // Isolate uniqueness from the key policy, which is on by default.
        $CFG->groupenrolmentkeypolicy = 0;
        $this->getDataGenerator()->create_group(['courseid' => $course->id, 'enrolmentkey' => 'sharedkey']);

        $form = $this->make_form((int) $group->id);
        $errors = $form->validation(['name' => $group->name, 'enrolmentkey' => 'sharedkey'], []);

        $this->assertArrayHasKey('enrolmentkey', $errors);
        $this->assertSame(get_string('enrolmentkeyalreadyinuse', 'group'), $errors['enrolmentkey']);
    }

    /**
     * The group's own key is not a duplicate of itself.
     *
     * @return void
     */
    public function test_unchanged_enrolment_key_is_accepted(): void {
        global $DB;
        [, $group] = $this->setup_course();
        $DB->set_field('groups', 'enrolmentkey', 'ownkey', ['id' => $group->id]);

        $form = $this->make_form((int) $group->id);
        $errors = $form->validation(['name' => $group->name, 'enrolmentkey' => 'ownkey'], []);

        $this->assertArrayNotHasKey('enrolmentkey', $errors);
    }

    /**
     * The column is 50 characters wide; a longer key must come back as a
     * field error rather than a DML failure.
     *
     * @return void
     */
    public function test_overlong_enrolment_key_is_rejected(): void {
        [, $group] = $this->setup_course();
        // Policy-compliant, so only the length guard can be what rejects it.
        $long = 'Str0ng!' . str_repeat('a', group_settings_form::ENROLMENTKEY_MAXLENGTH - 6);
        $this->assertSame(group_settings_form::ENROLMENTKEY_MAXLENGTH + 1, \core_text::strlen($long));

        $form = $this->make_form((int) $group->id);
        $errors = $form->validation(['name' => $group->name, 'enrolmentkey' => $long], []);

        $expected = get_string('maximumchars', '', group_settings_form::ENROLMENTKEY_MAXLENGTH);
        $this->assertSame($expected, $errors['enrolmentkey'] ?? '');
    }

    /**
     * With the site policy on, a weak new key is rejected.
     *
     * @return void
     */
    public function test_enrolment_key_policy_is_enforced(): void {
        global $CFG;
        [, $group] = $this->setup_course();
        $CFG->groupenrolmentkeypolicy = 1;
        $CFG->minpasswordlength = 8;
        $CFG->minpassworddigits = 1;
        $CFG->minpasswordlower = 1;
        $CFG->minpasswordupper = 1;
        $CFG->minpasswordnonalphanum = 1;

        $form = $this->make_form((int) $group->id);
        $errors = $form->validation(['name' => $group->name, 'enrolmentkey' => 'abc'], []);
        $this->assertArrayHasKey('enrolmentkey', $errors);

        $strong = $form->validation(['name' => $group->name, 'enrolmentkey' => 'Str0ng!key'], []);
        $this->assertArrayNotHasKey('enrolmentkey', $strong);
    }

    /**
     * An ID number already used in the course is rejected.
     *
     * @return void
     */
    public function test_duplicate_idnumber_is_rejected(): void {
        [$course, $group] = $this->setup_course();
        $this->getDataGenerator()->create_group(['courseid' => $course->id, 'idnumber' => 'TAKEN']);

        $form = $this->make_form((int) $group->id);
        $errors = $form->validation(['name' => $group->name, 'idnumber' => 'TAKEN'], []);

        $this->assertArrayHasKey('idnumber', $errors);
    }

    /**
     * The new fields really reach the database through the modal's own save
     * path, and the refreshed row context comes back with them applied.
     *
     * @return void
     */
    public function test_submission_saves_the_new_fields(): void {
        global $DB;
        [, $group] = $this->setup_course();

        $form = $this->make_form((int) $group->id, [
            'name' => 'Renamed group',
            'idnumber' => 'NEWID',
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'enrolmentkey' => 'Str0ng!key',
            'visibility' => GROUPS_VISIBILITY_MEMBERS,
            'participation' => 0,
        ]);
        $valid = $form->is_validated();
        $this->assertTrue($valid, 'Did not validate: ' . json_encode($this->mform($form)->_errors));
        $row = $form->process_dynamic_submission();

        $saved = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
        $this->assertSame('Renamed group', $saved->name);
        $this->assertSame('NEWID', $saved->idnumber);
        $this->assertSame('Str0ng!key', $saved->enrolmentkey);
        $this->assertEquals(GROUPS_VISIBILITY_MEMBERS, $saved->visibility);
        $this->assertEquals(0, $saved->participation);
        $this->assertSame('Renamed group', $row['name']);
    }

    /**
     * The row the modal returns carries the enrolment key only while the user
     * shows its column, as the page does.
     *
     * @return void
     */
    public function test_the_returned_row_carries_the_key_only_while_shown(): void {
        [, $group] = $this->setup_course();
        $submitted = [
            'name' => $group->name,
            'idnumber' => '',
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'enrolmentkey' => 'Str0ng!key',
            'visibility' => GROUPS_VISIBILITY_ALL,
            'participation' => 1,
        ];
        $key = function (array $row): ?array {
            $cells = array_column(array_filter($row['cells'], fn(array $cell): bool => $cell['iscore']), null, 'key');
            return $cells['enrolmentkey'] ?? null;
        };

        set_user_preference(\local_groupdist\local\bulkedit_columns::PREFERENCE, 'members;*');
        $form = $this->make_form((int) $group->id, $submitted);
        $this->assertTrue($form->is_validated(), 'Did not validate: ' . json_encode($this->mform($form)->_errors));
        $row = $form->process_dynamic_submission();
        $this->assertStringNotContainsString('Str0ng!key', json_encode($row));

        // Control: with the column shown the key is the editor's value.
        set_user_preference(\local_groupdist\local\bulkedit_columns::PREFERENCE, 'members,enrolmentkey;*');
        $form = $this->make_form((int) $group->id, $submitted);
        $this->assertTrue($form->is_validated());
        $this->assertSame('Str0ng!key', $key($form->process_dynamic_submission())['value']);
    }

    /**
     * The row the modal returns carries a password field's value only while
     * the user shows its column, as the page does.
     *
     * @return void
     */
    public function test_the_returned_row_carries_a_password_only_while_shown(): void {
        [, $group] = $this->setup_course();
        $cfgenerator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $cfgenerator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        $pin = $cfgenerator->create_field([
            'categoryid' => $category->get('id'),
            'type' => 'text',
            'shortname' => 'pin',
            'configdata' => ['ispassword' => 1, 'maxlength' => 255],
        ]);
        $pinkey = \local_groupdist\local\bulkedit_columns::field_key((int) $pin->get('id'));
        $submitted = [
            'name' => $group->name,
            'idnumber' => '',
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'visibility' => GROUPS_VISIBILITY_ALL,
            'participation' => 1,
            'customfield_pin' => 'Pin-Secret-73',
        ];
        $cell = function (array $row) use ($pinkey): array {
            return array_column($row['cells'], null, 'key')[$pinkey];
        };

        set_user_preference(\local_groupdist\local\bulkedit_columns::PREFERENCE, 'members;*');
        $form = $this->make_form((int) $group->id, $submitted);
        $this->assertTrue($form->is_validated(), 'Did not validate: ' . json_encode($this->mform($form)->_errors));
        $row = $form->process_dynamic_submission();
        $this->assertStringNotContainsString('Pin-Secret-73', json_encode($row));
        $this->assertTrue($cell($row)['withheld']);

        // Control: with the column shown the password is the editor's value.
        set_user_preference(\local_groupdist\local\bulkedit_columns::PREFERENCE, 'members,' . $pinkey . ';*');
        $form = $this->make_form((int) $group->id, $submitted);
        $this->assertTrue($form->is_validated());
        $this->assertSame('Pin-Secret-73', $cell($form->process_dynamic_submission())['value']);
    }

    /**
     * Opening the modal and saving it untouched must change nothing: an element
     * that renders empty where the record holds a value would wipe that value
     * on the next save.
     *
     * @return void
     */
    public function test_an_untouched_save_changes_nothing(): void {
        global $DB;
        [$course, $group] = $this->setup_course();
        $DB->update_record('groups', (object) [
            'id' => $group->id,
            'idnumber' => 'KEEPME',
            'enrolmentkey' => 'K33p!thiskey',
            'visibility' => GROUPS_VISIBILITY_MEMBERS,
            'participation' => 0,
        ]);
        $this->make_group_picture($course, $group);
        $before = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);

        $form = $this->make_form((int) $group->id);
        $form->set_data_for_dynamic_submission();
        // What the rendered form would post, including the late definition.
        $form->definition_after_data();
        $submitted = $this->mform($form)->exportValues();

        $resubmit = $this->make_form((int) $group->id, $submitted);
        $this->assertTrue($resubmit->is_validated(), 'Did not validate: ' . json_encode($this->mform($resubmit)->_errors));
        $resubmit->process_dynamic_submission();

        $after = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
        unset($before->timemodified, $after->timemodified);
        $this->assertEquals($before, $after, 'An untouched save changed the group record.');
    }

    /**
     * The picture really saves through the modal. The filepicker posts a draft
     * item id rather than a file, and groups_update_group_icon() reads it back
     * out of the draft area through moodleform::save_temp_file().
     *
     * @return void
     */
    public function test_submission_saves_a_new_picture(): void {
        global $CFG, $DB, $USER;
        [, $group] = $this->setup_course();
        $this->assertEquals(0, (int) $DB->get_field('groups', 'picture', ['id' => $group->id]));

        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname([
            'contextid' => \core\context\user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'logo.png',
        ], $CFG->dirroot . '/lib/tests/fixtures/gd-logo.png');

        $form = $this->make_form((int) $group->id, [
            'name' => $group->name,
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'imagefile' => $draftid,
        ]);
        $this->assertTrue($form->is_validated(), 'Did not validate: ' . json_encode($this->mform($form)->_errors));
        $row = $form->process_dynamic_submission();

        $this->assertGreaterThan(0, (int) $DB->get_field('groups', 'picture', ['id' => $group->id]));
        $this->assertNotSame('', $row['pictureurl'], 'The refreshed row must carry the new picture.');
    }

    /**
     * A file process_new_icon() cannot decode is a field error, not the
     * silent deletion of the existing picture that reaching
     * groups_update_group_icon() would cause.
     *
     * svg, svgz and webp are in core's 'web_image' file type group (webp is in
     * 'optimised_image' too), so an allowlist naming a group would accept them,
     * yet process_new_icon() decodes only GIF, JPEG and PNG. The text file
     * renamed to .png proves the check reads the content rather than the name.
     *
     * @dataProvider undecodable_picture_provider
     * @param string $filename The uploaded name.
     * @param string $content The uploaded bytes.
     * @return void
     */
    public function test_an_undecodable_picture_is_rejected(string $filename, string $content): void {
        global $DB, $USER;
        [$course, $group] = $this->setup_course();
        $this->make_group_picture($course, $group);
        $before = (int) $DB->get_field('groups', 'picture', ['id' => $group->id]);
        $this->assertGreaterThan(0, $before);

        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \core\context\user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);

        $form = $this->make_form((int) $group->id, [
            'name' => $group->name,
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'imagefile' => $draftid,
        ]);

        $this->assertFalse($form->is_validated(), "$filename was accepted.");
        $this->assertArrayHasKey('imagefile', $this->mform($form)->_errors);
        $this->assertSame($before, (int) $DB->get_field('groups', 'picture', ['id' => $group->id]));
    }

    /**
     * Uploads that must never reach process_new_icon().
     *
     * @return array Cases of [filename, content].
     */
    public static function undecodable_picture_provider(): array {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"><rect width="8" height="8"/></svg>';
        return [
            'svg' => ['pic.svg', $svg],
            'svgz' => ['pic.svgz', (string) gzencode($svg)],
            'webp' => ['pic.webp', 'RIFF....WEBPVP8 '],
            'text renamed to png' => ['pic.png', 'not an image at all'],
            'plain text' => ['notes.txt', 'not an image'],
        ];
    }

    /**
     * Ticking "delete" removes the picture.
     *
     * @return void
     */
    public function test_submission_deletes_the_picture(): void {
        global $DB;
        [$course, $group] = $this->setup_course();
        $this->make_group_picture($course, $group);
        $this->assertGreaterThan(0, (int) $DB->get_field('groups', 'picture', ['id' => $group->id]));

        $form = $this->make_form((int) $group->id, [
            'name' => $group->name,
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'deletepicture' => 1,
        ]);
        $this->assertTrue($form->is_validated(), 'Did not validate: ' . json_encode($this->mform($form)->_errors));
        $row = $form->process_dynamic_submission();

        $this->assertEquals(0, (int) $DB->get_field('groups', 'picture', ['id' => $group->id]));
        $this->assertSame('', $row['pictureurl']);
    }

    /**
     * Group custom fields save through the instance_form_save() call inside
     * groups_update_group(); the modal makes no call of its own. That it runs
     * only once cannot be asserted from stored values: instance_form_save()
     * reloads its data controllers from {customfield_data} on every call, so a
     * second call is idempotent.
     *
     * @return void
     */
    public function test_custom_fields_still_save_through_the_modal(): void {
        [, $group] = $this->setup_course();
        \local_groupdist\local\fields::reset_field_cache();
        \local_groupdist\local\fields::ensure_fields_exist();
        \local_groupdist\local\fields::reset_field_cache();

        $seatsfield = \local_groupdist\local\fields::get_seats_field();
        $locationfield = \local_groupdist\local\fields::get_location_field();
        $form = $this->make_form((int) $group->id, [
            'name' => $group->name,
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'customfield_' . $seatsfield->get('shortname') => 17,
            // The customfield_number element pairs the input with a hidden ceiling element.
            'customfield_' . $seatsfield->get('shortname') . '_maximum' => SQL_INT_MAX + 1,
            'customfield_' . $locationfield->get('shortname') => 'Lab 1',
        ]);
        $valid = $form->is_validated();
        $this->assertTrue($valid, 'Did not validate: ' . json_encode($this->mform($form)->_errors));
        $form->process_dynamic_submission();

        $values = \local_groupdist\local\fields::get_group_values([(int) $group->id]);
        $this->assertSame(17, (int) $values[(int) $group->id]->seats);
        $this->assertSame('Lab 1', $values[(int) $group->id]->location);
    }

    /**
     * The modal refuses a fractional seat count, as the inline save does,
     * while another number field keeps the decimal places it is configured
     * with. The control submission shows the refusal is the seats value's.
     *
     * @return void
     */
    public function test_seats_must_be_a_whole_number(): void {
        [, $group] = $this->setup_course();
        \local_groupdist\local\fields::reset_field_cache();
        \local_groupdist\local\fields::ensure_fields_exist();
        \local_groupdist\local\fields::reset_field_cache();
        $cfgenerator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        $category = $cfgenerator->create_category(['component' => 'core_group', 'area' => 'group', 'itemid' => 0]);
        $cfgenerator->create_field([
            'categoryid' => $category->get('id'),
            'type' => 'number',
            'shortname' => 'weight',
            'configdata' => ['decimalplaces' => 2],
        ]);

        $seats = 'customfield_' . \local_groupdist\local\fields::SHORTNAME_SEATS;
        $submit = function (string $seatsvalue) use ($group, $seats): group_settings_form {
            return $this->make_form((int) $group->id, [
                'name' => $group->name,
                'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
                $seats => $seatsvalue,
                // Each customfield_number element pairs its input with a hidden ceiling element.
                $seats . '_maximum' => SQL_INT_MAX + 1,
                'customfield_weight' => '2.5',
                'customfield_weight_maximum' => SQL_INT_MAX + 1,
                'customfield_' . \local_groupdist\local\fields::SHORTNAME_LOCATION => '',
            ]);
        };

        $form = $submit('2.5');
        $this->assertFalse($form->is_validated());
        $errors = $this->mform($form)->_errors;
        $this->assertSame(get_string('errorseatswhole', 'local_groupdist'), $errors[$seats] ?? null);
        $this->assertSame([$seats], array_keys($errors));

        // Control: a whole seat count validates beside the same fractional weight.
        $form = $submit('3');
        $this->assertTrue($form->is_validated(), 'Did not validate: ' . json_encode($this->mform($form)->_errors));
    }

    /**
     * The modal refuses a number the field cannot store, with the message of
     * core's own ceiling rule, instead of failing on the database write.
     *
     * Where core has the rule it refuses the value first; Moodle 4.5 has none,
     * so there only the plugin's check stands between the value and the
     * write. The control saves the largest value below the ceiling, which
     * fails if the ceiling were above what the column holds.
     *
     * @return void
     */
    public function test_a_number_the_field_cannot_store_is_refused(): void {
        [, $group] = $this->setup_course();
        \local_groupdist\local\fields::reset_field_cache();
        \local_groupdist\local\fields::ensure_fields_exist();
        \local_groupdist\local\fields::reset_field_cache();
        $ceiling = \local_groupdist\local\fields::number_ceiling();

        $seats = 'customfield_' . \local_groupdist\local\fields::SHORTNAME_SEATS;
        $submit = function (float $seatsvalue) use ($group, $seats): group_settings_form {
            return $this->make_form((int) $group->id, [
                'name' => $group->name,
                'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
                $seats => $seatsvalue,
                // The customfield_number element pairs the input with a hidden ceiling element.
                $seats . '_maximum' => SQL_INT_MAX + 1,
                'customfield_' . \local_groupdist\local\fields::SHORTNAME_LOCATION => '',
            ]);
        };

        $form = $submit($ceiling);
        $this->assertFalse($form->is_validated());
        $errors = $this->mform($form)->_errors;
        $this->assertSame(get_string('maximumvalueerror', 'customfield_number', $ceiling - 1), $errors[$seats] ?? null);
        $this->assertSame([$seats], array_keys($errors));

        // Control: the largest whole number below the ceiling is saved.
        $form = $submit($ceiling - 1);
        $this->assertTrue($form->is_validated(), 'Did not validate: ' . json_encode($this->mform($form)->_errors));
        $form->process_dynamic_submission();
        $values = \local_groupdist\local\fields::get_group_values([(int) $group->id]);
        $this->assertSame((int) ($ceiling - 1), $values[(int) $group->id]->seats);
    }

    /**
     * Where core's number element carries a ceiling of its own, the plugin's
     * ceiling is that same bound, and a request posting a larger hidden
     * maximum does not lift it.
     *
     * Core's rule compares the value with the hidden maximum the request posts
     * back, so an inflated one passes it and only the plugin's check refuses
     * the value; Moodle 4.5's element has no hidden maximum, and the posted one
     * is ignored. Changes that must make it fail: a ceiling above or below
     * core's on a site whose element has one, or the modal no longer running
     * its own ceiling check.
     *
     * @return void
     */
    public function test_a_posted_maximum_does_not_lift_the_ceiling(): void {
        [, $group] = $this->setup_course();
        \local_groupdist\local\fields::reset_field_cache();
        \local_groupdist\local\fields::ensure_fields_exist();
        \local_groupdist\local\fields::reset_field_cache();
        $ceiling = \local_groupdist\local\fields::number_ceiling();
        $seats = 'customfield_' . \local_groupdist\local\fields::SHORTNAME_SEATS;

        $rendered = $this->mform($this->make_form((int) $group->id));
        if ($rendered->elementExists($seats . '_maximum')) {
            $this->assertEquals((float) $rendered->getElement($seats . '_maximum')->getValue(), $ceiling);
        }

        $form = $this->make_form((int) $group->id, [
            'name' => $group->name,
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            $seats => $ceiling,
            $seats . '_maximum' => PHP_INT_MAX,
            'customfield_' . \local_groupdist\local\fields::SHORTNAME_LOCATION => '',
        ]);
        $this->assertFalse($form->is_validated());
        $errors = $this->mform($form)->_errors;
        $this->assertSame(get_string('maximumvalueerror', 'customfield_number', $ceiling - 1), $errors[$seats] ?? null);
        $this->assertSame([$seats], array_keys($errors));
    }

    /**
     * Open or submit the modal through core's dynamic form web service, the
     * door the browser uses.
     *
     * @param int $groupid The posted group id.
     * @param array $submitted Submitted values; empty to open the form.
     * @return array The response of call_external_function().
     */
    private function call_modal(int $groupid, array $submitted = []): array {
        global $OUTPUT;
        // Each call runs on a new page, which only a bootstrap renderer initialises (as in a request).
        $OUTPUT = new \bootstrap_renderer();
        $_POST['sesskey'] = sesskey();
        $data = ['groupid' => $groupid] + $submitted;
        if ($submitted) {
            $data['sesskey'] = sesskey();
            $data['_qf__local_groupdist_form_group_settings_form'] = 1;
        }
        return \core_external\external_api::call_external_function('core_form_dynamic_form', [
            'form' => group_settings_form::class,
            'formdata' => http_build_query($data, '', '&'),
        ]);
    }

    /**
     * The values a browser posts for a group's settings dialog, untouched.
     *
     * @param \stdClass $group The stored group row.
     * @param array $changes Values to post instead.
     * @return array The submitted values.
     */
    private function untouched_post(\stdClass $group, array $changes = []): array {
        return $changes + [
            'name' => $group->name,
            'idnumber' => (string) $group->idnumber,
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'enrolmentkey' => '',
            'visibility' => (int) $group->visibility,
            'participation' => (int) $group->participation,
            'enablemessaging' => 0,
        ];
    }

    /**
     * F-12: a populated group's visibility and participation stay as stored
     * whatever the dialog posts. Core's form only freezes the two elements,
     * and a frozen element still exports what was posted, so the refusal is
     * the server's: through the real door (core_form_dynamic_form) the change
     * is refused and the row is unchanged. Controls in the same test: the
     * stored values round-trip on the populated group (a rename saves), and
     * the same change saves once the group is empty.
     *
     * @return void
     */
    public function test_a_populated_group_keeps_its_visibility_and_participation(): void {
        global $DB;
        [$course, $group] = $this->setup_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        groups_add_member($group->id, $user->id);
        $stored = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
        $this->assertEquals(GROUPS_VISIBILITY_ALL, $stored->visibility);
        $this->assertEquals(1, $stored->participation);

        foreach ([['visibility' => GROUPS_VISIBILITY_NONE], ['participation' => 0]] as $change) {
            $response = $this->call_modal((int) $group->id, $this->untouched_post($stored, $change));
            $this->assertFalse($response['error'], json_encode($response));
            $this->assertFalse($response['data']['submitted'], json_encode($change) . ' was saved');
            $this->assertStringContainsString(get_string('errorlockedmembers', 'local_groupdist'), $response['data']['html']);
            $now = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
            $this->assertEquals(GROUPS_VISIBILITY_ALL, $now->visibility);
            $this->assertEquals(1, $now->participation);
        }

        // Control: the stored values round-trip, so the populated group can still be renamed.
        $response = $this->call_modal((int) $group->id, $this->untouched_post($stored, ['name' => 'Renamed']));
        $this->assertTrue($response['data']['submitted'], json_encode($response));
        $this->assertSame('Renamed', $DB->get_field('groups', 'name', ['id' => $group->id]));

        // Control: empty, the same change saves.
        groups_remove_member($group->id, $user->id);
        $stored = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
        $response = $this->call_modal((int) $group->id, $this->untouched_post($stored, ['visibility' => GROUPS_VISIBILITY_NONE]));
        $this->assertTrue($response['data']['submitted'], json_encode($response));
        $this->assertEquals(GROUPS_VISIBILITY_NONE, $DB->get_field('groups', 'visibility', ['id' => $group->id]));
    }

    /**
     * F-12, the race: a member who joins between validation and the save
     * locks the settings too. The save asks the rule again before writing and
     * refuses with the row unchanged; control: without the member it writes.
     *
     * @return void
     */
    public function test_a_member_joining_before_the_save_still_locks_the_settings(): void {
        global $DB;
        [$course, $group] = $this->setup_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $stored = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
        $post = $this->untouched_post($stored, ['visibility' => GROUPS_VISIBILITY_NONE]);

        $form = $this->make_form((int) $group->id, $post);
        $this->assertTrue($form->is_validated(), 'Did not validate: ' . json_encode($this->mform($form)->_errors));
        groups_add_member($group->id, $user->id);
        try {
            $form->process_dynamic_submission();
            $this->fail('A change to a populated group was saved.');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorlockedmembers', $e->errorcode);
        }
        $this->assertEquals(GROUPS_VISIBILITY_ALL, $DB->get_field('groups', 'visibility', ['id' => $group->id]));

        // Control: the same form, still empty at the save, writes.
        groups_remove_member($group->id, $user->id);
        $form = $this->make_form((int) $group->id, $post);
        $this->assertTrue($form->is_validated());
        $form->process_dynamic_submission();
        $this->assertEquals(GROUPS_VISIBILITY_NONE, $DB->get_field('groups', 'visibility', ['id' => $group->id]));
    }

    /**
     * F-13: a visibility outside core's four exports as nothing, and core's
     * groups_update_group() then skips its guard that turns participation and
     * messaging off under a visibility hiding the membership. The dialog
     * refuses an unknown visibility and an unknown messaging value, with the
     * row and the conversation as they were. Participation and messaging
     * posted on under such a visibility are written off, as core does: the
     * form hides both there and a hidden element still posts, so a teacher who
     * hides a group's membership posts them on (the interface's own sequence,
     * checked too). Control in the same test: a visibility that shows the
     * membership saves both on.
     *
     * @return void
     */
    public function test_a_hidden_membership_keeps_participation_and_messaging_off(): void {
        global $DB;
        [$course] = $this->setup_course();
        $group = $this->getDataGenerator()->create_group([
            'courseid' => $course->id,
            'visibility' => GROUPS_VISIBILITY_OWN,
            'participation' => 0,
        ]);
        $context = \core\context\course::instance($course->id);
        $this->assertTrue(\local_groupdist\local\group_rules::may_set_messaging($context));
        $stored = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
        $messaging = fn(): bool => \local_groupdist\local\group_rules::messaging_enabled((int) $group->id, $context);
        $unchanged = function (string $case) use ($DB, $group, $messaging): void {
            $now = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
            $this->assertEquals(GROUPS_VISIBILITY_OWN, $now->visibility, $case);
            $this->assertEquals(0, $now->participation, $case);
            $this->assertFalse($messaging(), $case);
        };

        $forged = [
            ['visibility' => 999, 'participation' => 1, 'enablemessaging' => 1],
            ['visibility' => GROUPS_VISIBILITY_ALL, 'participation' => 1, 'enablemessaging' => 7],
        ];
        foreach ($forged as $change) {
            $response = $this->call_modal((int) $group->id, $this->untouched_post($stored, $change));
            $this->assertFalse($response['error'], json_encode($response));
            $this->assertFalse($response['data']['submitted'], json_encode($change) . ' was saved');
            $this->assertStringContainsString(get_string('errorinvalidchoice', 'local_groupdist'), $response['data']['html']);
            $unchanged(json_encode($change));
        }

        // Posted on under a hidden membership: saved, and written off.
        foreach ([['participation' => 1], ['enablemessaging' => 1]] as $change) {
            $response = $this->call_modal((int) $group->id, $this->untouched_post($stored, $change));
            $this->assertTrue($response['data']['submitted'], json_encode($response));
            $unchanged(json_encode($change));
        }

        // Control: a visibility that shows the membership saves both on.
        $response = $this->call_modal((int) $group->id, $this->untouched_post($stored, [
            'visibility' => GROUPS_VISIBILITY_ALL,
            'participation' => 1,
            'enablemessaging' => 1,
        ]));
        $this->assertTrue($response['data']['submitted'], json_encode($response));
        $this->assertEquals(1, $DB->get_field('groups', 'participation', ['id' => $group->id]));
        $this->assertTrue($messaging());

        // The interface's own sequence: hiding the membership posts the two hidden settings on, and saves them off.
        $stored = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);
        $response = $this->call_modal((int) $group->id, $this->untouched_post($stored, [
            'visibility' => GROUPS_VISIBILITY_OWN,
            'participation' => 1,
            'enablemessaging' => 1,
        ]));
        $this->assertTrue($response['data']['submitted'], json_encode($response));
        $unchanged('hiding the membership');
    }

    /**
     * A populated group's frozen visibility shows the stored value, also when
     * the dialog is drawn again after a refused post that carried another one.
     *
     * @return void
     */
    public function test_a_locked_visibility_shows_the_stored_value_after_a_refusal(): void {
        global $DB;
        [$course, $group] = $this->setup_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        groups_add_member($group->id, $user->id);
        $stored = $DB->get_record('groups', ['id' => $group->id], '*', MUST_EXIST);

        $response = $this->call_modal((int) $group->id, $this->untouched_post($stored, [
            'name' => '',
            'visibility' => GROUPS_VISIBILITY_NONE,
        ]));
        $this->assertFalse($response['data']['submitted']);
        $html = $response['data']['html'];
        $this->assertStringContainsString('type="hidden" name="visibility" value="' . GROUPS_VISIBILITY_ALL . '"', $html);
        $this->assertStringNotContainsString('name="visibility" value="' . GROUPS_VISIBILITY_NONE . '"', $html);
    }

    /**
     * A course with a listed and a hidden group, and a teacher who manages
     * groups but may not see hidden ones.
     *
     * @return array [course, listed group, hidden group, teacher].
     */
    private function setup_hidden_group(): array {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $listed = $generator->create_group(['courseid' => $course->id, 'name' => 'Listed']);
        $hidden = $generator->create_group([
            'courseid' => $course->id,
            'name' => 'Hidden',
            'visibility' => GROUPS_VISIBILITY_NONE,
        ]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $context = \core\context\course::instance($course->id);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $roleid, $context->id, true);
        return [$course, $listed, $hidden, $teacher];
    }

    /**
     * The modal edits only a group the bulk edit page lists to the caller
     * ({@see \local_groupdist\local\distribution::get_destination_groups()}),
     * like save_group_fields: a hidden group is refused to a teacher without
     * moodle/course:viewhiddengroups, although they manage groups, which is
     * all the modal used to ask.
     *
     * Controls: the same teacher renames a listed group, and a holder of the
     * capability renames the hidden one. Changes that must make it fail:
     * deleting the destination check from check_access_for_dynamic_submission().
     *
     * @return void
     */
    public function test_a_group_the_caller_may_not_list_is_refused(): void {
        global $DB;
        [$course, $listed, $hidden, $teacher] = $this->setup_hidden_group();
        $context = \core\context\course::instance($course->id);
        $rename = function (string $name): array {
            return ['name' => $name, 'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0]];
        };

        $this->setUser($teacher);
        // The convenient fact: the capability the modal asked alone is held.
        $this->assertTrue(has_capability('moodle/course:managegroups', $context));
        $this->assertFalse(has_capability('moodle/course:viewhiddengroups', $context));

        $response = $this->call_modal((int) $hidden->id, $rename('Renamed by the teacher'));
        $this->assertTrue($response['error'], 'The hidden group was edited.');
        $this->assertSame('requireloginerror', $response['exception']->errorcode);
        $this->assertSame('Hidden', $DB->get_field('groups', 'name', ['id' => $hidden->id]));

        // Control: the same teacher renames a group the page lists.
        $response = $this->call_modal((int) $listed->id, $rename('Renamed by the teacher'));
        $this->assertFalse($response['error'], $response['exception']->message ?? '');
        $this->assertSame('Renamed by the teacher', $DB->get_field('groups', 'name', ['id' => $listed->id]));

        // Control: a viewhiddengroups holder renames the hidden group.
        $this->setAdminUser();
        $response = $this->call_modal((int) $hidden->id, $rename('Renamed by the admin'));
        $this->assertFalse($response['error'], $response['exception']->message ?? '');
        $this->assertSame('Renamed by the admin', $DB->get_field('groups', 'name', ['id' => $hidden->id]));
    }

    /**
     * A group id that does not exist, a group of a course the caller may not
     * enter and a hidden group of their own course all get the same answer,
     * so the modal is no oracle of which ids exist. The listed group opens
     * (control).
     *
     * @return void
     */
    public function test_a_missing_group_reads_like_one_out_of_reach(): void {
        global $DB;
        [, $listed, $hidden, $teacher] = $this->setup_hidden_group();
        $othercourse = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_group(['courseid' => $othercourse->id]);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {groups}') + 1000;
        $this->setUser($teacher);

        // The foreign group is refused by core's require_login(); the other two must read like it.
        $message = get_string('requireloginerror', 'error');
        foreach (['foreign' => (int) $foreign->id, 'missing' => $missing, 'hidden' => (int) $hidden->id] as $case => $id) {
            $response = $this->call_modal($id);
            $this->assertTrue($response['error'], "The {$case} group opened.");
            $this->assertSame('requireloginerror', $response['exception']->errorcode, "The {$case} group answered differently.");
            $this->assertStringStartsWith($message, $response['exception']->message, "The {$case} group answered differently.");
        }

        // Control: a group the page lists opens.
        $response = $this->call_modal((int) $listed->id);
        $this->assertFalse($response['error'], $response['exception']->message ?? '');
    }

    /**
     * A negative seat count is refused by the modal as by the inline save, even
     * where the seats field's own minimum was cleared; zero is accepted (control).
     *
     * @return void
     */
    public function test_a_negative_seat_count_is_refused(): void {
        [, $group] = $this->setup_course();
        \local_groupdist\local\fields::reset_field_cache();
        \local_groupdist\local\fields::ensure_fields_exist();
        \local_groupdist\local\fields::reset_field_cache();
        $this->clear_seats_minimum();

        $seats = 'customfield_' . \local_groupdist\local\fields::SHORTNAME_SEATS;
        $submit = function (string $seatsvalue) use ($group, $seats): group_settings_form {
            return $this->make_form((int) $group->id, [
                'name' => $group->name,
                'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
                $seats => $seatsvalue,
                $seats . '_maximum' => SQL_INT_MAX + 1,
                'customfield_' . \local_groupdist\local\fields::SHORTNAME_LOCATION => '',
            ]);
        };

        $form = $submit('-1');
        $this->assertFalse($form->is_validated());
        $errors = $this->mform($form)->_errors;
        $this->assertSame(get_string('minimumvalueerror', 'customfield_number', 0), $errors[$seats] ?? null);
        $this->assertSame([$seats], array_keys($errors));

        $form = $submit('0');
        $this->assertTrue($form->is_validated(), 'Did not validate: ' . json_encode($this->mform($form)->_errors));
    }

    /**
     * Clear the seats field's configured minimum, as an admin can on the group
     * custom fields page, through the handler so its cached fields see it.
     *
     * @return void
     */
    private function clear_seats_minimum(): void {
        $handler = \core_group\customfield\group_handler::create();
        $field = \local_groupdist\local\fields::get_seats_field();
        $handler->save_field_configuration($field, (object) [
            'configdata' => ['minimumvalue' => ''] + $field->get('configdata'),
        ]);
        \local_groupdist\local\fields::reset_field_cache();

        foreach ($handler->get_fields() as $candidate) {
            if ($candidate->get('shortname') === \local_groupdist\local\fields::SHORTNAME_SEATS) {
                $this->assertSame('', (string) $candidate->get_configdata_property('minimumvalue'));
                return;
            }
        }
        $this->fail('The seats field is missing.');
    }

    /**
     * The two errors that repeat what the caller typed or uploaded escape it:
     * core prints a form element's error through a triple stash.
     *
     * The name carries the characters as typed. A file name cannot: core's
     * file storage cleans it with PARAM_FILE, which strips every character
     * s() would escape, so the test pins that stripping instead.
     *
     * @return void
     */
    public function test_errors_escape_the_name_and_the_file_name(): void {
        global $USER;
        [$course, $group] = $this->setup_course();
        $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Ana & Bruno']);

        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \core\context\user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'a&b.png',
        ], 'not an image at all');

        $form = $this->make_form((int) $group->id, [
            'name' => 'Ana & Bruno',
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'imagefile' => $draftid,
        ]);
        $this->assertFalse($form->is_validated());
        $errors = $this->mform($form)->_errors;
        $this->assertStringContainsString('Ana &amp; Bruno', $errors['name']);
        $this->assertStringNotContainsString('Ana & Bruno', $errors['name']);
        $this->assertStringContainsString('"ab.png"', $errors['imagefile']);
    }
}
