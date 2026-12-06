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
 * Bulk edit table behaviour: dirty tracking against each editor's saved value,
 * chunked saves (only changed cells travel, at most CHUNK_SIZE per request,
 * sequentially) with per-cell validation messages, mass apply for the seats
 * field, empty-seats filter, the Columns menu with its per-user preference,
 * the reveal buttons of masked values, the lock popover, and the dynamic
 * overbooking indicator and free seats.
 *
 * A cell is named by its field in the save web service's vocabulary
 * (data-field: core_<name> for the group's own fields, cf_<shortname> for a
 * custom field), and the dirty set is keyed "groupid:field".
 *
 * @module     local_groupdist/bulkedit
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Config from 'core/config';
import ModalEvents from 'core/modal_events';
import ModalForm from 'core_form/modalform';
import ModalSaveCancel from 'core/modal_save_cancel';
import Mustache from 'core/mustache';
import Notification from 'core/notification';
import Templates from 'core/templates';
import Tooltip from 'theme_boost/bootstrap/tooltip';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {setUserPreference} from 'core_user/repository';

const SELECTORS = {
    REGION: '[data-region="local-groupdist-bulkedit"]',
    ROWS: 'tbody tr[data-groupid]',
    CELL: 'td[data-field]',
    MEMCELL: '[data-region="memcell"]',
    OVERBADGE: '[data-region="overbadge"]',
    MASSVALUE: '[data-region="massvalue"]',
    MASSAPPLY: '[data-action="massapply"]',
    FILTER: '[data-action="filterempty"]',
    MENUBUTTON: '[data-action="columnsmenu"]',
    MENUITEM: '.local-groupdist-menu-item',
    TOGGLECOL: '[data-action="togglecol"]',
    COLUMNSET: '[data-action="columnset"]',
    DEFAULTCOLUMNS: '[data-action="defaultcolumns"]',
    NEWHINT: '.local-groupdist-menu-hint-new',
    TABLECELLS: 'th[data-colkey], td[data-colkey]',
    EDITGROUP: '[data-action="editgroup"]',
    SAVE: '[data-action="save"]',
    BACK: '[data-action="backtogroups"]',
    DIRTYCOUNT: '[data-region="dirtycount"]',
    TOOLTIPS: '[data-bs-toggle="tooltip"]',
    CELLERROR: '[data-region="cellerror"]',
    COLUMNMENU: '[data-region="columnmenu"]',
    GNAME: '.local-groupdist-gname',
    WAS: '[data-region="was"]',
    REVEAL: '[data-action="reveal"]',
    LOCK: '[data-action="explainlock"]',
    LOCKPOPOVER: '[data-region="lockpopover"]',
    CLOSELOCK: '[data-action="closelock"]',
    UNAVAILABLE: '[data-region="unavailable"]',
};

// The line every editor with an unsaved value is described by.
const UNSAVED_DESCRIPTION = 'local-groupdist-unsaveddesc';
// The membership visibilities under which core turns participation and messaging off (GROUPS_VISIBILITY_OWN, _NONE).
const HIDING_VISIBILITIES = ['2', '3'];

const CHUNK_SIZE = 100;
const PREFERENCE = 'local_groupdist_bulkedit_columns';
// The user_preferences value column's length ({@see bulkedit_columns::MAX_LENGTH} in PHP).
const PREFERENCE_MAX = 1333;

// The tooltips this module created, by element. Bootstrap 4 (Moodle 4.5) has
// no Tooltip.getInstance(), so this is how one is found again to dispose of it.
const tooltips = new WeakMap();

/**
 * Attach a tooltip to an element and remember it.
 *
 * @param {Element} element The element carrying the title.
 */
const addTooltip = (element) => {
    tooltips.set(element, new Tooltip(element));
};

const state = {
    courseid: 0,
    // The seats field's cell name, "cf_" and its shortname.
    seatsfield: '',
    // Whether the page holds the enrolment keys (only while their column is shown at load).
    keysloaded: false,
    // Map of "groupid:field" => value, holding ONLY cells whose value differs from the saved one.
    dirty: new Map(),
    // Keys of the columns shown, and of the default columns.
    shown: new Set(),
    defaultkeys: [],
    // Ids of every group custom field: what the user has seen once they choose.
    knownids: [],
    // Columns a refused cell opened for this visit only, never stored.
    opened: new Set(),
    // True while save() has requests in flight.
    saving: false,
    // The lock button whose popover is open, or null.
    lock: null,
};

/**
 * Give an element a new tooltip title.
 *
 * Bootstrap moves a tooltip's title into its own state at init, so a live
 * tooltip does not notice a changed title attribute: the old one is disposed
 * of and a new one attached.
 *
 * @param {Element} element The element carrying the tooltip.
 * @param {String} title The new title.
 */
const retitle = (element, title) => {
    const tooltip = tooltips.get(element);
    if (tooltip) {
        tooltip.dispose();
    }
    element.setAttribute('title', title);
    addTooltip(element);
};

/**
 * Current value of an inline editor, normalised for the web service.
 *
 * @param {Element} cell The td element.
 * @returns {String} The value.
 */
