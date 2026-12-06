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
 * Bulk edit table behaviour over a client model.
 *
 * The rows of each scope ("Selected", "All groups") are loaded once through
 * local_groupdist_get_bulkedit_rows into the model; the search, the filters,
 * the sort and the paging run over it, and only the current page is drawn,
 * through local_groupdist/bulkedit_rows. Filters and sort read the SAVED
 * values the model holds, so a row keeps its place while it is edited, and
 * the view is applied again after a save, which reloads the rows it wrote.
 *
 * Unsaved edits live in the model too: the dirty set, keyed "groupid:field"
 * (data-field: core_<name> for the group's own fields, cf_<shortname> for a
 * custom field), and the refusals, keyed the same. Both survive paging,
 * filtering, sorting and hiding columns, and are drawn again on every render.
 * Saves are chunked (only changed cells travel, at most CHUNK_SIZE per
 * request, sequentially) with per-cell validation messages. Also here: the
 * seats "Apply to all" (over the rows the filters and search keep), the
 * Columns menu with its per-user preference, the reveal buttons of masked
 * values, the lock popover, and the overbooking indicator and free seats.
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
import Pending from 'core/pending';
import Templates from 'core/templates';
import Tooltip from 'theme_boost/bootstrap/tooltip';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {setUserPreference} from 'core_user/repository';

const SELECTORS = {
    REGION: '[data-region="local-groupdist-bulkedit"]',
    TBODY: '[data-region="rows"]',
    ROWS: 'tbody tr[data-groupid]',
    CELL: 'td[data-field]',
    MEMCELL: '[data-region="memcell"]',
    OVERBADGE: '[data-region="overbadge"]',
    MASSVALUE: '[data-region="massvalue"]',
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
    SCOPE: '[data-action="scope"]',
    COUNT: '[data-region="count"]',
    SEARCH: '[data-region="search"]',
    CLEARSEARCH: '[data-action="clearsearch"]',
    FILTERSBUTTON: '[data-action="filters"]',
    FILTERCOUNTER: '[data-region="filtercounter"]',
    PANEL: '[data-region="filterpanel"]',
    FACET: 'fieldset[data-facet]',
    CHIPS: '[data-region="chips"]',
    SORTHEADS: 'th[data-sortkey]',
    TABLENOTE: '[data-region="tablenote"]',
    PAGER: '[data-region="pager"]',
    PAGESIZE: '[data-region="pagesize"]',
    PAGERRANGE: '[data-region="pagerrange"]',
    SHOWHIDDEN: '[data-action="showhidden"]',
    SHOWUNSAVED: '[data-action="showunsaved"]',
};

// The line every editor with an unsaved value is described by.
const UNSAVED_DESCRIPTION = 'local-groupdist-unsaveddesc';
// The membership visibilities under which core turns participation and messaging off (GROUPS_VISIBILITY_OWN, _NONE).
const HIDING_VISIBILITIES = ['2', '3'];

const CHUNK_SIZE = 100;
// Ids per rows request, below the web service's cap ({@see bulkedit_page::MAX_GROUPIDS} in PHP).
const IDS_PER_REQUEST = 1000;
const PREFERENCE = 'local_groupdist_bulkedit_columns';
// The user_preferences value column's length ({@see bulkedit_columns::MAX_LENGTH} in PHP).
const PREFERENCE_MAX = 1333;
// A facet's options listed at once; a longer list is searched.
const FACET_LIST_MAX = 50;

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
    // Whether the rows hold the enrolment keys: the stored choice showed their column when they were read.
    keysloaded: false,
    // Map of "groupid:field" => value, holding ONLY cells whose value differs from the saved one.
    dirty: new Map(),
    // Map of "groupid:field" => why the server refused the value the cell still holds.
    errors: new Map(),
    // Keys of the columns shown, and of the default columns.
    shown: new Set(),
    defaultkeys: [],
    // Ids of every group custom field: what the user has seen once they choose.
    knownids: [],
    // Columns opened for this visit only, never stored: a refused cell's, or by "Show" in the status line.
    opened: new Set(),
    // True while save() has requests in flight.
    saving: false,
    // The lock button whose popover is open, or null.
    lock: null,
    // The model: row contexts by group id, and each loaded scope's ids in the server's order.
    rows: new Map(),
    scopes: {selected: null, all: null},
    scope: 'selected',
    selectedids: [],
    // The view: search text, applied filters (facet => value, or a list for a multi facet) and their draft.
    search: '',
    filters: {},
    draft: {},
    sort: {key: 'group', type: 'text', dir: 1},
    page: 0,
    pagesize: 50,
    // The facets of the Filters panel, read from its markup: key => {label, multi, options: Map value => label}.
    facets: new Map(),
    // The column key of a save field name, for the status line's hidden-column count.
    fieldcols: new Map(),
    collator: null,
    // Bumped by every render, so a slower earlier render never draws over a later one.
    renders: 0,
};

/**
 * The collator the sort and the server's initial order agree on: natural order
 * ("Group 2" before "Group 10"), case and accents ignored, in the page's language.
 *
 * @returns {Intl.Collator} The collator.
 */
const makeCollator = () => {
    const lang = document.documentElement.lang || undefined;
    try {
        return new Intl.Collator(lang, {numeric: true, sensitivity: 'base'});
    } catch (error) {
        return new Intl.Collator(undefined, {numeric: true, sensitivity: 'base'});
    }
};

/**
 * Fold a text for search: lower case, accents removed.
 *
 * @param {String} text The text.
 * @returns {String} The folded text.
 */
const fold = (text) => String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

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
 * The ids of the groups with a refused cell.
 *
 * @returns {Set<String>} The group ids.
 */
