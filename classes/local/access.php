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
 * Who may preview and apply which distribution options in a course: one rule
 * for every door, so the preview web service, the options form, apply.php and
 * the adhoc apply task cannot drift apart.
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
     * The rules are checked for a new run ({@see profilefields::may_rule_on()}),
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
            if (!profilefields::may_rule_on($rule['source'], $context)) {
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
     * Whether the acting user may apply these options in this course.
     *
     * The one decision apply.php and the adhoc apply task both take: the
     * task runs later, after the teacher may have lost the capability or a
     * rule's source may have become hidden from them, so it asks again.
     *
     * A course capability names a role, not a reader who may still enter:
     * core keeps the role of a suspended or ended enrolment, and cron does not
     * run require_login(), so the task also asks for an active way in as staff
     * ({@see self::enters()}).
     *
     * @param options $options The options to apply.
     * @param \core\context\course $context The course context.
     * @return bool True when the apply may go ahead.
     */
    public static function may_apply(options $options, \core\context\course $context): bool {
        return has_capability('local/groupdist:distribute', $context)
            && self::enters($context)
            && self::refused_option($options, $context) === null;
    }

    /**
     * Whether the acting user has an active way into the course as staff.
     *
     * The course must be visible to them, and they either view it without
     * enrolment (moodle/course:view) or hold an active enrolment. Never
     * can_access_course(): it grants temporary guest access where a guest
     * method has no password.
     *
     * @param \core\context\course $context The course context.
     * @return bool True when they may enter.
     */
    public static function enters(\core\context\course $context): bool {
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