const cellValue = (cell) => {
    const field = cell.querySelector('[data-fieldtype]');
    if (!field) {
        return '';
    }
    if (field.dataset.fieldtype === 'checkbox') {
        return field.checked ? '1' : '0';
    }
    return field.value;
};

/**
 * Recompute the seats-empty highlight and the overbooking indicator of a row.
 *
 * @param {Element} row The tr element.
 */
const syncRowIndicators = (row) => {
    const seatscell = row.querySelector('td[data-field="' + state.seatsfield + '"]');
    if (!seatscell) {
        return;
    }
    const raw = cellValue(seatscell).trim();
    seatscell.classList.toggle('table-warning', raw === '');

    const members = parseInt(row.dataset.members, 10);
    const seats = raw === '' ? null : parseInt(raw, 10);
    const over = (seats !== null && members > seats) ? members - seats : 0;
    const memcell = row.querySelector(SELECTORS.MEMCELL);
    memcell.classList.toggle('table-danger', over > 0);
    const badge = memcell.querySelector(SELECTORS.OVERBADGE);
    badge.hidden = over === 0;
    badge.textContent = '+' + over;

    // Free seats follow the seats being typed, as the overbooking badge does.
    const free = row.querySelector('td[data-corecell="freeseats"] .local-groupdist-coretext');
    if (free) {
        free.textContent = seats === null ? '' : String(seats - members);
        free.classList.toggle('local-groupdist-coretext-danger', seats !== null && seats < members);
    }
};

/**
 * The cell of one group and field.
 *
 * @param {Number|String} groupid The group id.
 * @param {String} field The field, core_<name> or cf_<shortname>.
 * @returns {Element|null} The td element.
 */
const cellAt = (groupid, field) => document.querySelector(
    'tbody tr[data-groupid="' + groupid + '"] td[data-field="' + field + '"]'
);

/**
 * The dirty-set key of a cell.
 *
 * @param {Element} cell The td element.
 * @returns {String} "groupid:field".
 */
const keyOfCell = (cell) => cell.closest('tr').dataset.groupid + ':' + cell.dataset.field;

/**
 * The ids of the groups with unsaved cells.
 *
 * @returns {Set<String>} The group ids.
 */
const dirtyGroups = () => new Set([...state.dirty.keys()].map((key) => key.split(':')[0]));

/**
 * Point a cell's editor at what describes it: its refusal, if any, then the
 * unsaved line while its value differs from the saved one.
 *
 * @param {Element} cell The td element.
 */
const describe = (cell) => {
    const field = cell.querySelector('[data-fieldtype]');
    if (!field) {
        return;
    }
    const ids = [];
    const feedback = cell.querySelector(SELECTORS.CELLERROR);
    if (feedback) {
        ids.push(feedback.id);
    }
    if (state.dirty.has(keyOfCell(cell))) {
        ids.push(UNSAVED_DESCRIPTION);
    }
    if (ids.length) {
        field.setAttribute('aria-describedby', ids.join(' '));
    } else {
        field.removeAttribute('aria-describedby');
    }
};

/**
 * Draw a cell's unsaved state: the tinted cell with its pencil mark, the
 * editor's description, and for the name the "Was:" line under its editor.
 *
 * @param {Element} cell The td element.
 */
const markCell = (cell) => {
    const dirty = state.dirty.has(keyOfCell(cell));
    cell.classList.toggle('is-dirty', dirty);
    const was = cell.querySelector(SELECTORS.WAS);
    if (was) {
        was.hidden = !dirty;
    }
    describe(cell);
};

/**
 * Mark a cell the server refused, with core's message below its editor.
 *
 * @param {Element} cell The td element.
 * @param {String} message Why the value was not saved.
 */
const showCellError = (cell, message) => {
    const field = cell.querySelector('[data-fieldtype]');
    if (!field) {
        return;
    }
    let feedback = cell.querySelector(SELECTORS.CELLERROR);
    if (!feedback) {
        feedback = document.createElement('div');
        feedback.className = 'invalid-feedback';
        feedback.dataset.region = 'cellerror';
        feedback.id = 'local-groupdist-cellerror-' + cell.closest('tr').dataset.groupid + '-' + cell.dataset.field;
        (field.closest('.local-groupdist-editor, .local-groupdist-nameeditor') || field).after(feedback);
    }
    feedback.textContent = message;
    field.classList.add('is-invalid');
    field.setAttribute('aria-invalid', 'true');
    describe(cell);
    if (cell.dataset.field === 'core_name' && !state.shown.has('name') && !state.opened.has('name')) {
        // A refused name is corrected in its editor, which shows while "Group name" is chosen.
        state.opened.add('name');
        drawColumns();
    } else if (cell.dataset.colkey && !state.shown.has(cell.dataset.colkey)) {
        // A refused cell in a hidden column could not be seen or corrected, so the column opens for this visit.
        state.opened.add(cell.dataset.colkey);
        drawColumns();
    }
};

/**
 * Remove a cell's refusal mark, if it has one.
 *
 * @param {Element} cell The td element.
 */
const clearCellError = (cell) => {
    const feedback = cell.querySelector(SELECTORS.CELLERROR);
    if (!feedback) {
        return;
    }
    feedback.remove();
    const field = cell.querySelector('[data-fieldtype]');
    if (field) {
        field.classList.remove('is-invalid');
        field.removeAttribute('aria-invalid');
    }
    describe(cell);
};

