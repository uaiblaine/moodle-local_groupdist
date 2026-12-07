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
 * The widths a user gives the columns of the bulk edit table.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_groupdist\local;

/**
 * Each column's default and minimum width, and the widths a user stored.
 *
 * The preference holds "key:px" entries joined by commas, or nothing: the keys
 * are the catalogue's ({@see bulkedit_columns::catalogue()}), a custom field as
 * "cf" and its id, and only a width that differs from the column's default is
 * stored. bulkedit.js writes it ({@see clean_preference()}); the page reads it
 * against the live catalogue on every load ({@see read()}).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class bulkedit_widths {
    /** @var string The preference holding the user's widths. */
    public const PREFERENCE = 'local_groupdist_bulkedit_widths';

    /** @var int The narrowest width any column takes, in pixels; bulkedit.js holds the same bound. */
    public const MIN = 80;

    /** @var int The widest width any column takes, in pixels; bulkedit.js holds the same bound. */
    public const MAX = 800;

    /** @var int The narrowest a date column takes: a date with its year must stay readable (D124). */
    public const MIN_DATE = 104;

    /** @var int The narrowest the first column takes: it carries the row box and the picture (D162). */
    public const MIN_FIRST = 200;

    /** @var string The column that leads every row. */
    public const FIRST_KEY = 'group';

    /** @var int The width of the row action column, which is neither resized nor stored. */
    public const ACTIONS_WIDTH = 110;

    /** @var array Core column key => default width in pixels; 'name' draws no column of its own. */
    public const CORE_DEFAULTS = [
        'group' => 280,
        'idnumber' => 160,
        'members' => 120,
        'freeseats' => 120,
        'description' => 280,
        'picture' => 120,
        'enrolmentkey' => 240,
        'visibility' => 200,
        'participation' => 140,
        'messaging' => 140,
        'groupings' => 200,
        'created' => 160,
        'modified' => 160,
    ];

    /** @var string[] Core columns holding a date. */
    public const CORE_DATES = ['created', 'modified'];

    /** @var array Custom field type => default width in pixels; any other type takes FIELD_DEFAULT. */
    public const FIELD_DEFAULTS = [
        'number' => 130,
        'checkbox' => 120,
        'select' => 180,
        'date' => 160,
        'textarea' => 240,
        'text' => 200,
    ];

    /** @var int The default width of a custom field of a type FIELD_DEFAULTS does not name. */
    public const FIELD_DEFAULT = 180;

    /**
     * Each resizable column's default and minimum width.
     *
     * @param array $catalogue Columns from {@see bulkedit_columns::catalogue()}.
     * @param array $fieldcolumns Custom field columns from
     *   {@see \local_groupdist\output\bulkedit_page::get_field_columns()}, for their types.
     * @return array Map column key => ['default' => int, 'min' => int], in catalogue order.
     */
    public static function sizing(array $catalogue, array $fieldcolumns): array {
        $types = array_column($fieldcolumns, 'type', 'key');
        $sizing = [];
        foreach ($catalogue as $column) {
            $key = $column['key'];
            if ($column['core']) {
                if (!isset(self::CORE_DEFAULTS[$key])) {
                    // Group name: it makes the first column's name editable and adds no column.
                    continue;
                }
                $default = self::CORE_DEFAULTS[$key];
                $isdate = in_array($key, self::CORE_DATES, true);
            } else {
                $type = $types[$key] ?? '';
                $default = self::FIELD_DEFAULTS[$type] ?? self::FIELD_DEFAULT;
                $isdate = $type === 'date';
            }
            $min = self::MIN;
            if ($key === self::FIRST_KEY) {
                $min = self::MIN_FIRST;
            } else if ($isdate) {
                $min = self::MIN_DATE;
            }
            $sizing[$key] = ['default' => $default, 'min' => $min];
        }
        return $sizing;
    }

    /**
     * The preference's clean callback: the value itself when well formed, else null.
     *
     * Core's REST route refuses a write whose cleaned value differs from the one
     * sent, so this is the identity on every value bulkedit.js writes and turns
     * anything else into null. Only the grammar and the global bounds are checked
     * here; the keys and each column's own minimum are applied on every read
     * ({@see read()}), against the catalogue of that moment.
     *
     * @param mixed $value The value after the type's clean_param().
     * @return string|null The value, or null when malformed.
     */
    public static function clean_preference($value): ?string {
        if (!is_string($value) || \core_text::strlen($value) > bulkedit_columns::MAX_LENGTH) {
            return null;
        }
        if ($value === '') {
            return $value;
        }
        // Possessive quantifiers: the value is posted, and the match stays linear. No leading zero, one spelling per width.
        if (preg_match('/^[a-z0-9]++:[1-9][0-9]{1,2}+(?:,[a-z0-9]++:[1-9][0-9]{1,2}+)*+$/D', $value) !== 1) {
            return null;
        }
        $seen = [];
        foreach (explode(',', $value) as $entry) {
            [$key, $px] = explode(':', $entry);
            if (isset($seen[$key]) || (int) $px < self::MIN || (int) $px > self::MAX) {
                return null;
            }
            $seen[$key] = true;
        }
        return $value;
    }

    /**
     * Decode a stored value.
     *
     * @param string|null $value The stored value.
     * @return array Map key => width; empty when there is none or it is malformed.
     */
    public static function decode(?string $value): array {
        if ($value === null || $value === '' || self::clean_preference($value) === null) {
            return [];
        }
        $widths = [];
        foreach (explode(',', $value) as $entry) {
            [$key, $px] = explode(':', $entry);
            $widths[$key] = (int) $px;
        }
        return $widths;
    }

    /**
     * The widths a user stored, for the columns that exist now.
     *
     * A key the sizing does not hold (a deleted field, a forged key, the row
     * action column) gives nothing, and a width below its column's own minimum
     * is raised to it: the grammar holds the global bounds only.
     *
     * @param array $sizing Column sizing from {@see sizing()}, built from the live catalogue.
     * @param int|null $userid The user, the current one by default.
     * @return array Map column key => width, in the sizing's order.
     */
    public static function read(array $sizing, ?int $userid = null): array {
        $stored = self::decode(get_user_preferences(self::PREFERENCE, null, $userid));
        $widths = [];
        foreach ($sizing as $key => $size) {
            if (isset($stored[$key])) {
                $widths[$key] = min(max($stored[$key], $size['min']), self::MAX);
            }
        }
        return $widths;
    }
}
