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
 * The filter bar of the bulk edit page: the family's bar (js/esm/src/bulkeditbar.ts) over the element the server drew.
 *
 * The bar draws what it is given and calls back; bulkedit.js keeps what is in force and draws the table. The module is
 * fetched on its own, so the table never waits for it, and one that cannot be fetched costs the bar alone. Until the
 * bar is drawn the element holds the server's skeleton.
 *
 * @module     local_groupdist/bulkedit_bar
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';

// The attribute the kit reads the bar's first data from.
const PROPS = 'data-local-groupdist-kit-props';

/**
 * Fetch the bar's module.
 *
 * @returns {Promise<Object>} The module.
 */
const fetchModule = () => new Promise((resolve, reject) => {
    window.require(['core/esm!@moodle/lms/local_groupdist/bundle'], resolve, reject);
});

/**
 * Arm the bar.
 *
 * @param {HTMLElement} element The element the bar is drawn in.
 * @param {Object} data The bar's first data.
 * @param {Object} callbacks What the page does with each press; see the kit's mount().
 * @returns {Object} update(changed), and ready, a promise of the module, or of null when it did not arrive.
 */
export const create = (element, data, callbacks) => {
    let current = data;
    let handle = null;
    const pending = new Pending('local_groupdist/bulkedit_bar:module');
    const ready = fetchModule().then((module) => {
        element.setAttribute(PROPS, JSON.stringify(current));
        handle = module.mount(element, callbacks);
        element.removeAttribute(PROPS);
        return module;
    }).catch(() => {
        element.hidden = true;
        return null;
    }).finally(() => pending.resolve());

    return {
        update: (changed) => {
            current = {...current, ...changed};
            if (handle) {
                handle.update(changed);
            }
        },
        ready,
    };
};
