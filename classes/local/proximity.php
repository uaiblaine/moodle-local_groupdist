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
 * The one door to the address plugins, which are optional.
 *
 * local_address knows where an address is and how far two of them are;
 * profilefield_address and customfield_address store the addresses of the
 * participants and of the groups. Nothing else in this plugin names them, and
 * without any of the three this class says that the nearest mode is not
 * available, which is all the rest of the plugin asks.
 *
 * The library answers any caller, so who may use an address is decided here
 * ({@see self::get_precision()}). An address or a coordinate never leaves this
 * class. One person's distance leaves it as the metres the allocator is given,
 * and the log keeps it in whole kilometres ({@see nearestrecord}).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class proximity {
    /** @var string The field type of an address, for people and for groups alike. */
    public const FIELD_TYPE = 'address';

    /** @var string Precision: homes are measured from where they are. */
    public const EXACT = 'exact';

    /** @var string Precision: homes are measured from the centre of a cell of about one kilometre. */
    public const CELL = 'cell';

    /** @var string The class of the library that other plugins use. */
    private const LIBRARY = '\local_address\api';

    /** @var int The least version of that class with everything used here. */
    private const LIBRARY_VERSION = 1;

    /** @var string The capability to measure from an address without reading it. */
    private const CAPABILITY = 'local/address:usedistance';

    /** @var string The plugin that stores the participants' addresses. */
    private const PEOPLE = 'profilefield_address';

    /** @var string The plugin that stores the groups' addresses. */
    private const GROUPS = 'customfield_address';

    /** @var string|null The class a test puts in the library's place; null for the library. */
    private static ?string $replacement = null;

    /**
     * Put another class in the library's place, or a name that is no class to do without it.
     *
     * @param string|null $classname The class; null gives the library back.
     * @return void
     * @throws \coding_exception Outside a unit test.
     */
    public static function replace_library(?string $classname): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('Only a unit test replaces the address library.');
        }
        self::$replacement = $classname;
    }

    /**
     * The library's class, when it is there and recent enough.
     *
     * @return string|null The class name.
     */
    private static function library(): ?string {
        $classname = self::$replacement ?? self::LIBRARY;
        if (!class_exists($classname) || !defined($classname . '::VERSION')) {
            return null;
        }
        return constant($classname . '::VERSION') >= self::LIBRARY_VERSION ? $classname : null;
    }

    /**
     * Whether a distribution can go by distance on this site.
     *
     * @return bool True with the library and both field types installed.
     */
    public static function is_available(): bool {
        return self::library() !== null
            && get_config(self::PEOPLE, 'version')
            && \core_component::get_component_directory(self::PEOPLE) !== null
            && self::has_group_field_type();
    }

    /**
     * Whether a group can have an address field.
     *
     * Installed, not only on disk: the fields are provisioned during an
     * upgrade too, when the code of the type may be there before its tables.
     *
     * @return bool True when the type is installed and enabled.
     */
    public static function has_group_field_type(): bool {
        return self::library() !== null
            && isset(\core\plugininfo\customfield::get_enabled_plugins()[self::FIELD_TYPE])
            && class_exists('\\' . self::GROUPS . '\field_controller');
    }

    /**
     * Whether a source is a custom profile field that holds an address.
     *
     * @param string $source The source encoding.
     * @return bool True for an address field.
     */
    public static function is_address_source(string $source): bool {
        global $CFG;

        $fieldid = ruleset::source_profile_fieldid($source);
        if (!$fieldid) {
            return false;
        }
        require_once($CFG->dirroot . '/user/profile/lib.php');
        return (profile_get_custom_fields()[$fieldid]->datatype ?? '') === self::FIELD_TYPE;
    }

    /**
     * How exactly the acting user may measure from an address field.
     *
     * Whoever may read the field, by the rule of every other source, measures
     * from the addresses. Whoever holds only the capability measures from
     * cells: somebody who moves a group's address and reads the distances again
     * and again would otherwise find the home. It is asked whether or not the
     * mode is available, since the log is read after the library is gone too.
     *
     * @param string $source The source encoding.
     * @param \core\context\course $context The course context.
     * @return string EXACT, CELL, or '' when they may not use it or it is no address field.
     */
    public static function get_precision(string $source, \core\context\course $context): string {
        if (!self::is_address_source($source)) {
            return '';
        }
        if (profilefields::is_allowed($source, $context)) {
            return self::EXACT;
        }
        return (get_capability_info(self::CAPABILITY) && has_capability(self::CAPABILITY, $context)) ? self::CELL : '';
    }

    /**
     * The address fields the acting user may put into a nearest rule.
     *
     * They also need core's right to see the groups' custom fields, as the
     * features of a suited rule do: how far a group is tells where it is.
     *
     * @param \core\context\course $context The course context.
     * @return array Source key => array with 'value' (the key), 'label' (plain) and 'precision'
     *   (EXACT or CELL); [] when the mode is not available.
     */
    public static function get_sources(\core\context\course $context): array {
        global $CFG;

        if (!self::is_available() || !access::may_read_group_fields($context)) {
            return [];
        }
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $sources = [];
        foreach (profile_get_custom_fields() as $field) {
            if ($field->datatype !== self::FIELD_TYPE) {
                continue;
            }
            $source = 'profile_' . (int) $field->id;
            $precision = self::get_precision($source, $context);
            if ($precision !== '') {
                $sources[$source] = [
                    'value' => $source,
                    'label' => plaintext::format($field->name, \core\context\system::instance()),
                    'precision' => $precision,
                ];
            }
        }
        return $sources;
    }

    /**
     * Whether the acting user may put a source into a new nearest rule.
     *
     * @param string $source The source encoding.
     * @param \core\context\course $context The course context.
     * @return bool True when they may.
     */
    public static function may_use_source(string $source, \core\context\course $context): bool {
        return isset(self::get_sources($context)[$source]);
    }

    /**
     * How far each participant is from each destination group, for one nearest rule.
     *
     * @param array $rule The nearest rule.
     * @param int[] $userids The participants.
     * @param int[] $groupids The destination groups.
     * @param \core\context\course $context The course context.
     * @return array What {@see self::compare()} returns; without the library, nobody is located.
     */
    public static function measure(array $rule, array $userids, array $groupids, \core\context\course $context): array {
        $library = self::library();
        if (!$library) {
            return self::compare($rule, array_fill_keys($userids, null), array_fill_keys($groupids, null));
        }
        $homes = array_fill_keys($userids, null);
        $homes = array_replace(
            $homes,
            $library::get_locations(self::PEOPLE, ruleset::source_profile_fieldid($rule['source']), $userids)
        );
        // Anything but the right to read the field measures from cells.
        if (self::get_precision($rule['source'], $context) !== self::EXACT) {
            $homes = array_map(fn(?object $home): ?object => $home?->snap(), $homes);
        }
        return self::compare($rule, $homes, array_replace(array_fill_keys($groupids, null), self::group_locations($groupids)));
    }

    /**
     * The distances of a nearest rule, from locations.
     *
     * A participant farther than 'far' from every group is a visitor, measured
     * from where the visitors of their city or state arrive. Nobody is
     * measured from a place that is not known, and without a located group
     * there is nothing to measure to.
     *
     * @param array $rule The nearest rule.
     * @param array $homes User id => the library's location of their address, or null.
     * @param array $groups Group id => the library's location of its address, or null.
     * @return array Keys 'metres' (user id => group id => whole metres, null for a group without a
     *   location; a participant who is not measured is absent), 'located' (group id => bool),
     *   'arrivals' (user id => 'arrivalcity' or 'arrivalstate', for the visitors measured from there),
     *   'nolocation' (user ids of no known location) and 'noarrival' (ids of visitors without a
     *   located arrival point).
     */
    public static function compare(array $rule, array $homes, array $groups): array {
        $library = self::library();
        $located = array_filter($groups, fn(?object $group): bool => $group !== null && $group->is_located());
        $result = [
            'metres' => [],
            'located' => array_map(fn(?object $group): bool => $group !== null && $group->is_located(), $groups),
            'arrivals' => [],
            'nolocation' => [],
            'noarrival' => [],
        ];
        $measure = function (object $from) use ($library, $located): array {
            return array_map(fn(object $group): int => $library::distance($from, $group), $located);
        };
        // The two arrival points, each located once: an empty list for one that is not known.
        $arrivals = [];
        $nowhere = array_fill_keys(array_keys($groups), null);
        foreach ($homes as $userid => $home) {
            if ($home === null || !$home->is_located()) {
                $result['nolocation'][] = $userid;
                continue;
            }
            if (!$located) {
                continue;
            }
            $metres = $measure($home);
            if ($rule['far'] > 0 && min($metres) > $rule['far'] * 1000) {
                $key = self::is_from_elsewhere($home, $located) ? 'arrivalstate' : 'arrivalcity';
                if (!isset($arrivals[$key])) {
                    $point = ($rule[$key] === '') ? null : $library::locate_text($rule[$key]);
                    $arrivals[$key] = ($point && $point->is_located()) ? $measure($point) : [];
                }
                $metres = $arrivals[$key];
                if (!$metres) {
                    $result['noarrival'][] = $userid;
                    continue;
                }
                $result['arrivals'][$userid] = $key;
            }
            // The order of the groups given, whatever order the library answers in.
            $result['metres'][$userid] = array_replace($nowhere, $metres);
        }
        return $result;
    }

    /**
     * Whether a home is in another state or country than every group.
     *
     * What is not known decides nothing: such a visitor comes from another city.
     *
     * @param object $home The home's location.
     * @param object[] $groups The located groups' locations.
     * @return bool True when it is elsewhere than all of them.
     */
    private static function is_from_elsewhere(object $home, array $groups): bool {
        $differ = function (string $a, string $b): bool {
            [$a, $b] = [ruleset::comparable($a), ruleset::comparable($b)];
            return $a !== '' && $b !== '' && $a !== $b;
        };
        foreach ($groups as $group) {
            if (!$differ($home->country, $group->country) && !$differ($home->state, $group->state)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether a text names a place that somebody can be measured from.
     *
     * What {@see self::compare()} asks of an arrival point. Nothing leaves the site.
     *
     * @param string $text Coordinates, a postcode or an address.
     * @return bool True when it is located; never without the library.
     */
    public static function is_place(string $text): bool {
        $library = self::library();
        return $library !== null && $library::locate_text($text)->is_located();
    }

    /**
     * How many participants and groups a nearest rule could measure, before it runs.
     *
     * @param string $source The address field.
     * @param int[] $userids The participants.
     * @param int[] $groupids The destination groups.
     * @param \core\context\course $context The course context.
     * @return array Keys 'people' (counts 'total', 'located', 'city' (only the town is known),
     *   'expired', 'removed' (by the person) and 'none' (no address, or one nothing locates)),
     *   'groups' (counts 'total' and 'located'), 'renewable' (locations that ran out, of both) and
     *   'canrenew' (whether the site can ask for them again).
     * @throws \invalid_parameter_exception When the acting user may not use the field.
     */
    public static function get_coverage(string $source, array $userids, array $groupids, \core\context\course $context): array {
        $library = self::require_source($source, $context);
        $people = ['total' => count($userids), 'located' => 0, 'city' => 0, 'expired' => 0, 'removed' => 0, 'none' => 0];
        $homes = $library::get_locations(self::PEOPLE, ruleset::source_profile_fieldid($source), $userids);
        foreach ($homes as $location) {
            $people[self::coverage_key($location)]++;
        }
        $groups = ['total' => count($groupids), 'located' => 0];
        $renewable = $people['expired'];
        foreach (self::group_locations($groupids) as $location) {
            $key = self::coverage_key($location);
            $groups['located'] += ($key === 'located') ? 1 : 0;
            $renewable += ($key === 'expired') ? 1 : 0;
        }
        return [
            'people' => $people,
            'groups' => $groups,
            'renewable' => $renewable,
            'canrenew' => $library::can_refresh(),
        ];
    }

    /**
     * Ask for the locations that ran out again, in the background.
     *
     * @param string $source The address field.
     * @param int[] $userids The participants.
     * @param int[] $groupids The destination groups.
     * @param \core\context\course $context The course context.
     * @return int How many were asked for; 0 when the site cannot.
     * @throws \invalid_parameter_exception When the acting user may not use the field.
     */
    public static function request_renewal(string $source, array $userids, array $groupids, \core\context\course $context): int {
        $library = self::require_source($source, $context);
        $queued = $library::request_refresh(self::PEOPLE, ruleset::source_profile_fieldid($source), $userids);
        $field = fields::get_address_field();
        return $queued + ($field ? $library::request_refresh(self::GROUPS, (int) $field->get('id'), $groupids) : 0);
    }

    /**
     * Refuse a user who may not measure from a source, as the preview refuses a rule they may not use.
     *
     * @param string $source The source encoding.
     * @param \core\context\course $context The course context.
     * @return string The library's class.
     * @throws \invalid_parameter_exception When they may not, or the mode is not available.
     */
    private static function require_source(string $source, \core\context\course $context): string {
        if (!self::may_use_source($source, $context)) {
            throw new \invalid_parameter_exception('affinityrules');
        }
        return self::library();
    }

    /**
     * What one location counts as in the coverage.
     *
     * @param object $location The location.
     * @return string A key of its 'people' counts.
     */
    private static function coverage_key(object $location): string {
        return match ($location->status) {
            $location::LOCATED => 'located',
            $location::CITY => 'city',
            $location::EXPIRED => 'expired',
            $location::REMOVED => 'removed',
            default => 'none',
        };
    }

    /**
     * Where the groups are, by their Address field.
     *
     * @param int[] $groupids The groups.
     * @return object[] Location by group id; [] when the groups have no such field.
     */
    private static function group_locations(array $groupids): array {
        $field = fields::get_address_field();
        return $field ? self::library()::get_locations(self::GROUPS, (int) $field->get('id'), $groupids) : [];
    }
}
