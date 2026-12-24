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

use local_groupdist\local\fields;
use local_groupdist\local\options;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Sink tests for the labels the templates print with a double stash instead of a string helper.
 *
 * The server builds the bulk edit legend, the preview notice and the selected groups heading. The
 * rule rows, the preview cards and rule report and the audit "show more" link are drawn by
 * rules.js, preview.js and audit.js, which build each label with getString() from the plain
 * number; those tests render the template with the context the module builds, the label as
 * get_string() makes it.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class string_labels_test extends \advanced_testcase {
    /** @var string A name holding every character an attribute or a text node must escape. */
    private const AWKWARD = 'O\'Brien "A&B" <i>';

    /**
     * The core renderer.
     *
     * @return \renderer_base The renderer.
     */
    private function renderer(): \renderer_base {
        global $PAGE;
        return $PAGE->get_renderer('core');
    }

    /**
     * The seats field renamed to a name that needs escaping, so the legend labels carry it.
     *
     * The pt_br strings wrap the label in double quotes, which is why the legend is a text sink
     * that must be escaped once, never an attribute.
     *
     * @return void
     */
    public function test_the_bulk_edit_legend_escapes_the_seats_label_once(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        fields::reset_field_cache();
        $DB->set_field('customfield_field', 'name', self::AWKWARD, ['id' => fields::get_seats_field()->get('id')]);
        fields::reset_field_cache();

        $PAGE->set_url('/local/groupdist/bulkedit.php');
        $PAGE->set_context(\core\context\course::instance($course->id));
        $renderer = $this->renderer();
        $page = new bulkedit_page($course, [$group]);
        $html = $renderer->render_from_template('local_groupdist/bulkedit', $page->export_for_template($renderer));

        $label = fields::get_seats_label();
        $this->assertStringContainsString('O\'Brien', $label, 'The control: the label reached the page.');
        foreach (['swatch-warning' => 'legendnoseats', 'swatch-danger' => 'legendover'] as $swatch => $key) {
            $pattern = '~local-groupdist-swatch-' . substr($swatch, 7) . '"></span>\s*(.*?)</span>~s';
            $found = preg_match($pattern, $html, $matches);
            $this->assertSame(1, $found);
            $this->assertSame(s(get_string($key, 'local_groupdist', $label)), trim($matches[1]));
        }
    }

    /**
     * The preview notice and the selected groups heading print their number through a built label.
     *
     * @return void
     */
    public function test_the_group_count_labels_are_printed_as_built(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \core\context\course::instance($course->id);
        $groups = [
            $this->getDataGenerator()->create_group(['courseid' => $course->id]),
            $this->getDataGenerator()->create_group(['courseid' => $course->id]),
        ];
        $PAGE->set_url('/local/groupdist/distribute.php');
        $PAGE->set_context($context);
        $renderer = $this->renderer();

        $options = options::from_array([
            'courseid' => (int) $course->id,
            'groupids' => array_map(fn($group): int => (int) $group->id, $groups),
        ]);
        $data = (new preview_page($options, $context, []))->export_for_template($renderer);
        $expected = get_string('previewnothingsaved', 'local_groupdist', 2);
        $this->assertSame($expected, $data['nothingsavedlabel']);
        $this->assertStringContainsString(s($expected), $renderer->render_from_template('local_groupdist/preview', $data));

        $heading = get_string('selectedgroups', 'local_groupdist', 2);
        $html = $renderer->render_from_template('local_groupdist/selected_groups', [
            'selectedlabel' => $heading,
            'groups' => [['name' => self::AWKWARD]],
            'morecount' => 0,
        ]);
        $this->assertMatchesRegularExpression('~<h2 class="h6 text-muted">' . preg_quote(s($heading), '~') . '</h2>~', $html);
        $this->assertStringContainsString(s(self::AWKWARD), $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * Every label of a rule row, as rules.js builds it for rule number 7: each is the lang string
     * printed once escaped inside its element.
     *
     * @return array Context key => [lang string key, element pattern with the label as %s].
     */
    public static function rule_label_provider(): array {
        return [
            'type' => [
                'typelabel',
                'ruletypelabel',
                '~<label class="visually-hidden" for="local-groupdist-ruletype-7">\s*%s\s*</label>~',
            ],
            'clear' => ['clearlabel', 'ruleclearsource', '~data-action="clearsource"\s+aria-label="%s"~'],
            'moveup' => ['moveuplabel', 'rulemoveup', '~data-action="moveup"[^>]*\s+aria-label="%s"~'],
            'movedown' => ['movedownlabel', 'rulemovedown', '~data-action="movedown"[^>]*\s+aria-label="%s"~'],
            'delete' => ['deletelabel', 'ruledelete', '~data-action="delete"\s+aria-label="%s"~'],
            'mode' => [
                'modelabel',
                'rulemodelabel',
                '~<label class="visually-hidden" for="local-groupdist-rulemode-7">\s*%s\s*</label>~',
            ],
        ];
    }

    /**
     * A rule row prints each label the module built, escaped once.
     *
     * @param string $contextkey The context key.
     * @param string $stringkey The lang string behind it.
     * @param string $pattern The pattern of the element holding it.
     * @return void
     */
    #[DataProvider('rule_label_provider')]
    public function test_a_rule_row_prints_the_labels_the_module_builds(
        string $contextkey,
        string $stringkey,
        string $pattern
    ): void {
        $this->resetAfterTest();
        $keys = [
            'typelabel' => 'ruletypelabel', 'fieldlabel' => 'rulefieldlabel', 'cohortlabel' => 'rulecohortlabel',
            'clearlabel' => 'ruleclearsource', 'cohortsearchlabel' => 'rulecohortsearchlabel',
            'grouplabel' => 'rulegrouplabel', 'groupsearchlabel' => 'rulegroupsearchlabel',
            'gradelabel' => 'rulegradelabel', 'modelabel' => 'rulemodelabel', 'moveuplabel' => 'rulemoveup',
            'movedownlabel' => 'rulemovedown', 'deletelabel' => 'ruledelete',
        ];
        $context = [
            'index' => 7, 'isgroup' => true, 'iscohort' => false, 'isfield' => false, 'isgrade' => false,
            'notfirst' => true, 'isfirst' => false, 'islast' => false, 'hasgrades' => true,
            'searchmode' => true, 'chosenlabel' => 'Lab', 'query' => '', 'together' => true,
            'apart' => false, 'balance' => false, 'isapart' => false, 'isbalance' => false, 'options' => [],
        ];
        foreach ($keys as $name => $key) {
            $context[$name] = get_string($key, 'local_groupdist', 7);
        }
        $html = $this->renderer()->render_from_template('local_groupdist/rules_row', $context);

        $label = s(get_string($stringkey, 'local_groupdist', 7));
        $this->assertMatchesRegularExpression(sprintf($pattern, preg_quote($label, '~')), $html);
        $this->assertNotSame('', $context[$contextkey]);
    }

    /**
     * The preview cards and the rule report print the labels preview.js builds from the plain counts.
     *
     * @return void
     */
    public function test_the_preview_templates_print_the_labels_the_module_builds(): void {
        $this->resetAfterTest();
        $renderer = $this->renderer();
        $newmembers = get_string('groupnewmembers', 'local_groupdist', 9);
        $hidden = get_string('membersnotshown', 'local_groupdist', 7);
        $cards = $renderer->render_from_template('local_groupdist/preview_groups', [
            'locationlabel' => 'Location',
            'groups' => [[
                'id' => 5, 'name' => self::AWKWARD, 'hasseats' => false, 'allocated' => 9, 'total' => 9,
                'hiddencount' => 7, 'newmemberslabel' => $newmembers, 'hiddenlabel' => $hidden,
                'members' => [], 'rules' => [],
            ]],
        ]);
        $this->assertStringContainsString(s($newmembers), $cards);
        $this->assertStringContainsString('<li class="small text-muted">' . s($hidden) . '</li>', $cards);

        $entries = get_string('rulereportmore', 'local_groupdist', 3);
        $balance = get_string('balancemoregroups', 'local_groupdist', 2);
        $grade = get_string('balancemoregroups', 'local_groupdist', 1);
        $report = $renderer->render_from_template('local_groupdist/preview_rulereport', ['rules' => [
            [
                'index' => 1, 'label' => 'City', 'mode' => 'Keep together', 'numeric' => false, 'balance' => false,
                'entries' => [['value' => 'Fortaleza', 'count' => 2, 'groups' => 'A', 'flagtext' => '']],
                'more' => 3, 'moretext' => $entries, 'novalue' => 0,
            ],
            [
                'index' => 2, 'label' => 'Dept', 'mode' => 'Balance', 'numeric' => false, 'balance' => true,
                'entries' => [], 'more' => 0, 'novalue' => 0,
                'table' => ['columns' => [], 'rows' => [], 'overall' => [], 'more' => 2, 'moretext' => $balance,
                    'verdict' => '', 'verdictok' => true],
            ],
            [
                'index' => 3, 'label' => 'Grade', 'mode' => 'Balance', 'numeric' => true, 'balance' => true,
                'entries' => [], 'more' => 0, 'novalue' => 0,
                'grade' => ['rows' => [], 'overall' => ['counted' => '', 'average' => '', 'range' => ''], 'more' => 1,
                    'moretext' => $grade, 'verdict' => ''],
            ],
        ]]);
        $this->assertStringContainsString('<li class="py-1 border-top text-muted">' . s($entries) . '</li>', $report);
        $this->assertStringContainsString('mb-0">' . s($balance) . '</p>', $report);
        $this->assertStringContainsString('mb-0">' . s($grade) . '</p>', $report);
    }

    /**
     * The audit "show more" link prints the label built from the plain count, in the template the
     * page and the live search share.
     *
     * @return void
     */
    public function test_the_audit_show_more_link_prints_the_built_label(): void {
        $this->resetAfterTest();
        $label = get_string('auditshowmoremembers', 'local_groupdist', 42);
        $html = $this->renderer()->render_from_template('local_groupdist/audit_sections', ['sections' => [[
            'id' => 12, 'name' => self::AWKWARD, 'shown' => 1, 'membertotal' => 43, 'hasmore' => true,
            'remaining' => 42, 'remaininglabel' => $label, 'moreurl' => 'https://example.com/a?b=1&c=2',
            'members' => [], 'hasseats' => false, 'seats' => 0, 'canpin' => true, 'deleted' => false,
        ]]]);
        $pattern = '~data-action="loadmembers"[^>]*>\s*' . preg_quote(s($label), '~') . '\s*</a>~';
        $this->assertMatchesRegularExpression($pattern, $html);
        $this->assertStringContainsString(s(self::AWKWARD), $html);
    }
}
