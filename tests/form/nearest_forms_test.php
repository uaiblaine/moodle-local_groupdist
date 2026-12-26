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

namespace local_groupdist\form;

use local_groupdist\fixtures\address_course;
use local_groupdist\local\fields;
use local_groupdist\local\options;
use local_groupdist\local\proximity;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/address_course.php');

/**
 * Tests for the two forms where the optional address plugins show: the rule builder and a group's settings.
 *
 * They are skipped without those plugins; options_form_test holds that nothing of them shows then.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\form\options_form::class)]
#[CoversClass(\local_groupdist\form\group_settings_form::class)]
final class nearest_forms_test extends \advanced_testcase {
    use address_course;

    /**
     * The options form over the course's groups.
     *
     * @param array $initialrules The rules it opens with.
     * @return options_form The form.
     */
    private function form(array $initialrules = []): options_form {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/cohort/lib.php');

        $PAGE->set_url('/local/groupdist/distribute.php');
        $PAGE->set_context($this->context);
        return new options_form(null, [
            'context' => $this->context,
            'courseid' => (int) $this->course->id,
            'groupids' => array_values($this->groups),
            'roles' => [],
            'noseats' => 0,
            'initialrules' => $initialrules,
        ]);
    }

    /**
     * What the builder is told, from a data attribute of its mount.
     *
     * @param string $html The rendered form.
     * @param string $name The attribute's name after "data-".
     * @return mixed The decoded value.
     */
    private function told(string $html, string $name): mixed {
        $this->assertSame(1, preg_match('/ data-' . $name . '="([^"]*)"/', $html, $found), $name);
        return json_decode(html_entity_decode($found[1], ENT_QUOTES), true);
    }

    /**
     * The error of posted rules.
     *
     * @param array ...$rules The rules, each with the keys the builder posts.
     * @return string The error, '' when there is none.
     */
    private function error_of(array ...$rules): string {
        $names = [
            'source' => 'affinityrulesources', 'mode' => 'affinityrulemodes', 'tolerance' => 'affinityruletolerances',
            'far' => 'affinityrulefars', 'arrivalcity' => 'affinityrulearrivalcities',
            'arrivalstate' => 'affinityrulearrivalstates',
        ];
        $_POST = [];
        foreach ($rules as $i => $rule) {
            $rule += [
                'source' => 'profile_' . $this->fieldid, 'mode' => options::AFFINITY_NEAREST, 'tolerance' => '2',
                'far' => '100', 'arrivalcity' => '', 'arrivalstate' => '',
            ];
            foreach ($names as $key => $name) {
                $_POST[$name][$i] = $rule[$key];
            }
        }
        $errors = $this->form()->validation(['groupids' => implode(',', $this->groups)], []);
        $_POST = [];
        return $errors['affinityruleserr'] ?? '';
    }

    /**
     * The builder is told of the address field, apart from the others, and the help speaks of the mode.
     */
    public function test_the_builder_offers_the_address_field(): void {
        $html = $this->form()->render();
        $offered = array_column($this->told($html, 'fields'), null, 'value')['profile_' . $this->fieldid];
        $this->assertSame(['Home & address', true], [$offered['label'], $offered['isaddress']]);
        $this->assertArrayNotHasKey('isaddress', array_column($this->told($html, 'fields'), null, 'value')['city']);
        $nearest = $this->told($html, 'nearest');
        $this->assertSame(['tolerance' => 2, 'far' => 100], $nearest['defaults']);
        $this->assertSame([0, 1, 2, 5, 10], $nearest['choices']['tolerance']);
        $this->assertSame([0, 50, 100, 200, 300], $nearest['choices']['far']);
        $this->assertSame(2, substr_count($html, 'Nearest group'));

        // A reader who may not use the field sees none of it.
        $this->hide_field();
        $this->setUser($this->staff());
        $html = $this->form()->render();
        $this->assertArrayNotHasKey('profile_' . $this->fieldid, array_column($this->told($html, 'fields'), null, 'value'));
        $this->assertNull($this->told($html, 'nearest'));
        $this->assertStringNotContainsString('Nearest group', $html);
        $this->assertStringNotContainsString('{$a', $html);
    }

    /**
     * A form with an error gives the rule back as it was posted, a number outside the menus included.
     */
    public function test_the_rule_comes_back_as_it_was_posted(): void {
        $posted = [
            'source' => 'profile_' . $this->fieldid, 'mode' => options::AFFINITY_NEAREST,
            'tolerance' => '7', 'far' => '2.5', 'arrivalcity' => 'Terminal <b> & "x"', 'arrivalstate' => '',
        ];
        $rules = $this->told($this->form([$posted])->render(), 'rules');
        $this->assertSame([$posted + ['label' => 'Home & address']], $rules);
    }

    /**
     * A wrong number names the row and what it should be; the ends of each range pass.
     */
    public function test_a_wrong_number_is_named(): void {
        foreach (['', '2.5', '-1', '51', 'two'] as $number) {
            $this->assertSame(
                'Rule 2: the distance within which groups count as equally near must be a whole number of kilometres '
                    . 'from 0 to 50.',
                $this->error_of(['source' => 'city', 'mode' => 'balance'], ['tolerance' => $number]),
                $number
            );
        }
        foreach (['', '99.9', '-1', '2001'] as $number) {
            $this->assertStringStartsWith(
                'Rule 1: the distance past which people are measured from where they arrive',
                $this->error_of(['far' => $number]),
                $number
            );
        }
        foreach ([['tolerance' => '0', 'far' => '0'], ['tolerance' => '50', 'far' => '2000']] as $ends) {
            $this->assertSame('', $this->error_of($ends));
        }
    }

    /**
     * An arrival point that names no place says which box it is in; an empty one, or one nobody uses, passes.
     */
    public function test_an_arrival_point_must_be_a_place(): void {
        $this->assertSame('', $this->error_of(['arrivalcity' => '', 'arrivalstate' => '-23.435, -46.473']));
        $error = $this->error_of(['arrivalcity' => 'the <b>coach</b> station', 'arrivalstate' => '-23.435, -46.473']);
        $this->assertStringStartsWith('Rule 1: the place in "From another city" could not be located.', $error);
        $this->assertStringContainsString('postcode of a street or coordinates', $error);
        // Core prints the error as HTML, so nothing typed is in it.
        $this->assertStringNotContainsString('coach', $error);
        $this->assertStringContainsString(
            '"From another state"',
            $this->error_of(['arrivalcity' => '-23.516, -46.624', 'arrivalstate' => 'the airport'])
        );
        // While nobody is measured from there the boxes are not on the page.
        $this->assertSame('', $this->error_of(['far' => '0', 'arrivalcity' => 'the coach station']));
    }

    /**
     * One rule goes by distance: the second is named.
     */
    public function test_a_second_rule_by_distance_is_named(): void {
        $other = $this->getDataGenerator()->create_custom_profile_field([
            'shortname' => 'work', 'name' => 'Work', 'datatype' => 'address', 'param1' => 'BR', 'visible' => PROFILE_VISIBLE_ALL,
        ]);
        $this->assertStringStartsWith(
            'Rule 2: another rule already goes by distance',
            $this->error_of([], ['source' => 'profile_' . $other->id])
        );
        $this->assertSame('', $this->error_of([], ['source' => 'city', 'mode' => 'balance']));
    }

    /**
     * An address with another mode, another field by distance, and a field the user may not use are refused, with no hint.
     */
    public function test_what_the_builder_does_not_offer_is_refused(): void {
        $invalid = get_string('invaliddata', 'error');
        $this->assertSame('', $this->error_of([]));
        $this->assertSame($invalid, $this->error_of(['mode' => options::AFFINITY_TOGETHER]));
        $this->assertSame($invalid, $this->error_of(['source' => 'city']));
        $this->hide_field();
        $this->setUser($this->staff());
        $this->assertSame($invalid, $this->error_of([]));
        $this->assertSame($invalid, $this->error_of(['tolerance' => 'x', 'arrivalcity' => 'nowhere']));
        $this->setUser($this->staff(['local/address:usedistance']));
        $this->assertSame('', $this->error_of([]));
    }

    /**
     * Submit or open the settings dialog of a group, through the service the page calls.
     *
     * @param string $name The group.
     * @param array|null $address The address to post, null to open the dialog.
     * @return array The response's data.
     */
    private function dialog(string $name, ?array $address = null): array {
        global $OUTPUT;

        // Each call runs on a new page, which only a bootstrap renderer initialises.
        $OUTPUT = new \bootstrap_renderer();
        $_POST['sesskey'] = sesskey();
        $data = ['groupid' => $this->groups[$name]];
        if ($address !== null) {
            $data += [
                'sesskey' => sesskey(),
                '_qf__local_groupdist_form_group_settings_form' => 1,
                'name' => $name,
                'idnumber' => '',
                'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
                'enrolmentkey' => '',
                'visibility' => GROUPS_VISIBILITY_ALL,
                'participation' => 1,
                'enablemessaging' => 0,
                'customfield_' . fields::SHORTNAME_LOCATION => '',
                'customfield_' . fields::SHORTNAME_SEATS => '',
                'customfield_' . fields::SHORTNAME_ADDRESS => $address,
            ];
        }
        $response = \core_external\external_api::call_external_function('core_form_dynamic_form', [
            'form' => group_settings_form::class,
            'formdata' => http_build_query($data, '', '&'),
        ]);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        return $response['data'];
    }

    /**
     * The settings dialog draws the library's element with its script, offers the addresses of the course's other groups,
     * and saves one that the rule then measures to.
     */
    public function test_the_settings_dialog_takes_an_address(): void {
        $opened = $this->dialog('lost');
        $name = 'customfield_' . fields::SHORTNAME_ADDRESS;
        $this->assertStringContainsString('name="' . $name . '[street]"', $opened['html']);
        $this->assertStringContainsString("require(['local_address/address']", $opened['javascript']);
        // The two campuses, typed once each, are suggestions for the group without an address.
        $this->assertStringContainsString('Campus north', $opened['html']);
        $this->assertStringContainsString('Campus south', $opened['html']);

        $located = fn(): bool => proximity::measure(
            ['source' => 'profile_' . $this->fieldid] + $this->options()->affinityrules->get_rules()[0],
            [],
            [$this->groups['lost']],
            $this->context
        )['located'][$this->groups['lost']];
        $this->assertFalse($located());
        $saved = $this->dialog('lost', [
            'postcode' => '01310-200', 'street' => 'Campus & west', 'latitude' => '-23.500', 'longitude' => '-46.700',
        ] + self::PARTS);
        $this->assertTrue($saved['submitted'], $saved['html'] ?? '');
        $this->assertTrue($located());

        // The row the dialog gives back to the table shows the address, escaped once, and no editor for it.
        $cells = array_column(json_decode($saved['data'], true)['cells'], null, 'shortname');
        $cell = $cells[fields::SHORTNAME_ADDRESS];
        $this->assertTrue($cell['isreadonly']);
        $this->assertStringContainsString('Campus &amp; west', $cell['displayvalue']);
        $this->assertStringNotContainsString('&amp;amp;', $cell['displayvalue']);
        $this->assertStringNotContainsString('23.5', json_encode($cell));
    }
}