const refusedGroups = () => new Set([...state.errors.keys()].map((key) => key.split(':')[0]));

/**
 * The column key a dirty-set field belongs to.
 *
 * @param {String} field The field, core_<name> or cf_<shortname>.
 * @returns {String} The column key ("name" for the name, edited in the first column).
 */
const columnOfField = (field) => state.fieldcols.get(field) || field.replace(/^core_/, '');

/**
 * Whether a column is drawn: chosen, or opened for this visit.
 *
 * @param {String} key The column key.
 * @returns {Boolean} True when shown.
 */
const columnShown = (key) => state.shown.has(key) || state.opened.has(key);

/**
 * The unsaved cells in columns that are not drawn.
 *
 * @returns {Object} {columns: the column keys, cells: how many unsaved cells they hold}.
 */
const hiddenEdits = () => {
    const columns = new Set();
    let cells = 0;
    state.dirty.forEach((value, key) => {
        const column = columnOfField(key.split(':')[1]);
        if (!columnShown(column)) {
            columns.add(column);
            cells++;
        }
    });
    return {columns, cells};
};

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
 * Mark a cell the server refused, with core's message below its editor, and
 * keep the refusal in the model so another page or a re-render draws it again.
 *
 * @param {Element} cell The td element.
 * @param {String} message Why the value was not saved.
 */
const showCellError = (cell, message) => {
    state.errors.set(keyOfCell(cell), message);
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
    } else if (cell.dataset.colkey && !columnShown(cell.dataset.colkey)) {
        // A refused cell in a hidden column could not be seen or corrected, so the column opens for this visit.
        state.opened.add(cell.dataset.colkey);
        drawColumns();
    }
};

/**
 * Remove a cell's refusal, from the model and the cell.
 *
 * @param {Element} cell The td element.
 */
const clearCellError = (cell) => {
    state.errors.delete(keyOfCell(cell));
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
 * Refresh the status line and the save button state: how many unsaved
 * changes in how many groups, how many sit in hidden columns, and the two
 * buttons that show them.
 *
 * @returns {Promise<void>}
 */
const refreshChrome = async() => {
    const region = document.querySelector(SELECTORS.REGION);
    const counter = region.querySelector(SELECTORS.DIRTYCOUNT);
    const save = document.querySelector(SELECTORS.SAVE);
    const groups = dirtyGroups();
    region.querySelectorAll(SELECTORS.ROWS).forEach((row) => {
        row.classList.toggle('is-dirty', groups.has(row.dataset.groupid));
    });
    save.disabled = state.saving || state.dirty.size === 0;
    const hidden = hiddenEdits();
    region.querySelector(SELECTORS.SHOWHIDDEN).hidden = hidden.cells === 0;
    region.querySelector(SELECTORS.SHOWUNSAVED).hidden = groups.size === 0;
    if (groups.size === 0) {
        counter.textContent = '';
        return;
    }
    const parts = [await getString('statusunsaved', 'local_groupdist', {changes: state.dirty.size, groups: groups.size})];
    if (hidden.cells > 0) {
        parts.push(await getString('statushidden', 'local_groupdist', hidden.cells));
    }
    counter.textContent = parts.join(' · ');
};

/**
 * Turn participation and messaging off, and mark them "Not available",
 * while the row's visibility hides the membership, as core does on save; give
 * them back their saved state when it no longer does.
 *
 * @param {Element} row The tr element.
 * @param {Boolean} discard Whether the two cells' unsaved values go (an edit of
 *   the visibility); a re-render keeps them, since the model already holds the right ones.
 */
const syncAvailability = (row, discard = true) => {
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
        if (discard) {
            // Neither value is the user's to save: core decides it from the visibility.
            state.dirty.delete(keyOfCell(cell));
            clearCellError(cell);
        }
        markCell(cell);
        const note = cell.querySelector(SELECTORS.UNAVAILABLE);
        if (note) {
            note.hidden = !hiding;
        }
    });
};

/**
 * Register a cell edit: the cell is unsaved while its value differs from the
 * saved one, and setting it back clears the mark. The row keeps its place: the
 * filters and the sort read saved values.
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
    await refreshChrome();
};

/**
 * Draw a freshly rendered row's state from the model: its unsaved values
 * (the visibility first, which decides whether participation and messaging
 * may hold one), the refusals, the marks and the indicators.
 *
 * @param {Element} row The tr element.
 */
const applyRowState = (row) => {
    row.querySelectorAll(SELECTORS.TOOLTIPS).forEach(addTooltip);
    row.querySelectorAll('td[data-corecell]').forEach(armCell);
    const restore = (cell) => {
        const key = keyOfCell(cell);
        const field = cell.querySelector('[data-fieldtype]');
        if (state.dirty.has(key) && field && !field.disabled) {
            const value = state.dirty.get(key);
            if (value === field.dataset.saved) {
                // A reload brought the stored value up to the edit: nothing is left to save.
                state.dirty.delete(key);
            } else if (field.dataset.fieldtype === 'checkbox') {
                field.checked = value === '1';
            } else {
                field.value = value;
            }
        }
        markCell(cell);
        if (state.errors.has(key)) {
            showCellError(cell, state.errors.get(key));
        }
    };
    const visibility = row.querySelector('td[data-field="core_visibility"]');
    if (visibility) {
        restore(visibility);
    }
    syncAvailability(row, false);
    row.querySelectorAll(SELECTORS.CELL).forEach((cell) => {
        if (cell !== visibility) {
            restore(cell);
        }
    });
    syncRowIndicators(row);
};

/**
 * Whether a row's saved name holds the search text, case and accents ignored.
 *
 * @param {Object} row The row context.
 * @returns {Boolean} True when it matches, or nothing is searched.
 */
