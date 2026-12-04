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
 * Pins the stylesheet rule that takes the underline off the plugin's link buttons.
 *
 * Test metadata stays in docblocks while 405 is supported (moodle-cs cannot see attributes there).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @coversNothing
 */
final class link_buttons_css_test extends \advanced_testcase {
    /** @var string The two ids every page's content sits under. */
    private const PAGE = '#page-wrapper #page';

    /**
     * What tells each kind of link button apart in the markup, and the selector of the list that covers it.
     *
     * @return array marker => selector.
     */
    private static function covered(): array {
        return [
            'data-action="clearfilters"' => self::PAGE . ' .local-groupdist-auditdetail .btn-link[data-action="clearfilters"]',
            'data-action="loadmembers"' => self::PAGE . ' .local-groupdist-auditsection .btn-link[data-action="loadmembers"]',
            'local-groupdist-sourceclear' => self::PAGE . ' .btn-link.local-groupdist-sourceclear',
        ];
    }

    /**
     * The rule at rest and its hover rule: the selectors of each and the body of each.
     *
     * @return array [rest selectors, rest body, hover selectors, hover body].
     */
    private function rules(): array {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/styles.css');
        $this->assertSame(
            1,
            preg_match(
                '~^(' . preg_quote(self::PAGE, '~') . ' \.local-groupdist-auditdetail '
                    . '\.btn-link\[data-action="clearfilters"\],\n[^{]*)\{\n(.*?)\n\}\n\n'
                    . '([^{]*:hover,\n[^{]*:focus)\s*\{\n(.*?)\n\}\n~ms',
                $css,
                $match
            ),
            'The link buttons\' rule and its hover rule are top-level rules of styles.css.'
        );
        return [
            array_map('trim', explode(",\n", trim($match[1]))),
            $match[2],
            array_map('trim', explode(",\n", trim($match[3]))),
            $match[4],
        ];
    }

    /**
     * Every .btn-link the plugin's templates and client code draw is one of the kinds the rule lists.
     *
     * @return void
     */
    public function test_every_link_button_the_plugin_draws_is_in_the_list(): void {
        [$selectors] = $this->rules();
        $root = dirname(__DIR__, 2);
        $found = 0;
        foreach (['templates', 'amd/src', 'js/esm/src', 'classes'] as $dir) {
            if (!is_dir($root . '/' . $dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir));
            foreach ($iterator as $file) {
                if (!$file->isFile() || !preg_match('~\.(mustache|tsx?|js|php)$~', $file->getFilename())) {
                    continue;
                }
                $path = $file->getPathname();
                foreach (file($path) as $number => $line) {
                    if (!preg_match('~(?:class(?:Name)?\s*[=:]\s*|classList\.add\()["\'][^"\']*\bbtn-link\b~', $line)) {
                        continue;
                    }
                    $found++;
                    $where = substr($path, strlen($root) + 1) . ':' . ($number + 1);
                    $kinds = array_filter(
                        self::covered(),
                        fn(string $marker): bool => str_contains($line, $marker),
                        ARRAY_FILTER_USE_KEY
                    );
                    // The marker may sit on the next line of a wrapped tag.
                    if (!$kinds) {
                        $next = implode('', array_slice(file($path), $number, 2));
                        $kinds = array_filter(
                            self::covered(),
                            fn(string $marker): bool => str_contains($next, $marker),
                            ARRAY_FILTER_USE_KEY
                        );
                    }
                    $this->assertCount(1, $kinds, "{$where} draws a btn-link the link buttons' rule does not list.");
                    $this->assertContains(reset($kinds), $selectors, "{$where}: its kind's selector is in the rule.");
                }
            }
        }
        $this->assertGreaterThanOrEqual(4, $found, 'Precondition: the scan finds the btn-links the plugin draws today.');
    }