/**
 * Refresh the unsaved-changes counter and the save button state.
 *
 * @returns {Promise<void>}
 */
const refreshChrome = async() => {
    const counter = document.querySelector(SELECTORS.DIRTYCOUNT);
    const save = document.querySelector(SELECTORS.SAVE);
    const groups = dirtyGroups();
    document.querySelectorAll(SELECTORS.ROWS).forEach((row) => {
        row.classList.toggle('is-dirty', groups.has(row.dataset.groupid));
    });
    save.disabled = state.saving || state.dirty.size === 0;
    counter.textContent = groups.size === 0 ? ''
        : await getString('unsavedchanges', 'local_groupdist', groups.size);
};

/**
 * Turn participation and messaging off, and mark them "Not available",
 * while the row's visibility hides the membership, as core does on save; give
 * them back their saved state when it no longer does.
 *
 * @param {Element} row The tr element.
 */
const syncAvailability = (row) => {
    const select = row.querySelector('td[data-field="core_visibility"] [data-fieldtype]');
    const hiding = HIDING_VISIBILITIES.includes(select ? select.value : row.dataset.visibility);
    ['core_participation', 'core_messaging'].forEach((name) => {
        const cell = row.querySelector('td[data-field="' + name + '"]');
        const field = cell ? cell.querySelector('[data-fieldtype]') : null;
        if (!field || field.disabled === hiding) {
            return;
        }
        field.disabled = hiding;
        field.checked = hiding ? false : field.dataset.saved === '1';
        // Neither value is the user's to save: core decides it from the visibility.
        state.dirty.delete(keyOfCell(cell));
        clearCellError(cell);
        markCell(cell);
        const note = cell.querySelector(SELECTORS.UNAVAILABLE);
        if (note) {
            note.hidden = !hiding;
        }
    });
};

/**
 * Register a cell edit: the cell is unsaved while its value differs from the
 * saved one, and setting it back clears the mark.
 *
 * @param {Element} cell The td element.
 * @returns {Promise<void>}
 */
const onCellEdit = async(cell) => {
    const row = cell.closest('tr');
    const field = cell.querySelector('[data-fieldtype]');
    // The refusal described the previous value, not this one.
    clearCellError(cell);
    const value = cellValue(cell);
    if (field && value === field.dataset.saved) {
        state.dirty.delete(keyOfCell(cell));
    } else {
        state.dirty.set(keyOfCell(cell), value);
    }
    markCell(cell);
    if (cell.dataset.field === state.seatsfield) {
        syncRowIndicators(row);
    }
    if (cell.dataset.field === 'core_visibility') {
        syncAvailability(row);
    }
    applyFilter();
    await refreshChrome();
};

/**
 * Apply the "only groups without seats" filter (dirty rows stay visible).
 */
const applyFilter = () => {
    const active = document.querySelector(SELECTORS.FILTER).checked;
    const dirtygroups = dirtyGroups();
    document.querySelectorAll(SELECTORS.ROWS).forEach((row) => {
        const seatscell = row.querySelector('td[data-field="' + state.seatsfield + '"]');
        const noseats = seatscell && cellValue(seatscell).trim() === '';
        row.classList.toggle('d-none', active && !noseats && !dirtygroups.has(row.dataset.groupid));
    });
};

/**
 * Encode the user's choice as the stored preference value.
 *
 * The same format as local_groupdist\local\bulkedit_columns::encode(): the shown
 * keys, or "default", then ";" and the ids of the custom fields the user has
 * seen, or "*" when the list would not fit the column.
 *
 * @param {Boolean} isdefault Whether the default columns were chosen.
 * @returns {String} The value.
 */
const encodeChoice = (isdefault) => {
    const head = isdefault ? 'default' : [...state.shown].join(',');
    let value = head + ';' + state.knownids.join(',');
    if (value.length > PREFERENCE_MAX) {
        value = head + ';*';
    }
    if (value.length > PREFERENCE_MAX) {
        value = 'default;*';
    }
    return value;
};

/**
 * Whether two lists hold the same keys.
 *
 * @param {Array|Set} a One list.
 * @param {Array|Set} b The other.
 * @returns {Boolean} True when equal as sets.
 */
const sameKeys = (a, b) => {
    const left = new Set(a);
    const right = new Set(b);
    return left.size === right.size && [...left].every((key) => right.has(key));
};

/**
 * Draw the table's columns and the menu's states from the shown set.
 */
const drawColumns = () => {
    const region = document.querySelector(SELECTORS.REGION);
    region.querySelectorAll(SELECTORS.TABLECELLS).forEach((cell) => {
        const key = cell.dataset.colkey;
        // The row action and the group column carry no choice.
        const chosen = key === 'actions' || state.shown.has(key) || state.opened.has(key);
        cell.classList.toggle('local-groupdist-colhidden', !chosen);
    });
    region.querySelectorAll(SELECTORS.TOGGLECOL).forEach((item) => {
        item.setAttribute('aria-checked', state.shown.has(item.dataset.colkey) ? 'true' : 'false');
    });
    region.querySelectorAll(SELECTORS.COLUMNSET).forEach((item) => {
        item.setAttribute('aria-checked', sameKeys(item.dataset.keys.split(','), state.shown) ? 'true' : 'false');
    });
    const reset = region.querySelector(SELECTORS.DEFAULTCOLUMNS);
    if (reset) {
        reset.setAttribute('aria-disabled', sameKeys(state.defaultkeys, state.shown) ? 'true' : 'false');
    }
    // "Group name" adds no column: it swaps the first column's name for its editor.
    region.classList.toggle('local-groupdist-nameedit', state.shown.has('name') || state.opened.has('name'));
};