const matchesSearch = (row) => state.search === '' || fold(row.name).includes(fold(state.search));

/**
 * Whether a row's saved seats meet a Capacity choice; a row without seats meets none.
 *
 * @param {Object} row The row context.
 * @param {String} chosen "over", "full" or "free".
 * @returns {Boolean} True when it does.
 */
const matchesCapacity = (row, chosen) => {
    if (row.seats === '') {
        return false;
    }
    const seats = parseInt(row.seats, 10);
    if (chosen === 'over') {
        return row.members > seats;
    }
    return chosen === 'full' ? row.members === seats : row.members < seats;
};

/**
 * Whether a row's saved value of a custom select or check box field is the
 * chosen one ("0" when not set, "1" for a ticked box).
 *
 * @param {Object} row The row context.
 * @param {String} key The column key, cf<id>.
 * @param {String} chosen The chosen value.
 * @returns {Boolean} True when it is.
 */
const matchesField = (row, key, chosen) => {
    const cell = row.cells.find((item) => item.key === key);
    if (!cell) {
        return false;
    }
    if (cell.ischeckbox) {
        return (cell.checked ? '1' : '0') === chosen;
    }
    return (cell.value || '0') === chosen;
};

/**
 * Whether a row passes one facet, on its saved values.
 *
 * @param {Object} row The row context.
 * @param {String} key The facet key.
 * @param {String|Array} chosen The chosen value, or values for a multi facet.
 * @param {Object} facts The groups with unsaved and refused cells: {dirty, refused}.
 * @returns {Boolean} True when it passes.
 */
const matchesFacet = (row, key, chosen, facts) => {
    if (chosen === '' || (Array.isArray(chosen) && chosen.length === 0)) {
        return true;
    }
    const id = String(row.groupid);
    switch (key) {
        case 'seats':
            return chosen === 'set' ? row.seats !== '' : row.seats === '';
        case 'capacity':
            return matchesCapacity(row, chosen);
        case 'members':
            return chosen === 'empty' ? row.members === 0 : row.members > 0;
        case 'visibility':
            return chosen.includes(String(row.visibility));
        case 'grouping':
            return chosen === 'none' ? row.groupingids.length === 0 : row.groupingids.map(String).includes(chosen);
        case 'picture':
            return chosen === 'with' ? row.pictureurl !== '' : row.pictureurl === '';
        case 'changes':
            return chosen === 'unsaved' ? facts.dirty.has(id) : facts.refused.has(id);
        default:
            return matchesField(row, key, chosen);
    }
};

/**
 * The model rows of the current scope that the search and some filters keep.
 *
 * @param {Object} filters The filters, facet => value.
 * @param {String|null} except A facet to leave out (to count its own options).
 * @returns {Array} The row contexts, in the scope's order.
 */
const filtered = (filters = state.filters, except = null) => {
    const facts = {dirty: dirtyGroups(), refused: refusedGroups()};
    const entries = Object.entries(filters).filter(([key]) => key !== except);
    return (state.scopes[state.scope] || [])
        .map((id) => state.rows.get(id))
        .filter((row) => row && matchesSearch(row)
            && entries.every(([key, chosen]) => matchesFacet(row, key, chosen, facts)));
};

/**
 * The saved value a row sorts by in one column.
 *
 * @param {Object} row The row context.
 * @param {String} key The column key.
 * @returns {String|Number} The value; '' when it has none.
 */
const sortValue = (row, key) => {
    if (key === 'group') {
        return row.name;
    }
    if (key === 'idnumber') {
        return row.idnumber;
    }
    if (key === 'members') {
        return row.members;
    }
    const cell = row.cells.find((item) => item.key === key);
    return cell && cell.sortvalue !== undefined ? cell.sortvalue : '';
};

/**
 * Compare two rows by the chosen column: empty values last whichever the
 * direction, then by name in natural order, then by id.
 *
 * @param {Object} a One row context.
 * @param {Object} b The other.
 * @returns {Number} The order.
 */
const compareRows = (a, b) => {
    const {key, type, dir} = state.sort;
    const left = sortValue(a, key);
    const right = sortValue(b, key);
    if ((left === '') !== (right === '')) {
        return left === '' ? 1 : -1;
    }
    let result = 0;
    if (left !== '') {
        result = type === 'number' ? Number(left) - Number(right) : state.collator.compare(String(left), String(right));
    }
    return (result * dir) || state.collator.compare(a.name, b.name) || (a.groupid - b.groupid);
};

/**
 * Ask the server for rows.
 *
 * @param {String} scope "selected" or "all".
 * @param {Array} groupids The ids, for "selected".
 * @returns {Promise<Array>} The row contexts, in natural name order.
 */
const fetchRows = async(scope, groupids) => {
    const requests = [];
    for (let i = 0; i < Math.max(groupids.length, 1); i += IDS_PER_REQUEST) {
        requests.push(Ajax.call([{
            methodname: 'local_groupdist_get_bulkedit_rows',
            args: {courseid: state.courseid, scope, groupids: groupids.slice(i, i + IDS_PER_REQUEST)},
        }])[0]);
    }
    const responses = await Promise.all(requests);
    return responses.flatMap((response) => response.rows);
};

/**
 * Load a scope into the model, once; again when forced (the enrolment keys
 * were turned on, so the rows must be read again to carry them).
 *
 * @param {String} scope "selected" or "all".
 * @param {Boolean} force Whether to read it again.
 * @returns {Promise<void>}
 */
