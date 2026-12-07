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

use core_form\dynamic_form;
use core_group\customfield\group_handler;
use local_groupdist\local\access;
use local_groupdist\local\bulkedit_columns;
use local_groupdist\local\distribution;
use local_groupdist\local\fields;
use local_groupdist\local\group_rules;
use local_groupdist\local\plaintext;
use local_groupdist\output\bulkedit_page;

/**
 * Group settings modal on the bulk edit page: a dynamic-form wrap of core's
 * whole group edit form — name, ID number, description, enrolment key,
 * membership visibility, participation, messaging, picture — plus every group
 * custom field, so the modal never sends anyone to group/group.php to finish
 * a job it started.
 *
 * The submission returns the refreshed bulk-edit row context so the table
 * updates in place.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_settings_form extends dynamic_form {
    /** @var int Length of the {groups}.enrolmentkey column ({@see group_rules::ENROLMENTKEY_MAXLENGTH}). */
    public const ENROLMENTKEY_MAXLENGTH = group_rules::ENROLMENTKEY_MAXLENGTH;

    /** @var string[] Picture extensions process_new_icon() can decode. */
    public const PICTURE_TYPES = ['.gif', '.jpe', '.jpeg', '.jpg', '.png'];

    /** @var string[] Image mime types process_new_icon() can decode. */
    public const PICTURE_MIMETYPES = ['image/gif', 'image/jpeg', 'image/png'];

    /** @var \stdClass|null Cached group record. */
    protected ?\stdClass $group = null;

    /**
     * The group being edited.
     *
     * A missing id refuses with the error a group in a course the caller may
     * not enter gets from require_login() ({@see self::refusal()}), so the
     * modal tells nobody which ids exist.
     *
     * @return \stdClass The group record.
     * @throws \require_login_exception When no group has the posted id.
     */
    protected function get_group(): \stdClass {
        if ($this->group === null) {
            $groupid = (int) $this->optional_param('groupid', 0, PARAM_INT);
            $group = ($groupid > 0) ? groups_get_group($groupid, '*', IGNORE_MISSING) : false;
            if (!$group) {
                throw self::refusal();
            }
            $this->group = $group;
        }
        return $this->group;
    }

    /**
     * The one answer to a group the caller may not edit here: missing, in a
     * course they may not enter, or not among the groups the bulk edit page
     * lists to them. It is the exception require_login() throws for a course
     * the caller may not enter, which is what external_api::validate_context()
     * raises before this form decides anything for the second case; only the
     * debugging information, shown to developers alone, tells them apart.
     *
     * @return \require_login_exception The refusal.
     */
    private static function refusal(): \require_login_exception {
        return new \require_login_exception('Group not available');
    }

    /**
     * Editor options, mirroring group/group.php.
     *
     * @param \core\context\course $context The course context.
     * @return array The options.
     */
    protected function get_editor_options(\core\context\course $context): array {
        $course = get_course($this->get_group()->courseid);
        return [
            'maxfiles' => EDITOR_UNLIMITED_FILES,
            'maxbytes' => $course->maxbytes,
            'trust' => false,
            'context' => $context,
            'noclean' => true,
            'subdirs' => file_area_contains_subdirs($context, 'group', 'description', $this->get_group()->id),
        ];
    }

    /**
     * Form definition, element for element as in group/group_form.php.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;
        $context = $this->get_context_for_dynamic_submission();

        $mform->addElement('hidden', 'groupid');
        $mform->setType('groupid', PARAM_INT);

        $mform->addElement('text', 'name', get_string('groupname', 'group'), 'maxlength="' . group_rules::NAME_MAXLENGTH . '"');
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('required'), 'required', null, 'client');

        $mform->addElement('text', 'idnumber', get_string('idnumbergroup'), 'maxlength="' . group_rules::IDNUMBER_MAXLENGTH . '"');
        $mform->addHelpButton('idnumber', 'idnumbergroup');
        $mform->setType('idnumber', PARAM_RAW);
        if (!group_rules::may_change_idnumber($context)) {
            $mform->hardFreeze('idnumber');
        }

        $mform->addElement(
            'editor',
            'description_editor',
            get_string('groupdescription', 'group'),
            null,
            $this->get_editor_options($context)
        );
        $mform->setType('description_editor', PARAM_RAW);

        $keyattributes = 'maxlength="' . self::ENROLMENTKEY_MAXLENGTH . '"';
        $mform->addElement('passwordunmask', 'enrolmentkey', get_string('enrolmentkey', 'group'), $keyattributes);
        $mform->addHelpButton('enrolmentkey', 'enrolmentkey', 'group');
        $mform->setType('enrolmentkey', PARAM_RAW);

        $visibilityoptions = [
            GROUPS_VISIBILITY_ALL => get_string('visibilityall', 'group'),
            GROUPS_VISIBILITY_MEMBERS => get_string('visibilitymembers', 'group'),
            GROUPS_VISIBILITY_OWN => get_string('visibilityown', 'group'),
            GROUPS_VISIBILITY_NONE => get_string('visibilitynone', 'group'),
        ];
        $mform->addElement('select', 'visibility', get_string('visibility', 'group'), $visibilityoptions);
        $mform->addHelpButton('visibility', 'visibility', 'group');
        $mform->setType('visibility', PARAM_INT);

        $hiddenvisibilities = [GROUPS_VISIBILITY_OWN, GROUPS_VISIBILITY_NONE];
        $mform->addElement('advcheckbox', 'participation', '', get_string('participation', 'group'));
        $mform->addHelpButton('participation', 'participation', 'group');
        $mform->setType('participation', PARAM_BOOL);
        $mform->setDefault('participation', 1);
        $mform->hideIf('participation', 'visibility', 'in', $hiddenvisibilities);

        if (group_rules::may_set_messaging($context)) {
            $mform->addElement('selectyesno', 'enablemessaging', get_string('enablemessaging', 'group'));
            $mform->addHelpButton('enablemessaging', 'enablemessaging', 'group');
            $mform->hideIf('enablemessaging', 'visibility', 'in', $hiddenvisibilities);
        }

        $mform->addElement('static', 'currentpicture', get_string('currentpicture'));

        $mform->addElement('checkbox', 'deletepicture', get_string('delete'));
        $mform->setDefault('deletepicture', 0);

        /* Core passes no options here, so any file is accepted and
           process_new_icon() then fails inside groups_update_group_icon(),
           whose failure branch deletes the group's existing picture. This list
           mirrors the types process_new_icon() decodes (GIF, JPEG, PNG). Do not
           replace it with a file-type group: 'web_image' includes svg, svgz and
           webp, and 'optimised_image' includes webp, none of which it decodes.
           The extension is only half the check: validate_picture() reads the
           file itself. */
        $mform->addElement('filepicker', 'imagefile', get_string('newpicture', 'group'), null, [
            'accepted_types' => self::PICTURE_TYPES,
        ]);
        $mform->addHelpButton('imagefile', 'newpicture', 'group');

        group_handler::create()->instance_form_definition($mform, (int) $this->get_group()->id);
    }

    /**
     * Late definition: the current picture, the stored messaging state, and
     * core's rule that a populated group's visibility and participation are
     * locked.
     *
     * @return void
     */
    public function definition_after_data(): void {
        $mform = $this->_form;
        $group = $this->get_group();
        $groupid = (int) $group->id;
        $context = $this->get_context_for_dynamic_submission();

        if (group_rules::may_set_messaging($context) && group_rules::messaging_enabled($groupid, $context)) {
            $mform->getElement('enablemessaging')->setSelected(1);
        }

        $picture = $this->render_current_picture($group);
        if ($picture === '') {
            $picture = get_string('none');
            $mform->removeElement('deletepicture');
        }
        $mform->getElement('currentpicture')->setValue($picture);

        /* Core forbids changing either one once the group has members. Freezing
           alone keeps what was posted, so the frozen value is the stored one; the
           refusal of a change is validation()'s and the save's. */
        if (group_rules::is_locked($groupid)) {
            $mform->getElement('visibility')->setValue((int) $group->visibility);
            $mform->getElement('participation')->setChecked(!empty($group->participation));
            $mform->getElement('visibility')->freeze();
            $mform->getElement('participation')->freeze();
            $this->add_lock_buttons($group, $context);
        }

        group_handler::create()->instance_form_definition_after_data($mform, $groupid);
    }

    /**
     * The table's lock button beside each frozen setting, in the same form row
     * as its value, which bulkedit.js wires to the same popover: it says why
     * the setting is locked and how to change it.
     *
     * Core's templates print a frozen select's chosen option text, and a frozen
     * checkbox's help button, unescaped; the button is appended to that markup,
     * so the frozen element keeps posting exactly what it posted alone (the
     * hidden input of the select, the frozen value of the checkbox) and no row
     * is added or moved. The checkbox's lock goes beside its help button, not
     * into its text: core prints the text in the checkbox's label (or its
     * aria-describedby), and the lock's name would be read as part of the
     * setting's.
     *
     * @param \stdClass $group The group record.
     * @param \core\context\course $context The course.
     * @return void
     */
    protected function add_lock_buttons(\stdClass $group, \core\context\course $context): void {
        global $OUTPUT;
        $mform = $this->_form;
        $groupid = (int) $group->id;
        $name = plaintext::format($group->name, $context);
        $facts = [
            'groupid' => $groupid,
            'groupname' => $name,
            'members' => fields::get_member_counts([$groupid])[$groupid],
            'visibility' => (int) $group->visibility,
        ];
        $buttons = [];
        foreach (['visibility', 'participation'] as $kind) {
            $label = $kind === 'visibility'
                ? get_string('lockbuttonvisibility', 'local_groupdist', $name)
                : get_string('lockbuttonparticipation', 'local_groupdist', $name);
            $buttons[$kind] = $OUTPUT->render_from_template('local_groupdist/form_lock', $facts + [
                'lockkind' => $kind,
                'label' => $label,
            ]);
        }

        $select = $mform->getElement('visibility');
        $shown = (string) $group->visibility;
        foreach ($select->_options as $index => $option) {
            if ((string) $option['attr']['value'] === $shown) {
                $select->_options[$index]['text'] .= ' ' . $buttons['visibility'];
            }
        }

        $checkbox = $mform->getElement('participation');
        $checkbox->_helpbutton = $buttons['participation'] . ' ' . $checkbox->getHelpButton();
    }

    /**
     * The current group picture, rendered without the link core's
     * print_group_picture() still adds for accessallgroups holders even when
     * asked not to: following it would leave the modal and lose the edits.
     *
     * @param \stdClass $group The group record.
     * @return string The picture HTML, or '' when the group has none.
     */
    protected function render_current_picture(\stdClass $group): string {
        global $OUTPUT;
        $url = get_group_picture_url($group, $group->courseid, true);
        if ($url === null) {
            return '';
        }
        $context = $this->get_context_for_dynamic_submission();
        $name = plaintext::format($group->name, $context);
        return $OUTPUT->render_from_template('local_groupdist/group_picture', [
            'url' => $url->out(false),
            'name' => $name,
        ]);
    }

    /**
     * Context: the group's course.
     *
     * @return \core\context The course context.
     */
    protected function get_context_for_dynamic_submission(): \core\context {
        return \core\context\course::instance($this->get_group()->courseid);
    }

    /**
     * Access control: the bulk edit page's gate, and its list of groups.
     *
     * The group must be one distribution::get_destination_groups() returns to
     * the caller, as on every other door to these groups (bulkedit.php,
     * save_group_fields, distribute.php, apply.php, get_preview): a group the
     * caller may not see is refused like a missing one ({@see self::refusal()}).
     * The group is checked before the capability, so a participant without it
     * cannot tell a hidden group's id from a missing one either.
     *
     * @return void
     * @throws \require_login_exception When the group is not one the caller may list.
     * @throws \required_capability_exception Without moodle/course:managegroups or an active way
     *   in as staff ({@see access::may_manage_groups()}).
     */
    protected function check_access_for_dynamic_submission(): void {
        $context = $this->get_context_for_dynamic_submission();
        $listed = distribution::get_destination_groups($context);
        if (!isset($listed[(int) $this->get_group()->id])) {
            throw self::refusal();
        }
        access::require_manage_groups($context);
    }

    /**
     * Load current data.
     *
     * @return void
     */
    public function set_data_for_dynamic_submission(): void {
        $context = $this->get_context_for_dynamic_submission();
        $group = clone $this->get_group();
        $group->groupid = $group->id;
        $group = file_prepare_standard_editor(
            $group,
            'description',
            $this->get_editor_options($context),
            $context,
            'group',
            'description',
            $group->id
        );
        group_handler::create()->instance_form_before_set_data($group);
        $this->set_data($group);
    }

    /**
     * Core's group form validation: the name, ID number and enrolment key
     * rules ({@see group_rules}, which the inline save asks too) and the
     * custom fields. The picture check, the seats rule and the number ceiling
     * are this plugin's own.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $group = $this->get_group();

        // Core prints an element's error through a triple stash, so the posted name is escaped in the message.
        $nameerror = group_rules::name_error($group, (string) ($data['name'] ?? ''), [], true);
        if ($nameerror !== null) {
            $errors['name'] = $nameerror;
        }

        // A frozen ID number posts nothing, and process_dynamic_submission() drops it anyway.
        if (group_rules::may_change_idnumber($this->get_context_for_dynamic_submission())) {
            $idnumbererror = group_rules::idnumber_error($group, (string) ($data['idnumber'] ?? ''));
            if ($idnumbererror !== null) {
                $errors['idnumber'] = $idnumbererror;
            }
        }

        $keyerror = group_rules::enrolment_key_error($group, (string) ($data['enrolmentkey'] ?? ''));
        if ($keyerror !== null) {
            $errors['enrolmentkey'] = $keyerror;
        }

        $context = $this->get_context_for_dynamic_submission();
        foreach (group_rules::membership_settings_errors($group, $this->membership_values($group, $context)) as $name => $id) {
            $errors[$name === 'messaging' ? 'enablemessaging' : $name] = get_string($id, 'local_groupdist');
        }

        $errors += $this->validate_picture((int) ($data['imagefile'] ?? 0));

        $errors = array_merge($errors, group_handler::create()->instance_form_validation($data, $files));
        // After core's checks, so a value outside the field's own range keeps core's message.
        return $errors + $this->validate_seats($data) + $this->validate_number_ceiling($data);
    }

    /**
     * The visibility, participation and messaging a submission would write, as
     * {@see group_rules::membership_settings_errors()} reads them.
     *
     * Read from what was posted (cleaned by each element's type), not from the
     * exported data: formslib exports a select's value outside its options as
     * nothing, which reads the same as a value not posted. Not posted, the visibility is the stored one and
     * messaging is left alone; posted, a value that is not a whole number is
     * passed on as -1 so the rule refuses it. Under a visibility that hides
     * the membership participation and messaging are written off, as core
     * does: the form hides both there, and a hidden element still posts the
     * value it had.
     *
     * @param \stdClass $group The stored group row.
     * @param \core\context\course $context The course context.
     * @return array Integers by 'visibility', 'participation' and, where the user may set it and it was
     *   posted, 'messaging'.
     */
    private function membership_values(\stdClass $group, \core\context\course $context): array {
        $posted = function (string $name): ?int {
            $value = $this->_form->getSubmitValue($name);
            if ($value === null) {
                return null;
            }
            if (is_int($value)) {
                return $value;
            }
            return is_string($value) && preg_match('/^\d{1,9}$/', $value) ? (int) $value : -1;
        };
        $values = [
            'visibility' => $posted('visibility') ?? (int) $group->visibility,
            'participation' => (int) !empty($this->_form->getSubmitValue('participation')),
        ];
        $messaging = $posted('enablemessaging');
        if ($messaging !== null && group_rules::may_set_messaging($context)) {
            $values['messaging'] = $messaging;
        }
        $hides = in_array($values['visibility'], group_rules::VISIBILITIES, true)
            && group_rules::hides_membership($values['visibility']);
        if ($hides) {
            $values['participation'] = 0;
            if (array_key_exists('messaging', $values) && in_array($values['messaging'], [0, 1], true)) {
                $values['messaging'] = 0;
            }
        }
        return $values;
    }

    /**
     * Reject a number no group custom field can store
     * ({@see \local_groupdist\local\fields::number_ceiling()}), with the
     * message core's own ceiling rule shows. Where core has that rule it has
     * already refused the value; Moodle 4.5 has none, and the save would fail
     * with a database write error instead.
     *
     * @param array $data Submitted data.
     * @return array Errors keyed by element name, empty when every value fits.
     */
    protected function validate_number_ceiling(array $data): array {
        $ceiling = fields::number_ceiling();
        $errors = [];
        foreach (group_handler::create()->get_fields() as $field) {
            $element = 'customfield_' . $field->get('shortname');
            $value = $data[$element] ?? '';
            if ($field->get('type') === 'number' && is_numeric($value) && (float) $value >= $ceiling) {
                $errors[$element] = get_string('maximumvalueerror', 'customfield_number', $ceiling - 1);
            }
        }
        return $errors;
    }

    /**
     * Reject a seat count that is negative or not a whole number, the two rules
     * the inline save applies to seats whatever minimum the field is configured
     * with ({@see \local_groupdist\external\save_group_fields::validate_cell()}
     * says why). The float element parses the value first and reports one that
     * does not parse itself, so a non-number here is not this rule's to report.
     *
     * @param array $data Submitted data.
     * @return array Errors keyed by element name, empty when the value is fine.
     */
    protected function validate_seats(array $data): array {
        $element = 'customfield_' . fields::SHORTNAME_SEATS;
        $seats = $data[$element] ?? '';
        if (!is_numeric($seats)) {
            return [];
        }
        if ((float) $seats < 0) {
            return [$element => get_string('minimumvalueerror', 'customfield_number', 0)];
        }
        if (floor((float) $seats) != (float) $seats) {
            return [$element => get_string('errorseatswhole', 'local_groupdist')];
        }
        return [];
    }

    /**
     * Reject an upload process_new_icon() cannot decode, by reading the file
     * rather than trusting its name. The filepicker's own allowlist is
     * extension-only, and a file GD cannot read reaches
     * groups_update_group_icon(), whose failure branch deletes the group's
     * existing picture.
     *
     * @param int $draftid The submitted draft item id, 0 when nothing was picked.
     * @return array Errors keyed by element name, empty when the file is fine.
     */
    protected function validate_picture(int $draftid): array {
        global $USER;

        if ($draftid <= 0) {
            return [];
        }
        $usercontext = \core\context\user::instance($USER->id);
        $files = get_file_storage()->get_area_files($usercontext->id, 'user', 'draft', $draftid, 'id DESC', false);
        $file = reset($files);
        if (!$file) {
            return [];
        }
        $info = $file->get_imageinfo();
        if (!$info || !in_array($info['mimetype'] ?? '', self::PICTURE_MIMETYPES, true)) {
            // Escaped for the same triple stash: the uploader chose the file name.
            return ['imagefile' => get_string('invalidfiletype', 'error', s($file->get_filename()))];
        }

        return [];
    }

    /**
     * Save and return the refreshed bulk-edit row context.
     *
     * @return array The row context for the table update.
     */
    public function process_dynamic_submission(): array {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        $data = $this->get_data();
        $group = $this->get_group();
        $context = $this->get_context_for_dynamic_submission();

        $data->id = $group->id;
        $data->courseid = $group->courseid;

        /* Asked again before anything is written, the description's files
           included: a member may have joined since validation. The record
           always carries the visibility, so core's own guard for a hidden
           membership runs too. */
        $values = $this->membership_values($group, $context);
        $refused = group_rules::membership_settings_errors($group, $values);
        if ($refused) {
            throw new \moodle_exception(reset($refused), 'local_groupdist');
        }
        $data->visibility = $values['visibility'];
        $data->participation = $values['participation'];
        if (array_key_exists('messaging', $values)) {
            $data->enablemessaging = $values['messaging'];
        }
        $data = file_postupdate_standard_editor(
            $data,
            'description',
            $this->get_editor_options($context),
            $context,
            'group',
            'description',
            $group->id
        );
        if (!group_rules::may_change_idnumber($context)) {
            // Belt and braces, exactly as group/group.php does it.
            unset($data->idnumber);
        }

        /* Two arguments on purpose: $editform makes groups_update_group() write
           the picture through groups_update_group_icon(), while $editoroptions
           as a third would re-run the editor post-update already done above.
           The call also saves the group custom fields, so this method must not. */
        groups_update_group($data, $this);

        /* The refreshed row for the client-side table update, drawn for the
           columns the page shows, so an enrolment key reaches the page only
           while its column is shown there too. */
        $fresh = groups_get_group($group->id, '*', MUST_EXIST);
        $shown = bulkedit_columns::read(bulkedit_columns::catalogue($context))['shown'];
        return bulkedit_page::build_rows($context, [$fresh], $shown)[0];
    }

    /**
     * URL of the page hosting this form.
     *
     * @return \moodle_url The bulk edit page.
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/local/groupdist/bulkedit.php', ['id' => $this->get_group()->courseid]);
    }
}
