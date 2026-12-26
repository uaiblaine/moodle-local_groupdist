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

namespace local_groupdist\fixtures;

use local_groupdist\local\fields;
use local_groupdist\local\options;
use local_groupdist\local\proximity;

/**
 * A course whose participants and groups have addresses, for the tests of the nearest rule.
 *
 * It needs the three optional plugins, and a test that uses it is skipped where
 * one is missing.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait address_course {
    /** @var int The moment every test starts at. */
    private const NOW = 1790000000;

    /** @var string[] An address with nothing that locates it. */
    private const PARTS = ['country' => 'BR', 'state' => 'SP', 'city' => 'São Paulo', 'street' => 'Rua Secreta', 'number' => '77'];

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \core\context\course Its context. */
    private \core\context\course $context;

    /** @var int[] The group ids by name: 'north' and 'south' are about 22 km apart, 'lost' has no address. */
    private array $groups = [];

    /** @var int The home address profile field. */
    private int $fieldid;

    /** @var \core\clock The frozen clock. */
    private \core\clock $clock;

    /**
     * A course with three groups, two of them located, and the home address field.
     */
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->dirroot . '/user/profile/lib.php');
        require_once($CFG->dirroot . '/group/lib.php');

        parent::setUp();
        if (!proximity::is_available()) {
            $this->markTestSkipped('Needs local_address, profilefield_address and customfield_address installed.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->clock = $this->mock_clock_with_frozen(self::NOW);
        set_config('google', 1, 'local_address');
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->context = \core\context\course::instance($this->course->id);
        fields::reset_field_cache();
        fields::ensure_fields_exist();
        foreach (['north' => '-23.400', 'south' => '-23.600', 'lost' => null] as $name => $latitude) {
            $this->groups[$name] = (int) $generator->create_group(['courseid' => $this->course->id, 'name' => $name])->id;
            if ($latitude !== null) {
                $this->locate_group($name, $latitude);
            }
        }
        $this->fieldid = (int) $generator->create_custom_profile_field([
            'shortname' => 'home', 'name' => 'Home & address', 'datatype' => 'address', 'param1' => 'BR',
            'visible' => PROFILE_VISIBLE_ALL,
        ])->id;
    }

    /**
     * Give the real library back.
     */
    protected function tearDown(): void {
        proximity::replace_library(null);
        fields::reset_field_cache();
        parent::tearDown();
    }

    /**
     * Save a group's address with typed coordinates, as its form does.
     *
     * @param string $name The group.
     * @param string $latitude Its latitude.
     */
    private function locate_group(string $name, string $latitude): void {
        \core_group\customfield\group_handler::create()->instance_form_save((object) [
            'id' => $this->groups[$name],
            'customfield_' . fields::SHORTNAME_ADDRESS => ['street' => 'Campus ' . $name] + self::PARTS + [
                'latitude' => $latitude,
                'longitude' => '-46.600',
            ],
        ]);
    }

    /**
     * Enrol a participant who lives somewhere.
     *
     * @param string|null $latitude The latitude of their home, null for an address nothing locates.
     * @param array $parts Parts of the address to change.
     * @return int The user id; their last names keep the order.
     */
    private function enrol(?string $latitude, array $parts = []): int {
        static $count = 0;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'lastname' => sprintf('P%03d', $count++),
        ]);
        $this->place((int) $user->id, $latitude, $parts);
        return (int) $user->id;
    }

    /**
     * Store somebody's address, with a place of Google's.
     *
     * @param int $userid The person.
     * @param string|null $latitude The latitude, null for an address nothing locates.
     * @param array $parts Parts of the address to change.
     */
    private function place(int $userid, ?string $latitude, array $parts = []): void {
        $address = \local_address\address::from_parts($parts + self::PARTS);
        profile_save_data((object) ['id' => $userid, 'profile_field_home' => $address->to_line()]);
        \local_address\api::save(
            'profilefield_address',
            $this->fieldid,
            $userid,
            $userid,
            $address->to_line(),
            $address,
            $latitude === null ? [] : [
                'placeid' => 'ChIJfake-' . $userid,
                'latitude' => $latitude,
                'longitude' => '-46.600',
                'accuracy' => 'building',
                'locatedfor' => $address->location_key(),
                'consent' => 1,
            ]
        );
    }

    /**
     * The distribution options with one nearest rule.
     *
     * @param array $rule Keys of the rule to change.
     * @param array $overrides Options to change.
     * @return options The options.
     */
    private function options(array $rule = [], array $overrides = []): options {
        return options::from_array($overrides + [
            'courseid' => (int) $this->course->id,
            'groupids' => array_values($this->groups),
            'allocateby' => options::ALLOCATE_LASTNAME,
            'ignoregrouped' => true,
            'onlyactive' => true,
            'affinityrules' => [$rule + [
                'source' => 'profile_' . $this->fieldid,
                'mode' => options::AFFINITY_NEAREST,
            ]],
            'seed' => 7,
        ]);
    }

    /**
     * A member of staff of the course.
     *
     * @param string[] $grant Capabilities to allow them in the course.
     * @param string[] $prohibit Capabilities to prohibit.
     * @return \stdClass The user.
     */
    private function staff(array $grant = [], array $prohibit = []): \stdClass {
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roleid = $this->getDataGenerator()->create_role();
        foreach ([[$grant, CAP_ALLOW], [$prohibit, CAP_PROHIBIT]] as [$capabilities, $permission]) {
            foreach ($capabilities as $capability) {
                assign_capability($capability, $permission, $roleid, $this->context->id);
            }
        }
        role_assign($roleid, $user->id, $this->context->id);
        return $user;
    }

    /**
     * Hide the home address from everybody who may not see every detail of the users.
     */
    private function hide_field(): void {
        global $DB;
        $DB->set_field('user_info_field', 'visible', PROFILE_VISIBLE_PRIVATE, ['id' => $this->fieldid]);
    }
}
