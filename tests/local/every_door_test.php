<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Every door, found in the tree, asks one of the plugin's rule functions.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_groupdist\local;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every page, web service, dynamic form, hook and task asks a rule of access or auditaccess.
 *
 * The first audit's fix asked an active way in at the doors its finding named,
 * and the siblings (the other pages, the web services, the modal and the
 * buttons) kept the bare capability. This test lists the doors by glob, so a
 * new one fails until it is given its rule here, reads each door's code with
 * the comments taken out, and refuses any mention of the rules' capabilities
 * outside the two rule classes and the declarations.
 * tests/local/door_rules_test.php enters each door as the actor the rule is about.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class every_door_test extends \basic_testcase {
    /** @var string[] The globs that list the doors. */
    private const GLOBS = ['*.php', 'classes/external/*.php', 'classes/form/*.php', 'classes/task/*.php'];

    /**
     * Every file the globs list, with the rule it must call, or null with the
     * reason it is no door.
     */
    private const DOORS = [
        'apply.php' => '/access::require_distribute\(/',
        'audit.php' => '/auditaccess::require_read\(/',
        'bulkedit.php' => '/access::require_manage_groups\(/',
        'distribute.php' => '/access::require_distribute\(/',
        'lib.php' => null, // Callbacks; the navigation node asks auditaccess::can_read(), pinned below.
        'settings.php' => null, // Admin settings, under moodle/site:config.
        'status.php' => '/access::require_distribute\(/',
        'version.php' => null, // Not an entry script.
        'classes/external/audit_ws.php' => '/auditaccess::require_read\(/',
        'classes/external/address_ws.php' => '/access::require_distribute\(/',
        'classes/external/get_address_coverage.php' => '/address_ws::resolve\(/',
        'classes/external/locate_addresses.php' => '/address_ws::resolve\(/',
        'classes/external/get_audit_members.php' => '/audit_ws::resolve_run\(/',
        'classes/external/get_audit_sections.php' => '/audit_ws::resolve_run\(/',
        'classes/external/get_preview.php' => '/access::require_distribute\(/',
        'classes/external/get_bulkedit_rows.php' => '/access::require_manage_groups\(/',
        'classes/external/save_group_fields.php' => '/access::require_manage_groups\(/',
        'classes/external/search_cohorts.php' => '/access::require_distribute\(/',
        'classes/external/search_groups.php' => '/access::require_distribute\(/',
        'classes/form/group_settings_form.php' =>
            '/function check_access_for_dynamic_submission\(\).*?access::require_manage_groups\(/s',
        'classes/form/options_form.php' => null, // A moodleform distribute.php builds after its own rule.
        'classes/task/apply_distribution.php' => '/access::may_apply\(/',
        'classes/task/cleanup_audit.php' => null, // Retention: acts for no user and in no course of anyone's choosing.
    ];

    /** @var string[] The only files that may name the rules' capabilities. */
    private const RULE_FILES = [
        'classes/local/access.php',
        'classes/local/auditaccess.php',
        'db/access.php',
        'db/messages.php', // Who may choose the notification's delivery, not a door.
        'db/services.php',
    ];

    /**
     * Every door with a rule.
     *
     * @return array Data sets of [path relative to the plugin root].
     */
    public static function door_provider(): array {
        $cases = [];
        foreach (self::DOORS as $relative => $pattern) {
            if ($pattern !== null) {
                $cases[$relative] = [$relative];
            }
        }
        return $cases;
    }

    /**
     * The list above is the tree's: a new page, web service, form or task
     * fails here until it is given its rule, and a removed one is dropped.
     *
     * @return void
     */
    public function test_every_door_is_listed(): void {
        $root = self::root();
        $found = [];
        foreach (self::GLOBS as $glob) {
            foreach (glob($root . '/' . $glob) as $file) {
                $found[] = substr($file, strlen($root) + 1);
            }
        }
        $this->assertEqualsCanonicalizing(array_keys(self::DOORS), $found);
    }

    /**
     * Each door calls its own rule, in code.
     *
     * @param string $relative The door, relative to the plugin root.
     * @return void
     */
    #[DataProvider('door_provider')]
    public function test_every_door_calls_its_rule(string $relative): void {
        $this->assertMatchesRegularExpression(
            self::DOORS[$relative],
            self::code_of($relative),
            "{$relative} does not call its rule."
        );
    }

    /**
     * The buttons the course page shows ask the doors' own rules, so a button never
     * leads to a refusal and a refused user is never shown one.
     *
     * @return void
     */
    public function test_the_buttons_and_the_navigation_ask_the_rules(): void {
        $hooks = self::code_of('classes/hook_callbacks.php');
        $rule = '/\$%s = \\\\local_groupdist\\\\local\\\\access::%s\(/';
        $this->assertMatchesRegularExpression(sprintf($rule, 'candistribute', 'may_distribute'), $hooks);
        $this->assertMatchesRegularExpression(sprintf($rule, 'canbulkedit', 'may_manage_groups'), $hooks);
        $this->assertMatchesRegularExpression('/auditaccess::can_read\(/', self::code_of('lib.php'));
    }

    /**
     * No code outside the rule classes and the declarations names one of the
     * rules' capabilities: a check of it elsewhere, in any form, is a door with
     * half the rule.
     *
     * @return void
     */
    public function test_no_bare_check_of_a_rule_capability(): void {
        $root = self::root();
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $named = '#[\'"](local/groupdist:(distribute|viewauditlog)|moodle/course:managegroups)[\'"]#';
        $offenders = [];
        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if ($file->getExtension() !== 'php' || preg_match('#^(tests|mutations|lang)/#', $relative)) {
                continue;
            }
            if (!in_array($relative, self::RULE_FILES, true) && preg_match($named, self::code_of($relative))) {
                $offenders[] = $relative;
            }
        }
        $this->assertSame([], $offenders);
    }

    /**
     * A file's PHP with its comments taken out, so a rule named in a comment
     * counts for nothing.
     *
     * @param string $relative The file, relative to the plugin root.
     * @return string The code.
     */
    private static function code_of(string $relative): string {
        $code = '';
        foreach (token_get_all(file_get_contents(self::root() . '/' . $relative)) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }
        return $code;
    }

    /**
     * The plugin's root directory.
     *
     * @return string Its absolute path.
     */
    private static function root(): string {
        return dirname(__DIR__, 2);
    }
}