/**
 * Apply a new choice of columns and store it.
 *
 * Once the user has chosen, every field that exists is known to them, so the
 * "New" hints go.
 *
 * @param {Array} keys The keys to show.
 * @param {Boolean} isdefault Whether this is the default columns, stored as such.
 */
const chooseColumns = (keys, isdefault) => {
    state.shown = new Set(keys);
    drawColumns();
    document.querySelectorAll(SELECTORS.NEWHINT).forEach((hint) => hint.remove());
    const stored = setUserPreference(PREFERENCE, encodeChoice(isdefault));
    if (!state.shown.has('enrolmentkey') || state.keysloaded) {
        stored.catch(Notification.exception);
        return;
    }
    /* The keys reach the page only while their column is shown, so a column
       turned on now is filled by a reload, once the choice is stored; with
       unsaved cells the reload would lose them, so the reader is told instead. */
    stored.then(async() => {
        if (state.dirty.size === 0) {
            window.location.reload();
            return undefined;
        }
        return addToast(await getString('enrolmentkeyreloadnote', 'local_groupdist'), {type: 'info'});
    }).catch(Notification.exception);
};

/**
 * Open or close the Columns menu.
 *
 * @param {Boolean} open Whether to open it.
 * @param {Boolean} refocus Whether a closed menu gives the focus back to its button.
 */
const setMenuOpen = (open, refocus) => {
    const button = document.querySelector(SELECTORS.MENUBUTTON);
    const menu = document.querySelector(SELECTORS.COLUMNMENU);
    if (!button || !menu || menu.hidden === !open) {
        return;
    }
    menu.hidden = !open;
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
        const first = menu.querySelector(SELECTORS.MENUITEM);
        if (first) {
            first.focus();
        }
    } else if (refocus) {
        button.focus();
    }
};

/**
 * Keyboard inside the open menu: arrows, Home and End move between the items
 * (disabled ones included, as the Design System's menu does); Escape closes and
 * returns to the button; Tab closes and lets the focus move on.
 *
 * @param {KeyboardEvent} event The key event.
 */
const onMenuKey = (event) => {
    const menu = document.querySelector(SELECTORS.COLUMNMENU);
    const items = [...menu.querySelectorAll(SELECTORS.MENUITEM)];
    const index = items.indexOf(document.activeElement);
    let next = null;
    if (event.key === 'ArrowDown') {
        next = items[(index + 1) % items.length];
    } else if (event.key === 'ArrowUp') {
        next = items[(index - 1 + items.length) % items.length];
    } else if (event.key === 'Home') {
        next = items[0];
    } else if (event.key === 'End') {
        next = items[items.length - 1];
    } else if (event.key === 'Escape') {
        event.preventDefault();
        setMenuOpen(false, true);
        return;
    } else if (event.key === 'Tab') {
        setMenuOpen(false, false);
        return;
    }
    if (next) {
        event.preventDefault();
        next.focus();
    }
};

/**
 * Act on a pressed menu item; the menu stays open, as a choice menu does.
 *
 * @param {Element} item The menu item.
 */
const onMenuItem = (item) => {
    if (item.getAttribute('aria-disabled') === 'true') {
        return;
    }
    if (item.matches(SELECTORS.TOGGLECOL)) {
        const keys = new Set(state.shown);
        if (keys.has(item.dataset.colkey)) {
            keys.delete(item.dataset.colkey);
        } else {
            keys.add(item.dataset.colkey);
        }
        chooseColumns([...keys], false);
    } else if (item.matches(SELECTORS.COLUMNSET)) {
        chooseColumns(item.dataset.keys.split(','), false);
    } else if (item.matches(SELECTORS.DEFAULTCOLUMNS)) {
        chooseColumns(state.defaultkeys, true);
    }
};

/**
 * Confirm leaving the page while cells are still unsaved.
 *
 * @param {String} url Where to go once the reader confirms.
 * @returns {Promise<void>}
 */
const confirmLeave = async(url) => {
    const groups = dirtyGroups();
    const [title, question, leave] = await Promise.all([
        getString('unsavedtitle', 'local_groupdist'),
        getString('unsavedleave', 'local_groupdist', groups.size),
        getString('unsavedleavebutton', 'local_groupdist'),
    ]);
    Notification.saveCancel(title, question, leave, () => {
        window.location.href = url;
    });
};

/**
 * Set an editor to a stored value, and make it the value edits compare with.
 *
 * @param {Element} cell The td element.
 * @param {String} value The stored value, as the web service spells it.
 * @param {Boolean} replace Whether the editor's own value is replaced too.
 */
