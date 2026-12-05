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
 * Course restore support for the distribution audit log.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_groupdist\local\ruleset;

/**
 * Restores the distribution audit log into the target course.
 *
 * The snapshot is recreated with its references remapped: the applier and
 * every participant map through the restored users (participants missing
 * from the backup become pseudonymised rows — userid zeroed, values
 * blanked), and group references — each participant's planned group and the
 * ids keying the groups snapshot — map through the restored groups. A group
 * that was not carried over gets a negative stand-in id, the same one in the
 * snapshot and in every row of the run, so it can never name a live group of
 * the target course and the audit UI renders it as since deleted.
 *
 * Rule sources are ids too. A course group rule is remapped to the restored
 * group; one whose group did not travel, a grade item rule (the gradebook is
 * restored after this step) and, from another site, a profile field or cohort
 * rule are marked 'unresolved', which the audit reader masks for every reader
 * ({@see \local_groupdist\local\auditreader}). The source key itself keeps
 * its kind prefix, which the reader's kind tests read.
 * Restored runs are flagged so the audit UI can mark them.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_groupdist_plugin extends restore_local_plugin {
    /** @var int The first stand-in id of an unmapped group: -1 is the audit page's "no group pinned". */
    public const FIRST_UNMAPPED_GROUPID = -2;

    /** @var array Old group id => stand-in id, for the run being restored. */
    protected array $unmappedgroups = [];

    /**
     * Declare the audit log paths inside course.xml.
     *
     * @return restore_path_element[] The paths this plugin handles.
     */
    protected function define_course_plugin_structure() {
        return [
            new restore_path_element($this->get_namefor('run'), $this->get_pathfor('/runs/run')),
            new restore_path_element($this->get_namefor('runuser'), $this->get_pathfor('/runs/run/runusers/runuser')),
        ];
    }

    /**
     * Restore one run row.
     *
     * @param array $data The parsed run element.
     * @return void
     */
    public function process_local_groupdist_run($data) {
        global $DB;

        if (!$this->include_audit()) {
            return;
        }
        $data = (object) $data;
        $oldid = (int) $data->id;
        unset($data->id);

        $data->courseid = (int) $this->task->get_courseid();
        $data->userid = max(0, (int) $this->get_mappingid('user', $data->userid, 0));
        $data->restored = 1;
        // Runs and their rows arrive in document order: the stand-ins are per run.
        $this->unmappedgroups = [];
        $data->groupsjson = $this->remap_groupsjson((string) $data->groupsjson);
        $data->rulesjson = $this->remap_rulesjson((string) $data->rulesjson);

        $newid = $DB->insert_record('local_groupdist_run', $data);
        $this->set_mapping($this->get_namefor('run'), $oldid, $newid);
    }

    /**
     * Restore one participant row of a run.
     *
     * @param array $data The parsed runuser element.
     * @return void
     */
    public function process_local_groupdist_runuser($data) {
        global $DB;

        if (!$this->include_audit()) {
            return;
        }
        $data = (object) $data;
        unset($data->id);
        $data->runid = (int) $this->get_new_parentid($this->get_namefor('run'));

        $userid = (int) $this->get_mappingid('user', $data->userid, 0);
        if ($userid <= 0) {
            // Participant missing from the backup: keep the row pseudonymised.
            $userid = 0;
            $data->valuesjson = '';
        }
        $data->userid = $userid;

        // 0 is the no-group bucket; any other id maps as the snapshot's does.
        $groupid = (int) $data->groupid;
        if ($groupid !== 0) {
            $data->groupid = $this->map_group($groupid);
        }

        $DB->insert_record('local_groupdist_run_user', $data);
    }

    /**
     * Whether the restore should recreate the audit log.
     *
     * Follows the restore-side "logs" root setting, which is on by default when
     * the backup carried logs and off and unchangeable when it did not. The
     * existence probe guards plans that define no such setting.
     *
     * @return bool True to restore the audit rows.
     */
    protected function include_audit(): bool {
        return $this->task->setting_exists('logs') && (bool) $this->get_setting_value('logs');
    }

    /**
     * The restored id of a group of the backup, or its stand-in.
     *
     * A group the restore did not carry over gets a negative id unique within
     * the run, starting at FIRST_UNMAPPED_GROUPID: keeping the old id could
     * name a live group of the target course (a restore into the same course,
     * or another course's id on the same site), and the log would then claim
     * that group, its visibility and its members.
     *
     * @param int $oldid The group id in the backup (non-zero).
     * @return int The restored group id, or the negative stand-in.
     */
    protected function map_group(int $oldid): int {
        if ($oldid > 0) {
            $mapped = (int) $this->get_mappingid('group', $oldid, 0);
            if ($mapped > 0) {
                return $mapped;
            }
        }
        if (!isset($this->unmappedgroups[$oldid])) {
            $this->unmappedgroups[$oldid] = self::FIRST_UNMAPPED_GROUPID - count($this->unmappedgroups);
        }
        return $this->unmappedgroups[$oldid];
    }

    /**
     * Remap the ids keying the stored groups snapshot to the restored groups.
     *
     * Names, seats, counts and visibility stay exactly as recorded — only the
     * id keys move, so the audit UI keeps pairing members with snapshot
     * entries and detecting which groups still exist ({@see self::map_group()}).
     *
     * @param string $groupsjson The stored snapshot JSON.
     * @return string The remapped snapshot JSON.
     */
    protected function remap_groupsjson(string $groupsjson): string {
        $groups = json_decode($groupsjson, true);
        if (!is_array($groups)) {
            return $groupsjson;
        }
        foreach ($groups as $i => $group) {
            $oldid = is_array($group) ? (int) ($group['id'] ?? 0) : 0;
            if ($oldid !== 0) {
                $groups[$i]['id'] = $this->map_group($oldid);
            }
        }
        return json_encode($groups);
    }

    /**
     * Point the recorded rules at this site's objects, or mark them unresolved.
     *
     * A course group rule follows the group mapping. A grade item rule is
     * always unresolved: the gradebook is restored after the course plugins,
     * so its mapping does not exist yet. A profile field or cohort rule is
     * kept on the same site and unresolved from another, whose ids name other
     * objects. Native user fields hold no id and stay as they are. The label,
     * mode and every other key are kept; nothing changes when no rule needs it,
     * so the stored text stays byte-identical.
     *
     * @param string $rulesjson The stored rules envelope JSON.
     * @return string The remapped JSON.
     */
    protected function remap_rulesjson(string $rulesjson): string {
        $envelope = json_decode($rulesjson, true);
        if (!is_array($envelope) || !is_array($envelope['rules'] ?? null)) {
            return $rulesjson;
        }
        $samesite = $this->task->is_samesite();
        $changed = false;
        foreach ($envelope['rules'] as $i => $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $source = is_string($rule['source'] ?? null) ? $rule['source'] : '';
            $groupid = ruleset::source_groupid($source);
            $mapped = $groupid ? (int) $this->get_mappingid('group', $groupid, 0) : 0;
            $unresolved = match (ruleset::source_kind($source)) {
                ruleset::KIND_GROUP => $mapped <= 0,
                ruleset::KIND_GRADE => true,
                ruleset::KIND_PROFILE, ruleset::KIND_COHORT => !$samesite,
                default => false,
            };
            if ($mapped > 0) {
                $envelope['rules'][$i]['source'] = 'group_' . $mapped;
                $changed = true;
            }
            if ($unresolved) {
                $envelope['rules'][$i]['unresolved'] = true;
                $changed = true;
            }
        }
        return $changed ? json_encode($envelope) : $rulesjson;
    }
}
