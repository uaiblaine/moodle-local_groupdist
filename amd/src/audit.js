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
 * Audit report enhancement: live search over a run's group sections, paging
 * swapped in place, and lazy loading of long group memberships.
 *
 * Every control this module drives already works without it — the search boxes
 * are a GET form, the paging bar is a set of links and each group's "show
 * more" is a link to that group's own page. Enhancing rather than replacing
 * them keeps the report bookmarkable and reload-safe, which matters more here
 * than on the preview screen: this is an immutable record under Course →
 * Reports, not a transient computation.
 *
 * A run may carry thousands of participants across hundreds of groups, so only
 * ever one page of sections is in the document.
 *
 * @module     local_groupdist/audit
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getString} from 'core/str';

const SELECTORS = {
    REGION: '[data-region="local-groupdist-audit"]',
    FILTERS: '[data-region="filters"]',
    USERQUERY: '[data-region="userquery"]',
    GROUPQUERY: '[data-region="groupquery"]',
    SECTIONS: '[data-region="sections"]',
    SECTION: '[data-region="section"]',
    MEMBERS: '[data-region="members"]',
    SECTIONMORE: '[data-region="sectionmore"]',
    COUNTER: '[data-region="counter"]',
    EMPTY: '[data-region="empty"]',
    PAGINGBAR: '[data-region="pagingbar"]',
    LOADMEMBERS: '[data-action="loadmembers"]',
    SECTIONNAME: '[data-region="sectionname"]',
    MEMBER: '[data-region="member"]',
};

const DEBOUNCE_MS = 400;

const state = {
    config: null,
    // Raised by every search or page asked for: only the last one is drawn.
    request: 0,
    // The search the sections on screen answer, which the boxes may already have left behind.
    query: {userquery: '', groupquery: ''},
    timer: null,
};

/**
 * The current search box values.
 *
 * @param {Element} root The audit region.
 * @returns {Object} Keys userquery and groupquery.
 */
const queries = (root) => {
    const user = root.querySelector(SELECTORS.USERQUERY);
    const group = root.querySelector(SELECTORS.GROUPQUERY);
    return {
        userquery: user ? user.value.trim() : '',
        groupquery: group ? group.value.trim() : '',
    };
};

/**
 * Whether a search is the one the sections on screen answer.
 *
 * @param {Object} query The search: keys userquery and groupquery.
 * @returns {Boolean}
 */
const answered = (query) => {
    return query.userquery === state.query.userquery && query.groupquery === state.query.groupquery;
};

/**
 * The browser URL describing the state currently on screen.
 *
 * @param {Object} query The search the sections answer: keys userquery and groupquery.
 * @param {Number} page Zero-based page of sections.
 * @returns {String} The URL.
 */
const stateUrl = (query, page) => {
    const url = new URL(window.location.href);
    url.searchParams.set('id', state.config.courseid);
    url.searchParams.set('run', state.config.runid);
    [['uq', query.userquery], ['gq', query.groupquery], ['page', page > 0 ? String(page) : '']]
        .forEach(([key, value]) => {
            if (value === '') {
                url.searchParams.delete(key);
            } else {
                url.searchParams.set(key, value);
            }
        });
    return url.toString();
};

/**
 * The line that counts the sections on screen. A page that does not hold them all says which ones it holds.
 *
 * @param {Object} data The web service payload.
 * @returns {Promise<String>} The label.
 */
const counterLabel = (data) => {
    const count = data.sections.length;
    const {total, matchingmembers: members} = data;
    if (count === 0 || count === total) {
        return getString('auditcountergroups', 'local_groupdist', {shown: count, total, members});
    }
    return getString('auditcountergroupsrange', 'local_groupdist', {
        from: data.shown - count + 1,
        to: data.shown,
        total,
        members,
    });
};

/**
 * Load one page of sections and swap it in.
 *
 * A search typed while another is loading is sent at once; whichever answer
 * comes back, only the last request's is drawn.
 *
 * The swap removes the page link or the row the keyboard may be on: its place is
 * then the first group's name, or the line saying that nothing matched. A
 * keyboard that is anywhere else by then stays there.
 *
 * @param {Element} root The audit region.
 * @param {Number} page Zero-based page of sections.
 * @param {Boolean} push Whether the browser history gains an entry.
 * @returns {Promise<void>}
 */
const loadSections = async(root, page, push) => {
    // A search waiting for the typing to stop is what the boxes hold now, so this request carries it.
    window.clearTimeout(state.timer);
    const request = ++state.request;
    const query = queries(root);
    const region = root.querySelector(SELECTORS.SECTIONS);
    region.setAttribute('aria-busy', 'true');

    try {
        const data = await Ajax.call([{
            methodname: 'local_groupdist_get_audit_sections',
            args: {
                runid: state.config.runid,
                courseid: state.config.courseid,
                page,
                ...query,
            },
        }])[0];

        // The web service returns the count only; the label is built here from the plain number.
        const sections = await Promise.all(data.sections.map(async(section) => ({
            ...section,
            remaininglabel: await getString('auditshowmoremembers', 'local_groupdist', section.remaining),
        })));
        const {html, js} = await Templates.renderForPromise('local_groupdist/audit_sections', {
            sections,
        });
        const counter = await counterLabel(data);
        if (request !== state.request) {
            return;
        }
        state.query = query;
        const pagingbar = root.querySelector(SELECTORS.PAGINGBAR);
        const empty = root.querySelector(SELECTORS.EMPTY);
        const removed = [region, pagingbar].some((part) => part.contains(document.activeElement));
        Templates.replaceNodeContents(region, html, js);
        pagingbar.innerHTML = data.pagingbar;
        empty.hidden = data.total > 0;
        root.querySelector(SELECTORS.COUNTER).textContent = counter;
        if (removed) {
            (region.querySelector(SELECTORS.SECTIONNAME) || empty).focus();
        }

        const url = stateUrl(query, page);
        if (push) {
            window.history.pushState({page}, '', url);
        } else {
            window.history.replaceState({page}, '', url);
        }
    } catch (error) {
        if (request === state.request) {
            Notification.exception(error);
        }
    } finally {
        if (request === state.request) {
            region.removeAttribute('aria-busy');
        }
    }
};

