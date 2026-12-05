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

use core\lock\lock;
use core\lock\lock_factory;

/**
 * A lock factory that answers every request the way a contended one does.
 *
 * Contention cannot be staged from inside a single PHPUnit process - there is
 * no second request to hold the lock - so the factory itself is replaced. It is
 * installed through `$CFG->lock_factory`, which is core's own seam
 * (`\core\lock\lock_config::get_lock_factory_class()` reads it), so the code
 * under test (`apply.php` and the adhoc apply task) runs as it is: nothing is
 * subclassed and no method is overridden. It refuses every lock of every type,
 * so a test installs it only around the call it is about.
 *
 * `is_available()` has to answer true or `get_lock_factory()` throws before the
 * refusal can be observed, which is the whole point of this class.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refusing_lock_factory implements lock_factory {
    /** @var array Resources this factory was asked to lock, in the order asked. */
    public static $asked = [];

    /** @var string The lock type this factory was built for. */
    protected $type;

    /**
     * Build the factory for one lock type.
     *
     * @param string $type Unique namespace for the locks this factory would generate.
     */
    public function __construct($type) {
        $this->type = $type;
    }

    /**
     * Whether waiting for a lock can be bounded by a timeout.
     *
     * @return bool
     */
    public function supports_timeout() {
        return true;
    }

    /**
     * Whether a lock would be released when the process ends.
     *
     * @return bool
     */
    public function supports_auto_release() {
        return true;
    }

    /**
     * Whether this factory can be used in this environment.
     *
     * @return bool
     */
    public function is_available() {
        return true;
    }

    /**
     * Refuse the lock, as a real factory does when another request holds it.
     *
     * @param string $resource Identifier for the lock.
     * @param int $timeout Seconds to wait for the lock before giving up.
     * @param int $maxlifetime Seconds before a stale lock may be reclaimed.
     * @return \core\lock\lock|bool Always false.
     */
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        self::$asked[] = $resource;

        return false;
    }

    /**
     * Release a lock this factory never handed out.
     *
     * @param \core\lock\lock $lock The lock to release.
     * @return bool
     */
    public function release_lock(lock $lock) {
        return true;
    }
}