const setSaved = (cell, value, replace) => {
    const field = cell.querySelector('[data-fieldtype]');
    if (!field) {
        return;
    }
    field.dataset.saved = value;
    if (!replace) {
        return;
    }
    if (field.dataset.fieldtype === 'checkbox') {
        field.checked = value === '1';
    } else {
        field.value = value;
    }
};

/**
 * Bring a row's labels and its group's own editors to the stored state the
 * save returned for it: the name everywhere the page shows it, and the saved
 * value of every editor, whose own value changes too unless it holds a newer
 * edit.
 *
 * @param {Object} group One entry of the response's groups.
 * @returns {Promise<void>}
 */
const applyGroupState = async(group) => {
    const row = document.querySelector('tbody tr[data-groupid="' + group.groupid + '"]');
    if (!row) {
        return;
    }
    row.dataset.visibility = String(group.visibility);
    const name = row.querySelector(SELECTORS.GNAME);
    name.textContent = group.displayname;
    retitle(name, await getString('rowtitle', 'local_groupdist', {name: group.displayname, id: group.groupid}));
    row.querySelector(SELECTORS.EDITGROUP).dataset.groupname = group.displayname;
    const was = row.querySelector(SELECTORS.WAS);
    if (was) {
        was.textContent = await getString('wasname', 'local_groupdist', group.displayname);
    }
    const stored = {
        'core_name': group.name,
        'core_idnumber': group.idnumber,
        'core_visibility': String(group.visibility),
        'core_participation': group.participation ? '1' : '0',
        'core_messaging': group.messaging ? '1' : '0',
    };
    Object.entries(stored).forEach(([field, value]) => {
        const cell = cellAt(group.groupid, field);
        if (cell) {
            setSaved(cell, value, !state.dirty.has(keyOfCell(cell)));
            markCell(cell);
        }
    });
    syncAvailability(row);
};

/**
 * Apply one save response to the dirty set and the cells.
 *
 * Each result is checked against the value the request carried, not the
 * server's normalised echo of it: a cell edited again while the request was in
 * flight keeps its newer value dirty, and a refusal of the old value is not
 * shown on it.
 *
 * @param {Array} sentchanges The changes the request carried.
 * @param {Object} response The web service response.
 * @returns {Promise<void>}
 */
const applyResponse = async(sentchanges, response) => {
    const keyOf = (item) => item.groupid + ':' + item.field;
    const sent = new Map(sentchanges.map((entry) => [keyOf(entry), entry.value]));
    const unchanged = (item) => state.dirty.get(keyOf(item)) === sent.get(keyOf(item));
    response.saved.forEach((item) => {
        const cell = cellAt(item.groupid, item.field);
        const current = unchanged(item);
        if (current) {
            state.dirty.delete(keyOf(item));
        }
        if (cell) {
            // The stored value is the one edits now compare with; the editor shows it unless edited since.
            setSaved(cell, item.value, current);
            if (current) {
                clearCellError(cell);
            }
            markCell(cell);
        }
    });
    response.errors.filter(unchanged).forEach((item) => {
        const cell = cellAt(item.groupid, item.field);
        if (cell) {
            showCellError(cell, item.message);
        }
    });
    await Promise.all(response.groups.map(applyGroupState));
};

/**
 * Save the dirty cells, all of them or one group's, in sequential chunks of
 * at most CHUNK_SIZE.
 *
 * The values sent are a snapshot taken when the save starts, and the editors
 * stay live while the requests run; applyResponse() keeps any cell edited in
 * the meantime dirty. A cell the server refused stays dirty too, marked with
 * the reason, and a mid-way failure keeps exactly the unsaved remainder for a
 * retry.
 *
 * @param {String|null} groupid The group whose cells to save, or null for every group.
 * @returns {Promise<void>}
 */
const save = async(groupid = null) => {
    // A second save would start from a snapshot the first one is still writing.
    if (state.saving) {
        return;
    }
    state.saving = true;
    const savebutton = document.querySelector(SELECTORS.SAVE);
    const original = savebutton.textContent;
    savebutton.disabled = true;

    const entries = [...state.dirty.entries()].map(([key, value]) => {
        const [group, field] = key.split(':');
        return {groupid: parseInt(group, 10), field, value: String(value)};
    }).filter((entry) => groupid === null || String(entry.groupid) === String(groupid));
    const chunks = [];
    for (let i = 0; i < entries.length; i += CHUNK_SIZE) {
        chunks.push(entries.slice(i, i + CHUNK_SIZE));
    }

    let saved = 0;
    let refused = 0;
    const conversations = [];
    try {
        for (let i = 0; i < chunks.length; i++) {
            if (chunks.length > 1) {
                savebutton.textContent = await getString('savingprogress', 'local_groupdist', {
                    done: i + 1,
                    total: chunks.length,
                });
            }
            const response = await Ajax.call([{
                methodname: 'local_groupdist_save_group_fields',
                args: {courseid: state.courseid, changes: chunks[i]},
            }])[0];
            await applyResponse(chunks[i], response);
            saved += response.saved.length;
            refused += response.errors.length;
            response.groups.filter((group) => group.conversationcreated).forEach((group) => {
                conversations.push(group.displayname);
            });
        }
        if (saved > 0 || refused === 0) {
            addToast(await getString('savedchanges', 'local_groupdist', saved), {type: 'success'});
        }
        if (conversations.length) {
            // The toast writes its message as HTML, so the group names are escaped before they go in.
            const names = conversations.map((name) => Mustache.escape(name)).join(', ');
            addToast(await getString('savedconversations', 'local_groupdist', names), {type: 'info'});
        }
        if (refused > 0) {
            addToast(await getString('savefailedcells', 'local_groupdist', refused), {
                type: 'danger',
                autohide: false,
                closeButton: true,
            });
        }
    } catch (error) {
        Notification.exception(error);
    } finally {
        state.saving = false;
        savebutton.textContent = original;
    }
    await refreshChrome();
    applyFilter();
};

