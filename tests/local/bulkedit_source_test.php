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

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Pins the bulk edit client's rules that PHPUnit cannot run: the save's
 * handling of edits made while a save is running, the selection bound to the
 * page on screen, "Set a value..." staging on the selected editable cells
 * only (and asking before turning messaging on for many groups), the natural
 * sort, and edits that leave rows in place.
 *
 * The save sends a snapshot of the dirty cells in chunks and leaves the editors
 * live. A cell edited again while its chunk is in flight must stay dirty, or the
 * newer value is silently dropped from the next save. That is browser behaviour
 * PHPUnit cannot run, so this reads amd/src/bulkedit.js for the three parts of
 * the rule, and the build map for proof that the served module is that source.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class bulkedit_source_test extends \basic_testcase {
    /**
     * The module source, read once.
     *
     * @return string
     */
    private function source(): string {
        return file_get_contents(dirname(__DIR__, 2) . '/amd/src/bulkedit.js');
    }

    /**
     * The body of one top-level `const name = ... {...};`, a function or an object.
     *
     * @param string $name The function name.
     * @return string The text from the declaration to the closing line.
     */
    private function function_body(string $name): string {
        $this->assertSame(
            1,
            preg_match('/^const ' . preg_quote($name, '/') . ' = .*?^};$/ms', $this->source(), $match),
            "function {$name} not found in amd/src/bulkedit.js"
        );
        return $match[0];
    }

    /**
     * A response clears a cell from the dirty set only when the cell still holds the value sent.
     *
     * Clearing every saved key unconditionally is the defect: the reader's newer
     * value would no longer be dirty and the next save would skip it. Refusals
     * are filtered the same way, so a refusal of the old value is not shown on
     * the new one.
     *
     * Changes that must make it fail: clear every saved key; mark every refused key.
     * The saved baseline itself moves for every saved cell (setSaved() in bulkedit.js), edited since or not.
     *
     * @return void
     */
    public function test_a_response_keeps_a_cell_edited_during_the_save_dirty(): void {
        $body = $this->function_body('applyResponse');

        $this->assertMatchesRegularExpression(
            '/const unchanged = \(item\) => state\.dirty\.get\(keyOf\(item\)\) === sent\.get\(keyOf\(item\)\);/',
            $body
        );
        // Every saved cell moves its baseline; only one still holding the value sent leaves the dirty set.
        $this->assertMatchesRegularExpression(
            '/const current = unchanged\(item\);\s*if \(current\) \{\s*state\.dirty\.delete\(keyOf\(item\)\);/',
            $body
        );
        $this->assertStringContainsString('response.errors.filter(unchanged).forEach(', $body);
        // The values compared are the ones the request carried, not the server's echo.
        $this->assertMatchesRegularExpression('/const sent = new Map\(sentchanges\.map\(/', $body);
    }

    /**
     * A second save cannot start while one is running, and the button says so.
     *
     * Two overlapping saves would each send a snapshot of the same dirty cells,
     * and the first response would decide for both.
     *
     * Changes that must make it fail: drop the early return; drop `state.saving` from the button state.
     *
     * @return void
     */
    public function test_a_save_cannot_start_while_one_is_running(): void {
        $this->assertMatchesRegularExpression(
            '/if \(state\.saving\) \{\s*return;\s*\}\s*state\.saving = true;/',
            $this->function_body('save')
        );
        $this->assertStringContainsString(
            'save.disabled = state.saving || state.dirty.size === 0;',
            $this->function_body('refreshChrome')
        );
    }

    /**
     * "Set a value..." stages the value into the model as unsaved edits on
     * the selected rows only, and asks the server nothing: the save writes
     * them like any other edit.
     *
     * Changes that must make it fail: walking the loaded rows, the filtered
     * rows or the scope instead of the selection; a request from the dialog.
     *
     * @return void
     */
    public function test_set_a_value_stages_on_the_selected_rows_only(): void {
        $plan = $this->function_body('planStage');
        $this->assertStringContainsString('state.picked.forEach((id) => {', $plan);
        foreach (['filtered(', 'state.scopes', 'state.rows.keys', 'state.rows.values', 'state.rows.forEach'] as $wider) {
            $this->assertStringNotContainsString($wider, $plan, "planStage() reads {$wider}");
        }

        $stage = $this->function_body('stageValue');
        $this->assertMatchesRegularExpression(
            '/if \(value === saved\) \{\s*state\.dirty\.delete\(key\);\s*\} else \{\s*state\.dirty\.set\(key, value\);/',
            $stage
        );
        $this->assertStringContainsString('await render();', $stage);
        $commit = $this->function_body('commitSetValue');
        $this->assertStringContainsString('const plan = planStage(field);', $commit);
        $this->assertStringContainsString('await stageValue(plan.targets, field, value);', $commit);
        foreach ([$stage, $commit, $this->function_body('openSetValue'), $this->function_body('drawSetEditor')] as $body) {
            $this->assertStringNotContainsString('Ajax.call', $body);
            $this->assertStringNotContainsString('save(', $body);
        }
    }

    /**
     * While the dock shows, its strip and the sticky footer's are scroll
     * padding of the page's scroller, so a row brought into view by Tab or a
     * click is not left under the dock (WCAG 2.4.11); the padding goes with
     * the dock.
     *
     * Changes that must make it fail: dropping the reservation when the dock
     * shows; leaving it in place once the dock is hidden.
     *
     * @return void
     */
    public function test_the_dock_keeps_its_strip_out_of_scrolling_reach(): void {
        $draw = $this->function_body('drawSelection');
        $this->assertMatchesRegularExpression(
            '/dock\.hidden = true;\s*reserveDockSpace\(dock, 0\);\s*return;/',
            $draw
        );
        $this->assertMatchesRegularExpression(
            '/const footer = measureFooter\(\);\s*dock\.hidden = false;\s*reserveDockSpace\(dock, footer\);/',
            $draw
        );
        $reserve = $this->function_body('reserveDockSpace');
        $this->assertStringContainsString("target.style.removeProperty('scroll-padding-bottom');", $reserve);
        $this->assertStringContainsString(
            "target.style.setProperty('scroll-padding-bottom', (dock.offsetHeight + footer + 24) + 'px');",
            $reserve
        );
    }

    /**
     * The table scrolls in a frame of its own whose heading row and first
     * column stick, so the frame's scroll padding is what they cover: a cell
     * reached by Tab or a click scrolls out from under them (WCAG 2.4.11). The
     * padding follows their size, and the watcher runs on the page's frame.
     *
     * Changes that must make it fail: dropping either padding; reading it once
     * instead of on every resize of the heading or the first column; never
     * starting the watcher; a frame the watcher cannot find.
     *
     * @return void
     */
    public function test_the_grid_frame_keeps_focus_clear_of_its_sticky_parts(): void {
        $watch = $this->function_body('watchFrame');
        $this->assertStringContainsString(
            "frame.style.setProperty('scroll-padding-top', head.offsetHeight + 'px');",
            $watch
        );
        $this->assertStringContainsString(
            "frame.style.setProperty('scroll-padding-inline-start', lead.offsetWidth + 'px');",
            $watch
        );
        $this->assertMatchesRegularExpression(
            '/const observer = new ResizeObserver\(reserve\);\s*observer\.observe\(head\);\s*observer\.observe\(lead\);/',
            $watch
        );
        $this->assertStringContainsString('watchFrame(region.querySelector(SELECTORS.GRIDFRAME));', $this->source());
        $this->assertStringContainsString("GRIDFRAME: '[data-region=\"gridframe\"]',", $this->source());
        $template = file_get_contents(dirname(__DIR__, 2) . '/templates/bulkedit.mustache');
        $this->assertStringContainsString('<div class="local-groupdist-tablewrap" data-region="gridframe">', $template);
    }

    /**
     * "Set a value..." is core's modal markup drawn in the page, and its wrapper
     * carries "modal": Bootstrap 5 declares the background, border and padding
     * of .modal-content as variables on .modal, so without it the dialog is
     * drawn bare over the table. The plugin's own rules keep it shown or hidden.
     *
     * Changes that must make it fail: dropping "modal" from the wrapper.
     *
     * @return void
     */
    public function test_the_set_value_dialog_wears_the_modal_class(): void {
        $template = file_get_contents(dirname(__DIR__, 2) . '/templates/bulkedit.mustache');
        $this->assertMatchesRegularExpression(
            '/<div class="local-groupdist-dialogwrap modal" data-region="setvaluedialog" hidden>/',
            $template
        );
    }

    /**
     * The selection belongs to the page on screen: another scope, search,
     * filter, sort, page or page size empties it, and a re-read of the same
     * page keeps only the rows it still draws.
     *
     * Changes that must make it fail: dropping the clear on a view change;
     * dropping the trim to the drawn rows; a view key that leaves one part out.
     *
     * @return void
     */
    public function test_the_selection_is_emptied_when_the_view_changes(): void {
        $render = $this->function_body('render');
        $this->assertMatchesRegularExpression(
            '/const view = viewKey\(\);\s*if \(view !== state\.view\) \{\s*state\.picked\.clear\(\);\s*state\.view = view;/',
            $render
        );
        $this->assertStringContainsString("state.pageids = page.map((row) => String(row.groupid));", $render);
        $this->assertStringContainsString(
            '[...state.picked].filter((id) => !state.pageids.includes(id)).forEach((id) => state.picked.delete(id));',
            $render
        );
        $this->assertStringContainsString(
            'JSON.stringify([state.scope, state.search, state.filters, state.sort, state.page, state.pagesize])',
            $this->function_body('viewKey')
        );
        // A box can add only a row of the page drawn.
        $this->assertStringContainsString('if (box.checked && state.pageids.includes(id)) {', $this->function_body('pickRow'));
    }

    /**
     * A selected row whose cell is not an editor gets nothing staged, and the
     * dialog says why: a locked visibility or participation, a setting the
     * visibility turns off, a read-only or absent editor.
     *
     * Changes that must make it fail: staging a read-only or absent editor;
     * staging participation or messaging under a hiding visibility; not
     * telling a locked cell apart.
     *
     * @return void
     */
    public function test_set_a_value_skips_cells_that_are_not_editable(): void {
        $target = $this->function_body('stageTarget');
        $this->assertMatchesRegularExpression(
            '/if \(cells\.some\(\(item\) => item\.iscore && item\.key === key && item\.islocked\)\) \{'
                . '\s*return \{skip: \'locked\'\};/',
            $target
        );
        $this->assertMatchesRegularExpression(
            '/if \(!cell \|\| \(cell\.iscore \? !cell\.iseditor : \(cell\.isreadonly \|\| cell\.withheld\)\)\) \{'
                . '\s*return \{skip: \'other\'\};/',
            $target
        );
        $this->assertMatchesRegularExpression(
            '/if \(AVAILABILITY_FIELDS\.includes\(field\) && HIDING_VISIBILITIES\.includes\(effectiveVisibility\(row\)\)\) \{'
                . '\s*return \{skip: \'unavailable\'\};/',
            $target
        );
        $this->assertStringContainsString("return row.nameeditable ? {saved: row.rawname} : {skip: 'other'};", $target);
        // A skipped row is counted, never a target.
        $this->assertMatchesRegularExpression(
            '/if \(target\.skip\) \{\s*plan\.skipped\.set\([^;]+;\s*\} else \{\s*plan\.targets\.push\(/',
            $this->function_body('planStage')
        );
    }

    /**
     * A secret column (the enrolment key, a password field) is offered by
     * "Set a value..." only while the page holds its values, and showing one
     * whose values the rows do not hold reads the rows again.
     *
     * A hidden secret column is forgotten, since rows read again while it is
     * hidden (after a save) come back without its values.
     *
     * Changes that must make it fail: offering a secret field whatever the
     * page holds; not reading the rows again when a secret column is shown,
     * or when it is shown again after being hidden.
     *
     * @return void
     */
    public function test_a_secret_column_is_loaded_before_it_is_edited(): void {
        $this->assertStringContainsString(
            "const off = option.dataset.secret === '1' && !state.loadedkeys.has(option.dataset.colkey);",
            $this->function_body('openSetValue')
        );
        $choose = $this->function_body('chooseColumns');
        $this->assertStringContainsString(
            '[...state.loadedkeys].filter((key) => !state.shown.has(key)).forEach((key) => state.loadedkeys.delete(key));',
            $choose
        );
        $this->assertStringContainsString(
            'const unloaded = [...state.shown].filter((key) => state.secretkeys.has(key) && !state.loadedkeys.has(key));',
            $choose
        );
        $this->assertMatchesRegularExpression(
            '/await Promise\.all\(loaded\.map\(\(scope\) => loadScope\(scope, true\)\)\);'
                . '\s*unloaded\.forEach\(\(key\) => state\.loadedkeys\.add\(key\)\);/',
            $choose
        );
    }

    /**
     * Turning messaging on for more than ten groups asks first, naming the
     * count of groups it would change (O5).
     *
     * Changes that must make it fail: another threshold; no question.
     *
     * @return void
     */
    public function test_turning_messaging_on_for_many_groups_asks_first(): void {
        $this->assertStringContainsString('const MESSAGING_CONFIRM_ABOVE = 10;', $this->source());
        $commit = $this->function_body('commitSetValue');
        $this->assertMatchesRegularExpression(
            "/if \(field === 'core_messaging' && value === '1' && changing > MESSAGING_CONFIRM_ABOVE\) \{"
                . "[\s\S]*?if \(!await confirmChoice\(title, question, label\)\) \{\s*return;/",
            $commit
        );
        $this->assertStringContainsString(
            'const changing = plan.targets.filter((target) => target.saved !== value).length;',
            $commit
        );
        $this->assertStringContainsString("getString('setmessagingconfirm', 'local_groupdist', changing)", $commit);
    }

    /**
     * The sort compares names in natural order ("Group 2" before "Group 10"),
     * case and accents ignored, as the server's first order does
     * ({@see \local_groupdist\output\bulkedit_page::sort_groups()}).
     *
     * Changes that must make it fail: dropping numeric collation.
     *
     * @return void
     */
    public function test_the_sort_collates_naturally(): void {
        $this->assertStringContainsString(
            "new Intl.Collator(lang, {numeric: true, sensitivity: 'base'})",
            $this->function_body('makeCollator')
        );
        $this->assertStringContainsString('state.collator.compare(', $this->function_body('compareRows'));
    }

    /**
     * An edit leaves the row where it is: the filters and the sort read the
     * saved values the model holds, and only a save, which reloads the rows it
     * wrote, applies the view again.
     *
     * @return void
     */
    public function test_an_edit_does_not_move_its_row(): void {
        $this->assertStringNotContainsString('render(', $this->function_body('onCellEdit'));
        $this->assertMatchesRegularExpression(
            '/await reloadRows\(\[\.\.\.written\]\);[\s\S]*await render\(\);/',
            $this->function_body('save')
        );
    }

    /**
     * The client writes the widths preference the server declares, within the
     * server's bounds and the column's length, so core's REST route never
     * refuses one of its writes ({@see bulkedit_widths::clean_preference()}).
     *
     * Changes that must make it fail: another name or bound on either side;
     * an encoder that lets a value past the column's length.
     *
     * @return void
     */
    public function test_the_widths_preference_matches_the_server(): void {
        $source = $this->source();
        $this->assertStringContainsString("const WIDTHS_PREFERENCE = '" . bulkedit_widths::PREFERENCE . "';", $source);
        $this->assertStringContainsString('const WIDTH_MIN = ' . bulkedit_widths::MIN . ';', $source);
        $this->assertStringContainsString('const WIDTH_MAX = ' . bulkedit_widths::MAX . ';', $source);
        $this->assertStringContainsString('const PREFERENCE_MAX = ' . bulkedit_columns::MAX_LENGTH . ';', $source);
        $encode = $this->function_body('encodeWidths');
        $this->assertStringContainsString("[...state.widths].map(([key, width]) => key + ':' + width)", $encode);
        $this->assertMatchesRegularExpression(
            "/while \\(entries\\.join\\(','\\)\\.length > PREFERENCE_MAX\\) \\{\\s*entries\\.pop\\(\\);/",
            $encode
        );
        $this->assertStringContainsString(
            'setUserPreference(WIDTHS_PREFERENCE, encodeWidths())',
            $this->function_body('saveWidths')
        );
    }

    /**
     * Every width the client sets is held to the column's own minimum, the
     * global bounds, and a whole number, so it is one the clean callback keeps;
     * a width equal to the column's default is dropped, never stored. A drag,
     * the keys and a double click all go through that one rule.
     *
     * Changes that must make it fail: dropping the clamp or the rounding;
     * storing a default width; a door that writes the map itself.
     *
     * @return void
     */
    public function test_a_width_is_held_to_its_bounds_and_a_default_is_not_stored(): void {
        $set = $this->function_body('setWidth');
        $this->assertStringContainsString(
            'const held = Math.min(Math.max(Math.round(width), size.min, WIDTH_MIN), WIDTH_MAX);',
            $set
        );
        $this->assertMatchesRegularExpression(
            '/if \\(held === size\\.default\\) \\{\\s*state\\.widths\\.delete\\(key\\);'
                . '\\s*\\} else \\{\\s*state\\.widths\\.set\\(key, held\\);/',
            $set
        );
        foreach (['onResizeDown', 'onResizeKey', 'onResizeDoubleClick'] as $door) {
            $body = $this->function_body($door);
            $this->assertStringContainsString('setWidth(key, ', $body, $door);
            $this->assertStringNotContainsString('state.widths.set(', $body, $door);
        }
        // The only other writer of the map reads the shell, where a width equal to the default is not the user's.
        $this->assertSame(2, substr_count($this->source(), 'state.widths.set('));
        $this->assertStringContainsString(
            'if (size.min !== undefined && size.width !== size.default) {',
            $this->function_body('readWidths')
        );
    }

    /**
     * A drag stores once, when it ends with a change; the keys store once they
     * rest; a handle press never reaches the heading's sort button.
     *
     * Changes that must make it fail: a save on every move or every key; a
     * press on the handle that propagates.
     *
     * @return void
     */
    public function test_a_resize_is_stored_once_and_never_sorts(): void {
        $down = $this->function_body('onResizeDown');
        $this->assertStringContainsString('event.stopPropagation();', $down);
        $this->assertStringContainsString('handle.setPointerCapture(event.pointerId);', $down);
        $this->assertMatchesRegularExpression('/const move = \\(moved\\) => \\{\\s*setWidth\\([^;]*;\\s*\\};/', $down);
        $this->assertMatchesRegularExpression('/if \\(widthOf\\(key\\) !== startwidth\\) \\{\\s*saveWidths\\(0\\);/', $down);
        $this->assertStringContainsString('saveWidths(WIDTH_SAVE_DELAY);', $this->function_body('onResizeKey'));
        $this->assertStringContainsString('clearTimeout(state.widthtimer);', $this->function_body('saveWidths'));
        $this->assertMatchesRegularExpression(
            '/if \\(event\\.target\\.closest\\(SELECTORS\\.RESIZE\\)\\) \\{\\s*event\\.stopPropagation\\(\\);/',
            $this->source()
        );
        $this->assertStringContainsString('onResetWidths: resetWidths,', $this->function_body('BAR_CALLBACKS'));
        $this->assertStringContainsString('sizeGrid();', $this->function_body('drawColumns'));
    }

    /**
     * Every resizable heading carries one handle, a focusable vertical
     * separator hidden until the client sizes the grid, and the row action's
     * heading carries none.
     *
     * Changes that must make it fail: a handle shown without JavaScript; a
     * handle out of the tab order or without its role; a handle on the row action.
     *
     * @return void
     */
    public function test_each_resizable_heading_carries_a_handle(): void {
        $template = file_get_contents(dirname(__DIR__, 2) . '/templates/bulkedit.mustache');
        $this->assertSame(4, preg_match_all('/<span class="local-groupdist-resize"[^>]*>/', $template, $handles));
        foreach ($handles[0] as $handle) {
            $this->assertStringContainsString('role="separator"', $handle);
            $this->assertStringContainsString('tabindex="0"', $handle);
            $this->assertStringContainsString('aria-orientation="vertical"', $handle);
            $this->assertMatchesRegularExpression('/aria-label="\\{\\{\\w+\\}\\}"/', $handle);
            $this->assertMatchesRegularExpression('/ hidden>$/', $handle);
        }
        $this->assertSame(1, preg_match('/<th scope="col" data-colkey="actions">.*?<\\/th>/s', $template, $actions));
        $this->assertStringNotContainsString('local-groupdist-resize', $actions[0]);
        // The headings sit in one row: the four handles are in group, ID number, Members and the loop.
        $this->assertSame(1, preg_match('/\\{\\{#headings\\}\\}.*?\\{\\{\\/headings\\}\\}/s', $template, $loop));
        $this->assertStringContainsString('aria-label="{{resizelabel}}"', $loop[0]);
    }

    /**
     * The lock popover opened from the settings modal moves into the modal's
     * root (D181: core's dialog sits above it and traps the focus there), and
     * every close puts it back into the page, so a modal that closes never
     * takes it along. The modal wires its locks once its form arrives, closes
     * the popover when it is hidden, and Escape in the popover stops there.
     *
     * Changes that must make it fail: leave the popover in the page; skip the move back on close;
     * let Escape reach the modal; drop the modal's wiring or its hidden handler.
     *
     * @return void
     */
    public function test_the_lock_popover_moves_into_a_dialog_and_back(): void {
        $open = $this->function_body('openLockPopover');
        $this->assertStringContainsString("const host = lock.closest('.modal') || state.popoverhome;", $open);
        $this->assertMatchesRegularExpression('/if \(popover\.parentElement !== host\) \{\s*host\.append\(popover\);/', $open);
        $this->assertStringContainsString('const facts = lockFacts(lock);', $open);
        $this->assertMatchesRegularExpression(
            '/popover\.hidden = true;\s*if \(popover\.parentElement !== state\.popoverhome\) \{\s*'
                . 'state\.popoverhome\.append\(popover\);/',
            $this->function_body('closeLockPopover')
        );
        $this->assertMatchesRegularExpression(
            "/if \(event\.key === 'Escape'\) \{\s*event\.preventDefault\(\);\s*(\/\/[^\n]*\n\s*)?event\.stopPropagation\(\);/",
            $this->function_body('onLockPopoverKey')
        );
        $watch = $this->function_body('watchModalLocks');
        $this->assertStringContainsString('root.on(ModalEvents.hidden, () => closeLockPopover(false));', $watch);
        $this->assertMatchesRegularExpression("/addEventListener\('keydown', \(event\) => \{.*?\}, true\);/s", $watch);
        $this->assertMatchesRegularExpression(
            "/event\.key === 'Escape' && state\.lock\) \{.*?event\.preventDefault\(\);\s*event\.stopPropagation\(\);"
                . "\s*closeLockPopover\(true\);.*?\}, true\);/s",
            $watch
        );
        $this->assertStringContainsString(
            'modal.addEventListener(modal.events.LOADED, () => watchModalLocks(modal.modal.getRoot()));',
            $this->function_body('openSettings')
        );
    }

    /**
     * What is in force changes the bar at once and the table from its first page: the bar draws what it is given, so a
     * press it is not told of would spring back.
     *
     * Changes that must make it fail: draw the table without telling the bar; keep the page of the longer list; a
     * press that puts filters in force by another way; an edit the bar's "Changes" counts do not follow.
     *
     * @return void
     */
    public function test_what_is_in_force_reaches_the_bar_before_the_table(): void {
        $this->assertMatchesRegularExpression(
            '/state\.page = 0;\s*state\.total = .*?;\s*drawBar\(\);\s*return render\(\);/s',
            $this->function_body('applyView')
        );
        $this->assertMatchesRegularExpression(
            '/state\.filters = filters;\s*return applyView\(\);/',
            $this->function_body('setFilters')
        );
        $this->assertStringContainsString('drawBar();', $this->function_body('onCellEdit'));
        // Nothing but setFilters() writes the filters.
        $this->assertSame(1, preg_match_all('/state\.filters = /', $this->source()));
    }

    /**
     * The table is filtered by the bar's own rule, the one its counts are made with, and by nothing while the bar has
     * not arrived; its counts are of the scope's rows, never zeros for a scope still loading.
     *
     * Changes that must make it fail: a table that ignores the filters; a page that breaks without the bar's module;
     * zeros counted over rows that are not there yet.
     *
     * @return void
     */
    public function test_the_table_and_the_counts_ask_one_rule(): void {
        $this->assertStringContainsString(
            '!state.barmodule || state.barmodule.keeps(row, state.filters, facts)',
            $this->function_body('filtered')
        );
        $draw = $this->function_body('drawBar');
        $this->assertStringContainsString('const loaded = state.barmodule && state.scopes[state.scope];', $draw);
        $this->assertStringContainsString(
            'facets: loaded ? state.barmodule.counted(facets, searched(), state.filters, editFacts()) : facets,',
            $draw
        );
    }

    /**
     * Rows drawn as cards show every field, so the bar offers no columns at the width the stylesheet makes them cards.
     *
     * Changes that must make it fail: a menu that changes nothing on a phone; a width of its own in either file.
     *
     * @return void
     */
    public function test_cards_offer_no_columns(): void {
        $this->assertSame(1, preg_match("/^const CARDS = '(.*)';$/m", $this->source(), $match));
        $this->assertStringContainsString(
            '@media ' . $match[1] . " {\n    .local-groupdist-bulkedit .local-groupdist-legend {",
            file_get_contents(dirname(__DIR__, 2) . '/styles.css')
        );
        $this->assertMatchesRegularExpression(
            '/if \(window\.matchMedia\(CARDS\)\.matches\) \{\s*state\.bar\.update\(\{columns: null\}\);\s*return;/',
            $this->function_body('drawColumnMenu')
        );
        $this->assertStringContainsString("window.matchMedia(CARDS).addEventListener('change', drawColumnMenu);", $this->source());
    }

    /**
     * The bar's module arrives on its own: one that does not costs the bar and never the table, and what changed
     * meanwhile is in the bar's first drawing.
     *
     * Changes that must make it fail: a failure left to reject; a bar drawn from the data the page was served with.
     *
     * @return void
     */
    public function test_a_bar_that_cannot_be_fetched_costs_the_bar_alone(): void {
        $source = file_get_contents(dirname(__DIR__, 2) . '/amd/src/bulkedit_bar.js');
        $this->assertMatchesRegularExpression('/\.catch\(\(\) => \{\s*element\.hidden = true;\s*return null;\s*\}\)/', $source);
        $this->assertStringContainsString('element.setAttribute(PROPS, JSON.stringify(current));', $source);
        $this->assertMatchesRegularExpression('/update: \(changed\) => \{\s*current = \{\.\.\.current, \.\.\.changed\};/', $source);
    }

    /**
     * A scope whose rows do not arrive is left again: the control, the page and
     * the table go back to the scope that is loaded, unless another press came
     * in the meantime, and the failure is still reported.
     *
     * Changes that must make it fail: marking the new scope before its rows
     * arrive without undoing it; undoing over a later press; swallowing the error.
     *
     * @return void
     */
    public function test_a_scope_that_fails_to_load_is_left_again(): void {
        $body = $this->function_body('setScope');
        $this->assertStringContainsString('const press = ++state.scopepress;', $body);
        $this->assertMatchesRegularExpression(
            '/await loadScope\(scope\);.*?\} catch \(error\) \{\s*if \(press === state\.scopepress\) \{\s*'
                . 'Object\.assign\(state, before, \{loadfailed: !state\.scopes\[before\.scope\]\}\);'
                . '\s*await render\(\);\s*\}\s*throw error;/s',
            $body
        );
        // The bar's cell in force is the state's, told with the count at every drawing.
        $this->assertStringContainsString('scope: scope ? {...scope, value: state.scope} : null,', $this->function_body('drawBar'));
        $this->assertStringContainsString('drawBar();', $this->function_body('drawCounts'));
    }

    /**
     * Rows that fail to load on opening the page end in a sentence saying so
     * and a button that tries again, never in "Loading groups..." for good.
     *
     * Changes that must make it fail: leaving the loading note after a
     * failure; a failure no message reports; a button nothing listens to.
     *
     * @return void
     */
    public function test_a_failed_first_load_says_so_and_can_be_tried_again(): void {
        $load = $this->function_body('loadView');
        $this->assertMatchesRegularExpression(
            '/state\.loadfailed = false;.*?await loadScope\(scope\);.*?\} catch \(error\) \{.*?state\.loadfailed = true;'
                . '\s*await drawCounts\(0, 0, 0, true\);.*?throw error;/s',
            $load
        );
        $source = $this->source();
        $this->assertMatchesRegularExpression(
            '/try \{\s*await loadView\(\);\s*\} catch \(error\) \{\s*Notification\.exception\(error\);\s*\} finally \{/',
            $source
        );
        $this->assertMatchesRegularExpression("/case 'retryload':\s*track\('retryload', retryLoad\)/", $source);
        $counts = $this->function_body('drawCounts');
        $this->assertStringContainsString("'loadingfailed'", $counts);
        $this->assertStringContainsString('region.querySelector(SELECTORS.RETRYLOAD).hidden = !failed;', $counts);
        $this->assertStringContainsString(
            'data-action="retryload" hidden>',
            file_get_contents(dirname(__DIR__, 2) . '/templates/bulkedit.mustache')
        );
    }

    /**
     * The number of selected rows is announced from a status outside the dock:
     * a live region inside it is hidden while the first row is picked, and what
     * changes in a hidden region is never read out.
     *
     * Changes that must make it fail: the count announced from inside the
     * dock; no status in the page before the first selection; a status left
     * with the old number when the selection is emptied.
     *
     * @return void
     */
    public function test_the_first_selection_is_announced(): void {
        $template = file_get_contents(dirname(__DIR__, 2) . '/templates/bulkedit.mustache');
        $status = strpos($template, '<span class="visually-hidden" role="status" data-region="selectionstatus"></span>');
        $this->assertNotFalse($status);
        $this->assertLessThan(strpos($template, 'data-region="dock" hidden'), $status);
        $this->assertStringContainsString('data-region="dockcount"></span>', $template);

        $draw = $this->function_body('drawSelection');
        $this->assertMatchesRegularExpression('/if \(count === 0\) \{\s*status\.textContent = \x27\x27;/', $draw);
        $this->assertMatchesRegularExpression('/status\.textContent = text;/', $draw);
    }

    /**
     * The module the browser is served was built from the committed source.
     *
     * Moodle serves amd/build, never amd/src, so a source fix that was never
     * rebuilt reaches nobody, and every test above would still pass.
     *
     * @return void
     */
    public function test_the_built_module_is_the_committed_source(): void {
        $map = json_decode(file_get_contents(dirname(__DIR__, 2) . '/amd/build/bulkedit.min.js.map'), true);

        $this->assertSame(['../src/bulkedit.js'], $map['sources']);
        $this->assertSame($this->source(), $map['sourcesContent'][0]);
    }
}
