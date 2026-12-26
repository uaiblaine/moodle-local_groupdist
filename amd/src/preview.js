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
 * Preview hydration: fetches distribution pages from the preview web service
 * and renders stats, warnings and group cards client-side — one rendering
 * path, the web service return structure is the single source of truth.
 *
 * @module     local_groupdist/preview
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getString} from 'core/str';

const SELECTORS = {
    REGION: '[data-region="local-groupdist-preview"]',
    STATS: '[data-region="stats"]',
    WARNINGS: '[data-region="warnings"]',
    GROUPS: '[data-region="groups"]',
    RULEREPORT: '[data-region="rulereport"]',
    EMPTY: '[data-region="empty"]',
    EMPTYMESSAGE: '[data-region="emptymessage"]',
    SAMPLES: '[data-region="samples"]',
    LOADMORE: '[data-action="loadmore"]',
    COUNTER: '[data-region="counter"]',
    CAPNOTE: '[data-region="capnote"]',
    SKELETONS: '[data-region="skeleton"]',
    GROUPNAME: '[data-region="groupname"]',
    FINGERPRINT: '[data-region="fingerprint"]',
    APPLY: '[data-action="apply"]',
    RESHUFFLE: '[data-action="reshuffle"]',
    SEEDINPUT: 'input[type="hidden"][name="seed"]',
};

const PAGESIZE = 5;

const state = {
    options: null,
    // Raised by every shuffle: a load started before the last one draws and stores nothing.
    load: 0,
    offset: 0,
    fingerprint: null,
    stale: false,
};

/**
 * Call the preview web service for one window of groups.
 *
 * @param {Number} limitfrom Window offset.
 * @param {Number} limitnum Window size.
 * @returns {Promise<Object>} The preview payload.
 */
const fetchPage = (limitfrom, limitnum) => Ajax.call([{
    methodname: 'local_groupdist_get_preview',
    args: {...state.options, limitfrom, limitnum},
}])[0];

/**
 * Mark a button as working, without the disabled attribute: a browser takes the focus from a disabled button
 * and leaves it on the page's body, so the keyboard would lose its place.
 *
 * @param {Element} button The button.
 * @param {Boolean} busy Whether it is working.
 */
const setBusy = (button, busy) => {
    button.classList.toggle('disabled', busy);
    if (busy) {
        button.setAttribute('aria-disabled', 'true');
    } else {
        button.removeAttribute('aria-disabled');
    }
};

/**
 * Run a button's action when it is pressed, unless the last one is still running.
 *
 * @param {Element} button The button.
 * @param {Function} action What it does.
 */
const onPress = (button, action) => button.addEventListener('click', () => {
    if (button.hasAttribute('aria-disabled')) {
        return;
    }
    // Safari does not focus a button it presses.
    button.focus();
    action();
});

/**
 * Render an alert into the warnings region.
 *
 * @param {Element} region The warnings region.
 * @param {String} message The message text.
 * @param {String} level Bootstrap alert level suffix.
 */
const addAlert = (region, message, level = 'warning') => {
    const alert = document.createElement('div');
    alert.className = 'alert alert-' + level + ' py-2 small';
    alert.setAttribute('role', 'alert');
    alert.textContent = message;
    region.appendChild(alert);
};

/**
 * Add the "and N more" labels to each rule report entry, built from the plain count so the
 * template prints them with double stashes.
 *
 * @param {Array} rules The rulereport rows of the web service payload.
 * @returns {Promise<Array>} The same rows with moretext (and grade, table, offer and distance moretext) set.
 */
const addReportLabels = (rules) => Promise.all(rules.map(async(rule) => {
    const [moretext, grademore, tablemore, offermore, distancemore] = await Promise.all([
        rule.more > 0 ? getString('rulereportmore', 'local_groupdist', rule.more) : '',
        rule.grade && rule.grade.more > 0 ? getString('balancemoregroups', 'local_groupdist', rule.grade.more) : '',
        rule.table && rule.table.more > 0 ? getString('balancemoregroups', 'local_groupdist', rule.table.more) : '',
        rule.offer && rule.offer.more > 0 ? getString('balancemoregroups', 'local_groupdist', rule.offer.more) : '',
        rule.distance && rule.distance.more > 0 ? getString('balancemoregroups', 'local_groupdist', rule.distance.more) : '',
    ]);
    return {
        ...rule,
        moretext,
        grade: rule.grade ? {...rule.grade, moretext: grademore} : rule.grade,
        table: rule.table ? {...rule.table, moretext: tablemore} : rule.table,
        offer: rule.offer ? {...rule.offer, moretext: offermore} : rule.offer,
        distance: rule.distance ? {...rule.distance, moretext: distancemore} : rule.distance,
    };
}));

