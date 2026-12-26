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
 * Audit log writer: one snapshot per applied distribution run.
 *
 * Snapshot, not references: profile fields, cohorts and groups change after a
 * run, so every row records the data as it was at apply time — the ruleset
 * with labels resolved then, each participant's per-rule values (exactly the
 * allocator's input matrix, so capture costs nothing) and the write outcome
 * per member. The audit UI derives its explanations from these stored facts,
 * never by replaying the engine, which keeps old runs readable across engine
 * upgrades. The one value left out is an address: a nearest rule records its
 * parameters and, in the place of each participant's value, how many whole
 * kilometres they were from their group ({@see nearestrecord}).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class runlog {
    /** @var int Run status: created, apply not finished yet. */
    public const STATUS_PENDING = 0;

    /** @var int Run status: every planned membership was written. */
    public const STATUS_COMPLETED = 1;

    /** @var int Run status: finished with rejected writes. */
    public const STATUS_PARTIAL = 2;

    /** @var int Run status: aborted on a stale fingerprint; an earlier interrupted attempt may have written some members. */
    public const STATUS_ABORTED = 3;

    /** @var int Member outcome: write planned, not performed yet. */
    public const WRITE_PLANNED = 0;

    /** @var int Member outcome: membership written (or already present). */
    public const WRITE_WRITTEN = 1;

    /** @var int Member outcome: rejected by core (deleted/unenrolled meanwhile). */
    public const WRITE_FAILED = 2;

    /** @var int Member outcome: no selected group had room left. */
    public const WRITE_UNASSIGNED = 3;

    /** @var int Member outcome: no write needed (already in a selected group, so counted as placed). */
    public const WRITE_SKIPPED = 4;

    /**
     * Record the snapshot of a run about to be applied.
     *
     * @param distribution $distribution The computed distribution.
     * @param int $userid Who is applying.
     * @param \core\context\course $context The course context (label resolution).
     * @return int The run id.
     */
    public static function create(distribution $distribution, int $userid, \core\context\course $context): int {
        global $DB;

        $options = $distribution->options;
        $rules = [];
        foreach ($options->affinityrules->get_rules() as $i => $rule) {
            $entry = $rule + [
                'label' => profilefields::get_label($rule['source'], $context),
                // The reader shows Yes and No from this flag, so a field whose
                // type changes later never reinterprets the stored values.
                'checkbox' => profilefields::is_checkbox_source($rule['source']),
            ];
            if (ruleset::is_grade_source($rule['source'])) {
                /* Same reason for a grade: the decimals and scale items as they
                   were, so a later change to the item, or its deletion, never
                   reinterprets the stored grades. */
                $entry['grade'] = profilefields::get_grade_display($rule['source'], $context)
                    ?? ['decimals' => 2, 'scale' => []];
            }
            if ($rule['mode'] === options::AFFINITY_SUITED) {
                // The words of the rule as they were: the answer and the field may be renamed or deleted later.
                $names = suitedtext::names($rule, $context);
                $entry['answerlabel'] = $names['answer'];
                $entry['featurelabel'] = $names['feature'];
                // An answer nobody here had is no participant's value, so no deletion erases it.
                $entry['held'] = false;
                foreach ($distribution->users as $user) {
                    if (ruleset::holds_answer($rule, (string) ($user->{'affinity' . $i} ?? ''))) {
                        $entry['held'] = true;
                        break;
                    }
                }
            }
            $rules[] = $entry;
        }
        /* Each destination's visibility as it was when the run wrote into it:
           the log hides a group from a reader the way core hid it then
           ({@see auditreader}), whatever happens to the group later. Read from
           the table, in the course, like distribution::get_destination_groups(). */
        $visibility = [];
        $groupids = array_column($distribution->groups, 'id');
        if ($groupids) {
            [$insql, $inparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'gv');
            $visibility = $DB->get_records_select_menu(
                'groups',
                "courseid = :courseid AND id {$insql}",
                $inparams + ['courseid' => (int) $options->courseid],
                '',
                'id, visibility'
            );
        }
        $groups = [];
        foreach ($distribution->groups as $group) {
            // What the group had of each feature, and how many it had to serve and did not, by suited rule.
            $suited = [];
            foreach ($distribution->allocation->suited as $i => $bygroup) {
                if (isset($bygroup[$group['id']])) {
                    $suited[$i] = $bygroup[$group['id']];
                }
            }
            $facts = $group['features'] ? ['features' => $group['features'], 'suited' => $suited] : [];
            foreach ($distribution->located as $located) {
                // Whether it had a location, never which one: the log counts such groups for each reader.
                $facts['located'] = $located[$group['id']] ?? false;
                // Why whoever lives nearer to it may be elsewhere.
                $facts['full'] = $distribution->is_full($group);
            }
            $groups[] = [
                'id' => $group['id'],
                'name' => $group['name'],
                'seats' => $group['seats'],
                'current' => $group['current'],
                // A group gone before the snapshot is written is recorded as the most hidden.
                'visibility' => (int) ($visibility[$group['id']] ?? GROUPS_VISIBILITY_NONE),
            ] + $facts;
        }

        $run = (object) [
            'courseid' => $options->courseid,
            'userid' => $userid,
            'status' => self::STATUS_PENDING,
            'seed' => $options->seed,
            'fingerprint' => $distribution->fingerprint,
            'pluginversion' => (int) get_config('local_groupdist', 'version'),
            'restored' => 0,
            'optionsjson' => json_encode($options->to_array()),
            'rulesjson' => json_encode(['v' => ruleset::VERSION, 'rules' => $rules]),
            'groupsjson' => json_encode($groups),
            'warningsjson' => json_encode($distribution->warnings),
            'memberstotal' => $distribution->allocation->count_memberships(),
            'memberswritten' => 0,
            'timecreated' => time(),
            'timecompleted' => 0,
        ];
        $runid = $DB->insert_record('local_groupdist_run', $run);

        $plannedgroup = [];
        foreach ($distribution->allocation->assignments as $groupid => $userids) {
            foreach ($userids as $memberid) {
                $plannedgroup[$memberid] = (int) $groupid;
            }
        }
        $unassigned = array_fill_keys($distribution->allocation->unassigned, true);

        $rulecount = $options->affinityrules->count();
        $nearest = $distribution->nearest_records();
        $rows = [];
        foreach ($distribution->users as $user) {
            $memberid = (int) $user->id;
            $values = [];
            for ($i = 0; $i < $rulecount; $i++) {
                $values[] = $nearest[$i][$memberid] ?? trim((string) ($user->{'affinity' . $i} ?? ''));
            }
            if (isset($plannedgroup[$memberid])) {
                $groupid = $plannedgroup[$memberid];
                $writestatus = self::WRITE_PLANNED;
            } else if (isset($unassigned[$memberid])) {
                $groupid = 0;
                $writestatus = self::WRITE_UNASSIGNED;
            } else {
                // Candidates already in a selected group: the engine keeps them
                // there and counts them as placed, so there is nothing to write.
                $groupid = 0;
                $writestatus = self::WRITE_SKIPPED;
            }
            $rows[] = (object) [
                'runid' => $runid,
                'userid' => $memberid,
                'valuesjson' => json_encode($values),
                'groupid' => $groupid,
                'writestatus' => $writestatus,
            ];
        }
        if ($rows) {
            $DB->insert_records('local_groupdist_run_user', $rows);
        }
        return (int) $runid;
    }

    /**
     * Seal a run after the applier finished.
     *
     * Planned members become written except the reported failures — the plan
     * and the outcome may diverge on a partial apply, and the log records the
     * outcome.
     *
     * @param int $runid The run id.
     * @param array $summary Applier summary: 'added', 'failed' and
     *   'failedpairs' (list of [groupid, userid]).
     * @return void
     */
    public static function complete(int $runid, array $summary): void {
        global $DB;

        foreach (($summary['failedpairs'] ?? []) as [$groupid, $userid]) {
            $DB->set_field(
                'local_groupdist_run_user',
                'writestatus',
                self::WRITE_FAILED,
                ['runid' => $runid, 'userid' => $userid, 'groupid' => $groupid]
            );
        }
        $DB->set_field_select(
            'local_groupdist_run_user',
            'writestatus',
            self::WRITE_WRITTEN,
            'runid = :runid AND writestatus = :planned AND groupid <> 0',
            ['runid' => $runid, 'planned' => self::WRITE_PLANNED]
        );

        $failed = (int) ($summary['failed'] ?? 0);
        $run = (object) [
            'id' => $runid,
            'status' => ($failed > 0) ? self::STATUS_PARTIAL : self::STATUS_COMPLETED,
            'memberswritten' => (int) ($summary['added'] ?? 0),
            'timecompleted' => time(),
        ];
        $DB->update_record('local_groupdist_run', $run);
    }

    /**
     * Mark a run as aborted on a stale fingerprint, recording what it wrote.
     *
     * The aborting attempt writes nothing, but a retried adhoc task may follow
     * an attempt that committed some chunks and then died. Those
     * memberships carry this run's stamp (component local_groupdist, itemid =
     * the seed), so each planned member whose planned membership exists with
     * that stamp is marked written, and memberswritten counts them. A
     * membership added any other way stays planned: this run did not write it.
     *
     * A missing run (its course deleted, or the retention task purged it) is
     * not an error: the caller is the adhoc task's stale branch, which must
     * not throw.
     *
     * @param int $runid The run id.
     * @return int Memberships an earlier attempt of this run had written (0 on a
     *   first attempt, and when the run no longer exists).
     */
    public static function abort(int $runid): int {
        global $DB;

        $run = $DB->get_record('local_groupdist_run', ['id' => $runid], 'id, seed', IGNORE_MISSING);
        if (!$run) {
            return 0;
        }
        $ids = $DB->get_fieldset_sql(
            "SELECT ru.id
               FROM {local_groupdist_run_user} ru
               JOIN {groups_members} gm ON gm.groupid = ru.groupid AND gm.userid = ru.userid
              WHERE ru.runid = :runid
                AND ru.writestatus = :planned
                AND ru.groupid <> 0
                AND gm.component = :component
                AND gm.itemid = :seed",
            [
                'runid' => $runid,
                'planned' => self::WRITE_PLANNED,
                'component' => 'local_groupdist',
                'seed' => (int) $run->seed,
            ]
        );
        foreach (array_chunk($ids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'ru');
            $DB->set_field_select('local_groupdist_run_user', 'writestatus', self::WRITE_WRITTEN, "id {$insql}", $params);
        }

        $written = $DB->count_records('local_groupdist_run_user', ['runid' => $runid, 'writestatus' => self::WRITE_WRITTEN]);
        $DB->update_record('local_groupdist_run', (object) [
            'id' => $runid,
            'status' => self::STATUS_ABORTED,
            'memberswritten' => $written,
            'timecompleted' => time(),
        ]);
        return $written;
    }

    /**
     * Whether a distribution with this seed has already been applied to the course.
     *
     * Only a completed run counts. apply.php refuses every spent seed
     * ({@see self::is_seed_spent()}) and asks this only to tell a replay of a
     * completed apply from a seed that wrote only part of its plan.
     *
     * @param int $courseid The course id.
     * @param int $seed The distribution seed.
     * @return bool True when a completed run exists for that course and seed.
     */
    public static function is_applied(int $courseid, int $seed): bool {
        global $DB;

        return $DB->record_exists('local_groupdist_run', [
            'courseid' => $courseid,
            'seed' => $seed,
            'status' => self::STATUS_COMPLETED,
        ]);
    }

    /**
     * Whether a seed is spent: a run under it finished, or memberships carry its stamp.
     *
     * Every recompute hides the memberships stamped with its own seed, which is
     * what lets an interrupted run resume with its original plan
     * ({@see distribution::build()}). Once a run has written, that same
     * invisibility makes a new plan under the seed treat those participants as
     * ungrouped, so a changed plan can add one of them to a second group. A
     * spent seed must therefore never start another plan, nor be applied again.
     *
     * Spent means a completed or partial run, an aborted one whose earlier
     * attempt wrote memberships, or any membership in the course stamped with
     * the seed (component local_groupdist, itemid = the seed). The stamp is
     * the only sign that a pending run wrote: an interrupted inline apply, or
     * a background task that died, leaves memberswritten at 0 until complete()
     * or abort() seals the run.
     *
     * This decides the seed of a new plan and whether a POST may apply. A
     * resumable background run has stamped rows under its own seed by design,
     * so its recompute must not consult it.
     *
     * @param int $courseid The course id.
     * @param int $seed The distribution seed.
     * @return bool True when the seed is spent in that course.
     */
    public static function is_seed_spent(int $courseid, int $seed): bool {
        global $DB;

        $finished = $DB->record_exists_select(
            'local_groupdist_run',
            'courseid = :courseid AND seed = :seed
             AND (status IN (:completed, :partial) OR (status = :aborted AND memberswritten > 0))',
            [
                'courseid' => $courseid,
                'seed' => $seed,
                'completed' => self::STATUS_COMPLETED,
                'partial' => self::STATUS_PARTIAL,
                'aborted' => self::STATUS_ABORTED,
            ]
        );
        if ($finished) {
            return true;
        }
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {groups_members} gm
               JOIN {groups} g ON g.id = gm.groupid
              WHERE g.courseid = :courseid
                AND gm.component = :component
                AND gm.itemid = :seed",
            ['courseid' => $courseid, 'component' => 'local_groupdist', 'seed' => $seed]
        );
    }

    /**
     * Delete every run of a course, on course deletion.
     *
     * The recycle bin keeps a backup file, not the course, so the rows would be
     * unreachable orphans: a restore creates a new course, and the audit travels
     * in the backup only when course logs are included.
     *
     * @param int $courseid The course id.
     * @return void
     */
    public static function purge_course(int $courseid): void {
        global $DB;

        $runids = $DB->get_fieldset_select('local_groupdist_run', 'id', 'courseid = :courseid', ['courseid' => $courseid]);
        foreach (array_chunk($runids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'r');
            $DB->delete_records_select('local_groupdist_run_user', "runid {$insql}", $params);
        }
        $DB->delete_records('local_groupdist_run', ['courseid' => $courseid]);
    }

    /**
     * Pseudonymise every row of a user, everywhere.
     *
     * The rows survive anonymised so run counts and group compositions stay
     * intact; the audit UI shows such members as a deleted or anonymised user.
     *
     * @param int $userid The user id.
     * @return void
     */
    public static function pseudonymise_user(int $userid): void {
        global $DB;

        $runids = $DB->get_fieldset_select('local_groupdist_run_user', 'DISTINCT runid', 'userid = :userid', ['userid' => $userid]);
        $DB->execute(
            "UPDATE {local_groupdist_run_user} SET userid = 0, valuesjson = '' WHERE userid = :userid",
            ['userid' => $userid]
        );
        $DB->set_field('local_groupdist_run', 'userid', 0, ['userid' => $userid]);
        self::erase_orphan_values($runids);
    }

    /**
     * Pseudonymise a user's rows within one course only (privacy requests).
     *
     * @param int $userid The user id.
     * @param int $courseid The course id.
     * @param bool $erase Erase the orphaned values now; a caller that
     *   pseudonymises several users passes false and erases the returned runs once.
     * @return int[] The runs whose rows were pseudonymised.
     */
    public static function pseudonymise_user_in_course(int $userid, int $courseid, bool $erase = true): array {
        global $DB;

        $runids = $DB->get_fieldset_sql(
            "SELECT DISTINCT ru.runid
               FROM {local_groupdist_run_user} ru
               JOIN {local_groupdist_run} r ON r.id = ru.runid
              WHERE r.courseid = :courseid AND ru.userid = :userid",
            ['courseid' => $courseid, 'userid' => $userid]
        );
        foreach (array_chunk($runids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'r');
            $DB->execute(
                "UPDATE {local_groupdist_run_user} SET userid = 0, valuesjson = ''
                  WHERE userid = :userid AND runid {$insql}",
                $params + ['userid' => $userid]
            );
        }
        $DB->set_field('local_groupdist_run', 'userid', 0, ['userid' => $userid, 'courseid' => $courseid]);
        if ($erase) {
            self::erase_orphan_values($runids);
        }
        return array_map('intval', $runids);
    }

    /**
     * Erase the orphaned values of every run with a pseudonymised row.
     *
     * The upgrade to 2026100513 runs it once, for the participants deleted
     * before pseudonymisation erased warning values itself. Idempotent: a run
     * whose values are erased or still held is left as it is.
     *
     * @return void
     */
    public static function erase_orphan_values_everywhere(): void {
        global $DB;

        $runids = $DB->get_fieldset_select('local_groupdist_run_user', 'DISTINCT runid', 'userid = 0');
        foreach (array_chunk($runids, 200) as $chunk) {
            self::erase_orphan_values($chunk);
        }
    }

    /**
     * Remove from the runs' warnings and rules each value no active participant holds any more.
     *
     * A suited rule names the answer it looks for, in the rules and again in
     * the options of the run. When a participant had that answer, it goes with
     * the last one who did: the rule keeps everything else and carries
     * 'erased'. An answer nobody in the run had ('held' false) names no
     * participant and stays; a rule that does not say counts as held.
     *
     * A keep-apart warning names one rule's value and a split warning the
     * values of the keep-together rules, values that participants share. Once
     * the last of them is pseudonymised the value describes nobody left in the
     * run, so it is erased: the warning keeps its type and count, carries
     * 'erased', and the log reads a sentence that names no value ({@see auditreader}).
     * A split warning's 'parts' name values as well, so they go with the value,
     * and also when a warning holds them beside an empty one. The
     * remaining rows are read once per run, only for a run whose warnings or
     * rules name a value, and only until a holder of each is found.
     *
     * @param array $runids The run ids whose rows were just pseudonymised or restored.
     * @return void
     */
    public static function erase_orphan_values(array $runids): void {
        global $DB;

        $valuetypes = [allocator::WARNING_APART, allocator::WARNING_SPLIT];
        foreach (array_unique(array_map('intval', $runids)) as $runid) {
            $run = $DB->get_record('local_groupdist_run', ['id' => $runid], 'id, optionsjson, rulesjson, warningsjson');
            if (!$run) {
                continue;
            }
            $warnings = json_decode((string) $run->warningsjson, true);
            $warnings = is_array($warnings) ? $warnings : [];
            $envelope = json_decode((string) $run->rulesjson, true);
            $rules = is_array($envelope['rules'] ?? null) ? $envelope['rules'] : [];
            $named = array_filter($warnings, function ($warning) use ($valuetypes): bool {
                return is_array($warning) && in_array($warning['type'] ?? null, $valuetypes, true)
                    && (isset($warning['parts'])
                        || (is_scalar($warning['value'] ?? null) && (string) $warning['value'] !== ''));
            });
            // The suited rules whose answer no participant still in the run has been found to have.
            $answers = array_filter($rules, function ($rule): bool {
                return is_array($rule) && self::names_an_answer($rule);
            });
            if (!$named && !$answers) {
                continue;
            }

            $together = [];
            foreach ($rules as $i => $rule) {
                if (is_array($rule) && ($rule['mode'] ?? '') === options::AFFINITY_TOGETHER) {
                    $together[] = (int) $i;
                }
            }
            // The warnings no participant still in the run has been found to hold the value of.
            $orphans = $named;
            // An account deleted before its rows were pseudonymised holds nothing,
            // as the reader treats it ({@see auditreader}).
            $rows = $DB->get_recordset_sql(
                "SELECT ru.id, ru.valuesjson
                   FROM {local_groupdist_run_user} ru
                   JOIN {user} u ON u.id = ru.userid
                  WHERE ru.runid = :runid AND ru.userid > 0 AND u.deleted = 0",
                ['runid' => $runid]
            );
            foreach ($rows as $row) {
                $values = json_decode((string) $row->valuesjson, true);
                if (!is_array($values)) {
                    continue;
                }
                $values = array_map(function ($value): string {
                    return is_scalar($value) ? trim((string) $value) : '';
                }, $values);
                $orphans = array_filter($orphans, function (array $warning) use ($values, $together): bool {
                    return !self::holds_warning_values($warning, $values, $together);
                });
                foreach ($answers as $i => $rule) {
                    if (ruleset::holds_answer($rule, $values[$i] ?? '')) {
                        unset($answers[$i]);
                    }
                }
                if (!$orphans && !$answers) {
                    break;
                }
            }
            $rows->close();

            foreach (array_keys($orphans) as $key) {
                $warnings[$key]['value'] = '';
                $warnings[$key]['erased'] = true;
                // A split warning also stores each value with its rule.
                unset($warnings[$key]['parts']);
            }
            $changes = $orphans ? ['warningsjson' => json_encode($warnings)] : [];
            if ($answers) {
                $options = json_decode((string) $run->optionsjson, true);
                foreach (array_keys($answers) as $i) {
                    $envelope['rules'][$i] = array_replace(
                        $envelope['rules'][$i],
                        ['answer' => '', 'answerlabel' => '', 'erased' => true]
                    );
                    // The options hold the same rules, in the same order.
                    if (isset($options['affinityrules'][$i]['answer'])) {
                        $options['affinityrules'][$i]['answer'] = '';
                    }
                }
                $changes['rulesjson'] = json_encode($envelope);
                if (is_array($options)) {
                    $changes['optionsjson'] = json_encode($options);
                }
            }
            if ($changes) {
                $DB->update_record('local_groupdist_run', (object) (['id' => $runid] + $changes));
            }
        }
    }

    /**
     * Whether a recorded rule holds an answer that was a participant's value.
     *
     * A cohort or group rule has a fixed '1' that nobody holds ({@see ruleset::holds_answer()}).
     *
     * @param array $rule The recorded rule entry, which a restore may have brought from any site.
     * @return bool True for a suited rule whose answer goes with its last holder.
     */
    private static function names_an_answer(array $rule): bool {
        return ($rule['mode'] ?? '') === options::AFFINITY_SUITED
            && (($rule['answer'] ?? '') !== '' || ($rule['answerlabel'] ?? '') !== '')
            && ($rule['held'] ?? true);
    }

    /**
     * Whether a participant holds what a warning names.
     *
     * A split warning is compared rule by rule when it stores its 'parts',
     * since two combinations can read alike once joined; one logged before it
     * did has the joined text only.
     *
     * @param array $warning The stored warning, of a type that names a value.
     * @param array $values The participant's values: rule index => trimmed string.
     * @param array $together Indexes of the run's keep-together rules, in order.
     * @return bool Whether the participant holds it.
     */
    private static function holds_warning_values(array $warning, array $values, array $together): bool {
        $named = is_scalar($warning['value'] ?? null) ? (string) $warning['value'] : '';
        if ($warning['type'] === allocator::WARNING_APART) {
            return $named === ($values[(int) ($warning['rule'] ?? -1)] ?? null) && !isset($warning['parts']);
        }
        $joined = [];
        $parts = [];
        foreach ($together as $i) {
            $value = $values[$i] ?? '';
            $joined[] = $value;
            if ($value !== '') {
                $parts[] = ['rule' => $i, 'value' => $value];
            }
        }
        return $named === implode(' / ', $joined) && (!isset($warning['parts']) || $warning['parts'] === $parts);
    }
}
