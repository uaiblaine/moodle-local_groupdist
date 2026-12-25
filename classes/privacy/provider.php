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

namespace local_groupdist\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_groupdist\local\runlog;

/**
 * Privacy provider.
 *
 * The audit log stores personal data by design: each applied run snapshots
 * who ran it and, per participant, the rule values at apply time (profile
 * field values, cohort and group membership flags), the planned group and
 * the write outcome. Deletion requests pseudonymise the rows (userid zeroed,
 * values blanked) instead of removing them, so run counts and group
 * compositions stay intact for the remaining participants. The two bulk
 * edit preferences (the columns shown and their widths) are the other
 * personal data the plugin keeps itself.
 *
 * A run's warnings can name a rule value (the value a keep-apart rule could
 * not spread, the value of a keep-together cluster that was split). Such a
 * value is held by at least two participants by construction, so it belongs
 * to none of them alone. It is declared; it is not exported to the run's
 * applier, whose data the run row is, since it is the participants' value;
 * and a deletion request leaves it while another participant of the run
 * still holds it, because blanking it for one requester would erase the
 * others' record. Once its last holder is pseudonymised the value is erased
 * ({@see \local_groupdist\local\runlog::erase_orphan_values()}).
 *
 * A suited group rule names the answer it looks for, in the run's rules and in
 * its options. It is what the applier chose or typed, so their export carries
 * it; when participants of the run had that answer it is a value of theirs
 * too, and it is erased from both with the last of them.
 *
 * The group memberships a run writes are core rows stamped with component
 * 'local_groupdist', and core_group's own provider handles only the rows with
 * an empty component, so this provider lists and deletes them through the
 * core_group helpers, the way enrol_meta does for its memberships, and exports
 * them itself ({@see self::export_user_data()}), with the messages of each
 * group's conversation. Those helpers delete the user's data in that
 * conversation with the membership.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Describe the stored personal data.
     *
     * @param collection $collection The metadata collection.
     * @return collection The updated collection.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_groupdist_run', [
            'courseid' => 'privacy:metadata:local_groupdist_run:courseid',
            'userid' => 'privacy:metadata:local_groupdist_run:userid',
            'status' => 'privacy:metadata:local_groupdist_run:status',
            'optionsjson' => 'privacy:metadata:local_groupdist_run:optionsjson',
            'rulesjson' => 'privacy:metadata:local_groupdist_run:rulesjson',
            'warningsjson' => 'privacy:metadata:local_groupdist_run:warningsjson',
            'timecreated' => 'privacy:metadata:local_groupdist_run:timecreated',
        ], 'privacy:metadata:local_groupdist_run');

        $collection->add_database_table('local_groupdist_run_user', [
            'userid' => 'privacy:metadata:local_groupdist_run_user:userid',
            'valuesjson' => 'privacy:metadata:local_groupdist_run_user:valuesjson',
            'groupid' => 'privacy:metadata:local_groupdist_run_user:groupid',
            'writestatus' => 'privacy:metadata:local_groupdist_run_user:writestatus',
        ], 'privacy:metadata:local_groupdist_run_user');

        $collection->add_user_preference(
            \local_groupdist\local\bulkedit_columns::PREFERENCE,
            'privacy:metadata:preference:bulkeditcols'
        );
        $collection->add_user_preference(
            \local_groupdist\local\bulkedit_widths::PREFERENCE,
            'privacy:metadata:preference:bulkeditwidths'
        );

        $collection->add_subsystem_link('core_group', [], 'privacy:metadata:core_group');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * Course contexts holding data of a user (as applier, as participant or
     * as a member the plugin added to a group).
     *
     * @param int $userid The user id.
     * @return contextlist The contexts.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {local_groupdist_run} r ON r.courseid = ctx.instanceid AND ctx.contextlevel = :courselevel
              WHERE r.userid = :userid",
            ['courselevel' => CONTEXT_COURSE, 'userid' => $userid]
        );
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {local_groupdist_run} r ON r.courseid = ctx.instanceid AND ctx.contextlevel = :courselevel
               JOIN {local_groupdist_run_user} ru ON ru.runid = r.id
              WHERE ru.userid = :userid",
            ['courselevel' => CONTEXT_COURSE, 'userid' => $userid]
        );
        /* The membership query of core_group\privacy\provider::get_contexts_for_group_member(),
           without the group conversations it also adds: core_group's own provider
           lists the course for them. It exports only the ones of the memberships it
           exports, so export_user_data() carries those of the plugin's memberships. */
        $contextlist->add_from_sql(
            "SELECT ctx.id
               FROM {groups_members} gm
               JOIN {groups} g ON g.id = gm.groupid
               JOIN {context} ctx ON ctx.instanceid = g.courseid AND ctx.contextlevel = :courselevel
              WHERE gm.userid = :userid AND gm.component = :component",
            ['courselevel' => CONTEXT_COURSE, 'userid' => $userid, 'component' => 'local_groupdist']
        );
        return $contextlist;
    }

    /**
     * Users with data in one context.
     *
     * @param userlist $userlist The userlist to fill.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \core\context\course) {
            return;
        }
        $userlist->add_from_sql(
            'userid',
            'SELECT r.userid FROM {local_groupdist_run} r WHERE r.courseid = :courseid AND r.userid > 0',
            ['courseid' => $context->instanceid]
        );
        $userlist->add_from_sql(
            'userid',
            'SELECT ru.userid
               FROM {local_groupdist_run_user} ru
               JOIN {local_groupdist_run} r ON r.id = ru.runid
              WHERE r.courseid = :courseid AND ru.userid > 0',
            ['courseid' => $context->instanceid]
        );
        \core_group\privacy\provider::get_group_members_in_context($userlist, 'local_groupdist');
    }

    /**
     * Export a user's audit data and plugin-made memberships per approved course context.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \core\context\course) {
                continue;
            }
            $courseid = (int) $context->instanceid;

            $applied = [];
            $runs = $DB->get_records('local_groupdist_run', ['courseid' => $courseid, 'userid' => $userid], 'id');
            foreach ($runs as $run) {
                $applied[] = [
                    'timecreated' => \core_privacy\local\request\transform::datetime($run->timecreated),
                    'status' => (int) $run->status,
                    'options' => json_decode($run->optionsjson),
                    'rules' => json_decode($run->rulesjson),
                ];
            }

            $participations = [];
            $rows = $DB->get_records_sql(
                'SELECT ru.id, ru.valuesjson, ru.groupid, ru.writestatus, r.timecreated
                   FROM {local_groupdist_run_user} ru
                   JOIN {local_groupdist_run} r ON r.id = ru.runid
                  WHERE r.courseid = :courseid AND ru.userid = :userid
               ORDER BY ru.id',
                ['courseid' => $courseid, 'userid' => $userid]
            );
            foreach ($rows as $row) {
                $participations[] = [
                    'timecreated' => \core_privacy\local\request\transform::datetime($row->timecreated),
                    'rulevalues' => json_decode($row->valuesjson),
                    'groupid' => (int) $row->groupid,
                    'writestatus' => (int) $row->writestatus,
                ];
            }

            if ($applied || $participations) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_groupdist')],
                    (object) ['appliedruns' => $applied, 'participations' => $participations]
                );
            }

            /* The query and record shape of core_group\privacy\provider::export_groups(), for
               the request's user: that helper selects the memberships of $USER, and neither
               the privacy manager nor tool_dataprivacy's task switches $USER to the subject,
               so calling it would export the memberships of whoever runs the request. */
            $memberships = $DB->get_records_sql(
                'SELECT gm.id, gm.groupid, g.name, gm.timeadded
                   FROM {groups_members} gm
                   JOIN {groups} g ON g.id = gm.groupid
                  WHERE g.courseid = :courseid AND gm.userid = :userid AND gm.component = :component
               ORDER BY gm.id',
                ['courseid' => $courseid, 'userid' => $userid, 'component' => 'local_groupdist']
            );
            if ($memberships) {
                $groups = [];
                foreach ($memberships as $membership) {
                    $groups[] = (object) [
                        'name' => format_string($membership->name, true, ['context' => $context]),
                        'timeadded' => \core_privacy\local\request\transform::datetime($membership->timeadded),
                    ];
                }
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_groupdist'), get_string('groups', 'core_group')],
                    (object) ['groups' => $groups]
                );
                foreach ($memberships as $membership) {
                    \core_message\privacy\provider::export_conversations(
                        $userid,
                        'core_group',
                        'groups',
                        $context,
                        [],
                        (int) $membership->groupid
                    );
                }
            }
        }
    }

    /**
     * Wipe the audit log of one context and the memberships the plugin wrote there.
     *
     * @param \context $context The context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context instanceof \core\context\course) {
            runlog::purge_course((int) $context->instanceid);
            \core_group\privacy\provider::delete_groups_for_all_users($context, 'local_groupdist');
        }
    }

    /**
     * Pseudonymise one user's audit rows and remove the memberships the plugin
     * wrote for them, in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \core\context\course) {
                runlog::pseudonymise_user_in_course($userid, (int) $context->instanceid);
            }
        }
        \core_group\privacy\provider::delete_groups_for_user($contextlist, 'local_groupdist');
    }

    /**
     * Pseudonymise several users' audit rows and remove the memberships the
     * plugin wrote for them, in one context.
     *
     * @param approved_userlist $userlist The approved users.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \core\context\course) {
            return;
        }
        // The values are erased once for the whole list, not once per user.
        $runids = [];
        foreach ($userlist->get_userids() as $userid) {
            $runids = array_merge($runids, runlog::pseudonymise_user_in_course((int) $userid, (int) $context->instanceid, false));
        }
        runlog::erase_orphan_values($runids);
        \core_group\privacy\provider::delete_groups_for_users($userlist, 'local_groupdist');
    }

    /**
     * Export the user preferences that are set.
     *
     * @param int $userid The user id.
     * @return void
     */
    public static function export_user_preferences(int $userid): void {
        $preferences = [
            \local_groupdist\local\bulkedit_columns::PREFERENCE => 'privacy:metadata:preference:bulkeditcols',
            \local_groupdist\local\bulkedit_widths::PREFERENCE => 'privacy:metadata:preference:bulkeditwidths',
        ];
        foreach ($preferences as $name => $description) {
            $value = get_user_preferences($name, null, $userid);
            if ($value !== null) {
                writer::export_user_preference('local_groupdist', $name, $value, get_string($description, 'local_groupdist'));
            }
        }
    }
}