/**
 * Append one window of members to a section card.
 *
 * The last window removes the link: a keyboard still on it goes to the first
 * member the window brought.
 *
 * @param {Element} section The section card.
 * @returns {Promise<void>}
 */
const loadMembers = async(section) => {
    const link = section.querySelector(SELECTORS.LOADMEMBERS);
    link.classList.add('disabled');

    try {
        const data = await Ajax.call([{
            methodname: 'local_groupdist_get_audit_members',
            args: {
                runid: state.config.runid,
                courseid: state.config.courseid,
                groupid: parseInt(section.dataset.groupid, 10),
                limitfrom: parseInt(section.dataset.shown, 10),
                userquery: state.query.userquery,
            },
        }])[0];

        const {html, js} = await Templates.renderForPromise('local_groupdist/audit_members', {
            members: data.members,
        });
        // Another search or page took the card away meanwhile.
        if (!section.isConnected) {
            return;
        }
        const drawn = section.querySelectorAll(SELECTORS.MEMBER).length;
        Templates.appendNodeContents(section.querySelector(SELECTORS.MEMBERS), html, js);
        section.dataset.shown = data.shown;
        section.dataset.total = data.total;

        if (data.shown >= data.total || data.members.length === 0) {
            const next = section.querySelectorAll(SELECTORS.MEMBER)[drawn];
            if (next && document.activeElement === link) {
                next.focus();
            }
            section.querySelector(SELECTORS.SECTIONMORE).remove();
            return;
        }
        link.classList.remove('disabled');
        link.textContent = await getString(
            'auditshowmoremembers',
            'local_groupdist',
            data.total - data.shown
        );
    } catch (error) {
        link.classList.remove('disabled');
        Notification.exception(error);
    }
};

/**
 * The zero-based page a paging bar link points at.
 *
 * @param {HTMLAnchorElement} link The link.
 * @returns {Number} The page, or 0 when the link carries none.
 */
const pageOf = (link) => {
    const page = new URL(link.href, window.location.origin).searchParams.get('page');
    return page === null ? 0 : parseInt(page, 10);
};

/**
 * Initialise the audit report region.
 *
 * @returns {Promise<void>}
 */
export const init = async() => {
    const root = document.querySelector(SELECTORS.REGION);
    if (!root) {
        return;
    }
    state.config = JSON.parse(root.dataset.config);
    // The default value is what the server drew the sections for; a reload may have put other text in the boxes.
    const served = (selector) => {
        const input = root.querySelector(selector);
        return input ? input.defaultValue.trim() : '';
    };
    state.query = {userquery: served(SELECTORS.USERQUERY), groupquery: served(SELECTORS.GROUPQUERY)};

    // Walking one pinned group is a server-paged view of its own; only the
    // per-section "show more" control is enhanced there.
    if (state.config.pinned < 0) {
        const form = root.querySelector(SELECTORS.FILTERS);
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            window.clearTimeout(state.timer);
            loadSections(root, 0, true);
        });
        form.addEventListener('input', (event) => {
            if (event.target.matches(`${SELECTORS.USERQUERY}, ${SELECTORS.GROUPQUERY}`)) {
                window.clearTimeout(state.timer);
                state.timer = window.setTimeout(() => loadSections(root, 0, false), DEBOUNCE_MS);
            }
        });

        root.querySelector(SELECTORS.PAGINGBAR).addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (!link) {
                return;
            }
            event.preventDefault();
            // Safari does not focus a link it follows.
            link.focus();
            // The link counts the pages of the search on screen; a text typed since then starts on its first page.
            loadSections(root, answered(queries(root)) ? pageOf(link) : 0, true);
        });

        window.addEventListener('popstate', () => {
            // The URL is the record of what was on screen, so the boxes follow
            // it back rather than the other way round.
            const params = new URL(window.location.href).searchParams;
            [[SELECTORS.USERQUERY, 'uq'], [SELECTORS.GROUPQUERY, 'gq']].forEach(([selector, key]) => {
                const input = root.querySelector(selector);
                if (input) {
                    input.value = params.get(key) || '';
                }
            });
            const page = params.get('page');
            loadSections(root, page === null ? 0 : parseInt(page, 10), false);
        });
    }

    root.addEventListener('click', (event) => {
        const link = event.target.closest(SELECTORS.LOADMEMBERS);
        if (!link) {
            return;
        }
        // Its address reloads the page: a press while the answer is on its way does nothing.
        event.preventDefault();
        if (link.classList.contains('disabled')) {
            return;
        }
        link.focus();
        loadMembers(link.closest(SELECTORS.SECTION));
    });
};
