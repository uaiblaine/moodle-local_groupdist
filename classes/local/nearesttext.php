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
 * The words of a nearest rule: what it asks, and what became of it.
 *
 * Shared by the preview, which words a rule of the live course, and by the
 * distribution log, which words a recorded one. The return values are plain
 * text: every sink escapes for itself. None of them holds a participant's or a
 * group's address; the arrival points are what the teacher wrote in the rule.
 * One participant's distance is told by {@see self::why()} alone.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class nearesttext {
    /** @var string[] The warnings a nearest rule gives. */
    public const WARNING_TYPES = [
        distribution::WARNING_NOLOCATION,
        distribution::WARNING_NOARRIVAL,
        distribution::WARNING_NOGROUPLOCATION,
    ];

    /** @var int The fewest measured participants whose average and longest distance are told to anybody. */
    public const MIN_MEASURED = 3;

    /**
     * The whole rule in one line: from which address, how finely, and what of who lives far.
     *
     * @param array $rule The nearest rule, as the ruleset holds it.
     * @param string $field The name of its source, plain.
     * @param \core\context\course $context The course context.
     * @return string The line.
     */
    public static function describe(array $rule, string $field, \core\context\course $context): string {
        $text = $rule['tolerance'] > 0
            ? get_string('nearestrule', 'local_groupdist', (object) ['field' => $field, 'tolerance' => $rule['tolerance']])
            : get_string('nearestruleexact', 'local_groupdist', $field);
        if ($rule['far'] === 0) {
            return $text;
        }
        $city = plaintext::format($rule['arrivalcity'], $context);
        $state = plaintext::format($rule['arrivalstate'], $context);
        $a = (object) ['far' => $rule['far'], 'city' => $city, 'state' => $state];
        return $text . '; ' . match (true) {
            $city !== '' && $state !== '' => get_string('nearestfarboth', 'local_groupdist', $a),
            $city !== '' => get_string('nearestfarcity', 'local_groupdist', $a),
            $state !== '' => get_string('nearestfarstate', 'local_groupdist', $a),
            default => get_string('nearestfarnone', 'local_groupdist', $a),
        };
    }

    /**
     * A distance as people are told it: whole kilometres, "under 1 km" below one.
     *
     * @param int $metres The distance.
     * @return string The text.
     */
    public static function distance(int $metres): string {
        return $metres < 1000
            ? get_string('nearestunderone', 'local_groupdist')
            : get_string('nearestkm', 'local_groupdist', self::kilometres($metres));
    }

    /**
     * A distance in the only precision the log keeps one person's in.
     *
     * @param int $metres The distance.
     * @return int Whole kilometres, 0 for less than one.
     */
    public static function kilometres(int $metres): int {
        return $metres < 1000 ? 0 : (int) round($metres / 1000);
    }

    /**
     * Why a participant is in the group they are in, by distance.
     *
     * Two readers: whoever may read the address is told the kilometres, where
     * they were measured from and why somebody was not measured; whoever may
     * only use a distance is told which groups are nearer and, of somebody who
     * was not measured, only that the log has no distance, which is also what a
     * run without records says. The log has nobody's address for either.
     *
     * @param array|null $record What {@see nearestrecord::read()} returned.
     * @param array $a The rule's 'index' and 'label', for the strings.
     * @param string[] $names Group names by id, plain.
     * @param bool[] $full Group id => whether it had no place left.
     * @param bool $exact Whether the reader may read the address.
     * @return array Keys 'text' and 'muted' (the line tells nothing of this participant).
     */
    public static function why(?array $record, array $a, array $names, array $full, bool $exact): array {
        $measured = $record && !in_array($record['from'], [nearestrecord::FROM_NOWHERE, nearestrecord::FROM_NOARRIVAL], true);
        if (!$measured) {
            return ['muted' => true, 'text' => match ($exact ? ($record['from'] ?? '') : '') {
                nearestrecord::FROM_NOWHERE => get_string('auditwhynearestnowhere', 'local_groupdist', (object) $a),
                nearestrecord::FROM_NOARRIVAL => get_string('auditwhynearestnoarrival', 'local_groupdist', (object) $a),
                default => get_string('auditwhynearest', 'local_groupdist', (object) $a),
            }];
        }
        $a = (object) ($a + [
            'place' => count($record['nearer']) + 1,
            'distance' => $record['km'] === null ? '' : self::about($record['km']),
            'from' => match ($record['from']) {
                nearestrecord::FROM_CITY => get_string('nearestfromcity', 'local_groupdist'),
                nearestrecord::FROM_STATE => get_string('nearestfromstate', 'local_groupdist'),
                default => get_string('nearestfromhome', 'local_groupdist'),
            },
        ]);
        $first = !$record['nearer'];
        $text = match (true) {
            $record['km'] === null => get_string('auditwhynearestnogroup', 'local_groupdist', $a),
            $exact && $first => get_string('auditwhynearestfirst', 'local_groupdist', $a),
            $exact => get_string('auditwhynearestplace', 'local_groupdist', $a),
            $first => get_string('auditwhynearestfirstcoarse', 'local_groupdist', $a),
            default => get_string('auditwhynearestplacecoarse', 'local_groupdist', $a),
        };
        return ['muted' => false, 'text' => $first ? $text : $text . ' ' . self::nearer($record['nearer'], $names, $full, $exact)];
    }

    /**
     * What there was to say of the groups nearer than somebody's: with a place left, full, or as near for the rule.
     *
     * @param array $places The 'nearer' of a record, not empty.
     * @param string[] $names Group names by id, plain.
     * @param bool[] $full Group id => whether it had no place left.
     * @param bool $exact Whether the reader may be told kilometres.
     * @return string The sentence.
     */
    private static function nearer(array $places, array $names, array $full, bool $exact): string {
        $closer = array_filter($places, fn(array $place): bool => !$place['equal']);
        $open = [];
        foreach ($closer as $place) {
            $place['groups'] = array_values(array_filter($place['groups'], fn(int $groupid): bool => empty($full[$groupid])));
            if ($place['groups']) {
                $open[] = $place;
            }
        }
        return match (true) {
            $open !== [] => get_string('nearestwhyopen', 'local_groupdist', self::name_groups($open, $names, $exact)),
            $closer !== [] => get_string('nearestwhyfull', 'local_groupdist', self::name_groups($closer, $names, $exact)),
            default => get_string('nearestwhyequal', 'local_groupdist', self::name_groups($places, $names, $exact)),
        };
    }

    /**
     * The nearest of some groups by name, and how many more there are.
     *
     * @param array $places Entries of a record's 'nearer', nearest first.
     * @param string[] $names Group names by id, plain.
     * @param bool $exact Whether the reader may be told kilometres.
     * @return string The phrase.
     */
    private static function name_groups(array $places, array $names, bool $exact): string {
        $nearest = reset($places);
        $text = $names[$nearest['groups'][0]] ?? '';
        if ($exact && $nearest['km'] !== null) {
            $text = get_string('nearestgroupkm', 'local_groupdist', (object) [
                'group' => $text,
                'distance' => self::about($nearest['km']),
            ]);
        }
        $more = count(array_merge(...array_column($places, 'groups'))) - 1;
        return $more === 0
            ? $text
            : get_string('nearestgroupmore', 'local_groupdist', (object) ['group' => $text, 'count' => $more]);
    }

    /**
     * One person's distance as they are told it: "about 6 km", "under 1 km".
     *
     * @param int $km Whole kilometres, 0 for less than one.
     * @return string The text.
     */
    private static function about(int $km): string {
        return $km === 0 ? get_string('nearestunderone', 'local_groupdist') : get_string('nearestabout', 'local_groupdist', $km);
    }

    /**
     * One warning of a nearest rule.
     *
     * @param string $type One of WARNING_TYPES.
     * @param int $count The participants or groups it counts.
     * @param array $rule The nearest rule.
     * @param string $field The name of its source, plain.
     * @return string The sentence.
     */
    public static function warning(string $type, int $count, array $rule, string $field): string {
        $a = (object) ['count' => $count, 'field' => $field, 'far' => $rule['far']];
        return match ($type) {
            distribution::WARNING_NOGROUPLOCATION => $count === 1
                ? get_string('warningnearestnogroupone', 'local_groupdist', $a)
                : get_string('warningnearestnogroup', 'local_groupdist', $a),
            distribution::WARNING_NOARRIVAL => $count === 1
                ? get_string('warningnearestnoarrivalone', 'local_groupdist', $a)
                : get_string('warningnearestnoarrival', 'local_groupdist', $a),
            default => $count === 1
                ? get_string('warningnearestnolocationone', 'local_groupdist', $a)
                : get_string('warningnearestnolocation', 'local_groupdist', $a),
        };
    }

    /**
     * How many could not be measured, for a reader who may not be told why.
     *
     * @param int $count The participants.
     * @param string $field The name of the rule's source, plain.
     * @return string The sentence.
     */
    public static function unmeasured(int $count, string $field): string {
        $a = (object) ['count' => $count, 'field' => $field];
        return $count === 1
            ? get_string('warningnearestunmeasuredone', 'local_groupdist', $a)
            : get_string('warningnearestunmeasured', 'local_groupdist', $a);
    }

    /**
     * The same warning for a reader who may not use the rule's source: no count and no parameter.
     *
     * @param string $type One of WARNING_TYPES.
     * @param string $field The name of the rule's source.
     * @return string The sentence.
     */
    public static function masked_warning(string $type, string $field): string {
        return match ($type) {
            distribution::WARNING_NOGROUPLOCATION => get_string('warningnearestnogroupmasked', 'local_groupdist', $field),
            distribution::WARNING_NOARRIVAL => get_string('warningnearestnoarrivalmasked', 'local_groupdist', $field),
            default => get_string('warningnearestnolocationmasked', 'local_groupdist', $field),
        };
    }

    /**
     * The average distance of some measured participants, or '' when they are too few to tell it.
     *
     * @param array $facts Keys 'measured' and 'metres', as {@see allocation::$nearest} holds them.
     * @return string The text.
     */
    public static function average(array $facts): string {
        return $facts['measured'] < self::MIN_MEASURED
            ? ''
            : self::distance((int) round($facts['metres'] / $facts['measured']));
    }

    /**
     * The longest distance of some measured participants, or '' when they are too few to tell it.
     *
     * @param array $facts Keys 'measured' and 'longest', as {@see allocation::$nearest} holds them.
     * @return string The text.
     */
    public static function longest(array $facts): string {
        return $facts['measured'] < self::MIN_MEASURED ? '' : self::distance($facts['longest']);
    }

    /**
     * What became of a whole run: how far its participants go, and how many to their nearest group.
     *
     * The groups' own figures are on the same page, so what is left of the run's
     * once they are taken away must not be the distance of one person or two:
     * while the groups that tell none hold only that many, they stay out of the
     * run's distances as well, and the sentence says so.
     *
     * @param array $groups The figures by group, as {@see allocation::$nearest} holds them for one rule.
     * @return string The sentence.
     */
    public static function verdict(array $groups): string {
        $measured = array_sum(array_column($groups, 'measured'));
        if ($measured === 0) {
            return get_string('nearestverdictnobody', 'local_groupdist');
        }
        $told = array_filter($groups, fn(array $facts): bool => $facts['measured'] >= self::MIN_MEASURED);
        $untold = $measured - array_sum(array_column($told, 'measured'));
        $leftout = $untold > 0 && $untold < self::MIN_MEASURED;
        $counted = $leftout ? $told : $groups;
        $facts = [
            'measured' => array_sum(array_column($counted, 'measured')),
            'metres' => array_sum(array_column($counted, 'metres')),
            'longest' => $counted ? max(array_column($counted, 'longest')) : 0,
        ];
        $a = (object) [
            'nearest' => array_sum(array_column($groups, 'nearest')),
            'measured' => $measured,
            'average' => self::average($facts),
            'longest' => self::longest($facts),
            'min' => self::MIN_MEASURED,
        ];
        return match (true) {
            $a->average === '' => get_string('nearestverdictfew', 'local_groupdist', $a),
            $leftout => get_string('nearestverdictpart', 'local_groupdist', $a),
            default => get_string('nearestverdict', 'local_groupdist', $a),
        };
    }

    /**
     * How ready the addresses are for a nearest rule, in one line.
     *
     * @param array $coverage What {@see proximity::get_coverage()} returns.
     * @return string The line.
     */
    public static function coverage(array $coverage): string {
        return get_string('coveragesummary', 'local_groupdist', (object) [
            'located' => $coverage['people']['located'],
            'people' => $coverage['people']['total'],
            'groupslocated' => $coverage['groups']['located'],
            'groups' => $coverage['groups']['total'],
        ]);
    }

    /**
     * Why some addresses could not be measured from, one sentence for each reason.
     *
     * Somebody who removed their location counts among those without one: that
     * they did it is theirs to tell.
     *
     * @param array $coverage What {@see proximity::get_coverage()} returns.
     * @return string[] The sentences; [] when nothing is missing.
     */
    public static function coverage_gaps(array $coverage): array {
        $people = $coverage['people'];
        $gaps = [];
        if ($coverage['renewable'] > 0) {
            $gaps[] = $coverage['renewable'] === 1
                ? get_string('coverageexpiredone', 'local_groupdist')
                : get_string('coverageexpired', 'local_groupdist', $coverage['renewable']);
        }
        if ($people['city'] > 0) {
            $gaps[] = $people['city'] === 1
                ? get_string('coveragecityone', 'local_groupdist')
                : get_string('coveragecity', 'local_groupdist', $people['city']);
        }
        $none = $people['none'] + $people['removed'];
        if ($none > 0) {
            $gaps[] = $none === 1
                ? get_string('coveragenoneone', 'local_groupdist')
                : get_string('coveragenone', 'local_groupdist', $none);
        }
        return $gaps;
    }
}