/**
 * Swap a row's avatar after the settings modal changed the group picture.
 * The two states are different elements — an img when there is a picture, a
 * span holding the initial when there is not — so this replaces the node
 * rather than setting a src.
 *
 * @param {Element} row The tr element.
 * @param {Object} data The row context from the dynamic form.
 */
const updateAvatar = (row, data) => {
    const current = row.querySelector('.local-groupdist-gavatar');
    if (!current) {
        return;
    }
    const fresh = document.createElement(data.pictureurl ? 'img' : 'span');
    if (data.pictureurl) {
        fresh.className = 'local-groupdist-gavatar rounded-circle';
        fresh.src = data.pictureurl;
        fresh.alt = '';
    } else {
        fresh.className = 'local-groupdist-gavatar local-groupdist-ginitial rounded-circle bg-secondary text-dark';
        fresh.setAttribute('aria-hidden', 'true');
        fresh.textContent = data.initial;
    }
    current.replaceWith(fresh);
};

/**
 * Update a row's cells from a fresh server-side row context (after the
 * settings modal saved). The modal wrote every field directly, so whatever the
 * row held unsaved is stale; "Edit" saved it first anyway (confirmEdit()).
 *
 * @param {Element} row The tr element.
 * @param {Object} data The row context from the dynamic form.
 * @returns {Promise<void>}
 */
const updateRow = async(row, data) => {
    const groupid = row.dataset.groupid;
    [...state.dirty.keys()].filter((key) => key.split(':')[0] === groupid).forEach((key) => state.dirty.delete(key));
    row.dataset.visibility = String(data.visibility);
    const name = row.querySelector(SELECTORS.GNAME);
    name.textContent = data.name;
    retitle(name, data.rowtitle);
    row.querySelector(SELECTORS.EDITGROUP).dataset.groupname = data.name;
    const namecell = row.querySelector('td[data-field="core_name"]');
    if (namecell) {
        setSaved(namecell, data.rawname, true);
        clearCellError(namecell);
        namecell.querySelector(SELECTORS.WAS).textContent = await getString('wasname', 'local_groupdist', data.name);
        markCell(namecell);
    }
    updateAvatar(row, data);
    const corecells = [data.idcell, ...data.cells.filter((cell) => cell.iscore)];
    await Promise.all(corecells.map(async(cell) => {
        const td = row.querySelector('td[data-corecell="' + cell.key + '"]');
        if (td) {
            const {html, js} = await Templates.renderForPromise('local_groupdist/bulkedit_corecell', cell);
            Templates.replaceNodeContents(td, html, js);
            armCell(td);
            td.classList.remove('is-dirty');
        }
    }));
    data.cells.filter((cell) => !cell.iscore).forEach((cell) => {
        const td = row.querySelector('td[data-colkey="' + cell.key + '"]');
        if (!td) {
            return;
        }
        const field = td.querySelector('[data-fieldtype]');
        if (field) {
            const checkbox = cell.checked ? '1' : '0';
            setSaved(td, field.dataset.fieldtype === 'checkbox' ? checkbox : cell.value, true);
            clearCellError(td);
            markCell(td);
        } else {
            const readonly = td.querySelector('.local-groupdist-readonly');
            if (readonly) {
                readonly.innerHTML = cell.displayvalue;
            }
        }
    });
    syncRowIndicators(row);
};

/**
 * Wire what a core cell's partial cannot say itself, since it names elements
 * outside the partial: the lock button's popover, and the editor's description.
 *
 * @param {Element} cell The td element.
 */
const armCell = (cell) => {
    cell.querySelectorAll(SELECTORS.LOCK).forEach((lock) => {
        lock.setAttribute('aria-controls', 'local-groupdist-lockpop');
    });
    if (cell.matches(SELECTORS.CELL)) {
        describe(cell);
    }
};

/**
 * Show or hide a masked value. The button's name stays "Show ... of ...", its
 * pressed state says whether the value shows, and its tooltip what a press does
 * next. A re-rendered cell starts masked again.
 *
 * @param {Element} button The reveal button.
 */
const toggleReveal = (button) => {
    const field = button.closest('td').querySelector('[data-fieldtype]');
    const reveal = button.getAttribute('aria-pressed') !== 'true';
    field.type = reveal ? 'text' : 'password';
    button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
    button.dataset.localGroupdistTip = reveal ? button.dataset.tiphide : button.dataset.tipshow;
    button.querySelector('[data-region="revealshow"]').hidden = reveal;
    button.querySelector('[data-region="revealhide"]').hidden = !reveal;
};

/**
 * Place the lock popover under its lock, or above it when the viewport has no
 * room below, 8 px from every edge.
 */
