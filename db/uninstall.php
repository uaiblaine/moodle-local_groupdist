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
 * Uninstall hook.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove the plugin's user preferences, and the provisioned group custom fields when the admin opted in.
 *
 * Core's uninstall_plugin() removes a plugin's tables and config but no user
 * preference, so the bulk edit preferences (and the legacy one an upgrade may
 * not have reached) are deleted here, by their exact names. Removing the fields
 * cascades their values, so that is gated behind the cleanupfieldsonuninstall
 * setting (default off). Plugin config still exists at this point: core
 * deletes it after this hook runs.
 *
 * @return bool Always true.
 */
function xmldb_local_groupdist_uninstall(): bool {
    global $DB;
    [$insql, $params] = $DB->get_in_or_equal([
        \local_groupdist\local\bulkedit_columns::PREFERENCE,
        \local_groupdist\local\bulkedit_columns::LEGACY_PREFERENCE,
        \local_groupdist\local\bulkedit_widths::PREFERENCE,
    ]);
    $DB->delete_records_select('user_preferences', "name {$insql}", $params);
    if (get_config('local_groupdist', 'cleanupfieldsonuninstall')) {
        \local_groupdist\local\fields::delete_provisioned_fields();
    }
    return true;
}
