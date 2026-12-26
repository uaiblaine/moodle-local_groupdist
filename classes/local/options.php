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
 * Value object holding one distribution request's options.
 *
 * The same canonical array shape round-trips through the options form, the
 * preview web service, the apply POST and the adhoc task customdata, so the
 * deterministic recompute (seed included) sees identical inputs everywhere.
 * Affinity travels as an ordered {@see ruleset}; in the POST paths its rules
 * are flattened into the parallel scalar arrays affinityrulesources[] and
 * affinityrulemodes[] (see rules_from_post()).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class options {
    /** @var string Allocation order: seeded shuffle. */
    public const ALLOCATE_RANDOM = 'random';

    /** @var string Allocation order: firstname, lastname. */
    public const ALLOCATE_FIRSTNAME = 'firstname';

    /** @var string Allocation order: lastname, firstname. */
    public const ALLOCATE_LASTNAME = 'lastname';

    /** @var string Allocation order: ID number. */
    public const ALLOCATE_IDNUMBER = 'idnumber';

    /** @var string Affinity strategy: same field value lands in the same group. */
    public const AFFINITY_TOGETHER = 'together';

    /** @var string Affinity strategy: avoid repeating a field value inside a group. */
    public const AFFINITY_APART = 'apart';

    /** @var string Affinity strategy: spread each field value over the groups in proportion. */
    public const AFFINITY_BALANCE = 'balance';

    /** @var string Affinity strategy: participants who need a feature go to groups that have it. */
    public const AFFINITY_SUITED = 'suited';

    /** @var string Affinity strategy: participants go to the group nearest to their address. */
    public const AFFINITY_NEAREST = 'nearest';

    /** @var string[] Every affinity strategy, the allowlist {@see ruleset::from_array()} checks. */
    public const AFFINITY_MODES = [
        self::AFFINITY_TOGETHER,
        self::AFFINITY_APART,
        self::AFFINITY_BALANCE,
        self::AFFINITY_SUITED,
        self::AFFINITY_NEAREST,
    ];

    /**
     * The POST array of each rule key, read by rules_from_post() and written by rules_to_post().
     *
     * amd/src/rules.js writes the same names.
     *
     * @var array
     */
    private const POST_NAMES = [
        'source' => 'affinityrulesources',
        'mode' => 'affinityrulemodes',
        'answer' => 'affinityruleanswers',
        'negate' => 'affinityrulenegates',
        'unanswered' => 'affinityruleunanswered',
        'feature' => 'affinityrulefeatures',
        'without' => 'affinityrulewithouts',
        'must' => 'affinityrulemusts',
        'tolerance' => 'affinityruletolerances',
        'far' => 'affinityrulefars',
        'arrivalcity' => 'affinityrulearrivalcities',
        'arrivalstate' => 'affinityrulearrivalstates',
    ];

    /** @var int Most extra members a group may take beyond its seats. */
    public const MAX_OVERBOOK = 99;

    /** @var string[] Native user table columns offered as affinity sources. */
    public const NATIVE_AFFINITY_FIELDS = ['city', 'department', 'institution', 'country'];

    /** @var int Course id. */
    public int $courseid = 0;

    /** @var array Target group ids, as submitted (distribution::build() orders them by name). */
    public array $groupids = [];

    /** @var int Role id filter (0 = any role). */
    public int $roleid = 0;

    /** @var int Cohort id filter (0 = any cohort). */
    public int $cohortid = 0;

    /** @var string Allocation order, one of the ALLOCATE_* constants. */
    public string $allocateby = self::ALLOCATE_RANDOM;

    /** @var bool Skip users already member of one of the selected groups. */
    public bool $ignoregrouped = true;

    /** @var bool Include only active enrolments (forced on without viewsuspendedusers). */
    public bool $onlyactive = true;

    /** @var bool Also include active enrolments whose start date lies in the future. */
    public bool $includefuture = false;

    /** @var ruleset Ordered affinity rules; position = priority. */
    public ruleset $affinityrules;

    /** @var bool Respect the groups' seats custom field as capacity. */
    public bool $useseats = true;

    /** @var int Extra members allowed beyond the seats value, per group. */
    public int $overbook = 0;

    /** @var int Seed making the random order reproducible between preview and apply. */
    public int $seed = 0;

    /**
     * Constructor: starts with an empty ruleset.
     */
    public function __construct() {
        $this->affinityrules = ruleset::from_array([]);
    }

    /**
     * Build an options object from a canonical array, validating enumerations.
     *
     * @param array $data Values keyed by property name; groupids may be an array
     *   of ints or a comma-separated string, affinityrules a list of entries
     *   as {@see ruleset::from_array()} takes them (arrays or stdClass).
     * @return self The validated options.
     * @throws \moodle_exception When an enumerated value is out of range.
     */
    public static function from_array(array $data): self {
        $options = new self();
        $options->courseid = (int) ($data['courseid'] ?? 0);

        $groupids = $data['groupids'] ?? [];
        if (is_string($groupids)) {
            $groupids = explode(',', $groupids);
        }
        $options->groupids = array_values(array_filter(array_map('intval', $groupids)));

        $options->roleid = (int) ($data['roleid'] ?? 0);
        $options->cohortid = (int) ($data['cohortid'] ?? 0);
        $options->allocateby = (string) ($data['allocateby'] ?? self::ALLOCATE_RANDOM);
        $options->ignoregrouped = !empty($data['ignoregrouped']);
        $options->onlyactive = !empty($data['onlyactive']);
        $options->includefuture = !empty($data['includefuture']);
        $rawrules = (array) ($data['affinityrules'] ?? []);
        // The site-setting lookup only happens for multi-rule input, so the
        // single-rule paths (and the pure basic_testcase suites) stay DB-free.
        $maxrules = (count($rawrules) > 1) ? self::max_affinity_rules() : ruleset::DEFAULT_MAX_RULES;
        $options->affinityrules = ruleset::from_array($rawrules, $maxrules);
        $options->useseats = !empty($data['useseats']);
        // The range options_form::validation() accepts; the web service and apply.php post it unchecked.
        $options->overbook = min(self::MAX_OVERBOOK, max(0, (int) ($data['overbook'] ?? 0)));
        $options->seed = (int) ($data['seed'] ?? 0);

        $allocations = [
            self::ALLOCATE_RANDOM,
            self::ALLOCATE_FIRSTNAME,
            self::ALLOCATE_LASTNAME,
            self::ALLOCATE_IDNUMBER,
        ];
        if (!in_array($options->allocateby, $allocations, true)) {
            throw new \moodle_exception('invalidparameter', 'debug', '', null, 'allocateby');
        }
        return $options;
    }

    /**
     * Export the canonical array shape (groupids as comma-separated string).
     *
     * @return array The canonical representation.
     */
    public function to_array(): array {
        return [
            'courseid' => $this->courseid,
            'groupids' => implode(',', $this->groupids),
            'roleid' => $this->roleid,
            'cohortid' => $this->cohortid,
            'allocateby' => $this->allocateby,
            'ignoregrouped' => (int) $this->ignoregrouped,
            'onlyactive' => (int) $this->onlyactive,
            'includefuture' => (int) $this->includefuture,
            'affinityrules' => $this->affinityrules->to_array(),
            'useseats' => (int) $this->useseats,
            'overbook' => $this->overbook,
            'seed' => $this->seed,
        ];
    }

    /**
     * Read affinity rules from the flattened POST transport.
     *
     * The preview/apply round trip carries the ruleset as parallel scalar
     * arrays (honest PARAM types, no JSON blob), one per rule key
     * (POST_NAMES). Shared indexes pair them back up; the arrays past the
     * first two hold entries for the suited and the nearest rules only.
     *
     * An answer is compared with what participants stored, so it is read raw:
     * {@see ruleset::from_array()} bounds it and every sink formats it. So are
     * the parameters of a nearest rule, where cleaning would turn "2.5" or a
     * box left empty into a number nobody typed.
     *
     * @return array List of rule entries for from_array().
     */
    public static function rules_from_post(): array {
        $sources = optional_param_array(self::POST_NAMES['source'], [], PARAM_ALPHANUMEXT);
        $modes = optional_param_array(self::POST_NAMES['mode'], [], PARAM_ALPHA);
        $answers = optional_param_array(self::POST_NAMES['answer'], [], PARAM_RAW);
        $features = optional_param_array(self::POST_NAMES['feature'], [], PARAM_INT);
        $flags = [];
        foreach (['negate', 'unanswered', 'without', 'must'] as $flag) {
            $flags[$flag] = optional_param_array(self::POST_NAMES[$flag], [], PARAM_BOOL);
        }
        $nearest = [];
        foreach (ruleset::NEAREST_KEYS as $name) {
            $nearest[$name] = optional_param_array(self::POST_NAMES[$name], [], PARAM_RAW);
        }
        $rules = [];
        foreach ($sources as $key => $source) {
            $rule = [
                'source' => (string) $source,
                'mode' => (string) ($modes[$key] ?? self::AFFINITY_TOGETHER),
            ];
            if ($rule['mode'] === self::AFFINITY_SUITED) {
                $rule['answer'] = (string) ($answers[$key] ?? '');
                $rule['feature'] = (int) ($features[$key] ?? 0);
                foreach ($flags as $flag => $values) {
                    $rule[$flag] = !empty($values[$key]);
                }
            } else if ($rule['mode'] === self::AFFINITY_NEAREST) {
                foreach ($nearest as $name => $values) {
                    if (isset($values[$key])) {
                        $rule[$name] = trim((string) $values[$key]);
                    }
                }
            }
            $rules[] = $rule;
        }
        return $rules;
    }

    /**
     * The ruleset as the flattened POST fields rules_from_post() reads.
     *
     * @return array List of 'name' and 'value' pairs, one per hidden input.
     */
    public function rules_to_post(): array {
        $fields = [];
        foreach ($this->affinityrules->to_array() as $i => $rule) {
            foreach ($rule as $key => $value) {
                $fields[] = [
                    'name' => self::POST_NAMES[$key] . '[' . $i . ']',
                    'value' => is_bool($value) ? (int) $value : $value,
                ];
            }
        }
        return $fields;
    }

    /**
     * The localised name of an affinity strategy, as the rule builder shows it.
     *
     * One literal string id per mode, so the lang checks see every key; an
     * unknown mode reads as keep together, the builder's default.
     *
     * @param string $mode One of the AFFINITY_* constants.
     * @return string The name.
     */
    public static function mode_label(string $mode): string {
        return match ($mode) {
            self::AFFINITY_APART => get_string('modeapart', 'local_groupdist'),
            self::AFFINITY_BALANCE => get_string('modebalance', 'local_groupdist'),
            self::AFFINITY_SUITED => get_string('modesuited', 'local_groupdist'),
            self::AFFINITY_NEAREST => get_string('modenearest', 'local_groupdist'),
            default => get_string('modetogether', 'local_groupdist'),
        };
    }

    /**
     * The effective ruleset guardrail (site setting, or the class default).
     *
     * The single authority for the limit: from_array() enforces it, and
     * options_form both caps the rule builder and validates with it, so the
     * form never accepts a ruleset the preview would then reject.
     *
     * @return int Maximum accepted number of rules.
     */
    public static function max_affinity_rules(): int {
        $max = (int) get_config('local_groupdist', 'maxaffinityrules');
        return ($max > 0) ? $max : ruleset::DEFAULT_MAX_RULES;
    }
}
