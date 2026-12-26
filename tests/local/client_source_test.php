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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Rules of the rule builder's, the preview's and the distribution log's scripts.
 *
 * Each script draws answers it waited for: a slower answer to an earlier
 * request must never be drawn over a later one, and a redraw must not drop the
 * keyboard's place. That is browser behaviour PHPUnit cannot run, so this reads
 * the sources for the parts of the rule, and the build maps for proof that the
 * served modules are those sources.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class client_source_test extends \basic_testcase {
    /**
     * A module's source.
     *
     * @param string $module The module name.
     * @return string The source text.
     */
    private function source(string $module): string {
        return file_get_contents(dirname(__DIR__, 2) . '/amd/src/' . $module . '.js');
    }

    /**
     * The body of one top-level `const name = (...) => {...};` function.
     *
     * @param string $module The module name.
     * @param string $name The function name.
     * @return string The text from the declaration to the closing line.
     */
    private function function_body(string $module, string $name): string {
        $this->assertSame(
            1,
            preg_match('/^(?:export )?const ' . preg_quote($name, '/') . ' = .*?^};$/ms', $this->source($module), $match),
            "function {$name} not found in amd/src/{$module}.js"
        );
        return $match[0];
    }

    /**
     * Every await of a function is followed by a check that its request is
     * still the latest, before anything else is drawn or stored.
     *
     * @param string $body The function's text, from the request number's assignment on.
     * @param string $check The check, as written in the source.
     * @param int $awaits How many awaits the text has.
     * @return void
     */
    private function assert_each_await_is_checked(string $body, string $check, int $awaits): void {
        $this->assertSame($awaits, preg_match_all('/\bawait\b/', $body));
        $parts = array_slice(preg_split('/\bawait\b/', $body), 1);
        foreach ($parts as $i => $part) {
            // The statement the await ends in, then the check with nothing in between.
            $this->assertMatchesRegularExpression(
                '/^[^;]*;\s*if \(' . preg_quote($check, '/') . '\) \{\s*return;/',
                $part,
                'await number ' . ($i + 1)
            );
        }
    }

    /**
     * The preview draws the plan of the last shuffle only: an answer that was
     * on its way when "Shuffle again" was pressed changes nothing, the
     * fingerprint the apply form posts and the error included.
     *
     * Changes that must make it fail: not raising the number on a shuffle;
     * dropping the check after any await of the load.
     *
     * @return void
     */
    public function test_the_preview_drops_an_answer_of_an_earlier_shuffle(): void {
        $this->assertStringContainsString('state.load++;', $this->function_body('preview', 'reshuffle'));

        $load = $this->function_body('preview', 'loadPage');
        $this->assertStringContainsString('const load = state.load;', $load);
        $this->assertMatchesRegularExpression('/catch \(error\) \{\s*if \(load !== state\.load\) \{\s*return;/', $load);
        $this->assert_each_await_is_checked(
            substr($load, 0, strpos($load, '} catch (error)')),
            'load !== state.load',
            substr_count(substr($load, 0, strpos($load, '} catch (error)')), 'await ')
        );
        $this->assert_each_await_is_checked($this->function_body('preview', 'renderHeader'), 'load !== state.load', 2);
    }

    /**
     * The distribution log answers the last search asked: a search typed while
     * another is loading is sent, the slower answer is dropped, and the address
     * and "Show more" use the text the sections were drawn for, not the one
     * being typed.
     *
     * Changes that must make it fail: ignoring a search while another loads;
     * dropping the check; reading the boxes again for the address or for
     * "Show more"; clearing the busy state for a superseded answer.
     *
     * @return void
     */
    public function test_the_log_answers_the_last_search(): void {
        $source = $this->source('audit');
        $this->assertStringNotContainsString('busy:', $source);
        $load = $this->function_body('audit', 'loadSections');
        $this->assertMatchesRegularExpression(
            '/window\.clearTimeout\(state\.timer\);\s*const request = \+\+state\.request;\s*const query = queries\(root\);/',
            $load
        );
        $this->assertSame(1, substr_count($load, 'queries(root)'));
        $this->assertMatchesRegularExpression(
            '/if \(request !== state\.request\) \{\s*return;\s*\}(?:(?!await).)*state\.query = query;'
                . '(?:(?!await).)*stateUrl\(query, page\)/s',
            $load
        );
        $this->assertMatchesRegularExpression('/if \(request === state\.request\) \{\s*Notification\.exception/', $load);
        $this->assertMatchesRegularExpression('/if \(request === state\.request\) \{\s*region\.removeAttribute/', $load);

        $members = $this->function_body('audit', 'loadMembers');
        $this->assertStringContainsString('userquery: state.query.userquery,', $members);
        $this->assertStringNotContainsString('queries(root)', $members);
        $this->assertMatchesRegularExpression('/if \(!section\.isConnected\) \{\s*return;/', $members);
    }

    /**
     * The "Show more" of a group is a link whose address reloads the page. A
     * second press while the first is being answered is stopped before the
     * script looks at whether the link is busy, or the browser follows it.
     *
     * @return void
     */
    public function test_a_second_press_of_show_more_follows_no_link(): void {
        $this->assertSame(
            1,
            preg_match('/closest\(SELECTORS\.LOADMEMBERS\);.*?loadMembers\(/s', $this->function_body('audit', 'init'), $match)
        );
        $busy = strpos($match[0], "contains('disabled')");
        $this->assertNotFalse($busy);
        $this->assertStringContainsString('event.preventDefault();', substr($match[0], 0, $busy));
    }

    /**
     * A page link belongs to the search on screen: when the boxes already hold
     * another one, the first page of that search is asked for, since the page
     * the link names may not exist in it.
     *
     * @return void
     */
    public function test_a_page_link_of_another_search_opens_its_first_page(): void {
        $this->assertStringContainsString(
            'loadSections(root, answered(queries(root)) ? pageOf(link) : 0, true);',
            $this->function_body('audit', 'init')
        );
        $answered = $this->function_body('audit', 'answered');
        $this->assertStringContainsString('query.userquery === state.query.userquery', $answered);
        $this->assertStringContainsString('query.groupquery === state.query.groupquery', $answered);
    }

    /**
     * A page of groups that fails to load can be asked for again: nothing
     * the load waits for is outside the catch that frees the buttons, and the
     * offset moves only once the cards are on the page.
     *
     * Changes that must make it fail: rendering the skeleton before the try;
     * moving the offset before the cards are drawn; waiting for anything
     * between the cards and the end.
     *
     * @return void
     */
    public function test_a_page_of_groups_that_fails_can_be_asked_again(): void {
        $load = $this->function_body('preview', 'loadPage');
        [$before, $try] = explode('try {', $load, 2);
        $this->assertStringNotContainsString('await', $before);
        $this->assertStringContainsString('local_groupdist/preview_skeleton', $try);
        $this->assertMatchesRegularExpression(
            '/Templates\.appendNodeContents\(groupsregion, html, js\);(?:(?!await).)*state\.offset = shown;'
                . '(?:(?!await).)*\} catch/s',
            $try
        );
        $this->assertSame(1, preg_match_all('/state\.offset \+?=[^=]/', $load), 'The offset moves in one place');
    }

    /**
     * Pressing "Shuffle again" or "Show more groups" keeps the keyboard's
     * place: a working button is marked, never disabled, since a browser takes
     * the focus from a disabled one; and when the last page takes the button
     * away, the first group it brought gets the focus if the button had it.
     *
     * Changes that must make it fail: disabling either button while it works;
     * running the action again while it is marked; hiding the button before
     * asking for the focus; moving a focus that is elsewhere by then.
     *
     * @return void
     */
    public function test_a_press_in_the_preview_keeps_the_keyboards_place(): void {
        $busy = $this->function_body('preview', 'setBusy');
        $this->assertStringNotContainsString('.disabled', $busy);
        $this->assertStringContainsString("button.setAttribute('aria-disabled', 'true');", $busy);
        $this->assertStringContainsString("button.removeAttribute('aria-disabled');", $busy);
        $this->assertMatchesRegularExpression(
            '/if \(button\.hasAttribute\(\x27aria-disabled\x27\)\) \{\s*return;\s*\}.*?button\.focus\(\);\s*action\(\);/s',
            $this->function_body('preview', 'onPress')
        );
        $init = $this->function_body('preview', 'init');
        $this->assertStringContainsString('onPress(root.querySelector(SELECTORS.LOADMORE), () => loadPage(root));', $init);
        $this->assertStringContainsString('onPress(shuffle, () => reshuffle(root, shuffle));', $init);

        $reshuffle = $this->function_body('preview', 'reshuffle');
        $this->assertStringNotContainsString('button.disabled', $reshuffle);
        $this->assertMatchesRegularExpression(
            '/setBusy\(button, true\);.*await loadPage\(root\);\s*setBusy\(button, false\);/s',
            $reshuffle
        );
        $load = $this->function_body('preview', 'loadPage');
        $this->assertStringNotContainsString('loadmore.disabled', $load);
        $this->assertSame(1, substr_count($load, 'setBusy(loadmore, true);'));
        // Freed after a page and after a failure.
        $this->assertStringContainsString(
            'settleLoadMore(loadmore, exhausted, groupsregion.querySelectorAll(SELECTORS.GROUPNAME)[drawn]);',
            $load
        );
        $this->assertMatchesRegularExpression('/catch \(error\).*setBusy\(loadmore, false\);/s', $load);
        $this->assertMatchesRegularExpression(
            '/if \(exhausted && next && document\.activeElement === loadmore\) \{\s*next\.focus\(\);\s*\}'
                . '\s*loadmore\.hidden = exhausted;\s*setBusy\(loadmore, false\);/',
            $this->function_body('preview', 'settleLoadMore')
        );
        $this->assertStringContainsString("GROUPNAME: '[data-region=\"groupname\"]'", $this->source('preview'));
        $this->assert_takes_the_focus('preview_groups', 'h3', 'groupname');
    }

    /**
     * A page link of the log, and the "show more" that brings a group's last
     * members, are taken away by their own answer: the keyboard that was on
     * them goes to the first group, or the first member, the answer brought,
     * and one that is elsewhere by then is left there.
     *
     * Changes that must make it fail: asking for the focus after the swap,
     * when the page's body already has it; focusing without asking; a target
     * that cannot take the focus.
     *
     * @return void
     */
    public function test_a_page_of_the_log_keeps_the_keyboards_place(): void {
        $load = $this->function_body('audit', 'loadSections');
        $this->assertMatchesRegularExpression(
            '/const removed = \[region, pagingbar\]\.some\(\(part\) => part\.contains\(document\.activeElement\)\);'
                . '(?:(?!await).)*replaceNodeContents\(region, html, js\);\s*pagingbar\.innerHTML = data\.pagingbar;'
                . '(?:(?!await).)*if \(removed\) \{\s*'
                . '\(region\.querySelector\(SELECTORS\.SECTIONNAME\) \|\| empty\)\.focus\(\);\s*\}/s',
            $load
        );
        $this->assertSame(1, substr_count($load, '.focus()'));

        $members = $this->function_body('audit', 'loadMembers');
        $this->assertMatchesRegularExpression(
            '/if \(next && document\.activeElement === link\) \{\s*next\.focus\(\);\s*\}'
                . '\s*section\.querySelector\(SELECTORS\.SECTIONMORE\)\.remove\(\);/',
            $members
        );
        // Safari follows a link without focusing it, which would leave nothing to tell.
        $this->assertSame(2, substr_count($this->function_body('audit', 'init'), 'link.focus();'));

        $this->assert_takes_the_focus('audit_sections', 'h3', 'sectionname');
        $this->assert_takes_the_focus('audit_members', 'li', 'member');
        $this->assert_takes_the_focus('audit_detail', 'div', 'empty');
    }

    /**
     * A template's element of a region can be given the focus by a script and
     * is no Tab stop.
     *
     * @param string $template The template name.
     * @param string $tag The element.
     * @param string $region Its data-region.
     * @return void
     */
    private function assert_takes_the_focus(string $template, string $tag, string $region): void {
        $this->assertMatchesRegularExpression(
            '/<' . $tag . ' (?=[^>]*data-region="' . $region . '")[^>]*tabindex="-1"/',
            file_get_contents(dirname(__DIR__, 2) . '/templates/' . $template . '.mustache')
        );
    }

    /**
     * The log's counter, drawn again by the script, words a page as the page
     * itself does ({@see \local_groupdist\output\audit_detail}): the positions
     * it holds, or the plain count when it holds everything or nothing.
     *
     * @return void
     */
    public function test_the_log_counter_names_the_groups_of_the_page(): void {
        $this->assertStringContainsString(
            'const counter = await counterLabel(data);',
            $this->function_body('audit', 'loadSections')
        );
        $label = $this->function_body('audit', 'counterLabel');
        $this->assertStringContainsString('const count = data.sections.length;', $label);
        $this->assertMatchesRegularExpression(
            '/if \(count === 0 \|\| count === total\) \{\s*return getString\(\x27auditcountergroups\x27, \x27local_groupdist\x27, '
                . '\{shown: count, total, members\}\);/',
            $label
        );
        $this->assertMatchesRegularExpression(
            '/getString\(\x27auditcountergroupsrange\x27, \x27local_groupdist\x27, \{\s*'
                . 'from: data\.shown - count \+ 1,\s*to: data\.shown,\s*total,\s*members,/',
            $label
        );
    }

    /**
     * Every redraw of the rule builder puts the keyboard back: on the control
     * it was on, or where the action says; a redraw that a later one overtook
     * draws nothing, so the focus is not moved twice.
     *
     * Changes that must make it fail: redrawing without placing the focus;
     * reading the focus after the rows are gone; moving a focus that left the
     * builder; an action that says no place to go.
     *
     * @return void
     */
    public function test_a_redraw_of_the_rules_keeps_the_keyboards_place(): void {
        $render = $this->function_body('rules', 'render');
        $this->assertMatchesRegularExpression('/if \(number !== state\.renders\) \{\s*pending\.resolve\(\);\s*return;/', $render);
        $this->assertMatchesRegularExpression(
            '/const target = focusTarget\(rows\);.*?rows\.textContent = \x27\x27;.*?\.disabled = .*?placeFocus\(rows, target\);/s',
            $render
        );
        $target = $this->function_body('rules', 'focusTarget');
        $this->assertStringContainsString('active === document.body', $target);
        $this->assertStringContainsString('rows.contains(active)', $target);

        $source = $this->source('rules');
        $wire = $this->function_body('rules', 'wireRow');
        $this->assertStringContainsString("move(index, index - 1, ['moveup', 'movedown'])", $wire);
        $this->assertStringContainsString("move(index, index + 1, ['movedown', 'moveup'])", $wire);
        $this->assertStringContainsString("actions: ['delete']", $wire);
        $this->assertStringContainsString("actions: ['sourcesearch']", $wire);
        $this->assertStringContainsString("actions: ['clearsource']", $this->function_body('rules', 'searchSources'));
        $this->assertStringContainsString("actions: ['kind']", $this->function_body('rules', 'init'));
        $this->assertStringContainsString("[...target.actions, 'kind']", $source);
    }

    /**
     * The source search shows the answer to the last text typed, and an answer
     * that arrives after the list was closed does not open it again.
     *
     * Changes that must make it fail: dropping the check after either await;
     * closing the list without raising the number or stopping the timer.
     *
     * @return void
     */
    public function test_the_source_search_drops_a_superseded_answer(): void {
        $search = $this->function_body('rules', 'searchSources');
        $this->assertStringContainsString('const request = ++state.searchrequest;', $search);
        $this->assertSame(2, preg_match_all('/if \(request !== state\.searchrequest\) \{\s*return;/', $search));
        $this->assertMatchesRegularExpression(
            '/if \(request === state\.searchrequest\) \{\s*Notification\.exception/',
            $search
        );
        $this->assertDoesNotMatchRegularExpression('/results\.textContent = \x27\x27;.*\bawait\b/s', $search);
        $close = $this->function_body('rules', 'closeResults');
        $this->assertStringContainsString('state.searchrequest++;', $close);
        $this->assertStringContainsString('window.clearTimeout(state.searchtimer);', $close);
    }

    /**
     * The line about the addresses is the answer to what the form says now: a
     * slower answer to earlier filters is dropped, and so is a drawing that a
     * later one overtook. Its button is marked while it works, never disabled,
     * and the figures take the focus it had.
     *
     * Changes that must make it fail: not raising the number when the question
     * changes; storing or drawing an answer without the check; disabling the
     * button; asking for the focus once the button is gone.
     */
    public function test_the_coverage_answers_the_present_choices(): void {
        $refresh = $this->function_body('rules', 'refreshCoverage');
        $this->assertStringContainsString('window.clearTimeout(state.coveragetimer);', $refresh);
        $this->assertStringContainsString('state.coveragerequest++;', $refresh);
        $this->assertStringContainsString('refreshCoverage();', $this->function_body('rules', 'render'));
        $this->assertMatchesRegularExpression('/FILTERS\.includes.*?refreshCoverage\(\);/s', $this->function_body('rules', 'init'));

        foreach (['loadCoverage', 'locate'] as $name) {
            $this->assertMatchesRegularExpression(
                '/\bawait Ajax\.call\([^;]*;\s*if \(request === state\.coveragerequest\) \{\s*state\.coverage = /',
                $this->function_body('rules', $name),
                $name
            );
        }
        $draw = $this->function_body('rules', 'drawCoverage');
        $this->assertMatchesRegularExpression(
            '/if \(draw !== state\.coveragedraws \|\| !region\) \{\s*return;\s*\}(?:(?!\bawait\b).)*'
                . 'const held = region\.contains\(document\.activeElement\);\s*region\.innerHTML = html;\s*'
                . 'if \(held\) \{\s*region\.focus\(\);/s',
            $draw
        );
        $locate = $this->function_body('rules', 'locate');
        $this->assertStringNotContainsString('button.disabled', $locate);
        $this->assertStringContainsString("button.setAttribute('aria-disabled', 'true');", $locate);
        $this->assert_takes_the_focus('rules_nearest', 'div', 'coverage');
    }

    /**
     * The suggestions are what they do: buttons in a named group the box
     * controls, with their number announced, and Escape on any of them closes
     * the list and returns to the box. A list box role promises arrow keys and
     * a selected option this list does not have.
     *
     * Changes that must make it fail: a list box or option role; a list
     * without a name, or one the box does not point at; a status inside the
     * list, which is hidden when nothing is found; Escape heard by the box alone.
     *
     * @return void
     */
    public function test_the_source_suggestions_are_buttons_in_a_named_group(): void {
        $row = file_get_contents(dirname(__DIR__, 2) . '/templates/rules_row.mustache');
        $this->assertStringNotContainsString('listbox', $row);
        $this->assertStringNotContainsString("'option')", $this->source('rules'));
        // One per searchable kind: cohorts and groups.
        $this->assertSame(2, preg_match_all(
            '/<span class="list-group [^>]*id="local-groupdist-ruleresults-\{\{index\}\}"\s*data-region="sourceresults"'
                . '\s*role="group" aria-label="\{\{resultslabel\}\}" hidden><\/span>'
                . '\s*<span class="visually-hidden" role="status" data-region="sourcestatus"><\/span>/',
            $row
        ));
        $this->assertSame(2, preg_match_all(
            '/<input type="text"[^>]*data-action="sourcesearch"[^>]*aria-controls="local-groupdist-ruleresults-\{\{index\}\}"/',
            $row
        ));
        $this->assertMatchesRegularExpression(
            '/closest\(SELECTORS\.SOURCEPICK\)\.addEventListener\(\x27keydown\x27.*?\x27Escape\x27'
                . '.*?closeResults\(\);\s*search\.focus\(\);/s',
            $this->function_body('rules', 'wireRow')
        );
    }

    /**
     * The modules read here.
     *
     * @return array Module name => [module name].
     */
    public static function modules_provider(): array {
        return ['rules' => ['rules'], 'preview' => ['preview'], 'audit' => ['audit']];
    }

    /**
     * The module the browser is served was built from the committed source.
     *
     * @param string $module The module name.
     * @return void
     */
    #[DataProvider('modules_provider')]
    public function test_the_built_module_is_the_committed_source(string $module): void {
        $map = json_decode(file_get_contents(dirname(__DIR__, 2) . '/amd/build/' . $module . '.min.js.map'), true);

        $this->assertSame(['../src/' . $module . '.js'], $map['sources']);
        $this->assertSame($this->source($module), $map['sourcesContent'][0]);
    }
}
