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

/**
 * A synchronous hold on Moodle's pending-JavaScript counter, the one Behat waits on.
 *
 * M.util.js_pending is what core/pending itself calls; it is on every page and takes effect at once.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/pending
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

type PendingUtil = {js_pending: (key: string) => void, js_complete: (key: string) => void};

/**
 * Take a hold; the returned function releases it, once, however many times it is called.
 *
 * @param {string} key The name the hold is counted under.
 * @returns {Function} Releases the hold.
 */
export const hold = (key: string): (() => void) => {
    const util = (window as unknown as {M?: {util?: PendingUtil}}).M?.util;
    util?.js_pending(key);
    let held = true;

    return () => {
        if (held) {
            held = false;
            util?.js_complete(key);
        }
    };
};
