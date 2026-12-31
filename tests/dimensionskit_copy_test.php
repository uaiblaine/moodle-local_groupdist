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
 * Holds the generated copy of local_dimensionskit to what `mdl kit sync` wrote.
 *
 * The copy is never edited: a change is made in the kit and synced, so a hand edit is red here. It
 * has one door, js/esm/src/kit.ts, and beside it the plugin draws no new filter bar of its own. The
 * tests read files only, so they run wherever the PHPUnit suite runs, without the kit. The class is
 * meant to be copied between plugins: only COMPONENT and BASELINE change.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class dimensionskit_copy_test extends \basic_testcase {
    /** @var string The component under test. */
    private const COMPONENT = 'local_groupdist';

    /** @var int How many bar classes the plugin's own stylesheets still define. It only falls. */
    private const BASELINE = 0;

    /** @var string The digest file the sync writes. */
    private const RECORD = 'js/esm/dimensionskit.json';

    /** @var string The one file that imports the kit's folder. */
    private const DOOR = 'js/esm/src/kit.ts';

    /** @var array The folders that hold copied files and nothing else. */
    private const FOLDERS = ['js/esm/src/dimensionskit', 'classes/local/dimensionskit'];

    /** @var string The comment the kit's CSS block starts with. */
    private const BLOCK_START = '/* mdl kit: start. Generated copy of local_dimensionskit: change it there, never here. */';

    /** @var string The comment the kit's CSS block ends with. */
    private const BLOCK_END = '/* mdl kit: end. */';

    /** @var string What to do about a difference. */
    private const REMEDY = 'The copy is generated: change it in local_dimensionskit and run mdl kit sync.';

    /**
     * The plugin root.
     *
     * @return string Absolute path without a trailing slash.
     */
    private static function root(): string {
        return dirname(__DIR__);
    }

    /**
     * The digest file, decoded.
     *
     * @return array component, kit, files, css and strings, as the sync wrote them.
     */
    private static function record(): array {
        $record = json_decode((string) file_get_contents(self::root() . '/' . self::RECORD), true);
        self::assertIsArray($record, self::RECORD . ' is not JSON.');
        return $record;
    }

    /**
     * The files under a directory, dot files and the directories no source lives in left out.
     *
     * @param string $dir Directory relative to the root ('' is the root itself).
     * @param array $extensions File extensions without the dot; empty for every file.
     * @param array $skipped Names of directories not entered.
     * @return array Paths relative to the root, sorted.
     */
    private static function files(string $dir, array $extensions = [], array $skipped = []): array {
        $base = rtrim(self::root() . '/' . $dir, '/');
        if (!is_dir($base)) {
            return [];
        }
        $entered = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $file) use ($skipped): bool {
                return $file->getFilename()[0] !== '.' && !($file->isDir() && in_array($file->getFilename(), $skipped, true));
            }
        );
        $found = [];
        foreach (new \RecursiveIteratorIterator($entered) as $file) {
            if (!$extensions || in_array($file->getExtension(), $extensions, true)) {
                $found[] = substr($file->getPathname(), strlen(self::root()) + 1);
            }
        }
        sort($found);
        return $found;
    }

    /**
     * PHP source without its comments.
     *
     * @param string $source The source.
     * @return string The code, white space kept.
     */
    private static function php_code(string $source): string {
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (!is_array($token)) {
                $code .= $token;
            } else if (!in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= $token[1];
            }
        }
        return $code;
    }

    /**
     * The string statements of a language file, each on the line the sync writes it as.
     *
     * @param string $source The language file's source.
     * @return array String id => statement with its line end.
     */
    private static function statements(string $source): array {
        $tokens = array_values(array_filter(token_get_all($source), static function ($token): bool {
            return !is_array($token) || !in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
        }));
        $statements = [];
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[1] === '$string' && ($tokens[$i + 4] ?? '') === '=') {
                $id = $tokens[$i + 2][1];
                $statements[substr($id, 1, -1)] = "\$string[$id] = {$tokens[$i + 5][1]};\n";
            }
        }
        return $statements;
    }

    /**
     * The classes of a hand-built filter bar a stylesheet names, by the endings every bar of the fleet used.
     *
     * The kit's own block and the comments are not read.
     *
     * @param string $css The stylesheet.
     * @param bool $scss Whether it is SCSS, which has line comments.
     * @return array The class names, with their dot, each once.
     */
    private static function bar_classes(string $css, bool $scss): array {
        $block = '/' . preg_quote(self::BLOCK_START, '/') . '.*?' . preg_quote(self::BLOCK_END, '/') . '/s';
        $css = preg_replace([$block, '#/\*.*?\*/#s'], '', $css);
        if ($scss) {
            $css = preg_replace('#(?<!:)//[^\n]*#', '', $css);
        }
        preg_match_all('/(?:\.[A-Za-z_-][\w-]*|&[\w-]*)-(?:fpanel|bar-cluster|capsule|chips)(?![\w-])/', $css, $matches);
        return array_values(array_unique($matches[0]));
    }

    /**
     * The quoted paths in a source that reach into the kit's folder.
     *
     * @param string $source JavaScript, TypeScript, PHP or Mustache.
     * @return array The paths.
     */
    private static function folder_paths(string $source): array {
        preg_match_all('#([\'"\x60])([^\'"\x60\s]*\bdimensionskit(?:/[^\'"\x60\s]*)?)\1#', $source, $matches);
        return $matches[2];
    }

    /**
     * The digest file is this plugin's own, not one copied from a sibling.
     *
     * @return void
     */
    public function test_the_digest_file_is_this_plugins(): void {
        $record = self::record();
        $this->assertSame(self::COMPONENT, $record['component']);
        $this->assertNotEmpty($record['files']);
    }

    /**
     * Each copied file is as the sync wrote it, none is missing and none was added.
     *
     * @return void
     */
    public function test_the_copied_files_are_as_synced(): void {
        $found = [];
        foreach (self::FOLDERS as $folder) {
            foreach (self::files($folder) as $path) {
                $found[$path] = sha1_file(self::root() . '/' . $path);
            }
        }
        $expected = self::record()['files'];
        ksort($expected);
        ksort($found);
        $this->assertSame($expected, $found, self::REMEDY);
    }

    /**
     * The kit's CSS block is there once and as the sync wrote it.
     *
     * @return void
     */
    public function test_the_css_block_is_as_synced(): void {
        ['file' => $file, 'sha1' => $sha1] = self::record()['css'];
        $css = file_get_contents(self::root() . '/' . $file);
        $this->assertSame(1, substr_count($css, self::BLOCK_START), "$file: one start marker is needed.");
        $this->assertSame(1, substr_count($css, self::BLOCK_END), "$file: one end marker is needed.");
        $start = strpos($css, self::BLOCK_START);
        $length = strpos($css, self::BLOCK_END) + strlen(self::BLOCK_END) - $start;
        $this->assertGreaterThan(0, $length, "$file: the end marker comes first.");
        $this->assertSame($sha1, sha1(substr($css, $start, $length)), "$file: the kit's block was edited. " . self::REMEDY);
    }

    /**
     * The kit's strings are in both languages and as the sync wrote them.
     *
     * @return void
     */
    public function test_the_strings_are_as_synced(): void {
        $strings = self::record()['strings'];
        $this->assertSame(['en', 'pt_br'], array_keys($strings));
        $name = preg_replace('/^mod_/', '', self::COMPONENT);
        foreach ($strings as $lang => ['keys' => $keys, 'sha1' => $sha1]) {
            $statements = self::statements(file_get_contents(self::root() . "/lang/$lang/$name.php"));
            $this->assertSame([], array_values(array_diff($keys, array_keys($statements))), "lang/$lang lacks strings of the kit.");
            $lines = array_map(static fn(string $key): string => $statements[$key], $keys);
            $this->assertSame($sha1, sha1(implode('', $lines)), "lang/$lang: a kit_ string was edited. " . self::REMEDY);
        }
    }

    /**
     * Only kit.ts names the kit's folder: when the copy gives way to the library, one line changes.
     *
     * @return void
     */
    public function test_the_kit_has_one_door(): void {
        $this->assertFileExists(self::root() . '/' . self::DOOR);
        $door = file_get_contents(self::root() . '/' . self::DOOR);
        $this->assertContains('./dimensionskit/index', self::folder_paths($door), self::DOOR . ' does not open the folder.');

        $sources = array_merge(
            self::files('js/esm', ['js', 'mjs', 'ts', 'tsx', 'jsx'], ['build', 'node_modules', 'dimensionskit']),
            self::files('amd/src', ['js']),
            self::files('templates', ['mustache']),
            self::files('', ['php'], ['node_modules', 'vendor', 'tests', 'dimensionskit'])
        );
        $this->assertContains(self::DOOR, $sources);
        foreach (array_diff($sources, [self::DOOR]) as $path) {
            $paths = self::folder_paths(file_get_contents(self::root() . '/' . $path));
            $this->assertSame([], $paths, "$path reaches into the kit's folder; it imports " . self::DOOR . ' instead.');
        }
    }

    /**
     * The icons the kit names exist: core asks lib.php for the map, and lib.php answers with the kit's.
     *
     * @return void
     */
    public function test_lib_returns_the_kits_icon_map(): void {
        $code = self::php_code((string) file_get_contents(self::root() . '/lib.php'));
        $this->assertStringContainsString('dimensionskit\assets', $code, 'lib.php does not name the kit\'s assets class.');
        $function = '/function\s+' . self::COMPONENT . '_get_fontawesome_icon_map\b.*?(?=\nfunction\s|\z)/s';
        $this->assertSame(1, preg_match($function, $code, $match), 'lib.php has no icon map callback.');
        $this->assertMatchesRegularExpression('/\bassets::icon_map\s*\(/', $match[0], 'The callback leaves the kit\'s icons out.');
    }

    /**
     * The plugin defines no more bar classes of its own than it did. Lower BASELINE when a bar goes.
     *
     * @return void
     */
    public function test_no_new_bar_is_drawn_by_hand(): void {
        $libraries = [];
        if (is_file(self::root() . '/thirdpartylibs.xml')) {
            foreach (simplexml_load_file(self::root() . '/thirdpartylibs.xml')->library as $library) {
                $libraries[] = trim((string) $library->location, '/ ');
            }
        }
        $classes = [];
        foreach (self::files('', ['css', 'scss'], ['node_modules', 'vendor', 'build', 'tests']) as $path) {
            foreach ($libraries as $library) {
                if ($path === $library || str_starts_with($path, $library . '/')) {
                    continue 2;
                }
            }
            $css = file_get_contents(self::root() . '/' . $path);
            array_push($classes, ...self::bar_classes($css, str_ends_with($path, '.scss')));
        }
        $classes = array_unique($classes);
        sort($classes);
        $message = 'A bar is drawn by hand; draw it with the kit. The bar classes outside its block: ' . implode(' ', $classes);
        $this->assertLessThanOrEqual(self::BASELINE, count($classes), $message);
    }

    /**
     * The readers above see what they look for: a control for the tests that expect to find nothing.
     *
     * @return void
     */
    public function test_the_readers_see_a_violation(): void {
        $css = ".x-chips, .x-chipset { }\n/* .x-capsule */ // .x-bar-cluster\n.a .x-fpanel:hover { }\n"
            . self::BLOCK_START . "\n.x-kit-chips { }\n" . self::BLOCK_END . "\n.y { &-bar-cluster { } }";
        $this->assertSame(['.x-chips', '.x-fpanel', '&-bar-cluster'], self::bar_classes($css, true));

        $this->assertSame(['../dimensionskit/Menu'], self::folder_paths("import {Menu} from '../dimensionskit/Menu';"));
        $specifier = '@moodle/lms/x_y/dimensionskit/index';
        $this->assertSame([$specifier], self::folder_paths('import("' . $specifier . '")'));
        $this->assertSame([], self::folder_paths("import {Menu} from '../kit'; // Not './mydimensionskit/x'."));
    }
}
