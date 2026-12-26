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

namespace local_groupdist\external;

use core_external\external_api;
use local_groupdist\event\locations_requested;
use local_groupdist\fixtures\address_course;
use local_groupdist\local\fields;
use local_groupdist\local\proximity;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/address_course.php');

/**
 * Tests for the two web services about the addresses of a nearest rule, through the full external stack.
 *
 * They are skipped without the optional address plugins; door_rules_test enters both services everywhere.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_groupdist\external\address_ws::class)]
#[CoversClass(\local_groupdist\external\get_address_coverage::class)]
#[CoversClass(\local_groupdist\external\locate_addresses::class)]
#[CoversClass(\local_groupdist\event\locations_requested::class)]
final class address_services_test extends \advanced_testcase {
    use address_course;

    /** @var string[] Both services. */
    private const SERVICES = ['local_groupdist_get_address_coverage', 'local_groupdist_locate_addresses'];

    /**
     * Call a service as the current user.
     *
     * @param string $function Its name.
     * @param array $args Arguments to change.
     * @return array The response.
     */
    private function call(string $function, array $args = []): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function($function, $args + [
            'courseid' => (int) $this->course->id,
            'groupids' => implode(',', $this->groups),
            'source' => 'profile_' . $this->fieldid,
        ]);
    }

    /**
     * The coverage as the current user is told it.
     *
     * @param array $args Arguments to change.
     * @return array The data.
     */
    private function coverage(array $args = []): array {
        $response = $this->call(self::SERVICES[0], $args);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        return $response['data'];
    }

    /**
     * Switch on the renewal of expired locations.
     */
    private function allow_renewal(): void {
        set_config('serverkey', 'fake-server-key', 'local_address');
        set_config('refreshlimit', 100, 'local_address');
    }

    /**
     * How many renewals the library has queued.
     *
     * @return int The count of its tasks.
     */
    private function queued_tasks(): int {
        return count(\core\task\manager::get_adhoc_tasks('\local_address\task\refresh_locations'));
    }

    /**
     * The figures are of who the filters let in and is in no selected group, and nothing of anybody is told.
     */
    public function test_the_coverage_counts_who_would_be_placed(): void {
        global $DB;

        $member = $this->enrol('-23.411');
        groups_add_member($this->groups['south'], $member);
        $this->enrol('-23.411');
        $this->enrol(null);
        $manager = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->place((int) $manager->id, '-23.411');

        $told = $this->coverage();
        $this->assertSame(['total' => 3, 'located' => 2, 'city' => 0, 'expired' => 0, 'none' => 1], $told['people']);
        $this->assertSame(['total' => 3, 'located' => 2], $told['groups']);
        $this->assertSame('2 of 3 participants located, 2 of 3 groups.', $told['summary']);
        $this->assertSame(['1 participant has no address that can be located.'], $told['gaps']);
        $this->assertFalse($told['complete']);
        foreach (['Secreta', 'Campus', '23.4', '46.6', 'P00'] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($told, JSON_UNESCAPED_UNICODE));
        }

        // The filters of the form, and only the groups that were selected.
        $studentid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        $told = $this->coverage(['roleid' => $studentid, 'groupids' => (string) $this->groups['north']]);
        $this->assertSame(['total' => 3, 'located' => 2], array_slice($told['people'], 0, 2));
        $this->assertSame(['total' => 1, 'located' => 1], $told['groups']);

        $cohort = $this->getDataGenerator()->create_cohort();
        cohort_add_member($cohort->id, $manager->id);
        $told = $this->coverage(['cohortid' => (int) $cohort->id, 'groupids' => (string) $this->groups['north']]);
        $this->assertSame(['total' => 1, 'located' => 1], array_slice($told['people'], 0, 2));
        $this->assertTrue($told['complete']);
        $this->assertSame([], $told['gaps']);
    }

    /**
     * Whoever may not use the address field is told nothing and queues nothing, and whoever may is served.
     */
    public function test_only_who_may_use_the_field_is_answered(): void {
        $this->enrol('-23.411');
        $this->clock->bump(30 * DAYSECS);
        $this->allow_renewal();
        $this->hide_field();

        // Staff who distribute in the course, and may not read the field.
        $this->setUser($this->staff());
        $this->assertTrue(\local_groupdist\local\access::may_distribute($this->context));
        foreach (self::SERVICES as $service) {
            $response = $this->call($service);
            $this->assertTrue($response['error'], $service);
            $this->assertSame('invalidparameter', $response['exception']->errorcode);
        }
        $this->assertSame(0, $this->queued_tasks());

        // Who may measure without reading is answered, and told that it is approximate.
        $this->setUser($this->staff(['local/address:usedistance']));
        $told = $this->coverage();
        $this->assertSame(1, $told['people']['expired']);
        $this->assertStringContainsString('approximate', $told['approximate']);
        $this->assertFalse($this->call(self::SERVICES[1])['error']);
        $this->assertSame(1, $this->queued_tasks());

        // A reader of the field measures from the addresses.
        $this->setUser($this->staff(['moodle/user:viewalldetails']));
        $this->assertSame('', $this->coverage()['approximate']);
    }

    /**
     * Without the capability to distribute neither service answers, whatever else the caller may do.
     */
    public function test_only_who_distributes_is_answered(): void {
        $this->enrol('-23.411');
        $this->clock->bump(30 * DAYSECS);
        $this->allow_renewal();
        $this->setUser($this->staff([], ['local/groupdist:distribute']));
        $this->assertNotSame([], proximity::get_sources($this->context));
        foreach (self::SERVICES as $service) {
            $response = $this->call($service);
            $this->assertTrue($response['error'], $service);
            $this->assertSame('nopermissions', $response['exception']->errorcode);
        }
        $this->assertSame(0, $this->queued_tasks());

        $this->setUser($this->staff());
        foreach (self::SERVICES as $service) {
            $this->assertFalse($this->call($service)['error'], $service);
        }
        $this->assertSame(1, $this->queued_tasks());
    }

    /**
     * A cohort the caller may not see, a role outside the menu and a source that is no address are refused.
     */
    public function test_the_other_choices_are_judged_as_the_preview_judges_them(): void {
        global $DB;

        $hidden = $this->getDataGenerator()->create_cohort(['visible' => 0]);
        $admin = $this->getDataGenerator()->create_role(['archetype' => '']);
        $shown = $this->getDataGenerator()->create_cohort(['visible' => 1]);
        $text = $this->getDataGenerator()->create_custom_profile_field([
            'shortname' => 'plain', 'name' => 'Plain', 'datatype' => 'text', 'visible' => PROFILE_VISIBLE_ALL,
        ]);
        $this->setUser($this->staff());
        foreach (self::SERVICES as $service) {
            foreach (
                [['cohortid' => (int) $hidden->id], ['roleid' => $admin], ['source' => 'profile_' . $text->id],
                    ['source' => 'city'], ['source' => 'group_' . $this->groups['north']]] as $choice
            ) {
                $response = $this->call($service, $choice);
                $this->assertTrue($response['error'], $service . json_encode($choice));
                $this->assertSame('invalidparameter', $response['exception']->errorcode);
            }
            $this->assertFalse($this->call($service, ['cohortid' => (int) $shown->id])['error']);
        }
        $this->assertTrue($DB->record_exists('cohort', ['id' => $hidden->id]));
    }

    /**
     * A group of another course, or one the caller may not see, is not counted.
     */
    public function test_a_group_out_of_reach_is_not_counted(): void {
        global $DB;

        $other = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_group(['courseid' => $other->id]);
        $this->setUser($this->staff([], ['moodle/course:viewhiddengroups']));
        $groupids = implode(',', $this->groups) . ',' . $foreign->id;
        $this->assertSame(['total' => 3, 'located' => 2], $this->coverage(['groupids' => $groupids])['groups']);
        $DB->set_field('groups', 'visibility', GROUPS_VISIBILITY_NONE, ['id' => $this->groups['north']]);
        $this->assertSame(['total' => 2, 'located' => 1], $this->coverage(['groupids' => $groupids])['groups']);
    }

    /**
     * With no group located the line says what is missing, and links to it only who may fill it in.
     */
    public function test_groups_without_an_address_are_asked_for(): void {
        $only = ['groupids' => (string) $this->groups['lost']];
        $told = $this->coverage($only);
        $this->assertStringContainsString('The groups need an address', $told['groupsneeded']);
        $this->assertStringContainsString('/local/groupdist/bulkedit.php?id=' . $this->course->id, $told['groupsurl']);
        $this->assertStringContainsString('scope=all', $told['groupsurl']);

        // Core's view capability shows the groups' fields without the right to edit them.
        $this->setUser($this->staff(['moodle/course:view'], ['moodle/course:managegroups']));
        $told = $this->coverage($only);
        $this->assertStringContainsString('The groups need an address', $told['groupsneeded']);
        $this->assertSame('', $told['groupsurl']);

        // One located group is enough to measure to.
        $told = $this->coverage();
        $this->assertSame(['', ''], [$told['groupsneeded'], $told['groupsurl']]);
    }

    /**
     * That somebody removed their location is not told apart from having none.
     */
    public function test_a_removed_location_is_not_told_apart(): void {
        $this->enrol(null);
        $removed = $this->enrol('-23.411');
        $address = \local_address\address::from_parts(self::PARTS);
        $line = $address->to_line();
        \local_address\api::save('profilefield_address', $this->fieldid, $removed, $removed, $line, $address, ['remove' => 1]);
        // The premise: the engine does tell them apart.
        $figures = proximity::get_coverage('profile_' . $this->fieldid, [$removed], [], $this->context);
        $this->assertSame(1, $figures['people']['removed']);

        $told = $this->coverage();
        $this->assertSame(2, $told['people']['none']);
        $this->assertArrayNotHasKey('removed', $told['people']);
        $this->assertSame(['2 participants have no address that can be located.'], $told['gaps']);
    }

    /**
     * The expired locations can be asked for where the site can renew them: one event, with a count and nobody's id.
     */
    public function test_expired_locations_are_asked_for_again(): void {
        $this->enrol('-23.411');
        $this->enrol('-23.422', ['number' => '78']);
        $this->clock->bump(30 * DAYSECS);

        // A site without a server key offers nothing, and a call changes nothing.
        $told = $this->coverage();
        $this->assertSame(2, $told['renewable']);
        $this->assertFalse($told['canlocate']);
        $this->assertSame(['2 locations have expired.'], $told['gaps']);
        $sink = $this->redirectEvents();
        $nothing = $this->call(self::SERVICES[1])['data'];
        $this->assertSame(0, $nothing['queued']);
        $this->assertStringContainsString('no expired location', $nothing['message']);
        $this->assertSame([], $sink->get_events());
        $this->assertSame(0, $this->queued_tasks());

        $this->allow_renewal();
        $this->assertTrue($this->coverage()['canlocate']);
        $done = $this->call(self::SERVICES[1])['data'];
        $this->assertSame(2, $done['queued']);
        $this->assertStringStartsWith('2 locations will be asked for again', $done['message']);
        $this->assertSame(1, $this->queued_tasks());
        $events = array_values(array_filter($sink->get_events(), fn($event): bool => $event instanceof locations_requested));
        $this->assertCount(1, $events);
        $this->assertSame(['source' => 'profile_' . $this->fieldid, 'queued' => 2], $events[0]->other);
        $this->assertSame($this->context->id, $events[0]->contextid);
        $this->assertStringContainsString("'2' expired locations", $events[0]->get_description());
        $this->assertSame('Expired locations requested', $events[0]->get_name());
        $this->assertStringContainsString('/group/index.php', $events[0]->get_url()->out(false));
    }

    /**
     * Without the library both services refuse, as the preview refuses the rule.
     */
    public function test_a_site_without_the_library_answers_nobody(): void {
        $this->assertFalse($this->call(self::SERVICES[0])['error']);
        proximity::replace_library('\local_address\not_installed');
        foreach (self::SERVICES as $service) {
            $this->assertSame('invalidparameter', $this->call($service)['exception']->errorcode);
        }
        $this->assertNotNull(fields::get_address_field());
    }
}
