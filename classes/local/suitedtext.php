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
 * The words of a suited rule: what it asks, and what became of it.
 *
 * The preview words a rule from the live course and the distribution log from
 * its snapshot, so every method takes the names as plain text and none reads
 * them. The return values are plain text too: every sink escapes for itself.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class suitedtext {
    /** @var string[] The warnings a suited rule gives. */
    public const WARNING_TYPES = [allocator::WARNING_UNSUITED, allocator::WARNING_MUST, allocator::WARNING_ASSUMED];

    /**
     * The names a rule of a new run is worded with, as the acting user sees them.
     *
     * @param array $rule The suited rule.
     * @param \core\context\course $context The course context.
     * @return array Keys 'field', 'answer' and 'feature' (plain names, '' when unknown or not visible).
     */
    public static function names(array $rule, \core\context\course $context): array {
        return [
            'field' => profilefields::get_label($rule['source'], $context),
            'answer' => profilefields::get_answer_label($rule['source'], $rule['answer'], $context),
            'feature' => features::get_offered($context)[$rule['feature']]['label'] ?? '',
        ];
    }

    /**
     * The groups a rule sends people to: "groups with Parking spaces".
     *
     * @param array $rule The suited rule.
     * @param string $feature The feature's name.
     * @return string The phrase.
     */
    public static function groups(array $rule, string $feature): string {
        return $rule['without']
            ? get_string('suitedwithout', 'local_groupdist', $feature)
            : get_string('suitedwith', 'local_groupdist', $feature);
    }

    /**
     * The whole rule in one line: who goes to which groups.
     *
     * @param array $rule The suited rule; 'erased' when the log no longer holds its answer.
     * @param array $names The names from {@see self::names()}, or the ones a run recorded.
     * @return string The line.
     */
    public static function describe(array $rule, array $names): string {
        $a = (object) ['field' => $names['field'], 'answer' => $names['answer']];
        if (ruleset::is_membership_source($rule['source'])) {
            $who = $rule['negate']
                ? get_string('suitednonmembers', 'local_groupdist', $names['field'])
                : get_string('suitedmembers', 'local_groupdist', $names['field']);
        } else if (!empty($rule['erased'])) {
            $who = $rule['negate']
                ? get_string('suitedisnoterased', 'local_groupdist', $names['field'])
                : get_string('suitediserased', 'local_groupdist', $names['field']);
        } else {
            $who = $rule['negate']
                ? get_string('suitedisnot', 'local_groupdist', $a)
                : get_string('suitedis', 'local_groupdist', $a);
        }
        $b = (object) ['who' => $who, 'groups' => self::groups($rule, $names['feature'])];
        return $rule['must']
            ? get_string('suitedrulemust', 'local_groupdist', $b)
            : get_string('suitedrule', 'local_groupdist', $b);
    }

    /**
     * One warning of a suited rule.
     *
     * @param string $type One of WARNING_TYPES.
     * @param int $count The participants it counts.
     * @param string $field The name of the rule's source.
     * @param string $groups The phrase from {@see self::groups()}.
     * @return string The sentence.
     */
    public static function warning(string $type, int $count, string $field, string $groups): string {
        $a = (object) ['count' => $count, 'field' => $field, 'groups' => $groups];
        return match ($type) {
            allocator::WARNING_MUST => $count === 1
                ? get_string('warningsuitedmustone', 'local_groupdist', $a)
                : get_string('warningsuitedmust', 'local_groupdist', $a),
            allocator::WARNING_ASSUMED => $count === 1
                ? get_string('warningsuitedassumedone', 'local_groupdist', $a)
                : get_string('warningsuitedassumed', 'local_groupdist', $a),
            default => $count === 1
                ? get_string('warningunsuitedone', 'local_groupdist', $a)
                : get_string('warningunsuited', 'local_groupdist', $a),
        };
    }

    /**
     * The same warning for a reader who may not see the rule's values: no count and no groups.
     *
     * @param string $type One of WARNING_TYPES.
     * @param string $field The name of the rule's source.
     * @return string The sentence.
     */
    public static function masked_warning(string $type, string $field): string {
        return match ($type) {
            allocator::WARNING_MUST => get_string('warningsuitedmustmasked', 'local_groupdist', $field),
            allocator::WARNING_ASSUMED => get_string('warningsuitedassumedmasked', 'local_groupdist', $field),
            default => get_string('warningunsuitedmasked', 'local_groupdist', $field),
        };
    }

    /**
     * What a group has of a feature, before the run: Yes, No, None or "12 of 16 left".
     *
     * @param array $feature Keys 'has', 'total' and 'left', as a distribution's groups carry them.
     * @return string The text.
     */
    public static function offer(array $feature): string {
        if (($feature['total'] ?? null) === null) {
            return !empty($feature['has']) ? get_string('yes') : get_string('no');
        }
        if ((int) $feature['total'] === 0) {
            return get_string('none');
        }
        return get_string('suitedoffer', 'local_groupdist', (object) [
            'left' => (int) ($feature['left'] ?? 0),
            'total' => (int) $feature['total'],
        ]);
    }
}
