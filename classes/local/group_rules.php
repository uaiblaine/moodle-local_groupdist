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
 * The rules core's group form applies to a group's own fields, one function
 * per field.
 *
 * Two doors write these fields: the settings modal
 * ({@see \local_groupdist\form\group_settings_form}) and the bulk edit table's
 * save ({@see \local_groupdist\external\save_group_fields}). Both ask these
 * functions and decide nothing themselves, so a rule changed here holds at
 * both. The rules mirror group/group_form.php's validation() and
 * definition_after_data(), and core_group_update_groups for the lock:
 * groups_update_group() itself checks only the ID number, so a caller that
 * skips these writes whatever it is given.
 *
 * Every message is plain text. A caller printing one into HTML escapes it,
 * or passes $escape where a posted value is quoted in it.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class group_rules {
    /** @var int Length of the {groups}.name column, and the maxlength of core's form. */
    public const NAME_MAXLENGTH = 254;

    /** @var int Length of the {groups}.idnumber column, and the maxlength of core's form. */
    public const IDNUMBER_MAXLENGTH = 100;

    /** @var int Length of the {groups}.enrolmentkey column (core's form says 254, the column holds 50). */
    public const ENROLMENTKEY_MAXLENGTH = 50;

    /** @var string[] The group's own fields the bulk edit table edits, in the order a save validates them. */
    public const FIELDS = ['name', 'idnumber', 'enrolmentkey', 'visibility', 'participation', 'messaging'];

    /** @var int[] The four membership visibilities, in the order core's form lists them. */
    public const VISIBILITIES = [
        GROUPS_VISIBILITY_ALL,
        GROUPS_VISIBILITY_MEMBERS,
        GROUPS_VISIBILITY_OWN,
        GROUPS_VISIBILITY_NONE,
    ];

    /**
     * Why a name cannot be the group's, or null when it can.
     *
     * Required, at most {@see self::NAME_MAXLENGTH} characters, and unique in
     * the course, read from the database as it is now. A name still held by a
     * group whose own rename is part of the same save ($pending) gets a
     * message saying so: uniqueness is checked one group at a time, so a swap
     * of two names needs two saves.
     *
     * @param \stdClass $group The group record (id, courseid, name).
     * @param string $name The new name, cleaned as PARAM_TEXT.
     * @param int[] $pending Ids of the groups whose name the same save changes.
     * @param bool $escape Whether the message quotes the posted name escaped, for a form's HTML sink.
     * @return string|null The message, or null when the name may be saved.
     */
    public static function name_error(\stdClass $group, string $name, array $pending = [], bool $escape = false): ?string {
        $name = trim($name);
        if ($name === '') {
            return get_string('required');
        }
        if (\core_text::strlen($name) > self::NAME_MAXLENGTH) {
            return get_string('maximumchars', '', self::NAME_MAXLENGTH);
        }
        if ($name === trim((string) $group->name)) {
            // Core's form checks only a changed name, so a course holding a legacy duplicate keeps it.
            return null;
        }
        $holder = groups_get_group_by_name((int) $group->courseid, $name);
        if (!$holder || (int) $holder === (int) $group->id) {
            return null;
        }
        $quoted = $escape ? s($name) : $name;
        if (in_array((int) $holder, $pending, true)) {
            return get_string('errornamepending', 'local_groupdist', $quoted);
        }
        return get_string('groupnameexists', 'group', $quoted);
    }

    /**
     * Why an ID number cannot be the group's, or null when it can.
     *
     * Optional, at most {@see self::IDNUMBER_MAXLENGTH} characters, and unique
     * in the course when set. The caller asks {@see self::may_change_idnumber()}
     * first: without the capability the value is not the caller's to send.
     *
     * @param \stdClass $group The group record (id, courseid, idnumber).
     * @param string $idnumber The new ID number.
     * @param int[] $pending Ids of the groups whose ID number the same save changes.
     * @return string|null The message, or null when the ID number may be saved.
     */
    public static function idnumber_error(\stdClass $group, string $idnumber, array $pending = []): ?string {
        $idnumber = trim($idnumber);
        if ($idnumber === '' || $idnumber === trim((string) $group->idnumber)) {
            return null;
        }
        if (\core_text::strlen($idnumber) > self::IDNUMBER_MAXLENGTH) {
            return get_string('maximumchars', '', self::IDNUMBER_MAXLENGTH);
        }
        $holder = groups_get_group_by_idnumber((int) $group->courseid, $idnumber);
        if (!$holder || (int) $holder->id === (int) $group->id) {
            return null;
        }
        if (in_array((int) $holder->id, $pending, true)) {
            return get_string('erroridnumberpending', 'local_groupdist');
        }
        return get_string('idnumbertaken');
    }

    /**
     * Why an enrolment key cannot be the group's, or null when it can.
     *
     * Core's rules: the site's password policy when the key changes
     * (groupenrolmentkeypolicy), and no other group of the course with the
     * same key. The length check is this plugin's own: core's form says
     * maxlength 254, the column holds 50, and both doors here are web service
     * endpoints, so an over-long key would otherwise reach the database as a
     * write error.
     *
     * @param \stdClass $group The group record (id, courseid, enrolmentkey).
     * @param string $key The new key; '' clears it.
     * @return string|null The message, or null when the key may be saved.
     */
    public static function enrolment_key_error(\stdClass $group, string $key): ?string {
        global $CFG, $DB;
        if ($key === '') {
            return null;
        }
        if (\core_text::strlen($key) > self::ENROLMENTKEY_MAXLENGTH) {
            return get_string('maximumchars', '', self::ENROLMENTKEY_MAXLENGTH);
        }
        $errmsg = '';
        $changed = (string) $group->enrolmentkey !== $key;
        if ($changed && !empty($CFG->groupenrolmentkeypolicy) && !check_password_policy($key, $errmsg)) {
            // Core wraps each broken rule in a div; the message is plain text here, one rule after another.
            $text = strip_tags(str_replace('</div>', '</div> ', $errmsg));
            return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        }
        $sql = "SELECT id FROM {groups} WHERE id <> :groupid AND courseid = :courseid AND enrolmentkey = :key";
        $params = ['groupid' => (int) $group->id, 'courseid' => (int) $group->courseid, 'key' => $key];
        if ($DB->record_exists_sql($sql, $params)) {
            return get_string('enrolmentkeyalreadyinuse', 'group');
        }
        return null;
    }

    /**
     * Whether the group's visibility and participation are locked.
     *
     * Core's invariant: once a group has members, both settings stay as they
     * were when the members joined, because they decide who can see that
     * membership. Core's form freezes the two elements and
     * core_group_update_groups throws on a change; groups_update_group() does
     * not check. Read from {groups_members} at the moment of asking, never
     * from a count the page drew earlier.
     *
     * @param int $groupid The group id.
     * @return bool True when the group has at least one member.
     */
    public static function is_locked(int $groupid): bool {
        global $DB;
        return $DB->record_exists('groups_members', ['groupid' => $groupid]);
    }

    /**
     * Whether a visibility hides the group from its own members' activities:
     * core turns participation and group messaging off under these two
     * ({@see groups_update_group()}), and its form hides both settings.
     *
     * @param int $visibility A GROUPS_VISIBILITY_* value.
     * @return bool True for "Only see own membership" and "Hidden".
     */
    public static function hides_membership(int $visibility): bool {
        return !in_array($visibility, [GROUPS_VISIBILITY_ALL, GROUPS_VISIBILITY_MEMBERS], true);
    }

    /**
     * The one rule for a group's visibility, participation and messaging, asked
     * by every door that writes them: the inline save
     * ({@see \local_groupdist\external\save_group_fields}) and the settings
     * dialog ({@see \local_groupdist\form\group_settings_form}), at validation
     * and again right before the write.
     *
     * A value outside its choices is refused (a select exports nothing for an
     * unknown option, and groups_update_group() then skips its own guard for a
     * hidden membership). Visibility and participation are locked once the
     * group has members: a change is refused, the stored value round-trips.
     * Under a visibility that hides the membership participation and messaging
     * on are refused, since core would turn them off; participation is then not
     * a locked setting, as core writes it off there whatever the members.
     *
     * @param \stdClass $group The stored group row.
     * @param array $values The values the save writes, by 'visibility', 'participation' and
     *   'messaging' (each optional, absent when the save leaves it alone), as integers.
     * @return array Lang string identifiers of this plugin, by the field refused.
     */
    public static function membership_settings_errors(\stdClass $group, array $values): array {
        $errors = [];
        $locked = null;
        $islocked = function () use (&$locked, $group): bool {
            $locked ??= self::is_locked((int) $group->id);
            return $locked;
        };
        $choices = ['visibility' => self::VISIBILITIES, 'participation' => [0, 1], 'messaging' => [0, 1]];
        foreach ($choices as $name => $allowed) {
            if (array_key_exists($name, $values) && !in_array($values[$name], $allowed, true)) {
                $errors[$name] = 'errorinvalidchoice';
            }
        }

        $stored = (int) $group->visibility;
        if (!isset($errors['visibility']) && ($values['visibility'] ?? $stored) !== $stored && $islocked()) {
            $errors['visibility'] = 'errorlockedmembers';
        }
        // The visibility the save leaves: the posted one when accepted, the stored one otherwise.
        $visibility = isset($errors['visibility']) ? $stored : ($values['visibility'] ?? $stored);

        if (array_key_exists('participation', $values) && !isset($errors['participation'])) {
            if (self::hides_membership($visibility)) {
                if ($values['participation'] === 1) {
                    $errors['participation'] = 'errorhiddenvisibility';
                }
            } else if ($values['participation'] !== (int) !empty($group->participation) && $islocked()) {
                $errors['participation'] = 'errorlockedmembers';
            }
        }
        if (($values['messaging'] ?? 0) === 1 && !isset($errors['messaging']) && self::hides_membership($visibility)) {
            $errors['messaging'] = 'errorhiddenvisibility';
        }
        return $errors;
    }

    /**
     * Whether the current user may set a group's ID number in a course, as
     * core's group form decides (it freezes the field otherwise).
     *
     * @param \core\context\course $context The course context.
     * @return bool True when the user holds moodle/course:changeidnumber there.
     */
    public static function may_change_idnumber(\core\context\course $context): bool {
        return has_capability('moodle/course:changeidnumber', $context);
    }

    /**
     * Whether the current user may switch group messaging in a course, as
     * core's group form decides (it leaves the field out otherwise).
     *
     * @param \core\context\course $context The course context.
     * @return bool True when core lets this user create group conversations there.
     */
    public static function may_set_messaging(\core\context\course $context): bool {
        global $USER;
        return \core_message\api::can_create_group_conversation((int) $USER->id, $context);
    }

    /**
     * Whether the group's messaging is on: its conversation exists and is enabled.
     *
     * @param int $groupid The group id.
     * @param \core\context\course $context The group's course context.
     * @return bool True when on.
     */
    public static function messaging_enabled(int $groupid, \core\context\course $context): bool {
        return \core_message\api::is_conversation_area_enabled('core_group', 'groups', $groupid, $context->id);
    }

    /**
     * The group's own fields this user may set from the bulk edit table.
     *
     * The name, the enrolment key, the visibility and participation for every
     * caller the page admits; the ID number and group messaging only where
     * core's form offers them ({@see self::may_change_idnumber()},
     * {@see self::may_set_messaging()}). The page draws an editor for exactly
     * these, and the save refuses the others as malformed.
     *
     * @param \core\context\course $context The course context.
     * @return string[] Field names from {@see self::FIELDS}, in its order.
     */
    public static function editable_fields(\core\context\course $context): array {
        $fields = ['name', 'enrolmentkey', 'visibility', 'participation'];
        if (self::may_change_idnumber($context)) {
            $fields[] = 'idnumber';
        }
        if (self::may_set_messaging($context)) {
            $fields[] = 'messaging';
        }
        return array_values(array_intersect(self::FIELDS, $fields));
    }
}