    /**
     * The rule takes the underline off at rest and hovered and changes the ink on hover; every selector outweighs
     * core's dark-mode underline, read from core's stylesheet, and its :hover form outweighs Bootstrap's.
     *
     * @return void
     */
    public function test_the_rule_outweighs_core_and_bootstrap(): void {
        [$rest, $restbody, $hover, $hoverbody] = $this->rules();
        $this->assertSame("    text-decoration: none;", $restbody);
        $this->assertSame(
            "    color: var(--bs-link-hover-color, #0a58ca);\n    text-decoration: none;",
            $hoverbody
        );
        $this->assertStringNotContainsString('underline', $restbody . $hoverbody);
        $this->assertSame(array_map(fn($s) => $s . ':hover', $rest), array_values(array_filter(
            $hover,
            fn(string $s): bool => str_ends_with($s, ':hover')
        )), 'Each selector has its :hover form.');
        $this->assertCount(2 * count($rest), $hover, 'Each selector has its :hover and its :focus form.');

        $cores = $this->cores_dark_underline('#region-main');
        $bootstrap = self::specificity('.btn-link:hover');
        $this->assertSame([0, 2, 0], $bootstrap, 'Bootstrap\'s hover underline of a .btn-link.');
        $this->assertCount(3, $rest, 'Precondition: the three kinds of link button.');
        foreach ($rest as $selector) {
            $this->assertStringStartsWith(self::PAGE . ' ', $selector);
            $this->assertGreaterThan(0, self::specificity($selector) <=> $cores, "{$selector} outweighs core's underline.");
        }
        foreach ($hover as $selector) {
            $this->assertGreaterThan(0, self::specificity($selector) <=> $bootstrap, "{$selector} outweighs the hover.");
        }
    }

    /**
     * A selector's specificity as [ids, classes, elements]: an attribute and a pseudo-class count as a class, a :not()
     * counts as its argument, and the universal selector and the combinators count nothing.
     *
     * @param string $selector One complex selector, no list.
     * @return int[]
     */
    private static function specificity(string $selector): array {
        $total = [0, 0, 0];
        while (preg_match('~:not\(([^()]*)\)~', $selector, $not)) {
            $inner = self::specificity($not[1]);
            foreach ($inner as $i => $count) {
                $total[$i] += $count;
            }
            $selector = str_replace($not[0], ' ', $selector);
        }
        $selector = (string) preg_replace('~\[[^\]]*\]~', ' .attr ', $selector);
        $total[0] += preg_match_all('~#[\w-]+~', $selector);
        $total[1] += preg_match_all('~\.[\w-]+|:(?!:)[\w-]+~', $selector);
        $total[2] += preg_match_all('/(?:^|[\s>+~])([a-z][\w-]*)/i', $selector);
        return $total;
    }

    /**
     * The weight of core's dark-mode underline of a region's links, read from core's stylesheet in either spelling 5.3
     * has shipped, as the heavier: the weight a plugin rule must outweigh on any 5.3 core. Moodle 5.2 and older have
     * no dark mode, so the file is absent there and the weight is the constant of 5.3.1+ of 2026-12-03.
     *
     * @param string $region The id core's rule names, with its '#'.
     * @return array The three counts of the heavier selector under that id: [1, 8, 1].
     */
    private function cores_dark_underline(string $region): array {
        global $CFG;
        $old = 'a:not(.btn):not(.nav-link):not(.dropdown-item):not(.list-group-item):not(.page-link)';
        $new = 'a:not(.btn:not(.btn-link)):not(.nav-link):not(.dropdown-item):not(.list-group-item):not(.page-link)'
            . ':not(.btn-icon)';
        $this->assertSame([0, 2, 0], self::specificity(':not(.btn:not(.btn-link))'), 'A nested :not() counts its argument.');
        $this->assertSame([1, 6, 1], self::specificity('[data-bs-theme="dark"] ' . $region . ' ' . $old));
        $cores = self::specificity('[data-bs-theme="dark"] ' . $region . ' ' . $new);
        $this->assertSame([1, 8, 1], $cores, 'The helper reads core\'s weight as a browser does.');

        $file = $CFG->dirroot . '/theme/boost/scss/moodle/dark.scss';
        if (!file_exists($file)) {
            $this->assertFileDoesNotExist($file, 'Core without dark mode: nothing underlines in dark.');
            return $cores;
        }
        $core = (string) file_get_contents($file);
        $spelt = [
            $old . " {\n            text-decoration: underline;",
            "a:not(.btn:not(.btn-link)),\n        button.btn-link {\n"
                . "            &:not(.nav-link):not(.dropdown-item):not(.list-group-item):not(.page-link):not(.btn-icon) {\n"
                . "                text-decoration: underline;",
        ];
        $this->assertTrue(
            str_contains($core, $spelt[0]) || str_contains($core, $spelt[1]),
            "Precondition: core's dark-mode underline of links, in one of the two spellings 5.3 has shipped."
        );
        $this->assertStringContainsString("    {$region},\n", $core, "Precondition: core's rule reaches {$region}.");
        return $cores;
    }
}
