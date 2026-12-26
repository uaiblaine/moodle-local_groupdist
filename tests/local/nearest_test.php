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

use local_groupdist\fixtures\address_course;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/address_course.php');

/**
 * Tests for the nearest rule with the address plugins it needs, from the stored addresses to the log.
 *
 * They are optional, so a site without them skips these tests: allocator_nearest_test
 * and proximity_test hold what can be held there.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\local\proximity::class)]
#[CoversClass(\local_groupdist\local\distribution::class)]
#[CoversClass(\local_groupdist\local\fields::class)]
#[CoversClass(\local_groupdist\local\auditreader::class)]
final class nearest_test extends \advanced_testcase {
    use address_course;

    /**
     * Build a distribution with one nearest rule.
     *
     * @param array $rule Keys of the rule to change.
     * @param array $overrides Options to change.
     * @return distribution The distribution.
     */
    private function build(array $rule = [], array $overrides = []): distribution {
        return distribution::build($this->options($rule, $overrides), $this->context);
    }

    /**
     * The nearest warnings of a distribution, as type => count.
     *
     * @param distribution $distribution The distribution.
     * @return int[] The counts.
     */
    private function warnings(distribution $distribution): array {
        return array_intersect_key(
            array_column($distribution->warnings, 'count', 'type'),
            array_flip(nearesttext::WARNING_TYPES)
        );
    }

    /**
     * The address field is created once beside the others, comes back, and goes with the plugin.
     */
    public function test_the_address_field_is_provisioned(): void {
        global $DB;

        $field = fields::get_address_field();
        $this->assertSame('address', $field->get('type'));
        $this->assertSame('Address', $field->get('name'));
        $this->assertSame(
            (int) fields::get_seats_field()->get('categoryid'),
            (int) $field->get('categoryid')
        );
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        $this->assertSame(1, $DB->count_records('customfield_field', ['shortname' => fields::SHORTNAME_ADDRESS]));

        // It heals by itself, as the other two do.
        \core_customfield\api::delete_field_configuration($field);
        fields::reset_field_cache();
        $this->assertNull(fields::get_address_field());
        fields::ensure_fields_exist();
        $this->assertNotNull(fields::get_address_field());

        fields::delete_provisioned_fields();
        $this->assertFalse($DB->record_exists('customfield_field', ['shortname' => fields::SHORTNAME_ADDRESS]));

        // With the type switched off it is not created, and the others are.
        \core\plugininfo\customfield::enable_plugin('address', 0);
        fields::ensure_fields_exist();
        $this->assertNotNull(fields::get_location_field());
        $this->assertFalse($DB->record_exists('customfield_field', ['shortname' => fields::SHORTNAME_ADDRESS]));
        $this->assertFalse(proximity::is_available());
    }

    /**
     * The address is a column of the bulk edit table and of its Distribution set, read only there.
     */
    public function test_the_address_is_a_column_of_the_bulk_edit(): void {
        $catalogue = bulkedit_columns::catalogue($this->context);
        $key = bulkedit_columns::field_key((int) fields::get_address_field()->get('id'));
        $columns = array_column($catalogue, null, 'key');
        $this->assertFalse($columns[$key]['editable']);
        $sets = array_column(bulkedit_columns::sets($catalogue), 'keys', 'key');
        $this->assertContains($key, $sets['distribution']);
    }

    /**
     * Everybody goes to the nearest campus, and nothing of an address is in what the run hands on or records.
     */
    public function test_a_run_by_distance(): void {
        global $DB;

        $north = $this->enrol('-23.411');
        $south = $this->enrol('-23.622');
        $nowhere = $this->enrol(null);
        $distribution = $this->build([], ['groupids' => [$this->groups['north'], $this->groups['south']]]);

        $assignments = $distribution->allocation->assignments;
        $this->assertContains($north, $assignments[$this->groups['north']]);
        $this->assertContains($south, $assignments[$this->groups['south']]);
        $this->assertSame([distribution::WARNING_NOLOCATION => 1], $this->warnings($distribution));
        $facts = $distribution->allocation->nearest[0];
        $this->assertSame(['measured' => 1, 'metres' => 1223, 'longest' => 1223, 'nearest' => 1], $facts[$this->groups['north']]);
        $this->assertSame(2446, $facts[$this->groups['south']]['longest']);

        $runid = runlog::create($distribution, 2, $this->context);
        $record = [
            $distribution,
            $DB->get_record('local_groupdist_run', ['id' => $runid]),
            array_values($DB->get_records('local_groupdist_run_user', ['runid' => $runid])),
        ];
        $told = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (['Rua Secreta', 'Campus north', '23.41', '23.62', '23.4', '46.6', 'ChIJ'] as $secret) {
            $this->assertStringNotContainsString($secret, $told);
        }
        // The log keeps no distance either: the plan has them per group only.
        $logged = json_encode(array_slice($record, 1));
        $this->assertStringNotContainsString('1223', $logged);
        $this->assertStringNotContainsString('2446', $logged);
        foreach ([$north, $south, $nowhere] as $userid) {
            $row = $DB->get_record('local_groupdist_run_user', ['runid' => $runid, 'userid' => $userid]);
            $this->assertSame('[""]', $row->valuesjson);
        }
    }

    /**
     * Whoever may read the field measures from the homes; whoever may only use a distance, from a cell of about one kilometre.
     */
    public function test_a_distance_without_the_address_is_coarse(): void {
        // Two homes some 700 metres apart, in one cell.
        $this->enrol('-23.411');
        $this->enrol('-23.418');
        $this->hide_field();
        $facts = fn(): array => $this->build([], ['groupids' => [$this->groups['north']]])
            ->allocation->nearest[0][$this->groups['north']];
        $source = 'profile_' . $this->fieldid;

        $this->setUser($this->staff(['moodle/user:viewalldetails']));
        $this->assertSame(proximity::EXACT, proximity::get_precision($source, $this->context));
        $this->assertSame(['measured' => 2, 'metres' => 3225, 'longest' => 2002, 'nearest' => 2], $facts());

        $this->setUser($this->staff(['local/address:usedistance']));
        $this->assertSame(proximity::CELL, proximity::get_precision($source, $this->context));
        // From the cell, the two are as far as each other.
        $coarse = $facts();
        $this->assertSame(2, $coarse['measured']);
        $this->assertSame(2 * $coarse['longest'], $coarse['metres']);
    }

    /**
     * Who may put the rule into a run: a reader of the field or a holder of the capability, who sees the groups' fields.
     */
    public function test_who_may_measure_from_the_addresses(): void {
        $may = fn(): bool => access::may_apply($this->options(), $this->context);
        $offered = fn(): array => array_column(proximity::get_sources($this->context), 'precision', 'label');

        // A teacher reads a field everybody sees, and does not read a private one.
        $this->setUser($this->staff());
        $this->assertTrue($may());
        $this->assertSame(['Home & address' => 'exact'], $offered());
        $this->hide_field();
        $this->assertFalse($may());
        $this->assertSame([], $offered());
        $this->assertSame('', profilefields::get_label('profile_' . $this->fieldid, $this->context));

        $this->setUser($this->staff(['local/address:usedistance']));
        $this->assertTrue($may());
        $this->assertSame(['Home & address' => 'cell'], $offered());
        $this->assertSame('Home & address', profilefields::get_label('profile_' . $this->fieldid, $this->context));
        // The capability is for a distance: it opens the field to no other use.
        $this->assertFalse(profilefields::is_allowed('profile_' . $this->fieldid, $this->context));

        // Without the right to see the groups' fields a distance would tell where the groups are.
        $this->setUser($this->staff(['local/address:usedistance'], ['moodle/course:managegroups']));
        $this->assertTrue(access::may_distribute($this->context));
        $this->assertFalse($may());

        // The site lost the library since the run was queued: refused, and not applied without its rule.
        $this->setAdminUser();
        $this->assertTrue($may());
        proximity::replace_library('\local_address\not_installed');
        $this->assertFalse($may());
    }

    /**
     * Every distance is in the fingerprint: a plan is stale once a location moves, runs out or is removed.
     */
    public function test_the_fingerprint_covers_the_distances(): void {
        $userid = $this->enrol('-23.411');
        $fingerprint = fn(): string => $this->build()->fingerprint;

        $before = $fingerprint();
        $this->assertSame($before, $fingerprint());
        $this->place($userid, '-23.412', ['number' => '78']);
        $moved = $fingerprint();
        $this->assertNotSame($before, $moved);

        $this->locate_group('south', '-23.601');
        $group = $fingerprint();
        $this->assertNotSame($moved, $group);

        // Google's terms end a location: the same plan, one night later, has nothing to measure from.
        $this->clock->bump(30 * DAYSECS);
        $this->assertNotSame($group, $fingerprint());
        $this->assertSame(1, $this->warnings($this->build())[distribution::WARNING_NOLOCATION]);
    }

    /**
     * The warnings count who got a group and could not be measured, and the groups nobody can be measured to.
     */
    public function test_the_warnings_of_the_rule(): void {
        global $DB;

        $this->enrol('-23.411');
        $this->enrol(null);
        // 400 km away in the same state, and 800 km away in another.
        $this->enrol('-27.000');
        $this->enrol('-30.800', ['state' => 'RS', 'city' => 'Pelotas']);
        $this->assertSame([
            distribution::WARNING_NOLOCATION => 1,
            distribution::WARNING_NOARRIVAL => 2,
            distribution::WARNING_NOGROUPLOCATION => 1,
        ], $this->warnings($this->build()));

        // Each arrival point measures its own visitors.
        $city = $this->build(['arrivalcity' => '-23.590, -46.600']);
        $this->assertSame(1, $this->warnings($city)[distribution::WARNING_NOARRIVAL]);
        $both = $this->build(['arrivalcity' => '-23.590, -46.600', 'arrivalstate' => '-23.410, -46.600']);
        $this->assertArrayNotHasKey(distribution::WARNING_NOARRIVAL, $this->warnings($both));
        $this->assertSame(1112, $both->allocation->nearest[0][$this->groups['south']]['longest']);
        $this->assertSame(2, $both->allocation->nearest[0][$this->groups['north']]['measured']);

        // Somebody left without a group was allocated by no rule at all.
        \core_group\customfield\group_handler::create()->instance_form_save((object) [
            'id' => $this->groups['north'],
            'customfield_' . fields::SHORTNAME_SEATS => 1,
        ]);
        $full = $this->build([], ['useseats' => true, 'groupids' => [$this->groups['north']]]);
        $this->assertCount(3, $full->allocation->unassigned);
        $this->assertSame([], $this->warnings($full));
        $this->assertSame(1, $DB->count_records('groups', ['courseid' => $this->course->id, 'name' => 'lost']));
    }

    /**
     * A candidate who stays in a selected group is not measured and counts in no warning.
     */
    public function test_a_member_who_stays_is_not_measured(): void {
        $staying = $this->enrol('-23.411');
        $this->enrol('-23.411');
        $lost = $this->enrol(null);
        foreach ([$staying, $lost] as $userid) {
            groups_add_member($this->groups['south'], $userid);
        }
        $distribution = $this->build([], ['ignoregrouped' => false]);
        $this->assertSame(1, array_sum(array_column($distribution->allocation->nearest[0], 'measured')));
        $this->assertArrayNotHasKey(distribution::WARNING_NOLOCATION, $this->warnings($distribution));

        // Where they live is no part of the plan, so it is not read: the plan stands when they move.
        $this->place($staying, '-23.300', ['number' => '78']);
        $this->assertSame($distribution->fingerprint, $this->build([], ['ignoregrouped' => false])->fingerprint);
    }

    /**
     * The figures shown before a run, for whoever may use the field and nobody else.
     */
    public function test_the_coverage(): void {
        $source = 'profile_' . $this->fieldid;
        $located = $this->enrol('-23.411');
        $expired = $this->enrol('-23.411');
        $none = $this->enrol(null);
        $removed = $this->enrol('-23.411');
        $line = \local_address\address::from_parts(self::PARTS);
        \local_address\api::save(
            'profilefield_address',
            $this->fieldid,
            $removed,
            $removed,
            $line->to_line(),
            $line,
            ['remove' => 1]
        );
        $this->clock->bump(20 * DAYSECS);
        $this->place($located, '-23.412', ['number' => '78']);
        $this->clock->bump(10 * DAYSECS);

        $userids = [$located, $expired, $none, $removed];
        $coverage = proximity::get_coverage($source, $userids, array_values($this->groups), $this->context);
        $this->assertSame([
            'people' => ['total' => 4, 'located' => 1, 'city' => 0, 'expired' => 1, 'removed' => 1, 'none' => 1],
            'groups' => ['total' => 3, 'located' => 2],
            'renewable' => 1,
            'canrenew' => false,
        ], $coverage);

        // With a key of the server the site can ask again, once per location that ran out.
        set_config('serverkey', 'fake-server-key', 'local_address');
        set_config('refreshlimit', 100, 'local_address');
        $this->assertTrue(proximity::get_coverage($source, $userids, [], $this->context)['canrenew']);
        $this->assertSame(1, proximity::request_renewal($source, $userids, array_values($this->groups), $this->context));

        $this->hide_field();
        $this->setUser($this->staff());
        foreach (['get_coverage', 'request_renewal'] as $method) {
            try {
                proximity::$method($source, $userids, [], $this->context);
                $this->fail($method . ' answered somebody who may not use the field.');
            } catch (\invalid_parameter_exception $exception) {
                $this->assertSame('affinityrules', $exception->debuginfo);
            }
        }
    }

    /**
     * Record a run and read it as the current user.
     *
     * @param array $rule Keys of the rule to change.
     * @return \stdClass The run.
     */
    private function record(array $rule = []): \stdClass {
        global $DB;
        return $DB->get_record('local_groupdist_run', ['id' => runlog::create($this->build($rule), 2, $this->context)]);
    }

    /**
     * What the log tells the current user of a run: the rule, its warnings and every "Why here?".
     *
     * @param \stdClass $run The run.
     * @return string The text.
     */
    private function told(\stdClass $run): string {
        $reader = new auditreader($run, $this->context);
        $lines = array_merge(array_column($reader->get_rule_info(), 'details'), array_column($reader->get_warnings(), 'message'));
        foreach ($this->groups as $groupid) {
            foreach ($reader->has_section($groupid) ? $reader->get_members($groupid, '', 0, 50)['members'] : [] as $member) {
                $lines = array_merge($lines, array_column($member['why'], 'text'));
            }
        }
        return implode("\n", $lines);
    }

    /**
     * The log words the rule and its warnings for who may use the address, and masks them for who may not.
     */
    public function test_the_log_of_the_rule(): void {
        $this->enrol('-23.411');
        $this->enrol(null);
        $this->enrol(null);
        $run = $this->record(['arrivalcity' => 'Coach station', 'tolerance' => 3]);
        $rule = 'Home & address → nearest group, in steps of 3 km; who lives more than 100 km away is measured from '
            . '"Coach station" (another city)';

        $told = $this->told($run);
        $this->assertStringContainsString($rule, $told);
        $this->assertStringContainsString('2 participants have no known location in "Home & address"', $told);
        $this->assertStringContainsString('1 selected group has no located address', $told);
        $this->assertStringContainsString('The log does not keep the distance of each participant.', $told);
        $this->assertStringNotContainsString('No rule constrained', $told);

        // The run is still read once the library is gone, by who may read the field.
        proximity::replace_library('\local_address\not_installed');
        $this->assertSame($told, $this->told($run));
        proximity::replace_library(null);

        $this->hide_field();
        $this->setUser($this->staff());
        $masked = $this->told($run);
        $this->assertStringNotContainsString('Coach station', $masked);
        $this->assertDoesNotMatchRegularExpression('/\d participants?|\d selected|3 km/', $masked);
        $this->assertStringContainsString('Some participants have no known location', $masked);
        $this->assertStringContainsString('value hidden from you', $masked);

        // Whoever may use a distance reads the rule: it holds nobody's address. Without the groups' fields they do not.
        $this->setUser($this->staff(['local/address:usedistance']));
        $this->assertStringContainsString($rule, $this->told($run));
        $this->setUser($this->staff(['local/address:usedistance'], ['moodle/course:managegroups']));
        $this->assertStringNotContainsString($rule, $this->told($run));
    }

    /**
     * A reader from whom a group is hidden is told of the groups they see.
     */
    public function test_the_log_counts_the_groups_the_reader_sees(): void {
        global $DB;

        $this->enrol('-23.411');
        $run = $this->record();
        $reader = $this->staff();
        $this->setUser($reader);
        $this->assertStringContainsString('selected group has no located address', $this->told($run));

        $DB->set_field('groups', 'visibility', GROUPS_VISIBILITY_NONE, ['id' => $this->groups['lost']]);
        $this->setUser($this->staff([], ['moodle/course:viewhiddengroups']));
        $this->assertStringNotContainsString('no located address', $this->told($run));
    }

    /**
     * A recorded rule from another site's file that does not read says nothing and breaks nothing.
     */
    public function test_the_log_survives_a_malformed_rule(): void {
        $this->enrol(null);
        $run = $this->record();
        foreach ([['tolerance' => 'x'], ['far' => [1]], ['arrivalcity' => 5], ['source' => 'city']] as $damage) {
            $envelope = json_decode($run->rulesjson, true);
            $envelope['rules'][0] = $damage + $envelope['rules'][0];
            $damaged = clone $run;
            $damaged->rulesjson = json_encode($envelope);
            $told = $this->told($damaged);
            $this->assertStringNotContainsString('in steps of', $told);
            $this->assertStringNotContainsString('participant has no known location', $told);
        }
        $this->assertStringContainsString('1 participant has no known location', $this->told($run));
    }
}
