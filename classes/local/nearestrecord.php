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
 * What the log keeps of one participant under a nearest rule: written and read back here only.
 *
 * It takes the place of the rule's value in the participant's row, so whatever
 * erases, copies or exports the values does the same to it. It holds whole
 * kilometres, to the group they got and to the nearest one, and which groups
 * were nearer; no address, no coordinate and no other distance, since the
 * distances to several known places give a home away.
 *
 * Groups are named by their position in the run's snapshot, never by id: a
 * restore maps the ids there, and a group may be hidden from the reader.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class nearestrecord {
    /** @var string Measured from their address. */
    public const FROM_HOME = 'home';

    /** @var string Measured from where people of another city arrive. */
    public const FROM_CITY = 'arrivalcity';

    /** @var string Measured from where people of another state arrive. */
    public const FROM_STATE = 'arrivalstate';

    /** @var string Not measured: their address has no known location. */
    public const FROM_NOWHERE = 'nowhere';

    /** @var string Not measured: a visitor, and the rule has no located arrival point for them. */
    public const FROM_NOARRIVAL = 'noarrival';

    /** @var string[] Where a measured participant is measured from. */
    private const MEASURED = [self::FROM_HOME, self::FROM_CITY, self::FROM_STATE];

    /**
     * The records of the participants a run gave a group to.
     *
     * Keys: 'from'; and for who was measured 'km' (null in a group without a
     * location) and, when a group is nearer than theirs, 'nearestkm',
     * 'nearer' (lists of positions, nearest first, one list for the groups at
     * the same distance) and 'equal' (how many of the last lists the rule
     * counts as equally near).
     *
     * @param array $rule The nearest rule.
     * @param array $measure What {@see proximity::measure()} returned for it.
     * @param array $assignments Group id => the user ids it got.
     * @param int[] $groupids The destination groups, in the order of the snapshot.
     * @return array User id => record; a participant with nothing to say of is absent.
     */
    public static function of_run(array $rule, array $measure, array $assignments, array $groupids): array {
        $positions = array_flip($groupids);
        $step = allocator::nearest_step($rule);
        $unmeasured = array_fill_keys($measure['nolocation'], ['from' => self::FROM_NOWHERE])
            + array_fill_keys($measure['noarrival'], ['from' => self::FROM_NOARRIVAL]);
        $records = [];
        foreach ($assignments as $groupid => $userids) {
            foreach ($userids as $userid) {
                if (!isset($measure['metres'][$userid])) {
                    $records[$userid] = $unmeasured[$userid] ?? null;
                    continue;
                }
                $metres = $measure['metres'][$userid];
                $own = $metres[$groupid];
                $nearer = [];
                foreach ($metres as $otherid => $distance) {
                    if ($distance !== null && ($own === null || $distance < $own)) {
                        $nearer[$distance][] = $positions[$otherid];
                    }
                }
                ksort($nearer);
                $records[$userid] = [
                    'from' => $measure['arrivals'][$userid] ?? self::FROM_HOME,
                    'km' => $own === null ? null : nearesttext::kilometres($own),
                ];
                if ($nearer) {
                    $equal = array_filter(array_keys($nearer), function (int $distance) use ($own, $step): bool {
                        return $own !== null && intdiv($distance, $step) === intdiv($own, $step);
                    });
                    $records[$userid] += [
                        'nearestkm' => nearesttext::kilometres(array_key_first($nearer)),
                        'nearer' => array_values($nearer),
                        'equal' => count($equal),
                    ];
                }
            }
        }
        return array_filter($records);
    }

    /**
     * A stored record as one reader may be told of it.
     *
     * The groups the reader may not see are left out as if the run had not had
     * them, like everywhere in the log. A restored row carries whatever its
     * file held: what does not read as a record is none.
     *
     * @param mixed $stored What the row holds in the place of the rule's value.
     * @param int[] $visible Position in the snapshot => group id, of the groups the reader sees.
     * @return array|null Keys 'from', 'km' (?int) and 'nearer': a list, nearest first, of arrays with
     *   'groups' (ids), 'equal' (bool) and 'km' (int for the nearest place of the run, null for the
     *   others); null when the row says nothing.
     */
    public static function read(mixed $stored, array $visible): ?array {
        $from = is_array($stored) ? ($stored['from'] ?? null) : null;
        if ($from === self::FROM_NOWHERE || $from === self::FROM_NOARRIVAL) {
            return ['from' => $from, 'km' => null, 'nearer' => []];
        }
        $whole = fn(mixed $number): bool => is_int($number) && $number >= 0;
        $km = is_array($stored) ? ($stored['km'] ?? null) : null;
        if (!in_array($from, self::MEASURED, true) || ($km !== null && !$whole($km))) {
            return null;
        }
        $lists = array_values(is_array($stored['nearer'] ?? null) ? $stored['nearer'] : []);
        $farther = count($lists) - ($whole($stored['equal'] ?? null) ? $stored['equal'] : 0);
        $nearestkm = $whole($stored['nearestkm'] ?? null) ? $stored['nearestkm'] : null;
        $nearer = [];
        foreach ($lists as $place => $positions) {
            $groups = [];
            foreach (array_filter(is_array($positions) ? $positions : [], 'is_int') as $position) {
                if (isset($visible[$position])) {
                    $groups[] = $visible[$position];
                }
            }
            if ($groups) {
                $nearer[] = ['groups' => $groups, 'equal' => $place >= $farther, 'km' => $place === 0 ? $nearestkm : null];
            }
        }
        return ['from' => $from, 'km' => $km, 'nearer' => $nearer];
    }
}