const placeLockPopover = () => {
    const popover = document.querySelector(SELECTORS.LOCKPOPOVER);
    if (!state.lock || popover.hidden) {
        return;
    }
    if (!state.lock.isConnected) {
        // The lock left the page (its cell was drawn again): its popover goes with it.
        closeLockPopover(false);
        return;
    }
    const anchor = state.lock.getBoundingClientRect();
    const box = popover.getBoundingClientRect();
    const margin = 8;
    let top = anchor.bottom + margin;
    if (top + box.height > window.innerHeight - margin && anchor.top - margin - box.height >= margin) {
        top = anchor.top - margin - box.height;
    }
    const left = Math.min(Math.max(anchor.left, margin), window.innerWidth - box.width - margin);
    popover.style.top = Math.max(top, margin) + 'px';
    popover.style.left = Math.max(left, margin) + 'px';
};

/**
 * Close the lock popover.
 *
 * @param {Boolean} refocus Whether the focus goes back to the lock.
 */
const closeLockPopover = (refocus) => {
    const popover = document.querySelector(SELECTORS.LOCKPOPOVER);
    if (popover.hidden) {
        return;
    }
    popover.hidden = true;
    const lock = state.lock;
    state.lock = null;
    if (lock && lock.isConnected) {
        lock.setAttribute('aria-expanded', 'false');
        if (refocus) {
            lock.focus();
        }
    }
};

/**
 * Open the lock popover for one lock: why the setting is locked for this
 * group, the four visibilities with the group's own marked, and how to change
 * it anyway. A second press on the same lock closes it.
 *
 * @param {Element} lock The lock button.
 * @returns {Promise<void>}
 */
const openLockPopover = async(lock) => {
    if (state.lock === lock) {
        closeLockPopover(true);
        return;
    }
    closeLockPopover(false);
    const popover = document.querySelector(SELECTORS.LOCKPOPOVER);
    const row = lock.closest('tr');
    const kind = lock.dataset.lockkind;
    const title = popover.querySelector('[data-region="locktitle"]');
    title.textContent = title.dataset[kind];
    popover.querySelector('[data-region="locklead"]').textContent = await getString('locklead', 'local_groupdist', {
        group: row.querySelector(SELECTORS.EDITGROUP).dataset.groupname,
        members: row.dataset.members,
    });
    popover.querySelector('[data-region="lockvisibility"]').hidden = kind !== 'visibility';
    popover.querySelector('[data-region="lockparticipation"]').hidden = kind !== 'participation';
    popover.querySelectorAll('[data-mode]').forEach((item) => {
        const current = item.dataset.mode === row.dataset.visibility;
        item.classList.toggle('is-current', current);
        item.querySelector('[data-region="current"]').hidden = !current;
    });
    popover.querySelector('[data-region="lockmembers"]').href =
        Config.wwwroot + '/group/members.php?group=' + encodeURIComponent(row.dataset.groupid);
    state.lock = lock;
    lock.setAttribute('aria-expanded', 'true');
    popover.hidden = false;
    placeLockPopover();
    title.focus();
};

/**
 * Keyboard inside the lock popover: Escape closes it and returns to the lock;
 * Tab past its last control closes it and returns to the lock too.
 *
 * @param {KeyboardEvent} event The key event.
 */
const onLockPopoverKey = (event) => {
    const popover = document.querySelector(SELECTORS.LOCKPOPOVER);
    if (event.key === 'Escape') {
        event.preventDefault();
        closeLockPopover(true);
        return;
    }
    if (event.key === 'Tab' && !event.shiftKey) {
        const controls = [...popover.querySelectorAll('a[href], button')];
        if (document.activeElement === controls[controls.length - 1]) {
            event.preventDefault();
            closeLockPopover(true);
        }
    }
};

/**
 * Ask before "Edit" opens the settings of a row with unsaved cells, and save
 * that row's cells first, so the form never shows a value the table has
 * overridden.
 *
 * @param {Element} row The tr element.
 * @returns {Promise<Boolean>} Whether the settings may open: nothing unsaved is left in the row.
 */
const confirmEdit = async(row) => {
    const groupid = row.dataset.groupid;
    if (!dirtyGroups().has(groupid)) {
        return true;
    }
    const name = row.querySelector(SELECTORS.EDITGROUP).dataset.groupname;
    const [title, body, savelabel, backlabel] = await Promise.all([
        getString('editunsavedtitle', 'local_groupdist'),
        // The modal writes its body as HTML, so the group name is escaped before it goes in.
        getString('editunsavedquestion', 'local_groupdist', Mustache.escape(name)),
        getString('editunsavedsave', 'local_groupdist'),
        getString('back', 'core'),
    ]);
    const chosen = await new Promise((resolve) => {
        ModalSaveCancel.create({
            title,
            body,
            buttons: {save: savelabel, cancel: backlabel},
            show: true,
            removeOnClose: true,
        }).then((modal) => {
            modal.getRoot().on(ModalEvents.save, () => resolve(true));
            modal.getRoot().on(ModalEvents.hidden, () => resolve(false));
            return modal;
        }).catch((error) => {
            Notification.exception(error);
            resolve(false);
        });
    });
    if (!chosen) {
        return false;
    }
    await save(groupid);
    return !dirtyGroups().has(groupid);
};

