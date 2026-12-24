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
 * Tests for the plain spelling of admin- and user-set strings.
 *
 * PHPUnit metadata is written as docblock tags, never attributes: Moodle 4.5
 * runs PHPUnit 9, which reads only the tags, and its moodle-cs reports every
 * test of a class without a covers tag.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_groupdist\local\plaintext
 */
final class plaintext_test extends \advanced_testcase {
    /**
     * Stored strings, each under both values of formatstringstriptags.
     *
     * The fixtures are a bare ampersand, a bare "<" followed by a non-space and
     * a bare ">": the characters the two format_string() paths spell
     * differently. A tag-shaped fixture would not show the difference.
     *
     * @return array Data sets: setting value, stored string, expected result.
     */
    public static function spelling_provider(): array {
        return [
            'ampersand, setting on' => [1, 'Turma A & B', 'Turma A & B'],
            'ampersand, setting off' => [0, 'Turma A & B', 'Turma A & B'],
            'bare less-than, setting on' => [1, 'Turno <3 anos', 'Turno '],
            'bare less-than, setting off' => [0, 'Turno <3 anos', 'Turno < 3 anos'],
            'bare greater-than, setting on' => [1, '> Alpha', '> Alpha'],
            'bare greater-than, setting off' => [0, '> Alpha', '> Alpha'],
        ];
    }

    /**
     * The result reads the same whatever formatstringstriptags says, and is a
     * value PARAM_TEXT leaves unchanged.
     *
     * With the setting on, the result is exactly what format_string() returns
     * unescaped, so no sink sees a change on a default site. With it off, a
     * precondition proves format_string() alone still holds an entity: without
     * it this data set would pass with the helper doing nothing.
     *
     * @dataProvider spelling_provider
     * @param int $striptags The formatstringstriptags value.
     * @param string $stored The stored string.
     * @param string $expected The plain spelling.
     * @return void
     */
    public function test_the_plain_spelling_does_not_depend_on_the_setting(
        int $striptags,
        string $stored,
        string $expected
    ): void {
        $this->resetAfterTest();
        set_config('formatstringstriptags', $striptags);
        \core\di::reset_container();
        $context = \core\context\system::instance();

        $unescaped = format_string($stored, true, ['context' => $context, 'escape' => false]);
        $result = plaintext::format($stored, $context);

        $this->assertSame($expected, $result);
        $this->assertSame($result, clean_param($result, PARAM_TEXT), 'PARAM_TEXT would change the result.');
        if ($striptags) {
            $this->assertSame($unescaped, $result, 'The helper changed the output of a default site.');
        } else {
            $this->assertStringContainsString('&', $unescaped, 'format_string() returned no entity to decode.');
        }
    }

    /**
     * Stored names and the text a reader sees on a site with formatstringstriptags off.
     *
     * @return array
     */
    public static function names_provider(): array {
        return [
            'ampersand' => ['R&D', 'R&D'],
            'ampersand as the activity form stores it' => ['R&amp;D', 'R&D'],
            'greater than' => ['Level > 3', 'Level > 3'],
            'less than' => ['Hours < 10', 'Hours < 10'],
            'less than glued to a digit, as the activity form stores it' => ['Grades &lt;5', 'Grades < 5'],
            'escaped markup stays text' => ['&lt;script&gt;x', '< script>x'],
            'markup' => ['<b>Class</b> A', 'Class A'],
            'quotes' => ['O\'Brien "A"', 'O\'Brien "A"'],
            'japanese' => ['研究 & 開発', '研究 & 開発'],
            'arabic' => ['البحث & التطوير', 'البحث & التطوير'],
            'ideographic space after less than' => ["点数 &lt;\u{3000}5", "点数 < \u{3000}5"],
        ];
    }

    /**
     * With the setting off the value is the text, and PARAM_TEXT accepts it as it is.
     *
     * @param string $stored The stored name.
     * @param string $expected The plain spelling.
     * @return void
     * @dataProvider names_provider
     */
    public function test_setting_off_gives_the_text(string $stored, string $expected): void {
        $this->resetAfterTest();
        set_config('formatstringstriptags', 0);
        \core\di::reset_container();

        $plain = plaintext::format($stored, \core\context\system::instance());

        $this->assertSame($expected, $plain);
        $this->assertSame($plain, clean_param($plain, PARAM_TEXT));
    }

    /**
     * With the setting on, the default, the value is what format_string() returns through PARAM_TEXT, byte for byte.
     *
     * @param string $stored The stored name.
     * @return void
     * @dataProvider names_provider
     */
    public function test_setting_on_changes_nothing(string $stored): void {
        $this->resetAfterTest();
        set_config('formatstringstriptags', 1);
        \core\di::reset_container();
        $context = \core\context\system::instance();

        $this->assertSame(
            clean_param(format_string($stored, true, ['context' => $context, 'escape' => false]), PARAM_TEXT),
            plaintext::format($stored, $context)
        );
    }

    /**
     * A name core formatted itself gets the same treatment.
     *
     * @return void
     */
    public function test_from_formatted(): void {
        $this->resetAfterTest();
        set_config('formatstringstriptags', 0);
        \core\di::reset_container();
        $this->assertSame('R&D', plaintext::from_formatted('<i>R&amp;D</i>'));

        set_config('formatstringstriptags', 1);
        \core\di::reset_container();
        $this->assertSame('R&amp;D', plaintext::from_formatted('R&amp;D'));
    }

    /**
     * An empty or missing name is an empty string.
     *
     * @return void
     */
    public function test_empty(): void {
        $this->resetAfterTest();
        set_config('formatstringstriptags', 0);
        \core\di::reset_container();
        $context = \core\context\system::instance();
        $this->assertSame('', plaintext::format('', $context));
        $this->assertSame('', plaintext::format(null, $context));
    }

    /**
     * A recorded plain string is not decoded again, and markup in it still goes.
     *
     * The control is format(), which does decode the same string.
     *
     * @return void
     */
    public function test_reformat_does_not_decode_again(): void {
        $this->resetAfterTest();
        set_config('formatstringstriptags', 0);
        \core\di::reset_container();
        $context = \core\context\system::instance();

        $this->assertSame('A & B', plaintext::format('A &amp; B', $context));
        $this->assertSame('A &amp; B', plaintext::reformat('A &amp; B', $context));
        $this->assertSame('R&D', plaintext::reformat('R&D', $context));
        $this->assertSame('Grades < 5', plaintext::reformat('Grades < 5', $context));
        $this->assertSame('Class A', plaintext::reformat('<b>Class</b> A', $context));
    }
}
