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

use core_customfield\api;
use core_customfield\data_controller;
use core_customfield\field_controller;

/**
 * What a group has: the group custom fields a suited rule can ask for.
 *
 * A check box field says that a group has the feature or not. A number field
 * says how many people it serves there ("Parking spaces: 40"), so it is a
 * supply that the members who need it use up; empty or zero is none, unlike
 * the seats field, where empty means no limit.
 *
 * The site may already have such fields; the ones of PRESETS are created for
 * it when the administrator asks ({@see fields::create_chosen_features()}).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class features {
    /** @var string[] Custom field types that state a feature. */
    public const TYPES = ['checkbox', 'number'];

    /** @var array Fields the plugin can create, by setting key: the shortname and the type of each. */
    public const PRESETS = [
        'parking' => ['shortname' => 'groupdist_parking', 'type' => 'number'],
        'twowheelers' => ['shortname' => 'groupdist_twowheelers', 'type' => 'number'],
        'station' => ['shortname' => 'groupdist_station', 'type' => 'checkbox'],
        'dropoff' => ['shortname' => 'groupdist_dropoff', 'type' => 'checkbox'],
        'latestart' => ['shortname' => 'groupdist_latestart', 'type' => 'checkbox'],
        'visitors' => ['shortname' => 'groupdist_visitors', 'type' => 'checkbox'],
        'stepfree' => ['shortname' => 'groupdist_stepfree', 'type' => 'checkbox'],
        'specialservice' => ['shortname' => 'groupdist_specialservice', 'type' => 'number'],
        'computers' => ['shortname' => 'groupdist_computers', 'type' => 'number'],
    ];

    /** @var int Group ids read per query. */
    private const LOOKUP_CHUNK = 1000;

    /**
     * The names of the fields the plugin can create, in the current language.
     *
     * @return array Preset key => name.
     */
    public static function preset_names(): array {
        return [
            'parking' => get_string('featureparking', 'local_groupdist'),
            'twowheelers' => get_string('featuretwowheelers', 'local_groupdist'),
            'station' => get_string('featurestation', 'local_groupdist'),
            'dropoff' => get_string('featuredropoff', 'local_groupdist'),
            'latestart' => get_string('featurelatestart', 'local_groupdist'),
            'visitors' => get_string('featurevisitors', 'local_groupdist'),
            'stepfree' => get_string('featurestepfree', 'local_groupdist'),
            'specialservice' => get_string('featurespecialservice', 'local_groupdist'),
            'computers' => get_string('featurecomputers', 'local_groupdist'),
        ];
    }

    /**
     * The features the acting user may put into a rule.
     *
     * The seats field is not one: it is the capacity every rule already respects.
     *
     * @param \core\context\course $context The course context.
     * @return array Field id => array with 'id', 'type' and 'label' (plain spelling), in the fields' own order.
     */
    public static function get_offered(\core\context\course $context): array {
        if (!access::may_read_group_fields($context)) {
            return [];
        }
        $features = [];
        foreach (self::get_fields() as $fieldid => $field) {
            $features[$fieldid] = [
                'id' => $fieldid,
                'type' => $field->get('type'),
                'label' => plaintext::format($field->get('name'), \core\context\system::instance()),
            ];
        }
        return $features;
    }

    /**
     * Every group custom field that states a feature, keyed by id.
     *
     * Read through the api for the reason {@see fields} gives: the handler
     * memoises its list for the request.
     *
     * @return field_controller[] The fields.
     */
    private static function get_fields(): array {
        $fields = [];
        foreach (api::get_categories_with_fields('core_group', 'group', 0) as $category) {
            foreach ($category->get_fields() as $field) {
                if (
                    in_array($field->get('type'), self::TYPES, true)
                    && $field->get('shortname') !== fields::SHORTNAME_SEATS
                ) {
                    $fields[(int) $field->get('id')] = $field;
                }
            }
        }
        return $fields;
    }

    /**
     * What each group has of some features.
     *
     * A group whose settings were never saved since the field exists has no
     * row, and counts with the field's default, as core shows it.
     *
     * @param array $groupids Group ids.
     * @param array $fieldids Feature field ids; one that is no longer a feature reads as absent everywhere.
     * @return array Group id => field id => array with 'has' (bool) and 'total'
     *   (?int, how many people it serves; null for a check box, which sets no limit).
     */
    public static function get_values(array $groupids, array $fieldids): array {
        global $DB;

        $result = [];
        $known = self::get_fields();
        foreach ($fieldids as $fieldid) {
            $field = $known[$fieldid] ?? null;
            $default = $field ? data_controller::create(0, null, $field)->get_default_value() : null;
            foreach ($groupids as $groupid) {
                $result[$groupid][$fieldid] = self::read($field, $default);
            }
        }
        $wanted = array_intersect($fieldids, array_keys($known));
        if (!$wanted || !$groupids) {
            return $result;
        }

        [$fieldsql, $fieldparams] = $DB->get_in_or_equal($wanted, SQL_PARAMS_NAMED, 'f');
        foreach (array_chunk($groupids, self::LOOKUP_CHUNK) as $chunk) {
            [$groupsql, $groupparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'g');
            $rows = $DB->get_records_sql(
                "SELECT id, fieldid, instanceid, intvalue, decvalue
                   FROM {customfield_data}
                  WHERE fieldid {$fieldsql} AND instanceid {$groupsql}
                    AND component = :component AND area = :area",
                $fieldparams + $groupparams + ['component' => 'core_group', 'area' => 'group']
            );
            foreach ($rows as $row) {
                $field = $known[(int) $row->fieldid];
                $value = ($field->get('type') === 'number') ? $row->decvalue : $row->intvalue;
                $result[(int) $row->instanceid][(int) $row->fieldid] = self::read($field, $value);
            }
        }
        return $result;
    }

    /**
     * One stored value as a feature.
     *
     * @param field_controller|null $field The field; null when it is gone.
     * @param mixed $value The stored or default value.
     * @return array Keys 'has' and 'total', as {@see self::get_values()} describes them.
     */
    private static function read(?field_controller $field, $value): array {
        if ($field && $field->get('type') === 'number') {
            $total = max(0, (int) $value);
            return ['has' => $total > 0, 'total' => $total];
        }
        return ['has' => $field !== null && !empty($value), 'total' => null];
    }
}