/**
 * Add the labels the group card prints from a count (new members, members not shown).
 *
 * @param {Array} groups The groups of the web service payload.
 * @returns {Promise<Array>} The same groups with newmemberslabel and hiddenlabel set.
 */
const addGroupLabels = (groups) => Promise.all(groups.map(async(group) => {
    const [newmemberslabel, hiddenlabel] = await Promise.all([
        getString('groupnewmembers', 'local_groupdist', group.allocated),
        group.hiddencount > 0 ? getString('membersnotshown', 'local_groupdist', group.hiddencount) : '',
    ]);
    return {...group, newmemberslabel, hiddenlabel};
}));

/**
 * First-page-only rendering: stats tiles, warnings, apply enablement.
 *
 * @param {Element} root The preview region.
 * @param {Object} data The web service payload.
 * @param {Number} load The load the payload answers.
 * @returns {Promise<void>}
 */
const renderHeader = async(root, data, load) => {
    const rules = await addReportLabels(data.rulereport);
    if (load !== state.load) {
        return;
    }
    const [stats, report] = await Promise.all([
        Templates.renderForPromise('local_groupdist/preview_stats', {
            ...data.totals,
            hasseats: data.totals.seatstotal >= 0,
            warningcount: data.warnings.length,
        }),
        Templates.renderForPromise('local_groupdist/preview_rulereport', {rules}),
    ]);
    if (load !== state.load) {
        return;
    }
    Templates.replaceNodeContents(root.querySelector(SELECTORS.STATS), stats.html, stats.js);

    const warningsregion = root.querySelector(SELECTORS.WARNINGS);
    warningsregion.textContent = '';
    data.warnings.forEach((warning) => addAlert(warningsregion, warning.message));

    const reportregion = root.querySelector(SELECTORS.RULEREPORT);
    if (rules.length) {
        Templates.replaceNodeContents(reportregion, report.html, report.js);
    } else {
        reportregion.textContent = '';
    }

    state.fingerprint = data.fingerprint;
    document.querySelectorAll(SELECTORS.FINGERPRINT).forEach((input) => {
        input.value = data.fingerprint;
    });
    document.querySelectorAll(SELECTORS.APPLY).forEach((button) => {
        button.disabled = data.totals.memberships === 0;
    });

    // Say why Apply is disabled: the service returns a reason for every kind
    // of no-op, not only an empty roster.
    const empty = root.querySelector(SELECTORS.EMPTY);
    empty.querySelector(SELECTORS.EMPTYMESSAGE).textContent = data.noopmessage;
    empty.hidden = data.noopreason === '';

    // Hide the sample grid only when there is nothing to sample from. Under
    // noroom and allplaced the cards (full meters, current rosters) explain
    // the no-op, so they and the pager stay.
    root.querySelector(SELECTORS.SAMPLES).hidden =
        data.noopreason === 'nocandidates' || data.noopreason === 'nogroups';
};

/**
 * Free the "Show more groups" button, or take it away once there is nothing more to show.
 *
 * When it goes away under the keyboard, the keyboard's place is the first group the press brought.
 *
 * @param {Element} loadmore The button.
 * @param {Boolean} exhausted Whether there is nothing more to show.
 * @param {Element|undefined} next The name of the first group the press brought.
 */
const settleLoadMore = (loadmore, exhausted, next) => {
    if (exhausted && next && document.activeElement === loadmore) {
        next.focus();
    }
    loadmore.hidden = exhausted;
    setBusy(loadmore, false);
};

/**
 * Load and append one page of groups.
 *
 * "Shuffle again" may be pressed while an answer is on its way. That answer is
 * another plan: drawn, it would mix two of them, and stored, it would pair its
 * fingerprint with the new seed. So each await is followed by a check that no
 * shuffle came in the meantime.
 *
 * @param {Element} root The preview region.
 * @returns {Promise<void>}
 */
