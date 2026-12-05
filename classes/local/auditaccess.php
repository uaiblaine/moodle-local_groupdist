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
 * Who may read the distribution log of a course: the one rule every audit door asks.
 *
 * The log lists every participant of every run with their rule values and
 * their group, so reading it is a staff act over the whole course. Three
 * conditions, all at the course context:
 *
 * - local/groupdist:viewauditlog;
 * - an active way in as staff: is_viewing() or an active enrolment. A role
 *   outlives a suspended or expired enrolment, and require_login() lets such a
 *   reader in as a guest where a guest method has no password, so the
 *   capability alone would keep the log open to a teacher who left the course;
 * - in a course whose own group mode is separate groups,
 *   moodle/site:accessallgroups, since a reader without it sees only their own
 *   groups' participants everywhere in core. The course's own group mode, not a
 *   forced one, as {@see profilefields::can_read_grades()} reads it.
 *
 * The doors: audit.php (list and detail), audit_ws::resolve_run() (both audit
 * web services), the course Reports link in lib.php and the log button of
 * status.php.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auditaccess {
    /**
     * Whether the current user may read the course's distribution log.
     *
     * @param \core\context\course $context The course context.
     * @return bool True when every condition holds.
     */
    public static function can_read(\core\context\course $context): bool {
        return has_capability('local/groupdist:viewauditlog', $context)
            && self::enters_as_staff($context)
            && self::group_scope_allows($context);
    }

    /**
     * Refuse a reader who may not read the course's distribution log.
     *
     * Each refusal is a required_capability_exception ('nopermissions'), the
     * answer a missing capability gives.
     *
     * @param \core\context\course $context The course context.
     * @return void
     * @throws \required_capability_exception When a condition fails.
     */
    public static function require_read(\core\context\course $context): void {
        require_capability('local/groupdist:viewauditlog', $context);
        if (!self::enters_as_staff($context)) {
            throw new \required_capability_exception($context, 'local/groupdist:viewauditlog', 'nopermissions', '');
        }
        if (!self::group_scope_allows($context)) {
            throw new \required_capability_exception($context, 'moodle/site:accessallgroups', 'nopermissions', '');
        }
    }

    /**
     * Whether the current user is in the course as staff now.
     *
     * @param \core\context\course $context The course context.
     * @return bool True for a viewer (moodle/course:view) or an active enrolment.
     */
    protected static function enters_as_staff(\core\context\course $context): bool {
        return is_viewing($context) || is_enrolled($context, null, '', true);
    }

    /**
     * Whether the course's group mode lets the current user read every participant.
     *
     * @param \core\context\course $context The course context.
     * @return bool False only in a separate-groups course without accessallgroups.
     */
    protected static function group_scope_allows(\core\context\course $context): bool {
        global $CFG;
        require_once($CFG->libdir . '/grouplib.php');

        $groupmode = groups_get_course_groupmode(get_course($context->instanceid));
        return $groupmode != SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context);
    }
}