const loadScope = async(scope, force = false) => {
    if (state.scopes[scope] && !force) {
        return;
    }
    const rows = await fetchRows(scope, scope === 'selected' ? state.selectedids : []);
    rows.forEach((row) => state.rows.set(String(row.groupid), row));
    state.scopes[scope] = rows.map((row) => String(row.groupid));
};

/**
 * Read some groups' rows again (after a save), and drop from the model a
 * group the server no longer lists to this user.
 *
 * @param {Array} ids The group ids.
 * @returns {Promise<void>}
 */
const reloadRows = async(ids) => {
    if (!ids.length) {
        return;
    }
    const rows = await fetchRows('selected', ids.map((id) => parseInt(id, 10)));
    rows.forEach((row) => state.rows.set(String(row.groupid), row));
    const back = new Set(rows.map((row) => String(row.groupid)));
    ids.map(String).filter((id) => !back.has(id)).forEach((id) => {
        state.rows.delete(id);
        Object.keys(state.scopes).forEach((scope) => {
            if (state.scopes[scope]) {
                state.scopes[scope] = state.scopes[scope].filter((item) => item !== id);
            }
        });
        [...state.dirty.keys(), ...state.errors.keys()].filter((key) => key.split(':')[0] === id).forEach((key) => {
            state.dirty.delete(key);
            state.errors.delete(key);
        });
    });
};

/**
 * Where the focus is inside the table, by group and column, so a render can
 * put it back on the same control.
 *
 * @param {Element} tbody The table body.
 * @returns {Object|null} {groupid, colkey, action}, or null.
 */
const rememberFocus = (tbody) => {
    const active = document.activeElement;
    if (!active || !tbody.contains(active)) {
        return null;
    }
    const row = active.closest('tr[data-groupid]');
    const cell = active.closest('td');
    return {
        groupid: row ? row.dataset.groupid : '',
        colkey: cell && cell.dataset.colkey ? cell.dataset.colkey : 'group',
        action: active.dataset.action || '',
    };
};

/**
 * Put the focus back where rememberFocus() found it, when that row is still drawn.
 *
 * @param {Element} tbody The table body.
 * @param {Object|null} memo What rememberFocus() returned.
 */
const restoreFocus = (tbody, memo) => {
    if (!memo) {
        return;
    }
    const row = tbody.querySelector('tr[data-groupid="' + memo.groupid + '"]');
    if (!row) {
        return;
    }
    const cell = memo.colkey === 'group' ? row.querySelector('.local-groupdist-groupcell')
        : row.querySelector('td[data-colkey="' + memo.colkey + '"]');
    if (!cell) {
        return;
    }
    const target = (memo.action && cell.querySelector('[data-action="' + memo.action + '"]'))
        || cell.querySelector('[data-fieldtype], button, [tabindex="0"]');
    if (target) {
        target.focus();
    }
};

/**
 * Draw the sort state on the headings: aria-sort on the sorted one only.
 */
const drawSort = () => {
    document.querySelectorAll(SELECTORS.REGION + ' ' + SELECTORS.SORTHEADS).forEach((head) => {
        if (head.dataset.sortkey === state.sort.key) {
            head.setAttribute('aria-sort', state.sort.dir === 1 ? 'ascending' : 'descending');
        } else {
            head.removeAttribute('aria-sort');
        }
    });
};

/**
 * Draw the count, the pager and the table's note.
 *
 * @param {Number} total How many rows the search and filters keep.
 * @param {Number} first The index of the page's first row.
 * @param {Number} shown How many rows the page draws.
 * @param {Boolean} loading Whether the scope is still loading.
 * @returns {Promise<void>}
 */
const drawCounts = async(total, first, shown, loading) => {
    const region = document.querySelector(SELECTORS.REGION);
    const all = (state.scopes[state.scope] || []).length;
    region.querySelector(SELECTORS.COUNT).textContent = loading ? ''
        : await getString('countshown', 'local_groupdist', {shown: total, total: all});
    const note = region.querySelector(SELECTORS.TABLENOTE);
    note.hidden = !loading && total > 0;
    note.textContent = loading ? await getString('loadingrows', 'local_groupdist')
        : await getString('nomatch', 'local_groupdist');
    const pager = region.querySelector(SELECTORS.PAGER);
    pager.hidden = loading || total === 0;
    region.querySelector(SELECTORS.PAGERRANGE).textContent = await getString('pagerrange', 'local_groupdist', {
        from: total ? first + 1 : 0,
        to: first + shown,
        total,
    });
    pager.querySelector('[data-action="prevpage"]').disabled = state.page === 0;
    pager.querySelector('[data-action="nextpage"]').disabled = first + shown >= total;
};

/**
 * Draw the current page of the view from the model: search, filters, sort,
 * then the page's rows through the row template, with their unsaved state.
 *
 * @returns {Promise<void>}
 */
const render = async() => {
    const pending = new Pending('local_groupdist/bulkedit:render');
    const token = ++state.renders;
    try {
        const region = document.querySelector(SELECTORS.REGION);
        const tbody = region.querySelector(SELECTORS.TBODY);
        const rows = filtered().sort(compareRows);
        const pages = Math.max(1, Math.ceil(rows.length / state.pagesize));
        state.page = Math.min(state.page, pages - 1);
        const first = state.page * state.pagesize;
        const page = rows.slice(first, first + state.pagesize);
        const {html, js} = await Templates.renderForPromise('local_groupdist/bulkedit_rows', {rows: page});
        if (token !== state.renders) {
            return;
        }
        const memo = rememberFocus(tbody);
        tbody.querySelectorAll(SELECTORS.TOOLTIPS).forEach((element) => {
            const tooltip = tooltips.get(element);
            if (tooltip) {
                tooltip.dispose();
            }
        });
        const holder = document.createElement('template');
        holder.innerHTML = html;
        tbody.replaceChildren(...holder.content.querySelector('tbody').children);
        Templates.runTemplateJS(js);
        tbody.querySelectorAll(SELECTORS.ROWS).forEach(applyRowState);
        drawColumns();
        drawSort();
        restoreFocus(tbody, memo);
        await Promise.all([drawCounts(rows.length, first, page.length, false), drawChips(), refreshChrome()]);
    } finally {
        pending.resolve();
    }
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
        const chosen = key === 'actions' || key === 'group' || columnShown(key);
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
    region.classList.toggle('local-groupdist-nameedit', columnShown('name'));
};

