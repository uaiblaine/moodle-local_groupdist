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
 * Who may act in a course through this plugin, and with which options: one
 * rule per effect, called by every door, so no door carries a copy.
 *
 * - Distributing (the button, distribute.php, status.php, the preview and both
 *   search web services, apply.php and the adhoc task): {@see self::may_distribute()}.
 * - Editing groups (the button, bulkedit.php, save_group_fields and the
 *   settings modal): {@see self::may_manage_groups()}.
 * - Reading the log: {@see auditaccess}, on the same two parts.
 *
 * Each asks a capability AND an active way in as staff ({@see self::enters()}):
 * a role outlives a suspended or ended enrolment, and require_login() and
 * validate_context() let such a teacher in as a guest where a guest method
 * has no password. tests/local/every_door_test.php lists the doors from the
 * tree.
 *
 * Every check reads the acting user ($USER): the page or web service caller,
 * or under cron the teacher who queued the task.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /** @var int Seconds a request waits for another apply of the same course to finish. */
    public const APPLY_LOCK_TIMEOUT = 5;

    /**
     * The roles the acting user may filter candidates by, as id => name.
     *
     * Core's own menu on the same page (group/autogroup.php): the roles shown
     * on the course's profile pages, narrowed to the roles the user may see.
     * A role outside it would let the candidate count tell who holds a role
     * the user is not shown.
     *
     * @param \core\context\course $context The course context.
     * @return array Role id => display name, both the alias and the original name.
     */
    public static function get_roles(\core\context\course $context): array {
        $names = role_fix_names(get_profile_roles($context), $context, ROLENAME_BOTH, true);
        return array_intersect_key($names, get_viewable_roles($context));
    }

    /**
     * Whether the acting user may filter candidates by a role.
     *
     * @param int $roleid The role id; 0 means any role and is always allowed.
     * @param \core\context\course $context The course context.
     * @return bool True when allowed.
     */
    public static function is_role_allowed(int $roleid, \core\context\course $context): bool {
        return $roleid === 0 || array_key_exists($roleid, self::get_roles($context));
    }

    /**
     * The first option the acting user may not use, or null when every one passes.
     *
     * The rules are checked for a new run ({@see self::may_use_rule()}),
     * the role against {@see self::get_roles()}, and the cohort filter through
     * cohort_get_cohort(), so a hidden cohort never becomes a membership oracle.
     * The destination groups are not checked here: every door intersects them
     * with distribution::get_destination_groups(), and build() reads them
     * through it again.
     *
     * @param options $options The submitted options.
     * @param \core\context\course $context The course context.
     * @return string|null The refused parameter ('affinityrules', 'roleid' or
     *   'cohortid'), or null when every option is allowed.
     */
    public static function refused_option(options $options, \core\context\course $context): ?string {
        global $CFG;

        foreach ($options->affinityrules->get_rules() as $rule) {
            if (!self::may_use_rule($rule, $context)) {
                return 'affinityrules';
            }
        }
        if (!self::is_role_allowed($options->roleid, $context)) {
            return 'roleid';
        }
        if ($options->cohortid) {
            require_once($CFG->dirroot . '/cohort/lib.php');
            if (!cohort_get_cohort($options->cohortid, $context)) {
                return 'cohortid';
            }
        }
        return null;
    }

    /**
     * Whether the acting user may put one rule into a new run.
     *
     * Its source by {@see profilefields::may_rule_on()} and, on a suited rule,
     * its feature by the list the builder offers ({@see features::get_offered()}).
     * A nearest rule reads an address, which no other mode does, and its source
     * is asked of {@see proximity::may_use_source()} alone.
     *
     * @param array $rule The rule, as the ruleset holds it.
     * @param \core\context\course $context The course context.
     * @return bool True when they may.
     */
    public static function may_use_rule(array $rule, \core\context\course $context): bool {
        if ($rule['mode'] === options::AFFINITY_NEAREST) {
            return proximity::may_use_source($rule['source'], $context);
        }
        return profilefields::may_rule_on($rule['source'], $context)
            && ($rule['mode'] !== options::AFFINITY_SUITED || isset(features::get_offered($context)[$rule['feature']]));
    }

    /**
     * Whether the acting user may apply these options in this course.
     *
     * The one decision apply.php and the adhoc apply task both take: the
     * task runs later, after the teacher may have lost the capability or a
     * rule's source may have become hidden from them, so it asks again.
     *
     * A course capability names a role, not a reader who may still enter:
     * core keeps the role of a suspended or ended enrolment, and cron does not
     * run require_login(), so the task also asks for an active way in as staff
     * and the group scope ({@see self::may_distribute()}).
     *
     * @param options $options The options to apply.
     * @param \core\context\course $context The course context.
     * @return bool True when the apply may go ahead.
     */
    public static function may_apply(options $options, \core\context\course $context): bool {
        return self::may_distribute($context)
            && self::refused_option($options, $context) === null;
    }

    /**
     * Whether the acting user may distribute participants in this course.
     *
     * The capability, an active way in as staff, and the group scope: a
     * distribution previews and places every participant of the course, so in
     * a course in separate groups it needs moodle/site:accessallgroups, as
     * reading the log does.
     *
     * @param \core\context\course $context The course context.
     * @return bool True when every condition holds.
     */
    public static function may_distribute(\core\context\course $context): bool {
        return has_capability('local/groupdist:distribute', $context)
            && self::enters($context)
            && self::group_scope_allows($context);
    }

    /**
     * Refuse a user who may not distribute participants in this course.
     *
     * Each refusal is a required_capability_exception ('nopermissions'), the
     * answer a missing capability gives, so the doors tell no reason apart.
     *
     * @param \core\context\course $context The course context.
     * @return void
     * @throws \required_capability_exception When a condition fails.
     */
    public static function require_distribute(\core\context\course $context): void {
        require_capability('local/groupdist:distribute', $context);
        if (!self::enters($context)) {
            throw new \required_capability_exception($context, 'local/groupdist:distribute', 'nopermissions', '');
        }
        if (!self::group_scope_allows($context)) {
            throw new \required_capability_exception($context, 'moodle/site:accessallgroups', 'nopermissions', '');
        }
    }

    /**
     * Whether the acting user may edit the course's groups through this plugin.
     *
     * moodle/course:managegroups, as core's group pages ask, and an active way
     * in as staff. No group scope: core's group pages show every group of the
     * course to a managegroups holder whatever the group mode.
     *
     * @param \core\context\course $context The course context.
     * @return bool True when both hold.
     */
    public static function may_manage_groups(\core\context\course $context): bool {
        return has_capability('moodle/course:managegroups', $context) && self::enters($context);
    }

    /**
     * Whether the acting user may read the values of the groups' custom fields.
     *
     * The rule of core_group\customfield\group_handler::can_view(), asked once
     * for the course: that method reads the group's record on every call. What
     * a group has is shown by the preview of a suited rule and by the log.
     *
     * @param \core\context\course $context The course context.
     * @return bool True when they may.
     */
    public static function may_read_group_fields(\core\context\course $context): bool {
        return has_any_capability(['moodle/course:managegroups', 'moodle/course:view'], $context);
    }

    /**
     * Refuse a user who may not edit the course's groups through this plugin.
     *
     * @param \core\context\course $context The course context.
     * @return void
     * @throws \required_capability_exception When a condition fails.
     */
    public static function require_manage_groups(\core\context\course $context): void {
        require_capability('moodle/course:managegroups', $context);
        if (!self::enters($context)) {
            throw new \required_capability_exception($context, 'moodle/course:managegroups', 'nopermissions', '');
        }
    }

    /**
     * Whether the course's group mode lets the acting user reach every participant.
     *
     * The course's own group mode, not a forced one, as
     * {@see profilefields::can_read_grades()} reads it.
     *
     * @param \core\context\course $context The course context.
     * @return bool False only in a separate-groups course without accessallgroups.
     */
    public static function group_scope_allows(\core\context\course $context): bool {
        global $CFG;
        require_once($CFG->libdir . '/grouplib.php');

        $groupmode = groups_get_course_groupmode(get_course($context->instanceid));
        return $groupmode != SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context);
    }

    /**
     * Whether the acting user has an active way into the course as staff.
     *
     * The course must be visible to them, and they either view it without
     * enrolment (moodle/course:view) or hold an active enrolment. Never
     * can_access_course(): it grants temporary guest access where a guest
     * method has no password. The site course is never entered: its groups are
     * no course's, and get_enrolled_join() reads every user of the site there.
     *
     * @param \core\context\course $context The course context.
     * @return bool True when they may enter.
     */
    public static function enters(\core\context\course $context): bool {
        // SITEID is the site record's id as the database returned it, a string.
        if ((int) $context->instanceid === (int) SITEID) {
            return false;
        }
        $course = get_course($context->instanceid);
        if (!$course->visible && !has_capability('moodle/course:viewhiddencourses', $context)) {
            return false;
        }
        return is_viewing($context) || is_enrolled($context, null, '', true);
    }

    /**
     * Take the lock one course's applies share.
     *
     * Held from the pending-task and spent-seed checks through the write (or
     * the queueing of the task), so two applies of one course never decide on
     * the same state; the adhoc task takes it around its recompute and write.
     *
     * @param int $courseid The course id.
     * @param int $timeout Seconds to wait for it.
     * @return \core\lock\lock|null The lock, which the caller releases, or null
     *   when another apply of the course holds it.
     */
    public static function get_apply_lock(int $courseid, int $timeout = self::APPLY_LOCK_TIMEOUT): ?\core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('local_groupdist');
        $lock = $factory->get_lock('apply_' . $courseid, $timeout);
        return $lock ?: null;
    }
}
