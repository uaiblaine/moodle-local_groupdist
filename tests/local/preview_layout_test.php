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
 * What must not be cut on screen: a member's name in the preview, and a sticky footer's buttons.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class preview_layout_test extends \advanced_testcase {
    /**
     * The declarations of one rule of styles.css, outside or inside a media query.
     *
     * @param string $selector The selector list as written, its lines joined with a space.
     * @param string $media The media condition, or '' for a top-level rule.
     * @return array Property => value.
     */
    private function declarations(string $selector, string $media = ''): array {
        $css = preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 2) . '/styles.css'));
        if ($media !== '') {
            $found = preg_match_all('~@media ' . preg_quote($media, '~') . ' \{\n(.*?)\n\}\n~s', $css, $blocks);
            $this->assertGreaterThan(0, $found, "No block for {$media}");
            $css = preg_replace('~^    ~m', '', implode("\n", $blocks[1]));
        }
        // Not the last line of another rule's selector list.
        $pattern = '~(?<!,\n)^' . str_replace(' ', '\s+', preg_quote($selector, '~')) . ' \{\n(.*?)\n\}~ms';
        $this->assertSame(1, preg_match($pattern, $css, $match), "One rule for {$selector}");
        preg_match_all('~^\s*([a-z-]+): ([^;]+);$~m', $match[1], $pairs);
        return array_combine($pairs[1], $pairs[2]);
    }

    /**
     * A member's name is written whole beside any badges: nothing truncates
     * it, the badges are in the same wrapping line and go below it, and a name
     * or a value wider than the column breaks.
     *
     * Changes that must make it fail: truncating the name; a line that does
     * not wrap; a badge that keeps its text on one line.
     *
     * @return void
     */
    public function test_a_members_name_is_never_cut(): void {
        global $OUTPUT;
        $html = $OUTPUT->render_from_template('local_groupdist/preview_groups', ['groups' => [[
            'id' => 1, 'name' => 'Group 01', 'hasseats' => false, 'newmemberslabel' => '1 new members',
            'members' => [[
                'fullname' => 'Ana Souza', 'isnew' => true, 'enrolstart' => 'starts 01/09/26',
                'affinities' => [['value' => 'Cohort: Managers', 'apart' => false]],
            ]],
        ]]]);
        $this->assertStringNotContainsString('text-truncate', $html);
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR);
        $xpath = new \DOMXPath($dom);
        $line = '//li/span[contains(@class, "flex-wrap") and contains(@class, "local-groupdist-member")]';
        $this->assertSame('Ana Souza', $xpath->evaluate('string(' . $line . '/span[@class="local-groupdist-membername"])'));
        $this->assertSame(3, $xpath->query($line . '/span[contains(@class, "badge")]')->length);

        $this->assertSame('0', $this->declarations('.local-groupdist-members .local-groupdist-member')['min-width']);
        $rule = $this->declarations('.local-groupdist-member .local-groupdist-membername, .local-groupdist-member .badge');
        $this->assertSame(['max-width' => '100%', 'overflow-wrap' => 'anywhere'], $rule);
        $this->assertSame('normal', $this->declarations('.local-groupdist-member .badge')['white-space']);
    }

    /**
     * The preview's footer stays on the one line core's fixed height leaves
     * it: its buttons never wrap, a narrow screen gets a short label for each,
     * and what still does not fit scrolls. The full label is the accessible
     * name at every width.
     *
     * Changes that must make it fail: a row that wraps; a button without a
     * short label, or named by it alone; a row that does not scroll.
     *
     * @return void
     */
    public function test_the_footers_buttons_stay_on_one_line(): void {
        global $OUTPUT;
        $html = $OUTPUT->render_from_template('local_groupdist/footer_actions', [
            'applyurl' => '#', 'backurl' => '#', 'cancelurl' => '#', 'sesskey' => 'x', 'canreshuffle' => true, 'fields' => [],
        ]);
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR);
        $xpath = new \DOMXPath($dom);
        $row = $xpath->query('//div[contains(@class, "local-groupdist-footeractions")]')->item(0);
        $this->assertStringContainsString('flex-nowrap', $row->getAttribute('class'));

        $labels = ['applydistribution' => 'applyshort', 'reshuffle' => 'reshuffleshort', 'backadjust' => 'backadjustshort'];
        $buttons = $xpath->query('.//button', $row);
        $this->assertSame(count($labels), $buttons->length);
        foreach (array_keys($labels) as $i => $key) {
            $button = $buttons->item($i);
            $full = get_string($key, 'local_groupdist');
            $this->assertSame($full, $button->getAttribute('aria-label'));
            $this->assertSame($full, $xpath->evaluate('string(span[@class="d-none d-md-inline"])', $button));
            $this->assertSame(
                get_string($labels[$key], 'local_groupdist'),
                $xpath->evaluate('string(span[@class="d-md-none"])', $button)
            );
        }

        // The bulk edit page's footer is the same row.
        $this->assertStringContainsString(
            '<div class="' . $row->getAttribute('class') . '">',
            $OUTPUT->render_from_template('local_groupdist/bulkedit_footer', ['returnurl' => '#'])
        );

        $this->assertSame('auto', $this->declarations('.local-groupdist-footeractions')['overflow-x']);
        $this->assertSame('nowrap', $this->declarations('.local-groupdist-footeractions .btn')['white-space']);
        $narrow = $this->declarations('.local-groupdist-footeractions .btn', '(max-width: 575.98px)');
        $this->assertSame('0.5rem', $narrow['padding-left']);
        $this->assertSame('0.5rem', $narrow['padding-right']);
    }

    /**
     * A rule's chip wraps: the sentence of a suited rule is longer than a phone is wide.
     */
    public function test_a_rule_chip_wraps(): void {
        $selectors = '.local-groupdist-recap .badge, .local-groupdist-rulechips > .badge';
        $this->assertSame('normal', $this->declarations($selectors)['white-space']);
        foreach (['preview' => 'local-groupdist-recap', 'audit_detail' => 'local-groupdist-rulechips'] as $template => $class) {
            $markup = file_get_contents(__DIR__ . "/../../templates/{$template}.mustache");
            $this->assertStringContainsString($class, $markup);
        }
    }
}