const loadPage = async(root) => {
    const groupsregion = root.querySelector(SELECTORS.GROUPS);
    const loadmore = root.querySelector(SELECTORS.LOADMORE);
    const first = state.offset === 0;
    const load = state.load;

    setBusy(loadmore, true);
    try {
        const skeleton = await Templates.renderForPromise('local_groupdist/preview_skeleton', {
            cards: new Array(first ? 3 : PAGESIZE).fill({}),
        });
        if (load !== state.load) {
            return;
        }
        Templates.appendNodeContents(groupsregion, skeleton.html, skeleton.js);

        const data = await fetchPage(state.offset, PAGESIZE);
        if (load !== state.load) {
            return;
        }
        groupsregion.querySelectorAll(SELECTORS.SKELETONS).forEach((node) => node.remove());

        if (first) {
            await renderHeader(root, data, load);
            if (load !== state.load) {
                return;
            }
        } else if (data.fingerprint !== state.fingerprint && !state.stale) {
            // The course changed while paging: the pages no longer belong to
            // one consistent plan. Block apply and tell the teacher, once.
            const message = await getString('previewstale', 'local_groupdist');
            if (load !== state.load) {
                return;
            }
            state.stale = true;
            addAlert(root.querySelector(SELECTORS.WARNINGS), message, 'danger');
            document.querySelectorAll(SELECTORS.APPLY).forEach((button) => {
                button.disabled = true;
            });
        }

        const groups = await addGroupLabels(data.groups);
        if (load !== state.load) {
            return;
        }
        const {html, js} = await Templates.renderForPromise('local_groupdist/preview_groups', {
            groups,
            locationlabel: data.locationlabel,
        });
        if (load !== state.load) {
            return;
        }
        const shown = state.offset + data.groups.length;
        const counter = await getString('showinggroups', 'local_groupdist', {
            shown: Math.min(shown, data.total),
            total: data.total,
        });
        if (load !== state.load) {
            return;
        }
        const capped = await getString('previewcapped', 'local_groupdist', {
            cap: data.shownmax,
            total: data.total,
        });
        if (load !== state.load) {
            return;
        }

        // Nothing is awaited from here on, so a page is on screen and counted, or neither and asked for again.
        const drawn = groupsregion.querySelectorAll(SELECTORS.GROUPNAME).length;
        Templates.appendNodeContents(groupsregion, html, js);
        state.offset = shown;
        root.querySelector(SELECTORS.COUNTER).textContent = counter;
        const exhausted = shown >= data.shownmax || data.groups.length === 0 || state.stale;
        settleLoadMore(loadmore, exhausted, groupsregion.querySelectorAll(SELECTORS.GROUPNAME)[drawn]);
        if (exhausted && data.capped) {
            const capnote = root.querySelector(SELECTORS.CAPNOTE);
            capnote.textContent = capped;
            capnote.hidden = false;
        }
    } catch (error) {
        if (load !== state.load) {
            return;
        }
        groupsregion.querySelectorAll(SELECTORS.SKELETONS).forEach((node) => node.remove());
        // The offset moves only with the cards, so the button retries the same
        // page: unhide it even on a first-page failure.
        loadmore.hidden = false;
        setBusy(loadmore, false);
        Notification.exception(error);
    }
};

/**
 * A new random seed in the range distribute.php mints (1..2147483646).
 *
 * @returns {Number} The seed.
 */
const newSeed = () => {
    const buffer = new Uint32Array(1);
    window.crypto.getRandomValues(buffer);
    return (buffer[0] % 2147483646) + 1;
};

/**
 * Draw another random order: same options, a new seed, the preview reloaded.
 *
 * The footer forms carry the new seed at once, while the fingerprint is
 * emptied and Apply stays disabled until the new first page fills them in,
 * so a failed reload can never pair the new seed with the old plan. The button
 * keeps the focus, so it can be pressed again at once.
 *
 * @param {Element} root The preview region.
 * @param {Element} button The "Shuffle again" button.
 * @returns {Promise<void>}
 */
const reshuffle = async(root, button) => {
    setBusy(button, true);
    const seed = newSeed();
    state.load++;
    state.options = {...state.options, seed};
    state.offset = 0;
    state.fingerprint = null;
    state.stale = false;

    document.querySelectorAll(SELECTORS.SEEDINPUT).forEach((input) => {
        input.value = String(seed);
    });
    document.querySelectorAll(SELECTORS.FINGERPRINT).forEach((input) => {
        input.value = '';
    });
    document.querySelectorAll(SELECTORS.APPLY).forEach((apply) => {
        apply.disabled = true;
    });
    root.querySelector(SELECTORS.GROUPS).textContent = '';
    root.querySelector(SELECTORS.COUNTER).textContent = '';
    root.querySelector(SELECTORS.CAPNOTE).hidden = true;

    await loadPage(root);
    setBusy(button, false);
};

/**
 * Initialise the preview region.
 *
 * @returns {Promise<void>}
 */
export const init = async() => {
    const root = document.querySelector(SELECTORS.REGION);
    if (!root) {
        return;
    }
    state.options = JSON.parse(root.dataset.options);

    // One apply only: disable the button once the form submits, so a second
    // click cannot POST the same plan again.
    document.querySelectorAll(SELECTORS.APPLY).forEach((button) => {
        if (button.form) {
            button.form.addEventListener('submit', () => {
                window.setTimeout(() => {
                    button.disabled = true;
                }, 0);
            });
        }
    });

    onPress(root.querySelector(SELECTORS.LOADMORE), () => loadPage(root));
    const shuffle = document.querySelector(SELECTORS.RESHUFFLE);
    if (shuffle) {
        onPress(shuffle, () => reshuffle(root, shuffle));
    }
    await loadPage(root);
    if (shuffle) {
        shuffle.disabled = false;
    }
};