/**
 * Apply a new choice of columns and store it.
 *
 * Once the user has chosen, every field that exists is known to them, so the
 * "New" hints go. The enrolment keys travel only while the stored choice
 * shows their column, so turning it on stores the choice first, then reads
 * the loaded rows again; unsaved edits stay in the model.
 *
 * @param {Array} keys The keys to show.
 * @param {Boolean} isdefault Whether this is the default columns, stored as such.
 */
const chooseColumns = (keys, isdefault) => {
    state.shown = new Set(keys);
    drawColumns();
    refreshChrome().catch(Notification.exception);
    document.querySelectorAll(SELECTORS.NEWHINT).forEach((hint) => hint.remove());
    const stored = setUserPreference(PREFERENCE, encodeChoice(isdefault));
    if (!state.shown.has('enrolmentkey') || state.keysloaded) {
        stored.catch(Notification.exception);
        return;
    }
    const pending = new Pending('local_groupdist/bulkedit:keys');
    stored.then(async() => {
        const loaded = Object.keys(state.scopes).filter((scope) => state.scopes[scope]);
        await Promise.all(loaded.map((scope) => loadScope(scope, true)));
        state.keysloaded = true;
        return render();
    }).catch(Notification.exception).finally(() => pending.resolve());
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
 * Switch the scope the table lists, loading its rows the first time.
 *
 * @param {Element} button The segment pressed.
 * @returns {Promise<void>}
 */
const setScope = async(button) => {
    if (button.getAttribute('aria-disabled') === 'true' || button.dataset.scope === state.scope) {
        return;
    }
    document.querySelectorAll(SELECTORS.REGION + ' ' + SELECTORS.SCOPE).forEach((item) => {
        const on = item === button;
        item.setAttribute('aria-checked', on ? 'true' : 'false');
        item.tabIndex = on ? 0 : -1;
    });
    state.scope = button.dataset.scope;
    state.page = 0;
    if (!state.scopes[state.scope]) {
        await drawCounts(0, 0, 0, true);
        await loadScope(state.scope);
    }
    await render();
};

/**
 * Keyboard on the scope control, a radio group: the arrows move and choose.
 *
 * @param {KeyboardEvent} event The key event.
 */
const onScopeKey = (event) => {
    if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
        return;
    }
    const items = [...document.querySelectorAll(SELECTORS.REGION + ' ' + SELECTORS.SCOPE)]
        .filter((item) => item.getAttribute('aria-disabled') !== 'true');
    const index = items.indexOf(document.activeElement);
    const step = ['ArrowLeft', 'ArrowUp'].includes(event.key) ? -1 : 1;
    const next = items[(index + step + items.length) % items.length];
    if (next) {
        event.preventDefault();
        next.focus();
        setScope(next).catch(Notification.exception);
    }
};

/**
 * Sort by a heading's column; pressing the sorted one again reverses it.
 *
 * @param {Element} head The th element.
 * @returns {Promise<void>}
 */
const sortBy = (head) => {
    if (state.sort.key === head.dataset.sortkey) {
        state.sort.dir = -state.sort.dir;
    } else {
        state.sort = {key: head.dataset.sortkey, type: head.dataset.sorttype, dir: 1};
    }
    state.page = 0;
    return render();
};

/**
 * The active entries of some filters, one per chosen value.
 *
 * @param {Object} filters The filters.
 * @returns {Array} Entries {key, value}.
 */
const activeEntries = (filters) => Object.entries(filters).flatMap(([key, chosen]) => {
    const values = Array.isArray(chosen) ? chosen : [chosen];
    return values.filter((value) => value !== '').map((value) => ({key, value}));
});

/**
 * Draw the chips of the applied filters and the Filters button's counter.
 *
 * @returns {Promise<void>}
 */
const drawChips = async() => {
    const region = document.querySelector(SELECTORS.REGION);
    const holder = region.querySelector(SELECTORS.CHIPS);
    const entries = activeEntries(state.filters);
    const counter = region.querySelector(SELECTORS.FILTERCOUNTER);
    counter.hidden = entries.length === 0;
    counter.textContent = String(entries.length);
    const chips = await Promise.all(entries.map(async({key, value}) => {
        const facet = state.facets.get(key);
        const label = await getString('chiplabel', 'local_groupdist', {
            facet: facet ? facet.label : key,
            value: facet && facet.options.has(value) ? facet.options.get(value) : value,
        });
        const chip = document.createElement('span');
        chip.className = 'local-groupdist-chip';
        const text = document.createElement('span');
        text.textContent = label;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'local-groupdist-chip-remove';
        remove.dataset.action = 'removefilter';
        remove.dataset.facet = key;
        remove.dataset.value = value;
        remove.setAttribute('aria-label', await getString('chipremove', 'local_groupdist', label));
        remove.textContent = '×';
        chip.append(text, remove);
        return chip;
    }));
    if (chips.length >= 2) {
        const clear = document.createElement('button');
        clear.type = 'button';
        clear.className = 'local-groupdist-linkbutton';
        clear.dataset.action = 'clearallfilters';
        clear.textContent = await getString('chipsclearall', 'local_groupdist');
        chips.push(clear);
    }
    holder.replaceChildren(...chips);
    holder.hidden = chips.length === 0;
};

