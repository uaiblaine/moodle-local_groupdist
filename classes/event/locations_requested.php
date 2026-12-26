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

namespace local_groupdist\event;

/**
 * Event fired when somebody asks for the expired locations of a course's distribution again.
 *
 * It holds the address field and a count: whose locations they are is nobody's
 * to read in a log.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class locations_requested extends \core\event\base {
    /**
     * Initialise the event.
     *
     * @return void
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Localised event name.
     *
     * @return string The name.
     */
    public static function get_name(): string {
        return get_string('event_locations_requested', 'local_groupdist');
    }

    /**
     * Non-localised description for the log.
     *
     * @return string The description.
     */
    public function get_description(): string {
        $queued = (int) ($this->other['queued'] ?? 0);
        return "The user with id '{$this->userid}' asked for '{$queued}' expired locations again, to distribute "
            . "participants by distance in the course with id '{$this->courseid}'.";
    }

    /**
     * Relevant URL.
     *
     * @return \moodle_url The group management page of the course.
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/group/index.php', ['id' => $this->courseid]);
    }

    /**
     * Custom validation.
     *
     * @return void
     * @throws \coding_exception When the count or the field is missing.
     */
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->other['queued'], $this->other['source'])) {
            throw new \coding_exception('The queued and source values must be set in other.');
        }
    }

    /**
     * Restore mapping of the 'other' data: none.
     *
     * The profile field belongs to the site, and no backup maps it.
     *
     * @return bool False, nothing to map.
     */
    public static function get_other_mapping() {
        return false;
    }
}
