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

namespace local_groupdist;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The bulk edit page (bulkedit.php) run as a request would run it.
 *
 * A page script has no class to cover; tests/output/bulkedit_page_test.php
 * covers the renderable it builds.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class bulkedit_script_test extends \advanced_testcase {
    /**
     * A selected group the user may not see is left out of the ids the page
     * hands the client to load (the rows web service drops it again), also on a
     * cold core/coursehiddengroups cache, where groups_get_all_groups() would
     * return it ({@see \local_groupdist\local\distribution::get_destination_groups()}).
     *
     * create_group() warms that cache entry, so it is purged before each
     * render. Changes that must make it fail: resolving the selected groups in
     * bulkedit.php through groups_get_all_groups() again.
     *
     * @return void
     */
    public function test_a_hidden_group_stays_off_the_page_on_a_cold_cache(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \core\context\course::instance($course->id);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $open = (int) $generator->create_group(['courseid' => $course->id, 'visibility' => GROUPS_VISIBILITY_ALL])->id;
        $hidden = (int) $generator->create_group(['courseid' => $course->id, 'visibility' => GROUPS_VISIBILITY_NONE])->id;
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('moodle/course:viewhiddengroups', CAP_PROHIBIT, $roleid, $context->id, true);

        $this->setUser($teacher);
        $this->assertFalse(has_capability('moodle/course:viewhiddengroups', $context));
        $html = $this->render_bulkedit((int) $course->id, [$open, $hidden]);
        $this->assertSame([$open], $this->selected_ids($html));

        // Control: a viewhiddengroups holder gets both groups.
        $this->setAdminUser();
        $html = $this->render_bulkedit((int) $course->id, [$open, $hidden]);
        $this->assertEqualsCanonicalizing([$open, $hidden], $this->selected_ids($html));
    }

    /**
     * "All groups" opens with no selection and then draws no scope control,
     * whose "Selected" cell would count zero; with a selection each cell
     * shows its count. An unknown scope reads as "Selected", which without a selection sends
     * the reader back to the groups page (control).
     *
     * @return void
     */
    public function test_all_groups_opens_without_a_selection(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $generator->create_group(['courseid' => $course->id]);
        $generator->create_group(['courseid' => $course->id]);
        $this->setAdminUser();

        $html = $this->render_bulkedit((int) $course->id, [], ['scope' => 'all']);
        $this->assertStringContainsString('data-scope="all"', $html);
        $this->assertSame([], $this->selected_ids($html));
        // A scope cell counting zero is not drawn, so without a selection there is no scope control.
        $this->assertNull($this->bar($html)['scope']);
        // Control: with a selection both cells are there, each with its count.
        $groups = groups_get_all_groups((int) $course->id);
        $html = $this->render_bulkedit((int) $course->id, [(int) array_key_first($groups)], ['scope' => 'all']);
        $scope = $this->bar($html)['scope'];
        $this->assertSame('all', $scope['value']);
        $this->assertSame(['selected' => 1, 'all' => 2], array_column($scope['cells'], 'count', 'value'));

        try {
            $this->render_bulkedit((int) $course->id, [], ['scope' => 'everything']);
            $this->fail('A selection-less page under an unknown scope rendered.');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }
    }

    /**
     * The filter bar's data the page shell hands the client.
     *
     * @param string $html The page HTML.
     * @return array The data.
     */
    private function bar(string $html): array {
        $this->assertSame(1, preg_match('/data-bar="([^"]*)"/', $html, $match));
        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The ids the page shell hands the client to load as "Selected".
     *
     * @param string $html The page HTML.
     * @return int[] The ids.
     */
    private function selected_ids(string $html): array {
        $this->assertSame(1, preg_match('/data-selectedids="([0-9,]*)"/', $html, $match));
        return array_map('intval', array_filter(explode(',', $match[1])));
    }

    /**
     * Render bulkedit.php as the current user, POSTed from group/index.php,
     * with the core/coursehiddengroups cache cold.
     *
     * @param int $courseid The course id parameter.
     * @param array $groupids The selected group ids.
     * @param array $extra Further parameters (scope).
     * @return string The page HTML.
     */
    private function render_bulkedit(int $courseid, array $groupids, array $extra = []): string {
        // The page runs in this method's scope and reads these as its globals.
        global $CFG, $DB, $OUTPUT, $PAGE, $SESSION, $SITE, $USER;

        \cache_helper::purge_by_definition('core', 'coursehiddengroups');
        $PAGE = new \moodle_page();
        $OUTPUT = new \bootstrap_renderer();
        $_POST = ['id' => $courseid, 'groups' => $groupids] + $extra;
        ob_start();
        try {
            require($CFG->dirroot . '/local/groupdist/bulkedit.php');
        } finally {
            $html = ob_get_clean();
            $_POST = [];
        }
        return $html;
    }
}
