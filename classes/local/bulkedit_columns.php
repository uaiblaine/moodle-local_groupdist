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

/**
 * The bulk edit table's column catalogue and the per-user choice of columns.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_groupdist\local;

use core_group\customfield\group_handler;

/**
 * Every column the bulk edit table can show, and which of them a user shows.
 *
 * The catalogue is read from the live group custom fields on every call, so a
 * field an administrator adds reaches the table on the next page load with no
 * upgrade and no cache. The user's choice is one preference holding two sets
 * (see {@see encode()}): the columns shown, or "default", and the custom fields
 * the user has already seen in the Columns menu. A custom field in neither set
 * is new: it arrives shown and its menu item says so until the user next changes
 * the columns.
 *
 * Keys are short and opaque on purpose: a custom field is "cf" and its id, never
 * its shortname, so the stored value stays within the preference column's 1333
 * characters for any realistic number of fields and needs no escaping in a CSS
 * selector. bulkedit.js writes the same format ({@see clean_preference()}).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class bulkedit_columns {
    /** @var string The preference holding the user's choice. */
    public const PREFERENCE = 'local_groupdist_bulkedit_columns';

    /** @var string The preference the choice was stored in before, as the hidden columns. */
    public const LEGACY_PREFERENCE = 'local_groupdist_bulkedit_hiddencols';

    /** @var int The length of the user_preferences value column. */
    public const MAX_LENGTH = 1333;

    /** @var string The stored shown set meaning "the default columns, whatever they are then". */
    public const DEFAULT = 'default';

    /** @var string The stored known set meaning "every field is known" (the overflow fallback). */
    public const ALL_KNOWN = '*';

    /** @var string[] Core columns in the order the table and the menu show them ('group' is always shown,
     * and 'name' adds no column: it makes the name in the first column editable); the custom fields come
     * after 'freeseats'. */
    public const CORE_KEYS = [
        'group', 'name', 'idnumber', 'members', 'freeseats', 'description', 'picture',
        'enrolmentkey', 'visibility', 'participation', 'messaging', 'groupings', 'created', 'modified',
    ];

    /** @var string[] Core columns of the default set; every custom field is in it too. */
    public const DEFAULT_CORE_KEYS = ['idnumber', 'members'];

    /** @var array Set key => its columns, core keys and custom field shortnames ('cf:' prefixed). */
    public const SETS = [
        'distribution' => [
            'members', 'cf:' . fields::SHORTNAME_SEATS, 'freeseats', 'cf:' . fields::SHORTNAME_LOCATION,
            'cf:' . fields::SHORTNAME_ADDRESS,
        ],
        'access' => ['visibility', 'participation', 'enrolmentkey', 'messaging'],
        'identity' => ['name', 'idnumber', 'description', 'picture'],
    ];

    /**
     * The column key of a group custom field.
     *
     * @param int $fieldid The custom field id.
     * @return string The key.
     */
    public static function field_key(int $fieldid): string {
        return 'cf' . $fieldid;
    }

    /**
     * Whether the Group messaging column is offered in a course.
     *
     * The column reads the conversation core keeps per group, which exists only
     * where core lets this user manage group conversations at all; elsewhere it
     * would be a column of "No" for a setting the user cannot see.
     *
     * @param \core\context\course $context The course context.
     * @return bool True when offered.
     */
    public static function offers_messaging(\core\context\course $context): bool {
        return group_rules::may_set_messaging($context);
    }

    /**
     * Whether a group custom field holds a secret: a text field core flags as a password.
     *
     * Core masks such a value in its own form only; the bulk edit table holds it
     * in the page only while its column is named shown ({@see read()}).
     *
     * @param \core_customfield\field_controller $field The field.
     * @return bool True for a password-type text field.
     */
    public static function is_password_field(\core_customfield\field_controller $field): bool {
        return $field->get('type') === 'text' && !empty($field->get_configdata_property('ispassword'));
    }

    /**
     * Every column of the table, in order.
     *
     * @param \core\context\course $context The course whose table this is.
     * @return array List of column descriptors: key, label, core (bool), fixed
     *   (always shown), editable (inline, for this user), secret (its values reach
     *   the page only while it is shown: the enrolment key and password fields),
     *   fieldid and shortname (custom fields).
     */
    public static function catalogue(\core\context\course $context): array {
        $editable = group_rules::editable_fields($context);
        $core = [];
        foreach (self::CORE_KEYS as $key) {
            if ($key === 'messaging' && !self::offers_messaging($context)) {
                continue;
            }
            $core[] = [
                'key' => $key,
                'label' => get_string('column' . $key, 'local_groupdist'),
                'core' => true,
                'fixed' => $key === 'group',
                // A core column edits the group field of its own name ({@see group_rules::FIELDS}).
                'editable' => in_array($key, $editable, true),
                'secret' => $key === 'enrolmentkey',
                'fieldid' => 0,
                'shortname' => '',
            ];
        }
        $fields = [];
        foreach (\local_groupdist\output\bulkedit_page::get_field_columns() as $field) {
            $fields[] = [
                'key' => $field['key'],
                'label' => $field['label'],
                'core' => false,
                // Seats stays visible: it is the capacity field the distribution reads.
                'fixed' => $field['isseats'],
                'editable' => !$field['isreadonly'],
                'secret' => $field['ispassword'],
                'fieldid' => $field['fieldid'],
                'shortname' => $field['shortname'],
            ];
        }
        // The custom fields sit after Free seats, the capacity columns side by side; the other core columns follow.
        $split = array_search('freeseats', array_column($core, 'key'), true) + 1;
        return array_merge(array_slice($core, 0, $split), $fields, array_slice($core, $split));
    }

    /**
     * The default columns of a catalogue: ID, Members and every custom field but a secret one.
     *
     * A password field is left out as the enrolment key is: its values travel
     * only while the user names its column shown.
     *
     * @param array $catalogue Columns from {@see catalogue()}.
     * @return string[] The keys, fixed ones included, in catalogue order.
     */
    public static function default_keys(array $catalogue): array {
        $keys = [];
        foreach ($catalogue as $column) {
            $field = !$column['core'] && !$column['secret'];
            if ($column['fixed'] || $field || in_array($column['key'], self::DEFAULT_CORE_KEYS, true)) {
                $keys[] = $column['key'];
            }
        }
        return $keys;
    }

    /**
     * The sets the Columns menu offers, each with the keys it shows.
     *
     * A set replaces the chosen columns. Its members missing from this
     * catalogue (Group messaging where it is not offered, a deleted Location
     * field) are left out, and a set left with nothing of its own is dropped.
     *
     * @param array $catalogue Columns from {@see catalogue()}.
     * @return array List of key, label and keys (fixed ones included, in catalogue order).
     */
    public static function sets(array $catalogue): array {
        $sets = [];
        foreach (self::SETS as $setkey => $members) {
            $wanted = [];
            foreach ($catalogue as $column) {
                $name = $column['core'] ? $column['key'] : 'cf:' . $column['shortname'];
                if ($column['fixed'] || in_array($name, $members, true)) {
                    $wanted[] = $column['key'];
                }
            }
            $fixed = array_column(array_filter($catalogue, fn(array $column): bool => $column['fixed']), 'key');
            if (array_diff($wanted, $fixed)) {
                $sets[] = [
                    'key' => $setkey,
                    'label' => get_string('columnset' . $setkey, 'local_groupdist'),
                    'keys' => $wanted,
                ];
            }
        }
        return $sets;
    }

    /**
     * Encode a choice as the stored preference value.
     *
     * The value is "<shown>;<known>": shown is "default" or the shown keys, and
     * known the ids of the custom fields the user has seen, comma-separated, or
     * "*" when the full list would not fit the column (no field is then shown as
     * new, which is the harmless way to lose that list).
     *
     * @param string[]|null $shown Shown keys, or null for the default columns.
     * @param int[] $knownids Ids of the custom fields the user has seen.
     * @return string The value, at most {@see MAX_LENGTH} characters.
     */
    public static function encode(?array $shown, array $knownids): string {
        $head = $shown === null ? self::DEFAULT : implode(',', $shown);
        $known = implode(',', array_map('intval', $knownids));
        $value = $head . ';' . $known;
        if (\core_text::strlen($value) > self::MAX_LENGTH) {
            $value = $head . ';' . self::ALL_KNOWN;
        }
        if (\core_text::strlen($value) > self::MAX_LENGTH) {
            // Shown keys alone past 1333 characters: only "default" is left to store.
            $value = self::DEFAULT . ';' . self::ALL_KNOWN;
        }
        return $value;
    }

    /**
     * The preference's clean callback: the value itself when well formed, else null.
     *
     * Core's REST route refuses a write whose cleaned value differs from the one
     * sent, so this is the identity on every value bulkedit.js writes and turns
     * anything else into null, which the route refuses and the web service stores
     * as "no preference" (the default columns). It checks the grammar only; the
     * keys are matched against the live catalogue on every read ({@see read()}),
     * so a well-formed value naming columns that do not exist shows nothing else.
     *
     * @param mixed $value The value after the type's clean_param().
     * @return string|null The value, or null when malformed.
     */
    public static function clean_preference($value): ?string {
        if (!is_string($value) || \core_text::strlen($value) > self::MAX_LENGTH) {
            return null;
        }
        // Possessive quantifiers: the value is posted, and the match stays linear.
        if (preg_match('/^(?:default|(?:[a-z0-9]++(?:,[a-z0-9]++)*+)?);(?:\*|(?:[0-9]++(?:,[0-9]++)*+)?)$/D', $value) !== 1) {
            return null;
        }
        return $value;
    }

    /**
     * Decode a stored value.
     *
     * @param string|null $value The stored value.
     * @return array|null Null when there is none or it is malformed; else shown
     *   (string[] or null for the default) and known (int[], or null for "all").
     */
    public static function decode(?string $value): ?array {
        if ($value === null || self::clean_preference($value) === null) {
            return null;
        }
        [$head, $tail] = explode(';', $value, 2);
        return [
            'shown' => $head === self::DEFAULT ? null : array_values(array_filter(explode(',', $head), 'strlen')),
            'known' => $tail === self::ALL_KNOWN ? null : array_map('intval', array_filter(explode(',', $tail), 'strlen')),
        ];
    }

    /**
     * Which columns a user shows, and which of them are new to that user.
     *
     * @param array $catalogue Columns from {@see catalogue()}.
     * @param int|null $userid The user, the current one by default.
     * @return array Keys: shown (keys in catalogue order, fixed ones included),
     *   isdefault (bool), new (keys of custom fields the user has not seen) and
     *   value (the stored value or '', for the client to start from).
     */
    public static function read(array $catalogue, ?int $userid = null): array {
        $stored = get_user_preferences(self::PREFERENCE, null, $userid);
        $choice = self::decode($stored);
        $default = self::default_keys($catalogue);
        if ($choice === null) {
            // Nothing chosen yet: the default columns, and nothing is "new" on a first visit.
            return ['shown' => $default, 'isdefault' => true, 'new' => [], 'value' => ''];
        }

        $new = [];
        if ($choice['known'] !== null) {
            foreach ($catalogue as $column) {
                if (!$column['core'] && !in_array($column['fieldid'], $choice['known'], true)) {
                    $new[] = $column['key'];
                }
            }
        }
        if ($choice['shown'] === null) {
            return ['shown' => $default, 'isdefault' => true, 'new' => $new, 'value' => (string) $stored];
        }
        $shown = [];
        foreach ($catalogue as $column) {
            // A new field arrives shown, as every custom field does by default, unless it holds a secret.
            $arrives = !$column['secret'] && in_array($column['key'], $new, true);
            if ($column['fixed'] || in_array($column['key'], $choice['shown'], true) || $arrives) {
                $shown[] = $column['key'];
            }
        }
        return ['shown' => $shown, 'isdefault' => false, 'new' => $new, 'value' => (string) $stored];
    }

    /**
     * Move every user's legacy hidden-columns preference to the new one.
     *
     * The legacy value listed the columns a user collapsed ("id", "members" and
     * "cf_<shortname>"), every other column showing. Its translation is the
     * default columns minus those, kept as "default" when nothing was hidden; the
     * user has seen every custom field that exists now. A legacy key naming a
     * field that no longer exists is dropped. Called from the upgrade step, so
     * no page ever writes a preference while it renders.
     *
     * @return int The number of users migrated.
     */
    public static function migrate_legacy_preferences(): int {
        global $DB;

        $fields = [];
        $secret = [];
        foreach (group_handler::create()->get_fields() as $field) {
            $fields[$field->get('shortname')] = (int) $field->get('id');
            if (self::is_password_field($field)) {
                $secret[] = self::field_key((int) $field->get('id'));
            }
        }
        $legacy = ['id' => 'idnumber', 'members' => 'members'];
        foreach ($fields as $shortname => $id) {
            $legacy['cf_' . $shortname] = self::field_key($id);
        }
        // The default set as default_keys() would build it, without a course: no core column depends on one.
        $default = array_merge(
            self::DEFAULT_CORE_KEYS,
            array_diff(array_map([self::class, 'field_key'], array_values($fields)), $secret)
        );
        $seats = isset($fields[fields::SHORTNAME_SEATS]) ? self::field_key($fields[fields::SHORTNAME_SEATS]) : '';

        $migrated = 0;
        $rows = $DB->get_recordset('user_preferences', ['name' => self::LEGACY_PREFERENCE], 'id', 'id, userid, value');
        foreach ($rows as $row) {
            $hidden = [];
            foreach (explode(',', (string) $row->value) as $key) {
                if (isset($legacy[$key]) && $legacy[$key] !== $seats) {
                    $hidden[] = $legacy[$key];
                }
            }
            $shown = $hidden ? array_values(array_diff($default, $hidden)) : null;
            if (get_user_preferences(self::PREFERENCE, null, (int) $row->userid) === null) {
                set_user_preference(self::PREFERENCE, self::encode($shown, array_values($fields)), (int) $row->userid);
            }
            unset_user_preference(self::LEGACY_PREFERENCE, (int) $row->userid);
            $migrated++;
        }
        $rows->close();
        return $migrated;
    }
}
