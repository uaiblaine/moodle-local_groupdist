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
 * Procedural callbacks.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the distribution audit log to the course Reports section.
 *
 * The 'coursereports' settings-navigation container is exactly what the
 * course Reports page (report/view.php) lists, and it also feeds the
 * secondary navigation's Reports menu.
 *
 * @param settings_navigation $settingsnav The settings navigation.
 * @param \core\context|null $context The current context.
 * @return void
 */
function local_groupdist_extend_settings_navigation(settings_navigation $settingsnav, ?\core\context $context): void {
    if (!$context instanceof \core\context\course || $context->instanceid == SITEID) {
        return;
    }
    if (!\local_groupdist\local\auditaccess::can_read($context)) {
        return;
    }
    $reports = $settingsnav->find('coursereports', \navigation_node::TYPE_CONTAINER);
    if (!$reports) {
        return;
    }
    $reports->add(
        get_string('auditlog', 'local_groupdist'),
        new moodle_url('/local/groupdist/audit.php', ['id' => $context->instanceid]),
        \navigation_node::TYPE_SETTING,
        null,
        'localgroupdistaudit'
    );
}

/**
 * Restore a group membership a distribution wrote.
 *
 * Core asks this for every membership stamped with the plugin's component, and
 * reads both a missing callback and a null answer as "restored": the membership
 * is then lost without a message. False makes core add a plain membership and
 * log it.
 *
 * The item id is the seed of the distribution, which names nothing to map: a
 * restored run keeps its seed too ({@see \local_groupdist\local\runlog::is_seed_spent()}).
 *
 * @param restore_groups_members_structure_step $step The restore step.
 * @param stdClass $data The membership, its groupid and userid already mapped.
 * @return bool True when the user is in the group, false when core must decide.
 */
function local_groupdist_restore_group_member(restore_groups_members_structure_step $step, stdClass $data): bool {
    global $CFG;
    require_once($CFG->dirroot . '/group/lib.php');

    return groups_add_member((int) $data->groupid, (int) $data->userid, 'local_groupdist', (int) $data->itemid);
}

/**
 * The plugin's own icons, mapped to Font Awesome.
 *
 * The bulk edit bar's Columns button draws a columns glyph; core maps no icon to it, and its
 * table icon (e/table) is the View button's (D186). There is no pix/ file behind it: every
 * theme this plugin supports renders icons through Font Awesome.
 *
 * @return array Icon name => Font Awesome classes.
 */
function local_groupdist_get_fontawesome_icon_map(): array {
    return [
        'local_groupdist:columns' => 'fa-table-columns',
    ];
}

/**
 * User preferences this plugin may set through the web service.
 *
 * @return array Preference definitions keyed by name.
 */
function local_groupdist_user_preferences(): array {
    return [
        /* The columns the user shows on the bulk edit table and the custom fields
           they have seen ({@see \local_groupdist\local\bulkedit_columns::encode()}).
           The callback is the identity on a well-formed value and null otherwise, so
           core's REST route refuses a malformed write instead of storing it. */
        \local_groupdist\local\bulkedit_columns::PREFERENCE => [
            'type' => PARAM_RAW,
            'null' => NULL_ALLOWED,
            'default' => null,
            'cleancallback' => function ($value, $preferencename) {
                return \local_groupdist\local\bulkedit_columns::clean_preference($value);
            },
            'permissioncallback' => function ($user, $preferencename) {
                global $USER;
                return $user->id == $USER->id;
            },
        ],
        /* The widths the user gave the bulk edit table's columns
           ({@see \local_groupdist\local\bulkedit_widths}), with the same clean and
           permission callbacks as the columns preference. */
        \local_groupdist\local\bulkedit_widths::PREFERENCE => [
            'type' => PARAM_RAW,
            'null' => NULL_ALLOWED,
            'default' => null,
            'cleancallback' => function ($value, $preferencename) {
                return \local_groupdist\local\bulkedit_widths::clean_preference($value);
            },
            'permissioncallback' => function ($user, $preferencename) {
                global $USER;
                return $user->id == $USER->id;
            },
        ],
    ];
}
