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

namespace local_groupdist\output;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Checks that no template hands a variable to a string helper.
 *
 * Core's `{{#str}}` helper renders its argument, decodes a JSON one, and inserts the lang string it
 * returns as HTML, so a variable in it is escaped by the helper and the result printed raw; `{{#cleanstr}}`
 * escapes that result a second time. The exporter or module builds the string from the plain value
 * and the template prints it with a double stash (fleet rule D200, catalogue shape K41).
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class string_helper_arguments_test extends \advanced_testcase {
    /**
     * Every template of the plugin, found by walking the tree, so a new one is checked the day it is added.
     *
     * @return array Template path relative to the plugin root => [path].
     */
    public static function template_provider(): array {
        $root = dirname(__DIR__, 2);
        $cases = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $root . '/templates',
            \FilesystemIterator::SKIP_DOTS
        ));
        foreach ($files as $file) {
            if ($file->getExtension() === 'mustache') {
                $relative = substr($file->getPathname(), strlen($root) + 1);
                $cases[$relative] = [$relative];
            }
        }
        ksort($cases);
        return $cases;
    }

    /**
     * No `{{#str}}` or `{{#cleanstr}}` argument carries a variable.
     *
     * @param string $relative Template path relative to the plugin root.
     * @return void
     */
    #[DataProvider('template_provider')]
    public function test_no_string_helper_takes_a_variable(string $relative): void {
        $source = file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
        preg_match_all('~\{\{#(str|cleanstr)\}\}(.*?)\{\{/\1\}\}~s', $source, $matches);
        foreach ($matches[2] as $argument) {
            $this->assertStringNotContainsString('{{', $argument, "$relative: a string helper argument holds a variable");
        }
    }
}