/**
 * Take one value out of the applied filters.
 *
 * @param {String} key The facet.
 * @param {String} value The value.
 * @returns {Promise<void>}
 */
const removeFilter = (key, value) => {
    const chosen = state.filters[key];
    if (Array.isArray(chosen)) {
        state.filters[key] = chosen.filter((item) => item !== value);
    } else {
        delete state.filters[key];
    }
    state.page = 0;
    return render();
};

/**
 * Set the panel's inputs from the draft.
 */
const drawDraft = () => {
    document.querySelectorAll(SELECTORS.PANEL + ' ' + SELECTORS.FACET).forEach((fieldset) => {
        const chosen = state.draft[fieldset.dataset.facet];
        fieldset.querySelectorAll('input.form-check-input').forEach((input) => {
            input.checked = Array.isArray(chosen) ? chosen.includes(input.value) : (chosen || '') === input.value;
        });
    });
};

/**
 * Count, for every option of the panel, how many groups the draft would keep
 * with that option chosen; hide an option that keeps none unless it is chosen,
 * and an option the facet's search leaves out. The apply button says how many
 * groups the whole draft keeps.
 *
 * @returns {Promise<void>}
 */
const countDraft = async() => {
    const panel = document.querySelector(SELECTORS.PANEL);
    const facts = {dirty: dirtyGroups(), refused: refusedGroups()};
    panel.querySelectorAll(SELECTORS.FACET).forEach((fieldset) => {
        const key = fieldset.dataset.facet;
        const others = filtered(state.draft, key);
        const search = fieldset.querySelector('[data-region="facetsearch"]');
        const query = search ? fold(search.value.trim()) : '';
        let listed = 0;
        fieldset.querySelectorAll('.local-groupdist-facet-option').forEach((option) => {
            const value = option.dataset.value;
            const input = option.querySelector('input');
            const count = value === '' ? others.length
                : others.filter((row) => matchesFacet(row, key, fieldset.dataset.multi === '1' ? [value] : value, facts)).length;
            option.querySelector('[data-region="facetcount"]').textContent = String(count);
            const label = option.querySelector('[data-region="optionlabel"]').textContent;
            const searched = value === '' || query === '' || fold(label).includes(query);
            const show = input.checked || (count > 0 && searched && listed < FACET_LIST_MAX);
            option.hidden = !show;
            if (show && value !== '') {
                listed++;
            }
        });
    });
    panel.querySelector('[data-region="applyfilters"]').textContent =
        await getString('filtersshow', 'local_groupdist', filtered(state.draft).length);
};

/**
 * Open or close the Filters panel. Opening starts a draft from the applied
 * filters; closing without "Show" discards it.
 *
 * @param {Boolean} open Whether to open it.
 * @param {Boolean} refocus Whether a closed panel gives the focus back to its button.
 * @returns {Promise<void>}
 */
const setPanelOpen = async(open, refocus) => {
    const region = document.querySelector(SELECTORS.REGION);
    const panel = region.querySelector(SELECTORS.PANEL);
    const button = region.querySelector(SELECTORS.FILTERSBUTTON);
    if (panel.hidden === !open) {
        return;
    }
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (!open) {
        panel.hidden = true;
        if (refocus) {
            button.focus();
        }
        return;
    }
    state.draft = JSON.parse(JSON.stringify(state.filters));
    panel.querySelectorAll('[data-region="facetsearch"]').forEach((search) => {
        search.value = '';
    });
    drawDraft();
    await countDraft();
    panel.hidden = false;
    panel.querySelector('#local-groupdist-filterpanel-title').focus();
};

/**
 * Record a changed panel input in the draft.
 *
 * @param {Element} input The radio or check box.
 * @returns {Promise<void>}
 */
const onDraftInput = (input) => {
    const fieldset = input.closest(SELECTORS.FACET);
    const key = fieldset.dataset.facet;
    if (fieldset.dataset.multi === '1') {
        const values = [...fieldset.querySelectorAll('input.form-check-input:checked')].map((item) => item.value);
        state.draft[key] = values;
    } else {
        state.draft[key] = input.value;
    }
    if (!activeEntries({[key]: state.draft[key]}).length) {
        delete state.draft[key];
    }
    return countDraft();
};

/**
 * Fill the seats of every row the current filters and search keep, on every
 * page, never a row they leave out. Nothing is stored until the save.
 *
 * @param {String} value The seats to fill in.
 * @returns {Promise<void>}
 */
