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
 * Ordered affinity ruleset value object.
 *
 * A ruleset is a flat, ordered list of rules: every rule always applies (an
 * implicit AND) and the list position is the priority; {@see allocator}
 * defines how priority settles conflicts. There is deliberately no OR and no
 * nesting, so an entry carrying any key besides 'source' and 'mode' (an
 * operator, say) is rejected. Two modes are the exception. The suited mode
 * joins what a participant needs to what a group has and so carries the keys
 * of SUITED_KEYS: its entries are what version 2 of the envelope added. The
 * nearest mode measures from an address and carries NEAREST_KEYS, which
 * version 3 added.
 *
 * Pure and DB-free by design (the guardrail maximum comes in as a parameter),
 * so it stays testable as a basic_testcase.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ruleset {
    /** @var int Schema version of the JSON envelope ('v'), written by to_json() and runlog::create(). */
    public const VERSION = 3;

    /** @var int[] Envelope versions from_json() reads; 1 has no suited rule, 2 no nearest one, and nothing else differs. */
    private const READABLE_VERSIONS = [1, 2, 3];

    /**
     * The keys only a suited rule carries, all of them required once built.
     *
     * 'answer' (string) is the value that marks who needs the feature, and
     * 'negate' reads it as "is not"; 'unanswered' says that a participant
     * without a value needs it too. 'feature' (int) is the group custom field
     * and 'without' asks for groups that do not have it. 'must' never lets a
     * participant into an unsuited group; without it the rule only prefers.
     *
     * @var string[]
     */
    public const SUITED_KEYS = ['answer', 'negate', 'unanswered', 'feature', 'without', 'must'];

    /**
     * The keys only a nearest rule carries.
     *
     * 'tolerance' (int, km) makes groups that far apart count as equally near.
     * 'far' (int, km) is the distance from every group past which a participant
     * is a visitor, 0 for never. Visitors are measured from where they arrive,
     * two texts that may be empty: 'arrivalcity' for those of another city and
     * 'arrivalstate' for those of another state or country.
     *
     * @var string[]
     */
    public const NEAREST_KEYS = ['tolerance', 'far', 'arrivalcity', 'arrivalstate'];

    /** @var int[] Kilometres of a nearest rule that says none, by key. */
    public const NEAREST_DEFAULTS = ['tolerance' => 2, 'far' => 100];

    /** @var int[] Most kilometres a nearest rule may say, by key. */
    public const NEAREST_LIMITS = ['tolerance' => 50, 'far' => 2000];

    /** @var int Longest arrival point of a nearest rule. */
    public const MAX_ARRIVAL_LENGTH = 255;

    /** @var int Longest answer a suited rule compares: the candidate query reads 255 characters of a profile field. */
    public const MAX_ANSWER_LENGTH = 255;

    /** @var int Guardrail maximum when no site setting overrides it. */
    public const DEFAULT_MAX_RULES = 10;

    /** @var string Source kind: native user table column. */
    public const KIND_NATIVE = 'native';

    /** @var string Source kind: custom profile field (profile_<id>). */
    public const KIND_PROFILE = 'profile';

    /** @var string Source kind: cohort membership (cohort_<id>). */
    public const KIND_COHORT = 'cohort';

    /** @var string Source kind: course group membership (group_<id>). */
    public const KIND_GROUP = 'group';

    /** @var string Source kind: a course grade item's final grades (grade_<itemid>), balance only. */
    public const KIND_GRADE = 'grade';

    /** @var array Ordered list of rules ('source' and 'mode', plus the keys of its mode); position = priority. */
    private array $rules = [];

    /**
     * Build a ruleset from a plain list of rule entries.
     *
     * Accepts arrays or stdClass entries (adhoc task customdata arrives
     * json-decoded as objects). Each entry must carry exactly the keys
     * 'source' and 'mode' — any other key, notably an operator, is rejected
     * so that ill-defined boolean shapes are unrepresentable. A suited rule
     * may carry SUITED_KEYS besides them ({@see self::suited_params()}), and a
     * nearest one NEAREST_KEYS ({@see self::nearest_params()}).
     *
     * A source is used once, except by suited rules: "own car needs parking"
     * and "public transport needs a station nearby" are two rules over one
     * field, so those are told apart by everything they ask. One rule at most
     * is a nearest one: a participant lives in one place.
     *
     * @param array $rules List of rule entries in priority order.
     * @param int $maxrules Guardrail maximum accepted; the caller resolves it
     *   (site setting or DEFAULT_MAX_RULES) so this class stays DB-free.
     * @return self The validated ruleset.
     * @throws \moodle_exception When the shape, a source, a mode, a duplicate
     *   or the count is invalid.
     */
    public static function from_array(array $rules, int $maxrules = self::DEFAULT_MAX_RULES): self {
        if (count($rules) > max(1, $maxrules)) {
            throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: too many rules');
        }

        $ruleset = new self();
        $seen = [];
        foreach (array_values($rules) as $entry) {
            $entry = (array) $entry;
            $suited = ($entry['mode'] ?? null) === options::AFFINITY_SUITED;
            $nearest = ($entry['mode'] ?? null) === options::AFFINITY_NEAREST;
            $keys = match (true) {
                $suited => self::SUITED_KEYS,
                $nearest => self::NEAREST_KEYS,
                default => [],
            };
            $extra = array_diff(array_keys($entry), ['source', 'mode'], $keys);
            if ($extra || !isset($entry['source']) || !isset($entry['mode'])) {
                throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: bad rule shape');
            }
            $source = (string) $entry['source'];
            $mode = (string) $entry['mode'];
            if (self::source_kind($source) === '') {
                throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: bad source');
            }
            if (!in_array($mode, options::AFFINITY_MODES, true)) {
                throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: bad mode');
            }
            /* Equal grades are not a meaningful "same value": a grade only
               ranks groups by their averages. The builder disables the other
               modes for a grade; this is the server's copy of that rule. */
            if (self::is_grade_source($source) && $mode !== options::AFFINITY_BALANCE) {
                throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: grade needs balance');
            }
            if ($nearest && in_array(options::AFFINITY_NEAREST, array_column($ruleset->rules, 'mode'), true)) {
                throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: two nearest rules');
            }
            $rule = ['source' => $source, 'mode' => $mode] + match (true) {
                $suited => self::suited_params($source, $entry),
                $nearest => self::nearest_params($source, $entry),
                default => [],
            };
            // Two suited rules that differ only in strength or in who did not answer ask for the same thing twice.
            $identity = $suited
                ? json_encode([$source, self::comparable($rule['answer']), $rule['negate'], $rule['feature'], $rule['without']])
                : $source;
            if (isset($seen[$identity])) {
                throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: duplicate source');
            }
            $seen[$identity] = true;
            $ruleset->rules[] = $rule;
        }
        return $ruleset;
    }

    /**
     * The validated parameters of a suited rule.
     *
     * Membership of a cohort or a group is a yes or no, never an answer: its
     * 'answer' is fixed and nobody is left unanswered.
     *
     * @param string $source The rule's source key, already validated.
     * @param array $entry The rule entry.
     * @return array The SUITED_KEYS of the rule.
     * @throws \moodle_exception When the feature or the answer is missing or malformed.
     */
    private static function suited_params(string $source, array $entry): array {
        $membership = self::is_membership_source($source);
        $answer = $membership ? '1' : ($entry['answer'] ?? '');
        $answer = is_scalar($answer) ? trim((string) $answer) : '';
        $feature = $entry['feature'] ?? 0;
        $feature = is_scalar($feature) ? (int) $feature : 0;
        if (
            $feature <= 0
            || self::comparable($answer) === ''
            || !mb_check_encoding($answer, 'UTF-8')
            || \core_text::strlen($answer) > self::MAX_ANSWER_LENGTH
        ) {
            throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: bad suited rule');
        }
        return [
            'answer' => $answer,
            'negate' => !empty($entry['negate']),
            'unanswered' => !$membership && !empty($entry['unanswered']),
            'feature' => $feature,
            'without' => !empty($entry['without']),
            'must' => !empty($entry['must']),
        ];
    }

    /**
     * The validated parameters of a nearest rule.
     *
     * Whether the field holds addresses, and whether this user may measure
     * from them, is asked where the database is at hand ({@see access::may_use_rule()}).
     *
     * @param string $source The rule's source key, already validated.
     * @param array $entry The rule entry.
     * @return array The NEAREST_KEYS of the rule.
     * @throws \moodle_exception When the source is no profile field, or a parameter is malformed or out of range.
     */
    private static function nearest_params(string $source, array $entry): array {
        $params = [];
        $valid = self::source_kind($source) === self::KIND_PROFILE;
        foreach (array_keys(self::NEAREST_LIMITS) as $key) {
            $value = self::read_kilometres($key, $entry[$key] ?? self::NEAREST_DEFAULTS[$key]);
            $valid = $valid && $value !== null;
            $params[$key] = (int) $value;
        }
        foreach (['arrivalcity', 'arrivalstate'] as $key) {
            $text = $entry[$key] ?? '';
            // One line, as every address is; null for text that is not UTF-8.
            $text = is_string($text) ? preg_replace('/\s+/u', ' ', trim($text)) : null;
            $valid = $valid && $text !== null && \core_text::strlen($text) <= self::MAX_ARRIVAL_LENGTH;
            $params[$key] = (string) $text;
        }
        if (!$valid) {
            throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: bad nearest rule');
        }
        return $params;
    }

    /**
     * A number of kilometres of a nearest rule, as somebody gave it.
     *
     * A whole number or nothing at all: "2.5" is not read as 2, nor "" as 0.
     *
     * @param string $key A key of NEAREST_LIMITS.
     * @param mixed $value What was given.
     * @return int|null The kilometres, null when it is no whole number or out of range.
     */
    public static function read_kilometres(string $key, mixed $value): ?int {
        $number = filter_var($value, FILTER_VALIDATE_INT);
        return ($number === false || $number < 0 || $number > self::NEAREST_LIMITS[$key]) ? null : $number;
    }

    /**
     * Whether a participant holding a value needs what a suited rule asks for.
     *
     * The one reading of a suited rule's condition: the allocator, the count of
     * places already taken, the preview and the log all ask it.
     *
     * @param array $rule A suited rule, as from_array() builds it.
     * @param string $value The participant's value for the rule's source, '' for none.
     * @return bool True when they need it.
     */
    public static function needs(array $rule, string $value): bool {
        $value = trim($value);
        if (self::is_membership_source((string) $rule['source'])) {
            return ($value !== '') !== $rule['negate'];
        }
        if ($value === '') {
            return $rule['unanswered'];
        }
        return self::is_answer($value, $rule['answer']) !== $rule['negate'];
    }

    /**
     * Whether a participant's value is the answer a suited rule looks for, whatever the rule asks of them.
     *
     * @param array $rule A suited rule, possibly as a restored log holds it.
     * @param string $value The participant's value for the rule's source, '' for none.
     * @return bool True when they have that answer; never for a membership, which has no answer.
     */
    public static function holds_answer(array $rule, string $value): bool {
        $answer = $rule['answer'] ?? '';
        return trim($value) !== ''
            && is_scalar($answer)
            && !self::is_membership_source(is_string($rule['source'] ?? null) ? $rule['source'] : '')
            && self::is_answer(trim($value), (string) $answer);
    }

    /**
     * Whether a stored value is a rule's answer.
     *
     * Free text is compared without regard to case or accents. A field type may
     * store several parts as a JSON object (a state and a city, say): the
     * answer is then any one of them, so "SP" finds everyone of that state
     * whatever their city. An empty answer, one erased from the log, is
     * nobody's: a part left blank does not match it.
     *
     * @param string $value The stored value.
     * @param string $answer The rule's answer.
     * @return bool True when they match.
     */
    private static function is_answer(string $value, string $answer): bool {
        $parts = [$value];
        if (str_starts_with($value, '{')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $parts = array_merge($parts, array_map('strval', array_filter($decoded, 'is_scalar')));
            }
        }
        $wanted = self::comparable($answer);
        if ($wanted === '') {
            return false;
        }
        foreach ($parts as $part) {
            if (self::comparable($part) === $wanted) {
                return true;
            }
        }
        return false;
    }

    /**
     * A text without case, surrounding space or accents, for comparison only.
     *
     * Only the combining marks of Latin, Greek and Cyrillic letters are
     * dropped: in other scripts a mark is part of the word.
     *
     * @param string $text The text.
     * @return string The comparable form; malformed text compares as itself.
     */
    public static function comparable(string $text): string {
        $text = trim($text);
        $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);
        if ($decomposed === false) {
            return $text;
        }
        return \core_text::strtolower(preg_replace('/[\x{0300}-\x{036F}]+/u', '', $decomposed) ?? $text);
    }

    /**
     * Build a ruleset from the versioned JSON envelope.
     *
     * @param string $json The envelope, as produced by to_json().
     * @param int $maxrules Guardrail maximum accepted.
     * @return self The validated ruleset.
     * @throws \moodle_exception When the JSON or its version is invalid.
     */
    public static function from_json(string $json, int $maxrules = self::DEFAULT_MAX_RULES): self {
        $decoded = json_decode($json, true);
        if (
            !is_array($decoded)
            || !in_array((int) ($decoded['v'] ?? 0), self::READABLE_VERSIONS, true)
            || !is_array($decoded['rules'] ?? null)
        ) {
            throw new \moodle_exception('invalidparameter', 'debug', '', null, 'affinityrules: bad envelope');
        }
        return self::from_array($decoded['rules'], $maxrules);
    }

    /**
     * The rules as a plain list, the canonical transport shape.
     *
     * @return array List of rules ('source' and 'mode', plus the keys of its mode) in priority order.
     */
    public function to_array(): array {
        return $this->rules;
    }

    /**
     * The versioned JSON envelope, the canonical storage shape.
     *
     * @return string JSON with 'v' and 'rules' keys.
     */
    public function to_json(): string {
        return json_encode(['v' => self::VERSION, 'rules' => $this->rules]);
    }

    /**
     * The rules in priority order.
     *
     * @return array List of rules ('source' and 'mode', plus the keys of its mode).
     */
    public function get_rules(): array {
        return $this->rules;
    }

    /**
     * Number of rules.
     *
     * @return int The count.
     */
    public function count(): int {
        return count($this->rules);
    }

    /**
     * Whether the ruleset has no rules.
     *
     * @return bool True when empty.
     */
    public function is_empty(): bool {
        return $this->rules === [];
    }

    /**
     * Classify a source key.
     *
     * @param string $source The source key.
     * @return string One of the KIND_* constants, or '' when invalid.
     */
    public static function source_kind(string $source): string {
        if (in_array($source, options::NATIVE_AFFINITY_FIELDS, true)) {
            return self::KIND_NATIVE;
        }
        if (preg_match('/^profile_\d+$/', $source)) {
            return self::KIND_PROFILE;
        }
        if (preg_match('/^cohort_\d+$/', $source)) {
            return self::KIND_COHORT;
        }
        if (preg_match('/^group_\d+$/', $source)) {
            return self::KIND_GROUP;
        }
        if (preg_match('/^grade_\d+$/', $source)) {
            return self::KIND_GRADE;
        }
        return '';
    }

    /**
     * The custom profile field id of a profile source.
     *
     * @param string $source The source key.
     * @return int The field id, or 0 when the source is not a profile field.
     */
    public static function source_profile_fieldid(string $source): int {
        if (preg_match('/^profile_(\d+)$/', $source, $matches)) {
            return (int) $matches[1];
        }
        return 0;
    }

    /**
     * The cohort id of a cohort source.
     *
     * @param string $source The source key.
     * @return int The cohort id, or 0 when the source is not a cohort.
     */
    public static function source_cohortid(string $source): int {
        if (preg_match('/^cohort_(\d+)$/', $source, $matches)) {
            return (int) $matches[1];
        }
        return 0;
    }

    /**
     * The group id of a course-group source.
     *
     * The literal 'group_' prefix is what keeps 'grouping_7' from being read as
     * group 7; the anchors and the case-sensitive digits-only tail refuse
     * 'group_7x', 'group_-1' and 'Group_7'. Groupings
     * are deliberately not a source: their value would be which group of the
     * grouping a participant is in, which can be several groups at once, while
     * the allocator holds one scalar per (rule, participant).
     *
     * @param string $source The source key.
     * @return int The group id, or 0 when the source is not a course group.
     */
    public static function source_groupid(string $source): int {
        if (preg_match('/^group_(\d+)$/', $source, $matches)) {
            return (int) $matches[1];
        }
        return 0;
    }

    /**
     * The grade item id of a grade source.
     *
     * @param string $source The source key.
     * @return int The grade item id, or 0 when the source is not a grade item.
     */
    public static function source_gradeitemid(string $source): int {
        if (preg_match('/^grade_(\d+)$/', $source, $matches)) {
            return (int) $matches[1];
        }
        return 0;
    }

    /**
     * Whether a source is a grade item, the one numeric source.
     *
     * Its value is a number (a final grade), which the allocator balances by
     * group averages instead of counting holders of a value, and which only
     * the balance mode accepts.
     *
     * @param string $source The source key.
     * @return bool True for a grade item source.
     */
    public static function is_grade_source(string $source): bool {
        return self::source_kind($source) === self::KIND_GRADE;
    }

    /**
     * Whether a source's value is binary membership rather than a field value.
     *
     * Cohort and group sources both store '1' for members and an empty value
     * for everyone else, so every consumer that turns a stored value into
     * display text has to substitute the rule's label instead of printing the
     * raw '1'. Keeping the test in one place stops the two kinds drifting
     * apart as further membership sources are added.
     *
     * @param string $source The source key.
     * @return bool True for a membership source.
     */
    public static function is_membership_source(string $source): bool {
        $kind = self::source_kind($source);
        return $kind === self::KIND_COHORT || $kind === self::KIND_GROUP;
    }
}
