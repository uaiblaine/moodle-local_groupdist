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
 * Paged, searchable reader over one audit run's stored snapshot.
 *
 * A run can hold thousands of participants spread over hundreds of groups, so
 * nothing here ever materialises the whole run as member rows: the group
 * sections come from the run's own snapshot (one decoded text column), member
 * rows are fetched one window at a time, and the "why here?" explanations are
 * derived for the window only.
 *
 * The explanation pass is the one place that still reads beyond the window,
 * and only as far as it must: keep-together facts are group-local, so only the
 * window's own groups are scanned, while keep-apart facts name peers anywhere
 * in the run and therefore scan it once per window. Both keep at most
 * PEER_CAP + 1 peer rows per (rule, value, group) bucket, which keeps the pass
 * linear: a membership rule stores the same value for every member, so an
 * uncapped bucket could hold most of the run and every member would walk it.
 *
 * Everything displayed comes from the stored snapshot — rule labels and group
 * names as of apply time, per-participant values and outcomes — never from the
 * live tables and never by replaying the engine.
 *
 * Two reader-side overlays decide what the snapshot shows to whom. A rule the
 * reader may not see is masked ({@see self::__construct()}). A destination
 * group the reader may not see is left out altogether, with its participants:
 * the reader gets the run as if it had written only into the groups core would
 * show them, so every section, window, search, count, average and peer line
 * agrees ({@see self::hidden_group_ids()}).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auditreader {
    /** @var int Group sections listed per page. */
    public const SECTIONS_PER_PAGE = 8;

    /** @var int Members listed per section window: "show more" and the pinned view. */
    public const MEMBERS_PER_PAGE = 20;

    /**
     * Members a section card opens with, before "show more".
     *
     * Smaller than a window on purpose. Sections lay out three to a row, so a
     * card is a third of the width and its job is to be scannable next to its
     * neighbours; the reader who wants the whole group opens it on its own
     * page. The first "show more" still pulls a full MEMBERS_PER_PAGE, so a
     * fifty-member group is three clicks (5 + 20 + 20 + 5) rather than the nine
     * it would take if the card's window were also the increment.
     *
     * @var int
     */
    public const MEMBERS_PREVIEW = 5;

    /** @var int Most peers named in one keep-apart explanation line. */
    public const PEER_CAP = 5;

    /** @var int Rows read per batch by the peer pass. */
    public const SCAN_CHUNK = 2000;

    /** @var \stdClass The run record. */
    protected \stdClass $run;

    /** @var \core\context\course The course context (viewer-side checks). */
    protected \core\context\course $context;

    /** @var array Decoded ruleset entries, in priority order. */
    protected array $rules;

    /** @var array Per-rule display info: index, label, details, mode, apart, balance, suited, nearest, membership,
     * numeric, masked. */
    protected array $ruleinfo;

    /** @var array The suited rules a reader can be told about, by position: the validated rule plus its 'groups' phrase. */
    protected array $suited = [];

    /** @var array The nearest rules a reader can be told about, by position: the validated rule plus 'exact', whether
     * they may read the address and so be told how far each participant is. */
    protected array $nearest = [];

    /** @var array Position in the recorded snapshot => group id, of the groups the reader may see. */
    protected array $positions = [];

    /** @var array Snapshot group entries the reader may see, in snapshot order. */
    protected array $snapshotgroups;

    /** @var bool[] Id of a group the reader may see => whether it had no place left. */
    protected array $fullgroups = [];

    /** @var array Ids of the snapshot groups hidden from the reader, keyed by id. */
    protected array $hiddengroupids;

    /** @var array Snapshot group names by id, plus 0 => the no-group label. */
    protected array $groupnames;

    /** @var array Names the group search matches against, by group id. */
    protected array $searchnames;

    /** @var array|null Ids of the course's live groups, loaded on first use. */
    protected ?array $livegroupids = null;

    /** @var array|null Country name list, loaded on first use. */
    protected ?array $countries = null;

    /** @var array Warning types the reader knows how to word; any other stored type is dropped. */
    public const WARNING_TYPES = [
        allocator::WARNING_UNASSIGNED,
        allocator::WARNING_SPLIT,
        allocator::WARNING_APART,
        allocator::WARNING_NOVALUE,
        allocator::WARNING_CONTRADICTION,
        allocator::WARNING_UNSUITED,
        allocator::WARNING_MUST,
        allocator::WARNING_ASSUMED,
        distribution::WARNING_NOSEATS,
        distribution::WARNING_COMMSLOW,
        distribution::WARNING_NOLOCATION,
        distribution::WARNING_NOARRIVAL,
        distribution::WARNING_NOGROUPLOCATION,
    ];

    /** @var array The warning types bound to one rule, which name its label. */
    protected const RULE_WARNING_TYPES = [
        allocator::WARNING_APART,
        allocator::WARNING_NOVALUE,
        allocator::WARNING_CONTRADICTION,
        allocator::WARNING_UNSUITED,
        allocator::WARNING_MUST,
        allocator::WARNING_ASSUMED,
        distribution::WARNING_NOLOCATION,
        distribution::WARNING_NOARRIVAL,
        distribution::WARNING_NOGROUPLOCATION,
    ];

    /**
     * Constructor.
     *
     * @param \stdClass $run The run record.
     * @param \core\context\course $context The course context.
     */
    public function __construct(\stdClass $run, \core\context\course $context) {
        $this->run = $run;
        $this->context = $context;
        // A non-array entry keeps its position: values are stored by rule position.
        $this->rules = array_map(function ($rule): array {
            return is_array($rule) ? $rule : [];
        }, array_values((array) (json_decode((string) $run->rulesjson, true)['rules'] ?? [])));

        $snapshot = json_decode((string) $run->groupsjson, true);
        $snapshot = array_filter(is_array($snapshot) ? $snapshot : [], function ($group): bool {
            return is_array($group) && isset($group['id']);
        });
        $this->hiddengroupids = $this->hidden_group_ids($snapshot);
        // Before anything is left out: a nearest rule's records name groups by their recorded position.
        $this->positions = array_filter(
            array_map(fn(array $group): int => (int) $group['id'], $snapshot),
            fn(int $groupid): bool => !isset($this->hiddengroupids[$groupid])
        );
        // A snapshot naming one id twice (an edited backup) lists the group once, from its first
        // entry; its visibility was decided over every entry ({@see hidden_group_ids()}).
        $this->snapshotgroups = [];
        foreach ($snapshot as $group) {
            $groupid = (int) $group['id'];
            if (!isset($this->hiddengroupids[$groupid]) && !isset($this->snapshotgroups[$groupid])) {
                $this->snapshotgroups[$groupid] = $group;
            }
        }
        $this->snapshotgroups = array_values($this->snapshotgroups);

        /* Reader-side masking: a rule whose source the VIEWER may not see
           keeps its label but never shows values or value-derived facts. A
           grade rule is masked by the reader's grade capabilities alone, not
           by whether the item still exists: the grades are the snapshot's, and
           an item deleted after the run must not hide them from a reader who
           may read grades, while one who may not never sees them. A rule a
           restore could not point at this site's object (marked 'unresolved'
           by restore_local_groupdist_plugin) is masked for every reader: its
           source id names another course's or another site's object. A rule
           on a password text field is masked for every reader too: such a
           field is no longer offered as a source, but a run recorded before
           that, or before the field became a password, holds its plaintext.
           A suited rule also tells what the groups had, and a nearest one
           where they were or were not known to be, which is masked from a
           reader who may not see the groups' custom fields. Whoever may measure
           from an address without reading it reads a nearest rule, which holds
           no address, and is told which groups were nearer to somebody but not
           how far any was ({@see nearesttext::why()}). */
        $this->ruleinfo = [];
        foreach ($this->rules as $i => $rule) {
            $source = is_string($rule['source'] ?? null) ? $rule['source'] : '';
            $mode = (string) ($rule['mode'] ?? '');
            if (!in_array($mode, options::AFFINITY_MODES, true)) {
                $mode = options::AFFINITY_TOGETHER;
            }
            $numeric = ruleset::is_grade_source($source);
            $membership = ruleset::is_membership_source($source);
            $suited = $mode === options::AFFINITY_SUITED;
            $nearest = $mode === options::AFFINITY_NEAREST;
            $masked = !empty($rule['unresolved'])
                || self::is_password_field($source)
                || (($suited || $nearest) && !access::may_read_group_fields($context))
                || !match (true) {
                    $numeric => profilefields::can_read_grades($context),
                    $nearest => proximity::get_precision($source, $context) !== '',
                    default => profilefields::is_allowed($source, $context),
                };
            $label = $this->rule_label($rule, $source, $membership && $masked);
            $this->ruleinfo[$i] = [
                'index' => $i + 1,
                'label' => $label,
                'details' => match (true) {
                    $suited && !$masked => $this->read_suited_rule($i, $rule, $label),
                    $nearest && !$masked => $this->read_nearest_rule($i, $rule, $label),
                    default => '',
                },
                'suited' => $suited,
                'nearest' => $nearest,
                'mode' => $mode,
                'apart' => $mode === options::AFFINITY_APART,
                'balance' => $mode === options::AFFINITY_BALANCE,
                'membership' => $membership,
                'numeric' => $numeric,
                'masked' => $masked,
            ];
        }

        $this->groupnames = [0 => get_string('auditnogroup', 'local_groupdist')];
        $this->searchnames = [0 => [$this->groupnames[0]]];
        foreach ($this->snapshotgroups as $group) {
            $groupid = (int) $group['id'];
            // A restored snapshot is data from another site: a name that is not text reads as empty.
            $raw = is_scalar($group['name'] ?? null) ? (string) $group['name'] : '';
            // Plain: the name lands in a Mustache double stash and in a PARAM_TEXT field.
            $this->groupnames[$groupid] = plaintext::format($raw, $context);
            // Filters may rewrite the name, so the search accepts either form.
            $this->searchnames[$groupid] = [$raw, $this->groupnames[$groupid]];
            $this->fullgroups[$groupid] = !empty($group['full']);
        }
    }

    /**
     * Read one recorded suited rule into {@see self::$suited} and word it.
     *
     * The entry goes through the ruleset again: a restored snapshot carries
     * whatever its file held, and a rule that does not read keeps its label and
     * mode and explains nothing. A rule whose answer was erased
     * ({@see runlog::erase_orphan_values()}) reads without it.
     *
     * @param int $ruleindex The rule's position.
     * @param array $rule The recorded rule entry.
     * @param string $label The rule's display label.
     * @return string The rule in one line, '' when it does not read.
     */
    protected function read_suited_rule(int $ruleindex, array $rule, string $label): string {
        $entry = array_intersect_key($rule, array_flip(array_merge(['source', 'mode'], ruleset::SUITED_KEYS)));
        $erased = !empty($rule['erased']);
        if ($erased) {
            // Stands in for the answer while the rest is validated: the ruleset refuses a rule without one.
            $entry['answer'] = '-';
        }
        try {
            $entry = ruleset::from_array([$entry])->get_rules()[0];
        } catch (\moodle_exception $exception) {
            return '';
        }
        if ($erased) {
            $entry = ['answer' => '', 'erased' => true] + $entry;
        }
        $names = ['field' => $label];
        foreach (['answer' => 'answerlabel', 'feature' => 'featurelabel'] as $name => $key) {
            $names[$name] = plaintext::reformat(is_scalar($rule[$key] ?? null) ? (string) $rule[$key] : '', $this->context);
        }
        $this->suited[$ruleindex] = $entry + ['groups' => suitedtext::groups($entry, $names['feature'])];
        return suitedtext::describe($entry, $names);
    }

    /**
     * Read one recorded nearest rule into {@see self::$nearest} and word it.
     *
     * Validated again for the reason {@see self::read_suited_rule()} gives.
     *
     * @param int $ruleindex The rule's position.
     * @param array $rule The recorded rule entry.
     * @param string $label The rule's display label.
     * @return string The rule in one line, '' when it does not read.
     */
    protected function read_nearest_rule(int $ruleindex, array $rule, string $label): string {
        $entry = array_intersect_key($rule, array_flip(array_merge(['source', 'mode'], ruleset::NEAREST_KEYS)));
        try {
            $this->nearest[$ruleindex] = ruleset::from_array([$entry])->get_rules()[0]
                + ['exact' => proximity::get_precision($entry['source'], $this->context) === proximity::EXACT];
        } catch (\moodle_exception $exception) {
            return '';
        }
        return nearesttext::describe($this->nearest[$ruleindex], $label, $this->context);
    }

    /**
     * Whether a rule source is a custom profile text field set to hold a password.
     *
     * Reads the field as it is now, so a field turned into a password after
     * the run is masked as well. Kept local to the reader on purpose: the
     * builder's own refusal of such a source lives in profilefields.
     *
     * @param string $source The recorded rule source.
     * @return bool True for a password text field.
     */
    private static function is_password_field(string $source): bool {
        global $DB;
        if (!preg_match('/^profile_(\d+)$/', $source, $matches)) {
            return false;
        }
        $field = $DB->get_record('user_info_field', ['id' => (int) $matches[1]], 'id, datatype, param3');
        return $field && $field->datatype === 'text' && !empty($field->param3);
    }

    /**
     * The display label of one recorded rule.
     *
     * A masked group or cohort rule gets a generic label: the recorded one is
     * "Group: <name>" or "Cohort: <name>", and naming a group or cohort the
     * reader may not see is what the mask is for. Any other masked rule keeps
     * its label (a private profile field's name is not the secret, its values
     * are). The recorded label is formatted again here, because it reaches
     * PARAM_TEXT fields and a restored snapshot carries whatever its file held.
     *
     * @param array $rule The recorded rule entry.
     * @param string $source The rule's source key.
     * @param bool $hidename Whether the label would name a group or cohort hidden from the reader.
     * @return string The plain label.
     */
    protected function rule_label(array $rule, string $source, bool $hidename): string {
        if ($hidename) {
            return ruleset::source_cohortid($source)
                ? get_string('auditmaskedcohortlabel', 'local_groupdist')
                : get_string('auditmaskedgrouplabel', 'local_groupdist');
        }
        $label = is_scalar($rule['label'] ?? null) ? (string) $rule['label'] : $source;
        return plaintext::reformat($label, $this->context);
    }

    /**
     * Ids of the snapshot groups the reader may not see.
     *
     * Core's rule for a group's existence and members, stated here as
     * distribution::get_destination_groups() states it: everything to a holder
     * of moodle/course:viewhiddengroups; otherwise a group with ALL visibility,
     * and a MEMBERS group whose member the reader is now. OWN and NONE groups
     * are hidden, as a destination's member list is.
     *
     * The visibility is the more restrictive of two: the one the snapshot
     * recorded (the group's as the run wrote into it) and the live group's in
     * this course, so neither a group hidden since the run nor a snapshot that
     * says less than the group (a restored backup's) shows it. A recorded
     * value outside core's four reads as NONE. With neither (a run recorded
     * before the snapshot carried visibility, for a group gone since, or a
     * restored id that names no group here) the group is hidden (fail closed).
     * Membership is read from {groups_members}, never through
     * groups_get_all_groups(), which fails open on a cold cache
     * ({@see profilefields::get_source_groups()}).
     *
     * @param array $snapshot The snapshot group entries.
     * @return array Hidden group ids, keyed by id.
     */
    protected function hidden_group_ids(array $snapshot): array {
        global $DB, $USER;

        if (!$snapshot || has_capability('moodle/course:viewhiddengroups', $this->context)) {
            return [];
        }
        $known = [GROUPS_VISIBILITY_ALL, GROUPS_VISIBILITY_MEMBERS, GROUPS_VISIBILITY_OWN, GROUPS_VISIBILITY_NONE];
        $effective = [];
        $liveids = [];
        foreach ($snapshot as $group) {
            $groupid = (int) $group['id'];
            if (array_key_exists('visibility', $group)) {
                $value = is_numeric($group['visibility']) ? (int) $group['visibility'] : null;
                // A snapshot naming one id twice (an edited backup) keeps its more restrictive entry.
                $effective[$groupid] = max(
                    $effective[$groupid] ?? GROUPS_VISIBILITY_ALL,
                    in_array($value, $known, true) ? $value : GROUPS_VISIBILITY_NONE
                );
            }
            if ($groupid > 0) {
                $liveids[] = $groupid;
            }
        }
        if ($liveids) {
            [$insql, $params] = $DB->get_in_or_equal($liveids, SQL_PARAMS_NAMED, 'gdlive');
            $live = $DB->get_records_select_menu(
                'groups',
                "courseid = :courseid AND id {$insql}",
                $params + ['courseid' => (int) $this->run->courseid],
                '',
                'id, visibility'
            );
            foreach ($live as $groupid => $visibility) {
                // The constants grow with what they hide, so the larger value is the more restrictive.
                $effective[(int) $groupid] = max($effective[(int) $groupid] ?? GROUPS_VISIBILITY_ALL, (int) $visibility);
            }
        }

        $memberof = null;
        $hidden = [];
        foreach ($snapshot as $group) {
            $groupid = (int) $group['id'];
            $visibility = $effective[$groupid] ?? GROUPS_VISIBILITY_NONE;
            if ($visibility === GROUPS_VISIBILITY_ALL) {
                continue;
            }
            if ($visibility === GROUPS_VISIBILITY_MEMBERS && $groupid > 0) {
                if ($memberof === null) {
                    $memberof = $DB->get_records_sql_menu(
                        "SELECT gm.groupid, 1 AS ismember
                           FROM {groups_members} gm
                           JOIN {groups} g ON g.id = gm.groupid
                          WHERE g.courseid = :courseid AND gm.userid = :userid",
                        ['courseid' => (int) $this->run->courseid, 'userid' => (int) $USER->id]
                    );
                }
                if (isset($memberof[$groupid])) {
                    continue;
                }
            }
            $hidden[$groupid] = true;
        }
        return $hidden;
    }

    /**
     * The predicate leaving out the rows of groups hidden from the reader.
     *
     * Every query over the run's rows carries it, so a hidden group's
     * participants are in no section, window, search, count or peer line.
     * It also leaves out the participants the run kept where they were
     * (WRITE_SKIPPED, already in a selected group): their row records no
     * group, so with a destination hidden from the reader the row would say
     * that its participant is in one of the run's groups, perhaps the hidden one.
     *
     * @return array [$where, $params], $where empty or prefixed by AND.
     */
    protected function hidden_where(): array {
        global $DB;

        if (!$this->hiddengroupids) {
            return ['', []];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($this->hiddengroupids), SQL_PARAMS_NAMED, 'gdhidden', false);
        return [
            " AND ru.groupid {$insql} AND ru.writestatus <> :gdskipped",
            $params + ['gdskipped' => runlog::WRITE_SKIPPED],
        ];
    }

    /**
     * The run's participant and written counts as this reader may see them.
     *
     * The stored total counts the run's planned memberships (rows with a
     * group; runlog::create() stores count_memberships()), never the rows left
     * without one. For a reader from whom some destination groups are hidden
     * both are recounted over the visible rows with that same meaning, or the
     * stored total minus the visible sections would give the hidden groups'
     * size, and a total that also counted the rows without a group would tell
     * this reader's run apart from everyone else's.
     *
     * @return array Keys 'total' and 'written'.
     */
    public function get_totals(): array {
        global $DB;

        if (!$this->hiddengroupids) {
            return ['total' => (int) $this->run->memberstotal, 'written' => (int) $this->run->memberswritten];
        }
        [$hiddenwhere, $params] = $this->hidden_where();
        $row = $DB->get_record_sql(
            "SELECT COALESCE(SUM(CASE WHEN ru.groupid <> 0 THEN 1 ELSE 0 END), 0) AS total,
                    COALESCE(SUM(CASE WHEN ru.writestatus = :written THEN 1 ELSE 0 END), 0) AS written
               FROM {local_groupdist_run_user} ru
              WHERE ru.runid = :runid {$hiddenwhere}",
            $params + ['runid' => (int) $this->run->id, 'written' => runlog::WRITE_WRITTEN]
        );
        return ['total' => (int) $row->total, 'written' => (int) $row->written];
    }

    /**
     * Per-rule display info, keyed by zero-based rule position.
     *
     * @return array The rule info list.
     */
    public function get_rule_info(): array {
        return $this->ruleinfo;
    }

    /**
     * The run record this reader was built for.
     *
     * @return \stdClass The run record.
     */
    public function get_run(): \stdClass {
        return $this->run;
    }

    /**
     * One page of group sections, each carrying its first window of members.
     *
     * Sections come from the snapshot, so a group emptied or deleted since the
     * run still appears. A participant search drops the sections it leaves
     * empty; without one, every snapshot group is listed even when empty.
     *
     * @param string $groupquery Group name search ('' matches every section).
     * @param string $userquery Participant name search ('' matches everyone).
     * @param int $page Zero-based page of sections.
     * @param int $perpage Sections per page.
     * @return array Keys 'total', 'matchingmembers', 'sections'.
     */
    public function get_sections(string $groupquery, string $userquery, int $page, int $perpage): array {
        $userquery = trim($userquery);
        $counts = $this->count_by_group($userquery);

        $candidates = [];
        foreach ($this->snapshotgroups as $group) {
            $candidates[] = ['id' => (int) $group['id'], 'seats' => $group['seats'] ?? null];
        }
        // The no-group bucket is listed last and only when it holds someone.
        if (($counts[0] ?? 0) > 0) {
            $candidates[] = ['id' => 0, 'seats' => null];
        }

        $sections = [];
        $matching = 0;
        foreach ($candidates as $candidate) {
            $groupid = $candidate['id'];
            if ($userquery !== '' && empty($counts[$groupid])) {
                continue;
            }
            if (!self::name_matches($this->searchnames[$groupid] ?? [], $groupquery)) {
                continue;
            }
            // Counted over the surviving sections only: with a group search
            // active, the run's own total would describe participants the
            // reader is not being shown.
            $matching += (int) ($counts[$groupid] ?? 0);
            $sections[] = $candidate;
        }

        $total = count($sections);
        $window = array_slice($sections, max(0, $page) * $perpage, $perpage);

        // One explanation pass covers every member of the whole page.
        $rowsbysection = [];
        $allrows = [];
        foreach ($window as $section) {
            $rows = $this->fetch_rows($section['id'], $userquery, 0, self::MEMBERS_PREVIEW);
            $rowsbysection[$section['id']] = $rows;
            $allrows = array_merge($allrows, $rows);
        }
        $members = $this->build_members($allrows);

        $payload = [];
        foreach ($window as $section) {
            $groupid = $section['id'];
            $rows = $rowsbysection[$groupid];
            $membertotal = (int) ($counts[$groupid] ?? 0);
            $shown = [];
            foreach ($rows as $row) {
                $shown[] = $members[(int) $row->id];
            }
            $payload[] = [
                'id' => $groupid,
                'name' => $this->groupnames[$groupid] ?? '',
                'nogroup' => ($groupid === 0),
                'deleted' => ($groupid !== 0 && !isset($this->live_group_ids()[$groupid])),
                'seats' => $section['seats'],
                'membertotal' => $membertotal,
                'shown' => count($shown),
                'hasmore' => (count($shown) < $membertotal),
                'members' => $shown,
            ];
        }

        return [
            'total' => $total,
            'matchingmembers' => $matching,
            'sections' => $payload,
        ];
    }

    /**
     * Whether a group id addresses a section of this run's snapshot.
     *
     * @param int $groupid The group id (0 = the no-group bucket).
     * @return bool Whether the section exists.
     */
    public function has_section(int $groupid): bool {
        return isset($this->groupnames[$groupid]);
    }

    /**
     * The section header of one group, without any member.
     *
     * @param int $groupid The snapshot group id (0 = the no-group bucket).
     * @return array The section context, members left empty.
     */
    public function get_section_header(int $groupid): array {
        $seats = null;
        foreach ($this->snapshotgroups as $group) {
            if ((int) $group['id'] === $groupid) {
                $seats = $group['seats'] ?? null;
                break;
            }
        }
        return [
            'id' => $groupid,
            'name' => $this->groupnames[$groupid] ?? '',
            'nogroup' => ($groupid === 0),
            'deleted' => ($groupid !== 0 && !isset($this->live_group_ids()[$groupid])),
            'seats' => $seats,
            'membertotal' => 0,
            'shown' => 0,
            'hasmore' => false,
            'members' => [],
        ];
    }

    /**
     * One window of members inside a single section.
     *
     * @param int $groupid The snapshot group id (0 = the no-group bucket).
     * @param string $userquery Participant name search ('' matches everyone).
     * @param int $limitfrom Window offset.
     * @param int $limitnum Window size.
     * @return array Keys 'total' and 'members'.
     */
    public function get_members(int $groupid, string $userquery, int $limitfrom, int $limitnum): array {
        $userquery = trim($userquery);
        $rows = $this->fetch_rows($groupid, $userquery, $limitfrom, $limitnum);
        $members = $this->build_members($rows);

        $ordered = [];
        foreach ($rows as $row) {
            $ordered[] = $members[(int) $row->id];
        }
        return [
            'total' => (int) ($this->count_by_group($userquery)[$groupid] ?? 0),
            'members' => $ordered,
        ];
    }

    /**
     * Localise the snapshot warnings using the snapshot rule labels.
     *
     * The stored list is read as data: a type outside WARNING_TYPES is dropped
     * rather than echoed, numbers are cast, and a warning bound to a rule the
     * snapshot does not hold is dropped. A warning bound to a masked rule reads
     * without its count: a group or cohort rule's values are a bare '1', so the
     * participants without a value, beside the run's total, would give the
     * hidden group's or cohort's size, and the other counts follow from it.
     *
     * @return array List of ['message' => ...].
     */
    public function get_warnings(): array {
        $stored = json_decode((string) $this->run->warningsjson, true);
        $formatted = [];
        $unmeasured = [];
        foreach ((is_array($stored) ? $stored : []) as $warning) {
            if (!is_array($warning)) {
                continue;
            }
            $type = is_string($warning['type'] ?? null) ? $warning['type'] : '';
            if (!in_array($type, self::WARNING_TYPES, true)) {
                continue;
            }
            $count = is_numeric($warning['count'] ?? null) ? (int) $warning['count'] : 0;
            $ruleindex = is_numeric($warning['rule'] ?? null) ? (int) $warning['rule'] : null;
            $rawvalue = is_scalar($warning['value'] ?? null) ? (string) $warning['value'] : '';
            // Erased when its last holder was pseudonymised (runlog::erase_orphan_values()).
            $erased = !empty($warning['erased']);
            $info = ($ruleindex !== null) ? ($this->ruleinfo[$ruleindex] ?? null) : null;
            $rulebound = in_array($type, self::RULE_WARNING_TYPES, true);
            if ($rulebound && $info === null) {
                continue;
            }

            if ($rulebound && $info['masked']) {
                $message = match ($type) {
                    allocator::WARNING_APART => get_string('warningapartmasked', 'local_groupdist', $info['label']),
                    allocator::WARNING_CONTRADICTION => get_string('warningcontradictionmasked', 'local_groupdist', $info['label']),
                    allocator::WARNING_UNSUITED,
                    allocator::WARNING_MUST,
                    allocator::WARNING_ASSUMED => suitedtext::masked_warning($type, $info['label']),
                    distribution::WARNING_NOLOCATION,
                    distribution::WARNING_NOARRIVAL,
                    distribution::WARNING_NOGROUPLOCATION => nearesttext::masked_warning($type, $info['label']),
                    default => $info['numeric']
                        ? get_string('warningnogrademasked', 'local_groupdist', $info['label'])
                        : get_string('warningnovaluemasked', 'local_groupdist', $info['label']),
                };
                $formatted[] = ['message' => $message];
                continue;
            }

            switch ($type) {
                case allocator::WARNING_UNASSIGNED:
                    $message = get_string('warningunassigned', 'local_groupdist', $count);
                    break;
                case allocator::WARNING_SPLIT:
                    /* The split value is the composite tuple of every
                       keep-together rule and names no single rule, so it is
                       masked as a whole as soon as any of them is masked —
                       otherwise a value the reader may not see leaks here
                       while the same value stays hidden in the members list.
                       Unmasked, each value reads as its rule's source shows it.
                       An erased value gets a sentence of its own, so the word
                       standing for it never reads as a value. */
                    $message = match (true) {
                        $this->has_masked_together_rule() => get_string('warningsplit', 'local_groupdist', (object) [
                            'value' => get_string('auditmaskedvalue', 'local_groupdist'),
                            'count' => $count,
                        ]),
                        $erased => get_string('warningspliterased', 'local_groupdist', $count),
                        default => get_string('warningsplit', 'local_groupdist', (object) [
                            'value' => $this->split_value($warning['parts'] ?? null, $rawvalue),
                            'count' => $count,
                        ]),
                    };
                    break;
                case allocator::WARNING_APART:
                    $a = (object) [
                        'value' => $erased ? '' : $this->display_value($ruleindex, $rawvalue),
                        'field' => $info['label'],
                        'count' => $count,
                    ];
                    $message = match (true) {
                        $erased && $count === 1 => get_string('warningaparterasedone', 'local_groupdist', $a),
                        $erased => get_string('warningaparterased', 'local_groupdist', $a),
                        $count === 1 => get_string('warningapartone', 'local_groupdist', $a),
                        default => get_string('warningapart', 'local_groupdist', $a),
                    };
                    break;
                case allocator::WARNING_NOVALUE:
                    $a = (object) ['count' => $count, 'field' => $info['label']];
                    $message = match (true) {
                        $info['numeric'] && $count === 1 => get_string('warningnogradeone', 'local_groupdist', $a),
                        $info['numeric'] => get_string('warningnograde', 'local_groupdist', $a),
                        $count === 1 => get_string('warningnovalueone', 'local_groupdist', $a),
                        default => get_string('warningnovalue', 'local_groupdist', $a),
                    };
                    break;
                case allocator::WARNING_CONTRADICTION:
                    $message = get_string('warningcontradiction', 'local_groupdist', (object) [
                        'count' => $count,
                        'field' => $info['label'],
                    ]);
                    break;
                case allocator::WARNING_UNSUITED:
                case allocator::WARNING_MUST:
                case allocator::WARNING_ASSUMED:
                    if (!isset($this->suited[$ruleindex])) {
                        continue 2;
                    }
                    $message = suitedtext::warning($type, $count, $info['label'], $this->suited[$ruleindex]['groups']);
                    break;
                case distribution::WARNING_NOLOCATION:
                case distribution::WARNING_NOARRIVAL:
                case distribution::WARNING_NOGROUPLOCATION:
                    if (!isset($this->nearest[$ruleindex])) {
                        continue 2;
                    }
                    if ($type !== distribution::WARNING_NOGROUPLOCATION && !$this->nearest[$ruleindex]['exact']) {
                        /* One count for both reasons: "Why here?" leaves this reader
                           to notice who was not measured, and a reason counted
                           apart from the other would be the reason of each of them. */
                        $unmeasured[$ruleindex] = ($unmeasured[$ruleindex] ?? 0) + $count;
                        $formatted['unmeasured' . $ruleindex] = [
                            'message' => nearesttext::unmeasured($unmeasured[$ruleindex], $info['label']),
                        ];
                        continue 2;
                    }
                    if ($type === distribution::WARNING_NOGROUPLOCATION && $this->hiddengroupids) {
                        // Counted again over the groups the reader may see.
                        $count = count(array_filter($this->snapshotgroups, function (array $group): bool {
                            return ($group['located'] ?? null) === false;
                        }));
                        if ($count === 0) {
                            continue 2;
                        }
                    }
                    $message = nearesttext::warning($type, $count, $this->nearest[$ruleindex], $info['label']);
                    break;
                case distribution::WARNING_NOSEATS:
                    if ($this->hiddengroupids) {
                        // Counted again over the groups the reader may see.
                        $count = count(array_filter($this->snapshotgroups, function (array $group): bool {
                            return ($group['seats'] ?? null) === null;
                        }));
                        if ($count === 0) {
                            continue 2;
                        }
                    }
                    $message = get_string('warningnoseats', 'local_groupdist', (object) [
                        'count' => $count,
                        'field' => fields::get_seats_label(),
                    ]);
                    break;
                default:
                    $message = get_string('warningcommslow', 'local_groupdist');
            }
            $formatted[] = ['message' => $message];
        }
        return array_values($formatted);
    }

    /**
     * Whether any keep-together rule of this run is masked for the viewer.
     *
     * @return bool Whether a together rule is hidden from the reader.
     */
    protected function has_masked_together_rule(): bool {
        foreach ($this->ruleinfo as $info) {
            if ($info['mode'] === options::AFFINITY_TOGETHER && $info['masked']) {
                return true;
            }
        }
        return false;
    }

    /**
     * Localised outcome badge data.
     *
     * @param int $writestatus A runlog WRITE_* value.
     * @return array Keys 'label', 'class' (Bootstrap colour suffix) and 'notable'
     *   (whether the templates paint the badge).
     */
    public static function outcome_badge(int $writestatus): array {
        switch ($writestatus) {
            case runlog::WRITE_WRITTEN:
                /* Not notable: on a run that worked, every row says this, and a
                   column of identical badges tells the reader nothing. The
                   label stays in the payload for anyone who needs it — the
                   templates simply do not paint it. */
                return [
                    'label' => get_string('auditoutcomewritten', 'local_groupdist'),
                    'class' => 'success',
                    'notable' => false,
                ];
            case runlog::WRITE_FAILED:
                return [
                    'label' => get_string('auditoutcomefailed', 'local_groupdist'),
                    'class' => 'danger',
                    'notable' => true,
                ];
            case runlog::WRITE_UNASSIGNED:
                return [
                    'label' => get_string('auditoutcomeunassigned', 'local_groupdist'),
                    'class' => 'warning',
                    'notable' => true,
                ];
            case runlog::WRITE_SKIPPED:
                return [
                    'label' => get_string('auditoutcomeskipped', 'local_groupdist'),
                    'class' => 'secondary',
                    'notable' => true,
                ];
            default:
                return [
                    'label' => get_string('auditoutcomeplanned', 'local_groupdist'),
                    'class' => 'secondary',
                    'notable' => true,
                ];
        }
    }

    /**
     * Case-insensitive substring match used by the group name search.
     *
     * @param array $names The candidate names of one group.
     * @param string $query The search text ('' matches everything).
     * @return bool Whether any candidate matches.
     */
    protected static function name_matches(array $names, string $query): bool {
        $query = trim($query);
        if ($query === '') {
            return true;
        }
        $needle = \core_text::strtolower($query);
        foreach ($names as $name) {
            if (\core_text::strpos(\core_text::strtolower((string) $name), $needle) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Member counts per group id, honouring the participant name search.
     *
     * @param string $userquery Participant name search ('' matches everyone).
     * @return array Map of groupid => count.
     */
    protected function count_by_group(string $userquery): array {
        global $DB;

        [$where, $params] = $this->search_where($userquery);
        [$hiddenwhere, $hiddenparams] = $this->hidden_where();
        $records = $DB->get_records_sql(
            "SELECT ru.groupid, COUNT(1) AS memberscount
               FROM {local_groupdist_run_user} ru
          LEFT JOIN {user} u ON u.id = ru.userid
              WHERE ru.runid = :runid {$where} {$hiddenwhere}
           GROUP BY ru.groupid",
            $params + $hiddenparams + ['runid' => (int) $this->run->id]
        );
        $counts = [];
        foreach ($records as $record) {
            $counts[(int) $record->groupid] = (int) $record->memberscount;
        }
        return $counts;
    }

    /**
     * The participant name predicate, or an empty one.
     *
     * A LEFT JOIN plus this predicate behaves as an inner join: pseudonymised
     * rows have no user row, so they never match a name search. A deleted
     * account keeps its {user} row and its names (delete_user() only flags
     * it), so the predicate also asks deleted = 0: the report shows such a
     * participant as removed, and a search must not find them by name.
     *
     * @param string $userquery Participant name search ('' matches everyone).
     * @return array [$where, $params] with $where already prefixed by AND.
     */
    protected function search_where(string $userquery): array {
        global $DB;

        $userquery = trim($userquery);
        if ($userquery === '') {
            return ['', []];
        }
        // The stored fullname format decides which columns are searched, so a
        // site displaying "lastname firstname" matches what the reader reads.
        [$fullname, $params] = \core_user\fields::get_sql_fullname('u');
        $params['gdusersearch'] = '%' . $DB->sql_like_escape($userquery) . '%';
        return [' AND u.deleted = 0 AND ' . $DB->sql_like($fullname, ':gdusersearch', false, false), $params];
    }

    /**
     * One window of run_user rows of a section, ordered by display name.
     *
     * @param int $groupid The snapshot group id.
     * @param string $userquery Participant name search ('' matches everyone).
     * @param int $limitfrom Window offset.
     * @param int $limitnum Window size.
     * @return array The rows, in display order.
     */
    protected function fetch_rows(int $groupid, string $userquery, int $limitfrom, int $limitnum): array {
        global $DB;

        [$where, $params] = $this->search_where($userquery);
        [$hiddenwhere, $hiddenparams] = $this->hidden_where();
        [$order, $orderparams] = \core_user\fields::get_sql_fullname('u');
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;

        return array_values($DB->get_records_sql(
            "SELECT ru.id, ru.userid, ru.valuesjson, ru.groupid, ru.writestatus, u.deleted, {$namefields}
               FROM {local_groupdist_run_user} ru
          LEFT JOIN {user} u ON u.id = ru.userid
              WHERE ru.runid = :runid AND ru.groupid = :groupid {$where} {$hiddenwhere}
           ORDER BY {$order}, ru.id",
            $params + $hiddenparams + $orderparams + ['runid' => (int) $this->run->id, 'groupid' => $groupid],
            max(0, $limitfrom),
            max(0, $limitnum)
        ));
    }

    /**
     * Build the member contexts for one window of rows.
     *
     * @param array $rows The run_user rows of the window.
     * @return array Map of run_user id => member context.
     */
    protected function build_members(array $rows): array {
        if (!$rows) {
            return [];
        }
        [$peers, $grades] = $this->collect_peers($rows);

        // Pass one plans the lines and collects the peer ids actually named;
        // pass two turns them into text once every name is resolved.
        $plans = [];
        $peerids = [];
        foreach ($rows as $row) {
            $plan = $this->plan_explanations($row, $peers, $grades);
            foreach ($plan as $entry) {
                foreach ($entry['peers'] ?? [] as $peer) {
                    if ($peer['userid'] > 0) {
                        $peerids[$peer['userid']] = true;
                    }
                }
            }
            $plans[(int) $row->id] = $plan;
        }
        $peernames = $this->resolve_names(array_keys($peerids));

        $members = [];
        foreach ($rows as $row) {
            $members[(int) $row->id] = $this->export_member($row, $plans[(int) $row->id], $peernames);
        }
        return $members;
    }

    /**
     * Peer facts for every (rule, value) the window's rows hold, and the grade
     * facts of every grade rule they hold a grade in.
     *
     * A grade rule's values differ from member to member, so it gets no peer
     * buckets: its line needs each group's sum and count of grades and the
     * run's, which the same pass accumulates over every placed row.
     *
     * @param array $rows The run_user rows of the window.
     * @return array [peers, grades]: $peers[ruleindex][value][groupid] = ['count' => int,
     *   'rows' => [rowid => userid]]; $grades[ruleindex][groupid] = ['sum' => float, 'count' => int].
     */
    protected function collect_peers(array $rows): array {
        global $DB;

        $needed = [];
        $gradeneeded = [];
        $wholerun = false;
        $groupids = [];
        foreach ($rows as $row) {
            $groupids[(int) $row->groupid] = true;
            foreach ($this->row_values($row) as $i => $value) {
                // A suited rule names no peer: its line reads what the snapshot recorded of the group.
                if (
                    $value === ''
                    || empty($this->ruleinfo[$i])
                    || $this->ruleinfo[$i]['masked']
                    || $this->ruleinfo[$i]['suited']
                ) {
                    continue;
                }
                if ($this->ruleinfo[$i]['numeric']) {
                    $gradeneeded[$i] = true;
                    $wholerun = true;
                    continue;
                }
                $needed[$i][$value] = true;
                $wholerun = $wholerun || $this->ruleinfo[$i]['apart'] || $this->ruleinfo[$i]['balance'];
            }
        }
        if (!$needed && !$gradeneeded) {
            return [[], []];
        }

        /* Keep-together facts are group-local, so only the window's own groups
           are read; keep-apart lines name peers anywhere and a balance line
           needs a value's holders in every group, which costs one pass over
           the run's rows. */
        // Rows of a group hidden from the reader are no peer and in no average.
        [$where, $params] = $this->hidden_where();
        $params['runid'] = (int) $this->run->id;
        if (!$wholerun) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($groupids), SQL_PARAMS_NAMED, 'gdgrp');
            $where .= " AND ru.groupid {$insql}";
            $params += $inparams;
        }

        /* Read in keyset chunks rather than through one recordset: neither
           driver streams a plain recordset (mysqli buffers the whole result
           with MYSQLI_STORE_RESULT, pgsql fetches 100000 rows per cursor batch
           by default), so a large run would be materialised in full to produce
           a page. Only the accumulators below survive a chunk. */
        $peers = [];
        $grades = [];
        $lastid = 0;
        do {
            $chunk = $DB->get_records_sql(
                "SELECT ru.id, ru.userid, ru.groupid, ru.valuesjson
                   FROM {local_groupdist_run_user} ru
                  WHERE ru.runid = :runid AND ru.id > :lastid {$where}
               ORDER BY ru.id",
                $params + ['lastid' => $lastid],
                0,
                self::SCAN_CHUNK
            );
            foreach ($chunk as $record) {
                $lastid = (int) $record->id;
                $groupid = (int) $record->groupid;
                foreach ($this->row_values($record) as $i => $value) {
                    if ($value !== '' && $groupid !== 0 && isset($gradeneeded[$i])) {
                        // A participant left without a group is in no average.
                        $grades[$i][$groupid]['sum'] = ($grades[$i][$groupid]['sum'] ?? 0.0) + (float) $value;
                        $grades[$i][$groupid]['count'] = ($grades[$i][$groupid]['count'] ?? 0) + 1;
                        continue;
                    }
                    if ($value === '' || !isset($needed[$i][$value])) {
                        continue;
                    }
                    if (!isset($peers[$i][$value][$groupid])) {
                        $peers[$i][$value][$groupid] = ['count' => 0, 'rows' => []];
                    }
                    $peers[$i][$value][$groupid]['count']++;
                    // One row over the display cap: a member's own row is
                    // dropped from its own bucket before the list is sliced.
                    if (count($peers[$i][$value][$groupid]['rows']) <= self::PEER_CAP) {
                        $peers[$i][$value][$groupid]['rows'][(int) $record->id] = (int) $record->userid;
                    }
                }
            }
        } while (count($chunk) === self::SCAN_CHUNK);

        return [$peers, $grades];
    }

    /**
     * Plan one member's explanation lines from the collected peer facts.
     *
     * @param \stdClass $row The member's run_user row.
     * @param array $peers The collected peer facts.
     * @param array $grades The collected grade facts (see collect_peers()).
     * @return array Line plans: type, rule index, value, counts and peer refs.
     */
    protected function plan_explanations(\stdClass $row, array $peers, array $grades): array {
        $values = $this->row_values($row);
        $groupid = (int) $row->groupid;
        $plan = [];

        foreach ($this->ruleinfo as $i => $info) {
            /* The masked note is emitted whether or not this participant holds
               a value: firing it only on a non-empty value would tell a reader
               who may not see the field which participants have one. */
            if ($info['masked']) {
                $plan[] = ['type' => 'masked', 'rule' => $i];
                continue;
            }
            $value = $values[$i] ?? '';
            if ($info['suited']) {
                // A pseudonymised row has no values at all, which is not an unanswered question.
                if (isset($this->suited[$i]) && $values && ruleset::needs($this->suited[$i], $value)) {
                    $plan = array_merge($plan, $this->plan_suited($i, $row));
                }
                continue;
            }
            if ($info['nearest']) {
                // A participant left without a group was not placed by any rule.
                if ($groupid !== 0) {
                    $plan[] = ['type' => 'nearest', 'rule' => $i, 'record' => $this->nearest_record($i, $row)];
                }
                continue;
            }
            if ($value === '') {
                continue;
            }
            if ($info['numeric']) {
                // A participant left without a group was not placed by any rule.
                if ($groupid === 0) {
                    continue;
                }
                /* The averages are over every placed row of the run with a
                   grade, as the preview computes them over the plan
                   ({@see \local_groupdist\external\get_preview}). */
                $sum = 0.0;
                $count = 0;
                foreach ($grades[$i] ?? [] as $facts) {
                    $sum += $facts['sum'];
                    $count += $facts['count'];
                }
                $group = $grades[$i][$groupid] ?? ['sum' => 0.0, 'count' => 0];
                $plan[] = [
                    'type' => 'grade',
                    'rule' => $i,
                    'value' => $value,
                    'average' => $group['sum'] / max(1, $group['count']),
                    'overall' => $sum / max(1, $count),
                ];
                continue;
            }
            $buckets = $peers[$i][$value] ?? [];
            if ($info['balance']) {
                // A participant left without a group was not placed by any rule.
                if ($groupid === 0) {
                    continue;
                }
                // The ideal is the value's placed holders over the run's groups,
                // as the preview computes it ({@see \local_groupdist\external\get_preview}),
                // both counted over the groups the reader may see.
                $holders = 0;
                foreach ($buckets as $bucketgroupid => $bucket) {
                    if ($bucketgroupid !== 0) {
                        $holders += (int) $bucket['count'];
                    }
                }
                $plan[] = [
                    'type' => 'balance',
                    'rule' => $i,
                    'value' => $value,
                    'count' => (int) ($buckets[$groupid]['count'] ?? 0),
                    'ideal' => $holders / max(1, count($this->snapshotgroups)),
                ];
                continue;
            }
            if (!$info['apart']) {
                $count = (int) ($buckets[$groupid]['count'] ?? 0);
                $plan[] = [
                    'type' => 'together',
                    'rule' => $i,
                    'value' => $value,
                    'count' => max(0, $count - 1),
                ];
                continue;
            }

            $separated = [];
            $conflicting = [];
            $separatedcount = 0;
            $conflictingcount = 0;
            foreach ($buckets as $bucketgroupid => $bucket) {
                $bucketrows = $bucket['rows'];
                $count = (int) $bucket['count'];
                if ($bucketgroupid === $groupid) {
                    // The member's own row sits in this bucket; it is not a peer.
                    $count = max(0, $count - 1);
                    unset($bucketrows[(int) $row->id]);
                }
                // Sharing the no-group bucket is not a keep-apart violation.
                if ($groupid !== 0 && $bucketgroupid === $groupid) {
                    $conflictingcount += $count;
                    foreach ($bucketrows as $peerid => $peeruserid) {
                        $conflicting[$peerid] = ['userid' => $peeruserid, 'groupid' => $bucketgroupid];
                    }
                    continue;
                }
                $separatedcount += $count;
                foreach ($bucketrows as $peerid => $peeruserid) {
                    $separated[$peerid] = ['userid' => $peeruserid, 'groupid' => $bucketgroupid];
                }
            }
            // Row id order across buckets reproduces the snapshot order.
            ksort($separated);
            ksort($conflicting);

            if ($separatedcount > 0) {
                $plan[] = [
                    'type' => 'apart',
                    'rule' => $i,
                    'count' => $separatedcount,
                    'peers' => array_slice($separated, 0, self::PEER_CAP),
                    'withgroup' => true,
                ];
            }
            if ($conflictingcount > 0) {
                $plan[] = [
                    'type' => 'apartsame',
                    'rule' => $i,
                    'count' => $conflictingcount,
                    'peers' => array_slice($conflicting, 0, self::PEER_CAP),
                    'withgroup' => false,
                ];
            }
        }
        return $plan;
    }

    /**
     * What the run recorded of a participant under one nearest rule, as this reader may be told of it.
     *
     * @param int $ruleindex The rule's position.
     * @param \stdClass $row The member's run_user row.
     * @return array|null What {@see nearestrecord::read()} returns; null also when the rule does not read.
     */
    protected function nearest_record(int $ruleindex, \stdClass $row): ?array {
        $values = json_decode((string) $row->valuesjson, true);
        return isset($this->nearest[$ruleindex])
            ? nearestrecord::read(is_array($values) ? ($values[$ruleindex] ?? null) : null, $this->positions)
            : null;
    }

    /**
     * The line of one suited rule for a participant it sends to certain groups.
     *
     * From what the run recorded of the group: how many it had to serve, how
     * many of them it did not, and the supply it had. Who of several got the
     * last place is not recorded, so a group that served only some says so.
     *
     * @param int $ruleindex The rule's position.
     * @param \stdClass $row The member's run_user row.
     * @return array One line plan, or none for a participant this rule did not leave without a group.
     */
    protected function plan_suited(int $ruleindex, \stdClass $row): array {
        $rule = $this->suited[$ruleindex];
        $line = ['rule' => $ruleindex];
        if ((int) $row->groupid === 0) {
            $refused = $rule['must'] && (int) $row->writestatus === runlog::WRITE_UNASSIGNED;
            return $refused ? [$line + ['type' => 'suitedmust']] : [];
        }
        $group = [];
        foreach ($this->snapshotgroups as $candidate) {
            if ((int) $candidate['id'] === (int) $row->groupid) {
                $group = $candidate;
                break;
            }
        }
        $number = function ($facts, string $key): int {
            return (is_array($facts) && is_numeric($facts[$key] ?? null)) ? max(0, (int) $facts[$key]) : 0;
        };
        $facts = $group['suited'][$ruleindex] ?? null;
        $needed = $number($facts, 'needed');
        $unsuited = $number($facts, 'unsuited');
        if ($needed === 0) {
            return [];
        }
        if ($unsuited === 0) {
            return [$line + ['type' => 'suited']];
        }
        if ($unsuited >= $needed) {
            return [$line + ['type' => 'unsuited']];
        }
        return [$line + [
            'type' => 'suitedpartly',
            'needed' => $needed,
            'left' => $number($group['features'][$rule['feature']] ?? null, 'left'),
        ]];
    }

    /**
     * Turn one member's line plan into the rendered member context.
     *
     * @param \stdClass $row The member's run_user row.
     * @param array $plan The planned lines.
     * @param array $peernames Resolved peer names by user id.
     * @return array The member context.
     */
    protected function export_member(\stdClass $row, array $plan, array $peernames): array {
        $why = [];
        foreach ($plan as $entry) {
            $info = $this->ruleinfo[$entry['rule']];
            switch ($entry['type']) {
                case 'masked':
                    $why[] = ['text' => get_string('auditwhymasked', 'local_groupdist', (object) [
                        'index' => $info['index'],
                        'label' => $info['label'],
                    ]), 'muted' => true, 'warn' => false];
                    break;
                case 'nearest':
                    $why[] = nearesttext::why(
                        $entry['record'],
                        ['index' => $info['index'], 'label' => $info['label']],
                        $this->groupnames,
                        $this->fullgroups,
                        $this->nearest[$entry['rule']]['exact'] ?? false
                    ) + ['warn' => false];
                    break;
                case 'suited':
                case 'suitedpartly':
                case 'unsuited':
                case 'suitedmust':
                    $a = (object) [
                        'index' => $info['index'],
                        'label' => $info['label'],
                        'groups' => $this->suited[$entry['rule']]['groups'],
                        'needed' => $entry['needed'] ?? 0,
                        'left' => $entry['left'] ?? 0,
                    ];
                    $text = match ($entry['type']) {
                        'suited' => get_string('auditwhysuited', 'local_groupdist', $a),
                        'suitedpartly' => get_string('auditwhysuitedpartly', 'local_groupdist', $a),
                        'unsuited' => get_string('auditwhyunsuited', 'local_groupdist', $a),
                        'suitedmust' => get_string('auditwhysuitedmust', 'local_groupdist', $a),
                    };
                    $why[] = ['text' => $text, 'muted' => false, 'warn' => $entry['type'] !== 'suited'];
                    break;
                case 'together':
                    $why[] = ['text' => get_string('auditwhytogether', 'local_groupdist', (object) [
                        'index' => $info['index'],
                        'label' => $info['label'],
                        'value' => $this->display_value($entry['rule'], $entry['value']),
                        'count' => $entry['count'],
                    ]), 'muted' => false, 'warn' => false];
                    break;
                case 'balance':
                    $why[] = ['text' => get_string('auditwhybalance', 'local_groupdist', (object) [
                        'index' => $info['index'],
                        'label' => $info['label'],
                        'value' => $this->display_value($entry['rule'], $entry['value']),
                        'count' => $entry['count'],
                        'ideal' => format_float($entry['ideal'], 1),
                    ]), 'muted' => false, 'warn' => false];
                    break;
                case 'grade':
                    $decimals = (int) ($this->rules[$entry['rule']]['grade']['decimals'] ?? 2);
                    $why[] = ['text' => get_string('auditwhybalancegrade', 'local_groupdist', (object) [
                        'index' => $info['index'],
                        'label' => $info['label'],
                        'value' => $this->display_value($entry['rule'], $entry['value']),
                        'average' => format_float($entry['average'], $decimals),
                        'overall' => format_float($entry['overall'], $decimals),
                    ]), 'muted' => false, 'warn' => false];
                    break;
                default:
                    $names = [];
                    foreach ($entry['peers'] as $peer) {
                        $name = ($peer['userid'] > 0 && isset($peernames[$peer['userid']]))
                            ? $peernames[$peer['userid']]
                            : get_string('auditremoved', 'local_groupdist');
                        $names[] = $entry['withgroup']
                            ? $name . ' (' . ($this->groupnames[$peer['groupid']] ?? '') . ')'
                            : $name;
                    }
                    $others = implode(', ', $names) . (($entry['count'] > count($names)) ? ', …' : '');
                    $key = ($entry['type'] === 'apart') ? 'auditwhyapart' : 'auditwhyapartsame';
                    $why[] = ['text' => get_string($key, 'local_groupdist', (object) [
                        'index' => $info['index'],
                        'label' => $info['label'],
                        'others' => $others,
                    ]), 'muted' => false, 'warn' => ($entry['type'] === 'apartsame')];
            }
        }
        if (!$why) {
            $why[] = ['text' => get_string('auditwhynone', 'local_groupdist'), 'muted' => true, 'warn' => false];
        }

        /* A pseudonymised row carries userid 0, and a user id with no account
           leaves the LEFT JOIN empty. A deleted account keeps its row and its
           names (delete_user() only sets deleted = 1, and the observer that
           pseudonymises may not have run), so it counts as removed too. All
           three render as a deleted or anonymised user, with no profile link. */
        $userid = (int) $row->userid;
        $removed = ($userid === 0 || $row->deleted === null || !empty($row->deleted));
        $profileurl = '';
        if (!$removed) {
            // The destination enforces profile visibility, as core's own report links do.
            $profileurl = \core_user::get_profile_url((object) ['id' => $userid], $this->context)->out(false);
        }

        return [
            'name' => $removed ? get_string('auditremoved', 'local_groupdist') : fullname($row),
            'removed' => $removed,
            'profileurl' => $profileurl,
            'groupname' => $this->groupnames[(int) $row->groupid] ?? '',
            'outcome' => self::outcome_badge((int) $row->writestatus),
            'why' => $why,
        ];
    }

    /**
     * Resolve display names for a batch of user ids.
     *
     * @param array $userids The user ids.
     * @return array Map of user id => display name, without deleted accounts.
     */
    protected function resolve_names(array $userids): array {
        global $DB;

        if (!$userids) {
            return [];
        }
        $namefields = implode(',', \core_user\fields::for_name()->get_required_fields());
        $names = [];
        foreach (array_chunk($userids, 1000) as $chunk) {
            // A deleted account keeps its names: it is left out, so it reads as removed.
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'gdpeer');
            foreach ($DB->get_records_select('user', "id {$insql} AND deleted = 0", $params, '', 'id,' . $namefields) as $user) {
                $names[(int) $user->id] = fullname($user);
            }
        }
        return $names;
    }

    /**
     * The trimmed per-rule values of one row.
     *
     * @param \stdClass $row A run_user row carrying valuesjson.
     * @return array Values by zero-based rule position.
     */
    protected function row_values(\stdClass $row): array {
        $values = json_decode((string) $row->valuesjson, true);
        if (!is_array($values)) {
            return [];
        }
        // Restored rows are data from another site: a value that is not text reads as no value.
        return array_map(function ($value): string {
            return is_scalar($value) ? trim((string) $value) : '';
        }, $values);
    }

    /**
     * The display form of a split cluster's values.
     *
     * A run logged before the values were stored one by one, and a restored
     * one whose list names anything but keep-together rules of this run, read
     * as the joined text the warning stores beside them.
     *
     * @param mixed $parts The stored list of 'rule' and 'value' entries, if any.
     * @param string $joined The stored values, joined.
     * @return string The display value.
     */
    protected function split_value($parts, string $joined): string {
        $shown = [];
        foreach (is_array($parts) ? $parts : [] as $part) {
            $ruleindex = is_array($part) ? ($part['rule'] ?? null) : null;
            if (
                !is_int($ruleindex)
                || ($this->rules[$ruleindex]['mode'] ?? '') !== options::AFFINITY_TOGETHER
                || !is_scalar($part['value'] ?? null)
            ) {
                return plaintext::format($joined, $this->context);
            }
            $shown[] = $this->display_value($ruleindex, trim((string) $part['value']));
        }
        return $shown ? implode(' / ', $shown) : plaintext::format($joined, $this->context);
    }

    /**
     * The display form of one rule value.
     *
     * @param int $ruleindex Zero-based rule position.
     * @param string $value The stored value.
     * @return string The display value.
     */
    protected function display_value(int $ruleindex, string $value): string {
        /* A membership source (cohort or group) stores '1' for members, so the
           stored value carries no information the label does not: substitute
           the SNAPSHOT label, which is the name as it was at apply time. Note
           this is keyed on the rule's source kind, not on the value, so any
           stored value on such a rule renders as the label. */
        if (!empty($this->ruleinfo[$ruleindex]['membership'])) {
            return $this->ruleinfo[$ruleindex]['label'];
        }
        // A grade reads its decimals and scale items from the snapshot, like a checkbox its flag.
        if (!empty($this->ruleinfo[$ruleindex]['numeric'])) {
            return profilefields::format_grade($value, (array) ($this->rules[$ruleindex]['grade'] ?? []));
        }
        if (!empty($this->rules[$ruleindex]['checkbox'])) {
            return profilefields::checkbox_labels()[$value] ?? plaintext::format($value, $this->context);
        }
        if (($this->rules[$ruleindex]['source'] ?? '') === 'country') {
            if ($this->countries === null) {
                $this->countries = get_string_manager()->get_list_of_countries(true);
            }
            return $this->countries[$value] ?? $value;
        }
        /* A profile field value is arbitrary stored text: a textarea source
           can hold markup. The plain spelling is what the double stash and the
           web service's PARAM_TEXT fields take; {@see plaintext::format()}. */
        return plaintext::format($value, $this->context);
    }

    /**
     * Ids of the course's still-existing groups, for the deleted-group marker.
     *
     * Read straight from the table, not through groups_get_all_groups(): unless
     * visibility::can_view_all_groups() is true, that helper returns a group
     * only when its visibility is ALL, or the reader is a member and it is
     * MEMBERS or OWN. A live NONE-visibility group would then be reported as
     * deleted to every reader lacking moodle/course:viewhiddengroups. Existence
     * is a fact about the course, and filtering it protects nothing: the group's
     * name and members beside the badge come from the run snapshot either way.
     *
     * @return array Set of live group ids, keyed by id.
     */
    protected function live_group_ids(): array {
        global $DB;
        if ($this->livegroupids === null) {
            $ids = $DB->get_fieldset_select('groups', 'id', 'courseid = ?', [(int) $this->run->courseid]);
            $this->livegroupids = array_flip(array_map('intval', $ids));
        }
        return $this->livegroupids;
    }
}