const massApply = async(value) => {
    filtered().forEach((row) => {
        const cell = row.cells.find((item) => item.field === state.seatsfield && item.isnumber);
        if (!cell) {
            return;
        }
        const key = row.groupid + ':' + state.seatsfield;
        state.errors.delete(key);
        if (value === cell.value) {
            state.dirty.delete(key);
        } else {
            state.dirty.set(key, value);
        }
    });
    await render();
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
 * Apply one save response to the model's dirty set and refusals, and to the
 * cells on the page.
 *
 * Each result is checked against the value the request carried, not the
 * server's normalised echo of it: a cell edited again while the request was in
 * flight keeps its newer value dirty, and a refusal of the old value is not
 * shown on it.
 *
 * @param {Array} sentchanges The changes the request carried.
 * @param {Object} response The web service response.
 */
const applyResponse = (sentchanges, response) => {
    const keyOf = (item) => item.groupid + ':' + item.field;
    const sent = new Map(sentchanges.map((entry) => [keyOf(entry), entry.value]));
    const unchanged = (item) => state.dirty.get(keyOf(item)) === sent.get(keyOf(item));
    response.saved.forEach((item) => {
        const cell = cellAt(item.groupid, item.field);
        const current = unchanged(item);
        if (current) {
            state.dirty.delete(keyOf(item));
            state.errors.delete(keyOf(item));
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
        } else {
            state.errors.set(keyOf(item), item.message);
        }
    });
};

/**
 * Save the dirty cells, all of them or one group's, in sequential chunks of
 * at most CHUNK_SIZE, then read the written groups again and apply the view.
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
    const written = new Set();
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
            applyResponse(chunks[i], response);
            chunks[i].forEach((entry) => written.add(String(entry.groupid)));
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
    // The model takes the stored values, and the filters and sort read them: the view is applied again.
    try {
        await reloadRows([...written]);
    } catch (error) {
        Notification.exception(error);
    }
    await render();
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
 * The modal wrote every field directly, so its reply replaces the row in the
 * model, whatever the row held unsaved, and the view is applied again.
 *
 * @param {Element} button The clicked edit button.
 * @returns {Promise<void>}
 */
const openSettings = async(button) => {
    const groupid = button.dataset.groupid;
    if (!await confirmEdit(button.closest('tr'))) {
        return;
    }
    // Saving the row first draws it again: read the name, and return the focus, from the button drawn now.
    const current = document.querySelector('tbody tr[data-groupid="' + groupid + '"] ' + SELECTORS.EDITGROUP) || button;
    const modal = new ModalForm({
        formClass: 'local_groupdist\\form\\group_settings_form',
        args: {groupid: parseInt(groupid, 10)},
        modalConfig: {
            // The modal writes its title as HTML, so the group name is escaped before it goes in.
            title: await getString('editgroupsettings', 'local_groupdist', Mustache.escape(current.dataset.groupname)),
        },
        returnFocus: current,
    });
    modal.addEventListener(modal.events.FORM_SUBMITTED, (event) => {
        state.rows.set(String(event.detail.groupid), event.detail);
        [...state.dirty.keys(), ...state.errors.keys()].filter((key) => key.split(':')[0] === groupid).forEach((key) => {
            state.dirty.delete(key);
            state.errors.delete(key);
        });
        render().then(() => {
            // The button the modal returns the focus to was drawn again: focus the new one.
            const active = document.activeElement;
            if (!active || active === document.body || !active.isConnected) {
                const fresh = document.querySelector('tbody tr[data-groupid="' + groupid + '"] ' + SELECTORS.EDITGROUP);
                if (fresh) {
                    fresh.focus();
                }
            }
            return undefined;
        }).catch(Notification.exception);
    });
    modal.show();
};

/**
 * Read the Filters panel's facets from its markup: labels for the chips.
 *
 * @param {Element} region The page region.
 */
const readFacets = (region) => {
    region.querySelectorAll(SELECTORS.PANEL + ' ' + SELECTORS.FACET).forEach((fieldset) => {
        const options = new Map();
        fieldset.querySelectorAll('.local-groupdist-facet-option').forEach((option) => {
            options.set(option.dataset.value, option.querySelector('[data-region="optionlabel"]').textContent.trim());
        });
        state.facets.set(fieldset.dataset.facet, {
            label: fieldset.querySelector('legend').textContent.trim(),
            multi: fieldset.dataset.multi === '1',
            options,
        });
    });
};

/**
 * Act on a press inside the page.
 *
 * @param {Event} event The click event.
 */
const onClick = (event) => {
    const target = event.target;
    const button = target.closest(SELECTORS.EDITGROUP);
    if (button) {
        openSettings(button).catch(Notification.exception);
    }
    const item = target.closest(SELECTORS.MENUITEM);
    if (item) {
        onMenuItem(item);
    }
    const reveal = target.closest(SELECTORS.REVEAL);
    if (reveal) {
        toggleReveal(reveal);
    }
    const lock = target.closest(SELECTORS.LOCK);
    if (lock) {
        openLockPopover(lock).catch(Notification.exception);
    }
    const action = target.closest('[data-action]');
    if (!action) {
        return;
    }
    if (!onViewAction(action)) {
        onFilterAction(action);
    }
};

/**
 * Act on a pressed control of the view: scope, sort, search, pages, status line, mass apply.
 *
 * @param {Element} action The pressed element with a data-action.
 * @returns {Boolean} Whether it was one of them.
 */
const onViewAction = (action) => {
    const region = document.querySelector(SELECTORS.REGION);
    switch (action.dataset.action) {
        case 'scope':
            setScope(action).catch(Notification.exception);
            return true;
        case 'sort':
            sortBy(action.closest('th')).catch(Notification.exception);
            return true;
        case 'clearsearch': {
            const search = region.querySelector(SELECTORS.SEARCH);
            search.value = '';
            action.hidden = true;
            state.search = '';
            state.page = 0;
            render().catch(Notification.exception);
            search.focus();
            return true;
        }
        case 'prevpage':
        case 'nextpage':
            state.page = Math.max(state.page + (action.dataset.action === 'nextpage' ? 1 : -1), 0);
            render().catch(Notification.exception);
            return true;
        case 'showhidden':
            hiddenEdits().columns.forEach((key) => state.opened.add(key));
            drawColumns();
            refreshChrome().catch(Notification.exception);
            return true;
        case 'massapply': {
            const value = region.querySelector(SELECTORS.MASSVALUE).value;
            if (value !== '') {
                massApply(value).catch(Notification.exception);
            }
            return true;
        }
    }
    return false;
};

/**
 * Act on a pressed control of the filters: the panel, its draft, the chips.
 *
 * @param {Element} action The pressed element with a data-action.
 */
const onFilterAction = (action) => {
    const region = document.querySelector(SELECTORS.REGION);
    switch (action.dataset.action) {
        case 'filters':
            setPanelOpen(region.querySelector(SELECTORS.PANEL).hidden, true).catch(Notification.exception);
            break;
        case 'clearfilters':
            state.draft = {};
            drawDraft();
            countDraft().catch(Notification.exception);
            break;
        case 'applyfilters':
            state.filters = state.draft;
            state.page = 0;
            setPanelOpen(false, true).then(render).catch(Notification.exception);
            break;
        case 'removefilter':
            removeFilter(action.dataset.facet, action.dataset.value).catch(Notification.exception);
            break;
        case 'clearallfilters':
            state.filters = {};
            state.page = 0;
            render().catch(Notification.exception);
            break;
        case 'showunsaved':
            state.filters = {...state.filters, changes: 'unsaved'};
            state.page = 0;
            render().catch(Notification.exception);
            break;
    }
};

/**
 * Initialise the bulk edit page: read the shell, wire it, load the opening
 * scope and draw its first page.
 *
 * @returns {Promise<void>}
 */
export const init = async() => {
    const region = document.querySelector(SELECTORS.REGION);
    if (!region) {
        return;
    }
    const pending = new Pending('local_groupdist/bulkedit:init');
    state.courseid = parseInt(region.dataset.courseid, 10);
    state.seatsfield = 'cf_' + region.dataset.seatsshortname;
    state.keysloaded = region.dataset.keysloaded === '1';
    state.shown = new Set(region.dataset.shown.split(',').filter(Boolean));
    state.defaultkeys = region.dataset.defaultkeys.split(',').filter(Boolean);
    state.knownids = region.dataset.knownids.split(',').filter(Boolean);
    state.scope = region.dataset.scope;
    state.selectedids = region.dataset.selectedids.split(',').filter(Boolean).map((id) => parseInt(id, 10));
    state.pagesize = parseInt(region.dataset.pagesize, 10);
    state.collator = makeCollator();
    region.querySelectorAll('th[data-field]').forEach((head) => state.fieldcols.set(head.dataset.field, head.dataset.colkey));
    readFacets(region);

    const columnmenu = region.querySelector(SELECTORS.COLUMNMENU);
    columnmenu.addEventListener('keydown', onMenuKey);
    region.querySelector(SELECTORS.MENUBUTTON).addEventListener('click', () => setMenuOpen(columnmenu.hidden, false));
    const panel = region.querySelector(SELECTORS.PANEL);
    // A press outside a menu, the panel or the popover and its opener closes it.
    document.addEventListener('click', (event) => {
        if (!event.target.closest(SELECTORS.COLUMNMENU + ', ' + SELECTORS.MENUBUTTON)) {
            setMenuOpen(false, false);
        }
        if (!panel.hidden && event.target.isConnected
                && !event.target.closest(SELECTORS.PANEL + ', ' + SELECTORS.FILTERSBUTTON)) {
            setPanelOpen(false, false).catch(Notification.exception);
        }
        if (state.lock && !event.target.closest(SELECTORS.LOCKPOPOVER + ', ' + SELECTORS.LOCK)) {
            closeLockPopover(false);
        }
    });
    panel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            setPanelOpen(false, true).catch(Notification.exception);
        }
    });
    region.querySelector('[role="radiogroup"]').addEventListener('keydown', onScopeKey);

    const popover = region.querySelector(SELECTORS.LOCKPOPOVER);
    popover.addEventListener('keydown', onLockPopoverKey);
    popover.querySelector(SELECTORS.CLOSELOCK).addEventListener('click', () => closeLockPopover(true));
    // The popover follows its lock; a capture listener, so a scroll inside the table counts.
    window.addEventListener('scroll', placeLockPopover, true);
    window.addEventListener('resize', placeLockPopover);

    let searchtimer = null;
    let searchpending = null;
    region.addEventListener('input', (event) => {
        const cell = event.target.closest(SELECTORS.CELL);
        if (cell && event.target.matches('input[data-fieldtype]')) {
            onCellEdit(cell).catch(Notification.exception);
        }
        if (event.target.matches(SELECTORS.SEARCH)) {
            region.querySelector(SELECTORS.CLEARSEARCH).hidden = event.target.value === '';
            clearTimeout(searchtimer);
            searchpending = searchpending || new Pending('local_groupdist/bulkedit:search');
            searchtimer = setTimeout(() => {
                state.search = event.target.value.trim();
                state.page = 0;
                const waiting = searchpending;
                searchpending = null;
                render().catch(Notification.exception).finally(() => waiting.resolve());
            }, 200);
        }
        if (event.target.matches('[data-region="facetsearch"]')) {
            countDraft().catch(Notification.exception);
        }
    });
    region.addEventListener('change', (event) => {
        const cell = event.target.closest(SELECTORS.CELL);
        if (cell && event.target.matches('select[data-fieldtype], input[data-fieldtype="checkbox"]')) {
            onCellEdit(cell).catch(Notification.exception);
        }
        if (event.target.matches(SELECTORS.FACET + ' input.form-check-input')) {
            onDraftInput(event.target).catch(Notification.exception);
        }
        if (event.target.matches(SELECTORS.PAGESIZE)) {
            state.pagesize = parseInt(event.target.value, 10);
            state.page = 0;
            render().catch(Notification.exception);
        }
    });
    region.addEventListener('click', onClick);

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

    try {
        await drawCounts(0, 0, 0, true);
        await loadScope(state.scope);
        await render();
    } finally {
        pending.resolve();
    }
};