/**
 * Open the group settings modal for one row, once its unsaved cells are saved.
 *
 * @param {Element} button The clicked edit button.
 * @returns {Promise<void>}
 */
const openSettings = async(button) => {
    if (!await confirmEdit(button.closest('tr'))) {
        return;
    }
    const modal = new ModalForm({
        formClass: 'local_groupdist\\form\\group_settings_form',
        args: {groupid: parseInt(button.dataset.groupid, 10)},
        modalConfig: {
            // The modal writes its title as HTML, so the group name is escaped before it goes in.
            title: await getString('editgroupsettings', 'local_groupdist', Mustache.escape(button.dataset.groupname)),
        },
        returnFocus: button,
    });
    modal.addEventListener(modal.events.FORM_SUBMITTED, (event) => {
        const row = button.closest('tr');
        updateRow(row, event.detail).then(refreshChrome).catch(Notification.exception);
    });
    modal.show();
};

/**
 * Initialise the bulk edit table.
 *
 * @returns {Promise<void>}
 */
export const init = async() => {
    const region = document.querySelector(SELECTORS.REGION);
    if (!region) {
        return;
    }
    state.courseid = parseInt(region.dataset.courseid, 10);
    state.seatsfield = 'cf_' + region.dataset.seatsshortname;
    state.keysloaded = region.dataset.keysloaded === '1';
    state.shown = new Set(region.dataset.shown.split(',').filter(Boolean));
    state.defaultkeys = region.dataset.defaultkeys.split(',').filter(Boolean);
    state.knownids = region.dataset.knownids.split(',').filter(Boolean);

    region.querySelectorAll(SELECTORS.TOOLTIPS).forEach(addTooltip);
    region.querySelectorAll('td[data-corecell]').forEach(armCell);

    const columnmenu = region.querySelector(SELECTORS.COLUMNMENU);
    columnmenu.addEventListener('keydown', onMenuKey);
    region.querySelector(SELECTORS.MENUBUTTON).addEventListener('click', () => setMenuOpen(columnmenu.hidden, false));
    // A press outside the menu and its button closes it.
    document.addEventListener('click', (event) => {
        if (!event.target.closest(SELECTORS.COLUMNMENU + ', ' + SELECTORS.MENUBUTTON)) {
            setMenuOpen(false, false);
        }
        // So does a press outside the lock popover and its lock.
        if (state.lock && !event.target.closest(SELECTORS.LOCKPOPOVER + ', ' + SELECTORS.LOCK)) {
            closeLockPopover(false);
        }
    });

    const popover = region.querySelector(SELECTORS.LOCKPOPOVER);
    popover.addEventListener('keydown', onLockPopoverKey);
    popover.querySelector(SELECTORS.CLOSELOCK).addEventListener('click', () => closeLockPopover(true));
    // The popover follows its lock; a capture listener, so a scroll inside the table counts.
    window.addEventListener('scroll', placeLockPopover, true);
    window.addEventListener('resize', placeLockPopover);

    region.addEventListener('input', (event) => {
        const cell = event.target.closest(SELECTORS.CELL);
        if (cell && event.target.matches('input[data-fieldtype]')) {
            onCellEdit(cell).catch(Notification.exception);
        }
    });
    region.addEventListener('change', (event) => {
        const cell = event.target.closest(SELECTORS.CELL);
        if (cell && event.target.matches('select[data-fieldtype], input[data-fieldtype="checkbox"]')) {
            onCellEdit(cell).catch(Notification.exception);
        }
        if (event.target.matches(SELECTORS.FILTER)) {
            applyFilter();
        }
    });

    region.querySelector(SELECTORS.MASSAPPLY).addEventListener('click', () => {
        const value = region.querySelector(SELECTORS.MASSVALUE).value;
        if (value === '') {
            return;
        }
        region.querySelectorAll(SELECTORS.ROWS).forEach((row) => {
            const cell = row.querySelector('td[data-field="' + state.seatsfield + '"]');
            if (cell) {
                cell.querySelector('input').value = value;
                onCellEdit(cell).catch(Notification.exception);
            }
        });
    });

    region.addEventListener('click', (event) => {
        const button = event.target.closest(SELECTORS.EDITGROUP);
        if (button) {
            openSettings(button).catch(Notification.exception);
        }
        const item = event.target.closest(SELECTORS.MENUITEM);
        if (item) {
            onMenuItem(item);
        }
        const reveal = event.target.closest(SELECTORS.REVEAL);
        if (reveal) {
            toggleReveal(reveal);
        }
        const lock = event.target.closest(SELECTORS.LOCK);
        if (lock) {
            openLockPopover(lock).catch(Notification.exception);
        }
    });

    document.querySelector(SELECTORS.SAVE).addEventListener('click', () => {
        save().catch(Notification.exception);
    });

    // Saved cells are already written, so leaving loses only unsaved edits.
    // Confirm that once: "Back to groups" does not read as discarding them.
    const back = document.querySelector(SELECTORS.BACK);
    if (back) {
        back.addEventListener('click', (event) => {
            if (state.dirty.size === 0) {
                return;
            }
            event.preventDefault();
            confirmLeave(back.href).catch(Notification.exception);
        });
    }
};
