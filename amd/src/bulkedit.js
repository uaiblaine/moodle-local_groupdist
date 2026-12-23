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
 * selection, which belongs to the page on screen, and its bulk dock, whose
 * "Set a value..." stages one value as unsaved edits on the selected rows
 * (written by Save like any other edit), the Columns menu with its per-user
 * preference, the reveal buttons of masked values, the lock popover, and the
 * overbooking indicator and free seats.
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

// The gap kept between a floating layer and the viewport's bottom edge, in pixels.
const LAYERMARGIN = 8;

const SELECTORS = {
    REGION: '[data-region="local-groupdist-bulkedit"]',
    TBODY: '[data-region="rows"]',
    GRIDFRAME: '[data-region="gridframe"]',
    ROWS: 'tbody tr[data-groupid]',
    CELL: 'td[data-field]',
    MEMCELL: '[data-region="memcell"]',
    OVERBADGE: '[data-region="overbadge"]',
    MENUBUTTON: '[data-action="columnsmenu"]',
    MENUITEM: '.local-groupdist-menu-item',
    TOGGLECOL: '[data-action="togglecol"]',
    COLUMNSET: '[data-action="columnset"]',
    DEFAULTCOLUMNS: '[data-action="defaultcolumns"]',
    RESETWIDTHS: '[data-action="resetwidths"]',
    TABLE: '[data-region="bulktable"]',
    RESIZE: '.local-groupdist-resize',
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
    SEG: '[data-region="scope"]',
    COUNT: '[data-region="count"]',
    SEARCHBOX: '[data-region="searchbox"]',
    SEARCHFIELD: '[data-region="searchfield"]',
    OPENSEARCH: '[data-action="opensearch"]',
    SEARCH: '[data-region="search"]',
    CLEARSEARCH: '[data-action="clearsearch"]',
    FILTERSBUTTON: '[data-action="filters"]',
    FILTERCOUNTER: '[data-region="filtercounter"]',
    PANEL: '[data-region="filterpanel"]',
    FACET: '.local-groupdist-fpanel-group',
    FACETOPTION: '[data-action="facetoption"]',
    CHIPS: '[data-region="chips"]',
    SORTHEADS: 'th[data-sortkey]',
    TABLENOTE: '[data-region="tablenote"]',
    RETRYLOAD: '[data-action="retryload"]',
    PAGER: '[data-region="pager"]',
    PAGESIZE: '[data-region="pagesize"]',
    PAGERRANGE: '[data-region="pagerrange"]',
    SHOWHIDDEN: '[data-action="showhidden"]',
    SHOWUNSAVED: '[data-action="showunsaved"]',
    PICKROW: '[data-action="pickrow"]',
    PICKPAGE: '[data-action="pickpage"]',
    DOCK: '[data-region="dock"]',
    DOCKCOUNT: '[data-region="dockcount"]',
    SELECTIONSTATUS: '[data-region="selectionstatus"]',
    OPENSETVALUE: '[data-action="opensetvalue"]',
    SETDIALOG: '[data-region="setvaluedialog"]',
    SETBACKDROP: '[data-region="setvaluebackdrop"]',
    SETTITLE: '[data-region="setvaluetitle"]',
    SETGROUPS: '[data-region="setvaluegroups"]',
    SETFIELD: '[data-region="setfield"]',
    SETLABEL: '[data-region="setvaluelabel"]',
    SETWRAP: '[data-region="setvaluewrap"]',
    SETSKIPPED: '[data-region="setvalueskipped"]',
    SETUNIQUE: '[data-region="setvalueunique"]',
    SETCOMMIT: '[data-region="setvaluecommit"]',
};

// The line every editor with an unsaved value is described by.
const UNSAVED_DESCRIPTION = 'local-groupdist-unsaveddesc';
// The membership visibilities under which core turns participation and messaging off (GROUPS_VISIBILITY_OWN, _NONE).
const HIDING_VISIBILITIES = ['2', '3'];
// The two settings core turns off under such a visibility.
const AVAILABILITY_FIELDS = ['core_participation', 'core_messaging'];
// The fields core keeps unique in the course, so one value set on many groups is refused for all but one.
const UNIQUE_FIELDS = ['core_name', 'core_idnumber', 'core_enrolmentkey'];
// "Set a value..." asks before turning messaging on for more groups than this (O5): each one creates a conversation.
const MESSAGING_CONFIRM_ABOVE = 10;
// How many of the selected groups the dialog names before "and {n} more".
const SET_NAMES_SHOWN = 5;
// The partials the cells draw their editors with, which the dialog draws its value editor with too.
const CORE_EDITOR = 'local_groupdist/bulkedit_corecell';
const FIELD_EDITOR = 'local_groupdist/bulkedit_fieldeditor';

const CHUNK_SIZE = 100;
// Ids per rows request, below the web service's cap ({@see bulkedit_page::MAX_GROUPIDS} in PHP).
const IDS_PER_REQUEST = 1000;
const PREFERENCE = 'local_groupdist_bulkedit_columns';
// The user_preferences value column's length ({@see bulkedit_columns::MAX_LENGTH} in PHP).
const PREFERENCE_MAX = 1333;
// The widths preference ({@see bulkedit_widths::PREFERENCE} in PHP), written only in the grammar its clean callback keeps.
const WIDTHS_PREFERENCE = 'local_groupdist_bulkedit_widths';
// The bounds of any column's width in pixels ({@see bulkedit_widths::MIN} and MAX in PHP); a column's own minimum may be higher.
const WIDTH_MIN = 80;
const WIDTH_MAX = 800;
// One press of an arrow key on a resize handle, and how long the keys rest before the width is stored.
const WIDTH_STEP = 16;
const WIDTH_SAVE_DELAY = 600;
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
    // Whether the Filters panel is counting its draft before it shows.
    panelopening: false,
    // The seats field's cell name, "cf_" and its shortname.
    seatsfield: '',
    /* Keys of the secret columns (the enrolment key, password fields), and of those whose values the rows
       hold: the stored choice showed the column when the rows were read. */
    secretkeys: new Set(),
    loadedkeys: new Set(),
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
    // The lock button whose popover is open, or null; the popover, and the page element it lives in while closed.
    lock: null,
    popover: null,
    popoverhome: null,
    // The model: row contexts by group id, and each loaded scope's ids in the server's order.
    rows: new Map(),
    scopes: {selected: null, all: null},
    scope: 'selected',
    // Raised by every press of the scope control: a load that fails undoes its own press only.
    scopepress: 0,
    // Whether the rows of the scope on screen failed to load, so the table offers to try again.
    loadfailed: false,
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
    // The selection: ids of rows on the page on screen (D131), emptied whenever the page shows another set of rows.
    picked: new Set(),
    // The set of rows the selection belongs to ({@see viewKey}), and the ids the page draws, in order.
    view: '',
    pageids: [],
    // The dock button that opened "Set a value...", whether its dialog holds a choice, and a commit under way.
    setopener: null,
    setchosen: false,
    committing: false,
    // Column key => {width, default, min} from the shell; a column without a min is neither resized nor stored.
    sizing: null,
    // Column key => the width the user gave it, only where it differs from the column's default.
    widths: new Map(),
    // The keys' pending save, and the chain that keeps the writes in the order they were made.
    widthtimer: null,
    widthpending: null,
    widthsaves: Promise.resolve(),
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
 * Run an asynchronous step under a Pending, so Behat waits for what it draws.
 *
 * @param {String} name What the step does.
 * @param {Function} run The step, returning a promise.
 * @returns {Promise} The step's promise.
 */
const track = (name, run) => {
    const pending = new Pending('local_groupdist/bulkedit:' + name);
    return run().finally(() => pending.resolve());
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
    counter.classList.toggle('is-clean', groups.size === 0);
    let text;
    if (groups.size === 0) {
        text = await getString('statusnone', 'local_groupdist');
    } else {
        const parts = [await getString('statusunsaved', 'local_groupdist', {changes: state.dirty.size, groups: groups.size})];
        if (hidden.cells > 0) {
            parts.push(await getString('statushidden', 'local_groupdist', hidden.cells));
        }
        text = parts.join(' · ');
    }
    // The counter is a live region: rewriting the same words would announce them again on every render.
    if (counter.textContent !== text) {
        counter.textContent = text;
    }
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
 * @param {Boolean} loading Whether the scope has no rows yet: still loading, or failed to load.
 * @returns {Promise<void>}
 */
const drawCounts = async(total, first, shown, loading) => {
    const region = document.querySelector(SELECTORS.REGION);
    region.querySelector(SELECTORS.COUNT).textContent = loading ? ''
        : await getString(total === 1 ? 'countgroupsone' : 'countgroups', 'local_groupdist', total);
    const note = region.querySelector(SELECTORS.TABLENOTE);
    note.hidden = !loading && total > 0;
    const failed = loading && state.loadfailed;
    const waiting = failed ? 'loadingfailed' : 'loadingrows';
    note.textContent = await getString(loading ? waiting : 'nomatch', 'local_groupdist');
    region.querySelector(SELECTORS.RETRYLOAD).hidden = !failed;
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
 * The set of rows the page shows: the scope, the search, the filters, the
 * sort, the page and its size. The selection belongs to one such set (D131).
 *
 * @returns {String} A key that changes whenever any of them does.
 */
const viewKey = () => JSON.stringify([state.scope, state.search, state.filters, state.sort, state.page, state.pagesize]);

/**
 * Keep core's sticky footer's height in --lgd-footer-h, so the dock sits above
 * the footer instead of under it (data-report.md, "Bulk dock").
 */
const measureFooter = () => {
    const region = document.querySelector(SELECTORS.REGION);
    const footer = document.getElementById('sticky-footer');
    const sticks = footer && ['fixed', 'sticky'].includes(window.getComputedStyle(footer).position);
    const height = sticks ? footer.offsetHeight : 0;
    region.style.setProperty('--lgd-footer-h', height + 'px');
    return height;
};

/**
 * The element the page scrolls in: Boost's #page under the drawers layout, else the document.
 *
 * @param {Element} element An element inside the page.
 * @returns {Element} Its nearest scrolling ancestor.
 */
const scroller = (element) => {
    for (let node = element.parentElement; node; node = node.parentElement) {
        const overflow = window.getComputedStyle(node).overflowY;
        if (['auto', 'scroll'].includes(overflow) && node.scrollHeight > node.clientHeight) {
            return node;
        }
    }
    return document.scrollingElement || document.documentElement;
};

/**
 * While the dock shows, keep the strip it and core's sticky footer cover out of
 * scrolling's reach: a row brought into view, by Tab or by a click, then lands
 * above the dock instead of under it (WCAG 2.4.11, focus not obscured).
 *
 * @param {Element} dock The dock.
 * @param {Number} footer The sticky footer's height, 0 when it does not stick.
 */
const reserveDockSpace = (dock, footer) => {
    const target = scroller(dock);
    if (dock.hidden) {
        target.style.removeProperty('scroll-padding-bottom');
        return;
    }
    // The dock's own height, the footer under it, and the 12 px gap on either side of the dock.
    target.style.setProperty('scroll-padding-bottom', (dock.offsetHeight + footer + 24) + 'px');
};

/**
 * Keep the grid's frame (data-report.md, "Grid") clear of what its sticky parts cover: scroll
 * padding of the heading row's height at the top and of the first column's width at the start,
 * so a cell reached by Tab or a click scrolls out from under them (WCAG 2.4.11), and the first
 * column's edge shadow while the frame is scrolled sideways. The dock is outside the frame and
 * keeps its own reservation on the page's scroller ({@see reserveDockSpace}).
 *
 * @param {Element} frame The grid's frame.
 */
const watchFrame = (frame) => {
    const head = frame.querySelector('thead');
    const lead = head.querySelector('th');
    const reserve = () => {
        frame.style.setProperty('scroll-padding-top', head.offsetHeight + 'px');
        frame.style.setProperty('scroll-padding-inline-start', lead.offsetWidth + 'px');
    };
    // ScrollLeft runs from 0 to negative in a right-to-left frame.
    const shade = () => frame.classList.toggle('is-scrolled', Math.abs(frame.scrollLeft) > 0);
    const observer = new ResizeObserver(reserve);
    observer.observe(head);
    observer.observe(lead);
    frame.addEventListener('scroll', shade, {passive: true});
    reserve();
    shade();
};

/**
 * Draw the selection: each row's box and look, the page box (checked, mixed
 * or empty), and the dock, present only while a row is selected.
 *
 * @returns {Promise<void>}
 */
const drawSelection = async() => {
    const region = document.querySelector(SELECTORS.REGION);
    region.querySelectorAll(SELECTORS.ROWS).forEach((row) => {
        const on = state.picked.has(row.dataset.groupid);
        row.classList.toggle('local-groupdist-row-selected', on);
        const box = row.querySelector(SELECTORS.PICKROW);
        if (box) {
            box.checked = on;
        }
    });
    const count = state.pageids.filter((id) => state.picked.has(id)).length;
    const pagebox = region.querySelector(SELECTORS.PICKPAGE);
    pagebox.disabled = state.pageids.length === 0;
    pagebox.checked = count > 0 && count === state.pageids.length;
    pagebox.indeterminate = count > 0 && count < state.pageids.length;
    const dock = region.querySelector(SELECTORS.DOCK);
    const status = region.querySelector(SELECTORS.SELECTIONSTATUS);
    if (count === 0) {
        status.textContent = '';
        dock.hidden = true;
        reserveDockSpace(dock, 0);
        return;
    }
    const text = await getString('selectedonpage', 'local_groupdist', count);
    region.querySelector(SELECTORS.DOCKCOUNT).textContent = text;
    // Announced from outside the dock, which is hidden until its first count is written.
    status.textContent = text;
    const footer = measureFooter();
    dock.hidden = false;
    reserveDockSpace(dock, footer);
};

/**
 * Select or release one row of the page on screen.
 *
 * @param {Element} box The row's check box.
 * @returns {Promise<void>}
 */
const pickRow = (box) => {
    const id = box.dataset.groupid;
    if (box.checked && state.pageids.includes(id)) {
        state.picked.add(id);
    } else {
        state.picked.delete(id);
    }
    return drawSelection();
};

/**
 * Select every row of the page on screen, and no other, or release them all.
 *
 * @param {Boolean} on Whether to select them.
 * @returns {Promise<void>}
 */
const pickPage = (on) => {
    state.picked.clear();
    if (on) {
        state.pageids.forEach((id) => state.picked.add(id));
    }
    return drawSelection();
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
        // The selection belongs to the page on screen (D131): another set of rows empties it, and a
        // re-read of the same set (a save, a column change) keeps only the rows still drawn.
        const view = viewKey();
        if (view !== state.view) {
            state.picked.clear();
            state.view = view;
        }
        state.pageids = page.map((row) => String(row.groupid));
        [...state.picked].filter((id) => !state.pageids.includes(id)).forEach((id) => state.picked.delete(id));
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
        await Promise.all([
            drawCounts(rows.length, first, page.length, !state.scopes[state.scope]),
            drawChips(),
            refreshChrome(),
            drawSelection(),
        ]);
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
    sizeGrid();
};

/**
 * The width a column is drawn at: the user's, or the column's default.
 *
 * @param {String} key The column key.
 * @returns {Number} The width in pixels.
 */
const widthOf = (key) => (state.widths.has(key) ? state.widths.get(key) : state.sizing[key].default);

/**
 * Size the grid: one <col> per heading on show, in heading order, the table's total width, and the
 * resize handles' bounds. Rebuilt on every column change, so a hidden column takes no <col>; a
 * fixed table layout matches the <col> elements to the shown cells by position.
 */
const sizeGrid = () => {
    const table = document.querySelector(SELECTORS.TABLE);
    if (!table || !state.sizing) {
        return;
    }
    const heads = [...table.querySelectorAll('thead th[data-colkey]')]
        .filter((head) => !head.classList.contains('local-groupdist-colhidden'));
    if (heads.some((head) => !state.sizing[head.dataset.colkey])) {
        // A heading the shell gave no width: the automatic layout is better than a <col> out of step.
        return;
    }
    const colgroup = document.createElement('colgroup');
    let total = 0;
    heads.forEach((head) => {
        const key = head.dataset.colkey;
        const width = widthOf(key);
        const col = document.createElement('col');
        col.dataset.colkey = key;
        col.style.width = width + 'px';
        colgroup.append(col);
        total += width;
        const handle = head.querySelector(SELECTORS.RESIZE);
        if (handle && state.sizing[key].min !== undefined) {
            handle.hidden = false;
            handle.setAttribute('aria-valuemin', String(state.sizing[key].min));
            handle.setAttribute('aria-valuemax', String(WIDTH_MAX));
            handle.setAttribute('aria-valuenow', String(width));
        }
    });
    const old = table.querySelector('colgroup');
    if (old) {
        old.remove();
    }
    table.prepend(colgroup);
    table.style.setProperty('--lgd-grid-w', total + 'px');
    table.classList.add('is-sized');
    drawResetWidths();
};

/**
 * Paint one column's width and the table's total, without drawing anything again.
 *
 * @param {String} key The column key.
 */
const paintWidth = (key) => {
    const table = document.querySelector(SELECTORS.TABLE);
    const col = table.querySelector('col[data-colkey="' + key + '"]');
    if (!col) {
        return;
    }
    const width = widthOf(key);
    col.style.width = width + 'px';
    let total = 0;
    table.querySelectorAll('colgroup col').forEach((each) => {
        total += widthOf(each.dataset.colkey);
    });
    table.style.setProperty('--lgd-grid-w', total + 'px');
    const handle = table.querySelector('th[data-colkey="' + key + '"] ' + SELECTORS.RESIZE);
    if (handle) {
        handle.setAttribute('aria-valuenow', String(width));
    }
};

/**
 * "Reset column widths" is offered while a width is the user's.
 */
const drawResetWidths = () => {
    const reset = document.querySelector(SELECTORS.RESETWIDTHS);
    if (reset) {
        reset.setAttribute('aria-disabled', state.widths.size ? 'false' : 'true');
    }
};

/**
 * Give a column a width, held to its minimum and the maximum and rounded; a width equal to the
 * column's default is no width of the user's, so it is not stored.
 *
 * @param {String} key The column key.
 * @param {Number} width The width asked for, in pixels.
 * @returns {Boolean} Whether the column's width changed.
 */
const setWidth = (key, width) => {
    const size = state.sizing[key];
    const before = widthOf(key);
    const held = Math.min(Math.max(Math.round(width), size.min, WIDTH_MIN), WIDTH_MAX);
    if (held === size.default) {
        state.widths.delete(key);
    } else {
        state.widths.set(key, held);
    }
    paintWidth(key);
    drawResetWidths();
    return held !== before;
};

/**
 * Encode the user's widths as the stored preference value: "key:px" entries joined by commas, the
 * grammar local_groupdist\local\bulkedit_widths::clean_preference() keeps; entries past the column's
 * length are left out from the end.
 *
 * @returns {String} The value, "" for none.
 */
const encodeWidths = () => {
    const entries = [...state.widths].map(([key, width]) => key + ':' + width);
    while (entries.join(',').length > PREFERENCE_MAX) {
        entries.pop();
    }
    return entries.join(',');
};

/**
 * Store the user's widths after a delay, once for a run of changes; each write follows the one before.
 *
 * @param {Number} delay How long to wait, in milliseconds; 0 for a drag's end or a reset.
 */
const saveWidths = (delay) => {
    clearTimeout(state.widthtimer);
    state.widthpending = state.widthpending || new Pending('local_groupdist/bulkedit:widths');
    state.widthtimer = setTimeout(() => {
        const pending = state.widthpending;
        state.widthpending = null;
        state.widthtimer = null;
        state.widthsaves = state.widthsaves
            .then(() => setUserPreference(WIDTHS_PREFERENCE, encodeWidths()))
            .catch(Notification.exception)
            .finally(() => pending.resolve());
    }, delay);
};

/**
 * "Reset column widths": every column back to its default, and nothing stored.
 */
const resetWidths = () => {
    state.widths.clear();
    sizeGrid();
    saveWidths(0);
};

/**
 * The column key of a resize handle's heading, when the handle is one the grid sizes.
 *
 * @param {Element} handle The handle.
 * @returns {String|null} The key.
 */
const resizeKey = (handle) => {
    const key = handle.closest('th').dataset.colkey;
    return state.sizing && state.sizing[key] && state.sizing[key].min !== undefined ? key : null;
};

/**
 * A drag on a resize handle: the pointer is captured, each move paints that <col> and the table's
 * total, and the width is stored once when the drag ends with a change. In a right-to-left page the
 * handle sits on the heading's left edge, so a move to the left widens.
 *
 * @param {PointerEvent} event The pointerdown event.
 */
const onResizeDown = (event) => {
    const handle = event.target.closest(SELECTORS.RESIZE);
    if (!handle || event.button !== 0) {
        return;
    }
    // The sort is the heading's button, beside the handle: a press here must reach nothing else.
    event.preventDefault();
    event.stopPropagation();
    const key = resizeKey(handle);
    if (!key) {
        return;
    }
    const table = handle.closest('table');
    const sign = window.getComputedStyle(table).direction === 'rtl' ? -1 : 1;
    const startx = event.clientX;
    const startwidth = widthOf(key);
    handle.setPointerCapture(event.pointerId);
    handle.classList.add('is-active');
    const move = (moved) => {
        setWidth(key, startwidth + sign * (moved.clientX - startx));
    };
    const end = () => {
        handle.removeEventListener('pointermove', move);
        handle.removeEventListener('pointerup', end);
        handle.removeEventListener('pointercancel', end);
        handle.classList.remove('is-active');
        if (widthOf(key) !== startwidth) {
            saveWidths(0);
        }
    };
    handle.addEventListener('pointermove', move);
    handle.addEventListener('pointerup', end);
    handle.addEventListener('pointercancel', end);
};

/**
 * Keys on a focused resize handle: Left 16 px narrower, Right 16 px wider, Home the default. Each
 * press paints at once, and the width is stored once the keys rest.
 *
 * @param {KeyboardEvent} event The key event.
 */
const onResizeKey = (event) => {
    const handle = event.target.closest(SELECTORS.RESIZE);
    if (!handle) {
        return;
    }
    const key = resizeKey(handle);
    if (!key) {
        return;
    }
    let width = null;
    if (event.key === 'ArrowLeft') {
        width = widthOf(key) - WIDTH_STEP;
    } else if (event.key === 'ArrowRight') {
        width = widthOf(key) + WIDTH_STEP;
    } else if (event.key === 'Home') {
        width = state.sizing[key].default;
    } else {
        return;
    }
    event.preventDefault();
    if (setWidth(key, width)) {
        saveWidths(WIDTH_SAVE_DELAY);
    }
};

/**
 * A double click on a resize handle restores the column's default width.
 *
 * @param {MouseEvent} event The dblclick event.
 */
const onResizeDoubleClick = (event) => {
    const handle = event.target.closest(SELECTORS.RESIZE);
    if (!handle) {
        return;
    }
    event.stopPropagation();
    const key = resizeKey(handle);
    if (key && setWidth(key, state.sizing[key].default)) {
        saveWidths(0);
    }
};

/**
 * Read the columns' widths from the shell: the user's are those that differ from the default.
 *
 * @param {Element} table The bulk edit table.
 */
const readWidths = (table) => {
    try {
        state.sizing = JSON.parse(table.dataset.widths);
    } catch (error) {
        // No sizing: the table keeps its automatic layout and shows no handle.
        state.sizing = null;
        return;
    }
    Object.entries(state.sizing).forEach(([key, size]) => {
        if (size.min !== undefined && size.width !== size.default) {
            state.widths.set(key, size.width);
        }
    });
};

/**
 * Apply a new choice of columns and store it.
 *
 * Once the user has chosen, every field that exists is known to them, so the
 * "New" hints go. A secret column's values (the enrolment keys, a password
 * field) travel only while the stored choice shows it, so turning one on
 * stores the choice first, then reads the loaded rows again; unsaved edits
 * stay in the model.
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
    // A hidden secret column is forgotten: rows read again meanwhile (after a save) come back without its values.
    [...state.loadedkeys].filter((key) => !state.shown.has(key)).forEach((key) => state.loadedkeys.delete(key));
    const unloaded = [...state.shown].filter((key) => state.secretkeys.has(key) && !state.loadedkeys.has(key));
    if (!unloaded.length) {
        stored.catch(Notification.exception);
        return;
    }
    const pending = new Pending('local_groupdist/bulkedit:keys');
    stored.then(async() => {
        const loaded = Object.keys(state.scopes).filter((scope) => state.scopes[scope]);
        await Promise.all(loaded.map((scope) => loadScope(scope, true)));
        unloaded.forEach((key) => state.loadedkeys.add(key));
        return render();
    }).catch(Notification.exception).finally(() => pending.resolve());
};

/**
 * Fit a floating layer into the space under its anchor: the room between the layer's own top edge
 * and the viewport's bottom, less a margin, becomes --lgd-layer-max (the stylesheet's max-height
 * reads it). Below a floor the layer keeps that floor and the page scrolls instead.
 *
 * @param {HTMLElement} layer The open panel or menu.
 */
const fitLayer = (layer) => {
    if (layer.hidden) {
        return;
    }
    const floor = 16 * parseFloat(getComputedStyle(document.documentElement).fontSize || '16');
    const room = window.innerHeight - layer.getBoundingClientRect().top - LAYERMARGIN;
    layer.style.setProperty('--lgd-layer-max', Math.max(room, floor) + 'px');
};

/**
 * Fit the open Filters panel and Columns menu again, after a resize or a scroll.
 */
const fitLayers = () => {
    document.querySelectorAll(SELECTORS.PANEL + ', ' + SELECTORS.COLUMNMENU).forEach(fitLayer);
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
        fitLayer(menu);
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
    } else if (item.matches(SELECTORS.RESETWIDTHS)) {
        resetWidths();
    }
};

/**
 * Slide the scope control's thumb under its chosen cell (D174, D184): one
 * surface that moves by transform, measured from the cells as drawn, so it
 * follows the language and the font. The position is physical (offsetLeft)
 * and set inline, where the stylesheet's RTL pass cannot flip half of it.
 * Without a thumb (no script) the chosen cell carries its own surface.
 */
const drawThumb = () => {
    const seg = document.querySelector(SELECTORS.REGION + ' ' + SELECTORS.SEG);
    const chosen = seg ? seg.querySelector(SELECTORS.SCOPE + '[aria-checked="true"]') : null;
    if (!chosen) {
        return;
    }
    const thumb = seg.querySelector('.local-groupdist-seg-thumb');
    // A control that is not laid out (hidden, or not yet sized) measures zero: the cell keeps its own ground then.
    if (chosen.offsetWidth === 0) {
        seg.classList.remove('has-thumb');
        return;
    }
    thumb.style.left = '0';
    thumb.style.width = chosen.offsetWidth + 'px';
    thumb.style.transform = 'translateX(' + chosen.offsetLeft + 'px)';
    seg.classList.add('has-thumb');
};

/**
 * Draw the scope control's choice.
 */
const drawScope = () => {
    document.querySelectorAll(SELECTORS.REGION + ' ' + SELECTORS.SCOPE).forEach((item) => {
        const on = item.dataset.scope === state.scope;
        item.setAttribute('aria-checked', on ? 'true' : 'false');
        item.tabIndex = on ? 0 : -1;
    });
    drawThumb();
};

/**
 * Switch the scope the table lists, loading its rows the first time.
 *
 * When they do not arrive, the control and the table go back to the scope
 * they were on, unless another press chose one meanwhile.
 *
 * @param {Element} button The segment pressed.
 * @returns {Promise<void>}
 */
const setScope = async(button) => {
    const scope = button.dataset.scope;
    if (scope === state.scope) {
        return;
    }
    const before = {scope: state.scope, page: state.page};
    const press = ++state.scopepress;
    Object.assign(state, {scope, page: 0, loadfailed: false});
    drawScope();
    if (!state.scopes[scope]) {
        try {
            await drawCounts(0, 0, 0, true);
            await loadScope(scope);
        } catch (error) {
            if (press === state.scopepress) {
                Object.assign(state, before, {loadfailed: !state.scopes[before.scope]});
                drawScope();
                await render();
            }
            throw error;
        }
    }
    await render();
};

/**
 * Load the rows of the scope the page opens on, and draw them.
 *
 * When they do not arrive, the table says so and offers to try again.
 *
 * @returns {Promise<void>}
 */
const loadView = async() => {
    const scope = state.scope;
    state.loadfailed = false;
    try {
        await drawCounts(0, 0, 0, true);
        await loadScope(scope);
    } catch (error) {
        if (scope === state.scope) {
            state.loadfailed = true;
            await drawCounts(0, 0, 0, true);
        }
        throw error;
    }
    await render();
};

/**
 * Try the load again, from the button that offers it.
 *
 * The button goes while the rows load. When they come, the keyboard goes to
 * the page box, the table's first control; when they do not, back to the button.
 *
 * @returns {Promise<void>}
 */
const retryLoad = () => loadView().finally(() => {
    const region = document.querySelector(SELECTORS.REGION);
    const button = region.querySelector(SELECTORS.RETRYLOAD);
    // Browsers differ on whether a control that is hidden keeps the focus.
    if ([button, document.body].includes(document.activeElement)) {
        (state.loadfailed ? button : region.querySelector(SELECTORS.PICKPAGE)).focus();
    }
});

/**
 * Keyboard on a radio group of the page (the scope, a facet of the Filters
 * panel): the arrows move and choose, as a radio group does.
 *
 * @param {KeyboardEvent} event The key event.
 * @param {String} selector The group's radios.
 * @returns {Element|null} The radio chosen, or null when the key was not an arrow.
 */
const moveRadio = (event, selector) => {
    if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
        return null;
    }
    const group = event.target.closest('[role="radiogroup"]');
    const items = group ? [...group.querySelectorAll(selector)].filter((item) => !item.hidden) : [];
    const index = items.indexOf(document.activeElement);
    if (index < 0) {
        return null;
    }
    // The arrows follow the reading direction, as a radio group's do.
    const rtl = document.dir === 'rtl' && ['ArrowLeft', 'ArrowRight'].includes(event.key);
    const step = (['ArrowLeft', 'ArrowUp'].includes(event.key) !== rtl) ? -1 : 1;
    const next = items[(index + step + items.length) % items.length];
    event.preventDefault();
    next.focus();
    return next;
};

/**
 * Keyboard on the scope control.
 *
 * @param {KeyboardEvent} event The key event.
 */
const onScopeKey = (event) => {
    const next = moveRadio(event, SELECTORS.SCOPE);
    if (next) {
        setScope(next).catch(Notification.exception);
    }
};

/**
 * Open or fold the search field in place (D44). Folding keeps the text: while
 * it is in force it shows as a chip.
 *
 * @param {Boolean} open Whether to open it.
 * @param {Boolean} focus Whether the focus moves: into the field when it opens, to its button when it folds.
 * @returns {Promise<void>}
 */
const setSearchOpen = (open, focus) => {
    const region = document.querySelector(SELECTORS.REGION);
    const box = region.querySelector(SELECTORS.SEARCHBOX);
    if (box.classList.contains('is-open') !== open) {
        const field = box.querySelector(SELECTORS.SEARCHFIELD);
        box.classList.toggle('is-open', open);
        field.hidden = !open;
        // Only the user's opening plays the animation: the field the server draws open and the script folds never does.
        field.classList.toggle('is-opening', open);
    }
    if (focus) {
        box.querySelector(open ? SELECTORS.SEARCH : SELECTORS.OPENSEARCH).focus();
    }
    return drawChips();
};

/**
 * Whether a key press belongs to a field, so a page shortcut leaves it alone.
 *
 * @param {Element} target The element the key was pressed in.
 * @returns {Boolean} True inside a field, an editable element or a dialogue.
 */
const typingIn = (target) => target.isContentEditable
    || Boolean(target.closest('input, textarea, select, [role="dialog"], .modal'));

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
 * One chip of the chips row: its text and the button that removes it.
 *
 * @param {String} label The chip's text.
 * @param {String} action The remove button's action.
 * @param {Object} data The remove button's other data attributes.
 * @returns {Promise<Element>} The chip.
 */
const makeChip = async(label, action, data) => {
    const chip = document.createElement('span');
    chip.className = 'local-groupdist-chip';
    const text = document.createElement('span');
    text.textContent = label;
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'local-groupdist-chip-remove';
    remove.dataset.action = action;
    Object.assign(remove.dataset, data);
    remove.setAttribute('aria-label', await getString('chipremove', 'local_groupdist', label));
    remove.textContent = '×';
    chip.append(text, remove);
    return chip;
};

/**
 * Draw the chips of the applied filters, the search text in force while its
 * field is folded, and the Filters button's badge and name.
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
    // The badge is aria-hidden: the button's name says how many filters are in force.
    region.querySelector(SELECTORS.FILTERSBUTTON).setAttribute('aria-label', entries.length
        ? await getString('filtersbuttoncount', 'local_groupdist', entries.length)
        : await getString('filtersbutton', 'local_groupdist'));
    const chips = await Promise.all(entries.map(async({key, value}) => {
        const facet = state.facets.get(key);
        const label = await getString('chiplabel', 'local_groupdist', {
            facet: facet ? facet.label : key,
            value: facet && facet.options.has(value) ? facet.options.get(value) : value,
        });
        return makeChip(label, 'removefilter', {facet: key, value});
    }));
    if (state.search !== '' && !region.querySelector(SELECTORS.SEARCHBOX).classList.contains('is-open')) {
        chips.unshift(await makeChip(await getString('chipsearch', 'local_groupdist', state.search), 'removesearch', {}));
    }
    if (entries.length >= 2) {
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
 * Whether a panel option is chosen: a radio chip is checked, a toggle or a list row pressed.
 *
 * @param {Element} option The option button.
 * @returns {Boolean} Whether it is chosen.
 */
const optionOn = (option) => option.getAttribute(option.getAttribute('role') === 'radio' ? 'aria-checked' : 'aria-pressed')
    === 'true';

/**
 * Set the panel's options from the draft.
 */
const drawDraft = () => {
    document.querySelectorAll(SELECTORS.PANEL + ' ' + SELECTORS.FACET).forEach((group) => {
        const chosen = state.draft[group.dataset.facet];
        group.querySelectorAll(SELECTORS.FACETOPTION).forEach((option) => {
            const value = option.dataset.value;
            const on = Array.isArray(chosen) ? chosen.includes(value) : (chosen || '') === value;
            if (option.getAttribute('role') === 'radio') {
                option.setAttribute('aria-checked', on ? 'true' : 'false');
                option.tabIndex = on ? 0 : -1;
            } else {
                option.setAttribute('aria-pressed', on ? 'true' : 'false');
            }
        });
    });
};

/**
 * Count, for every option of the panel, how many groups the draft would keep
 * with that option chosen; hide an option that keeps none unless it is chosen,
 * and a list row the facet's search leaves out or that is past the list's
 * length, which the list's note then says. The apply button says how many
 * groups the whole draft keeps.
 *
 * @returns {Promise<void>}
 */
const countDraft = async() => {
    const panel = document.querySelector(SELECTORS.PANEL);
    const facts = {dirty: dirtyGroups(), refused: refusedGroups()};
    const notes = [];
    panel.querySelectorAll(SELECTORS.FACET).forEach((group) => {
        const key = group.dataset.facet;
        const others = filtered(state.draft, key);
        const search = group.querySelector('[data-region="facetsearch"]');
        const query = search ? fold(search.value.trim()) : '';
        let listed = 0;
        let left = 0;
        group.querySelectorAll(SELECTORS.FACETOPTION).forEach((option) => {
            const value = option.dataset.value;
            const count = value === '' ? others.length
                : others.filter((row) => matchesFacet(row, key, group.dataset.multi === '1' ? [value] : value, facts)).length;
            const counter = option.querySelector('[data-region="facetcount"]');
            if (counter) {
                counter.textContent = String(count);
            }
            const label = option.querySelector('[data-region="optionlabel"]').textContent;
            const searched = value === '' || query === '' || fold(label).includes(query);
            const on = optionOn(option);
            const wanted = value === '' || (count > 0 && searched);
            const show = on || (wanted && listed < FACET_LIST_MAX);
            option.hidden = !show;
            if (show && value !== '') {
                listed++;
            } else if (!show && wanted) {
                left++;
            }
        });
        const note = group.querySelector('[data-region="facetnote"]');
        if (note) {
            notes.push({note, left, empty: listed === 0 && query !== ''});
        }
    });
    await Promise.all(notes.map(async({note, left, empty}) => {
        note.hidden = !left && !empty;
        if (left) {
            note.textContent = await getString('facetmore', 'local_groupdist', left);
        } else if (empty) {
            note.textContent = await getString('facetnomatch', 'local_groupdist');
        }
    }));
    panel.querySelector('[data-region="applyfilters"]').textContent =
        await getString('filtersshow', 'local_groupdist', filtered(state.draft).length);
};

/**
 * Open or close the Filters panel. Opening starts a draft from the applied
 * filters and puts the focus on its first option; closing without "Show"
 * discards the draft.
 *
 * @param {Boolean} open Whether to open it.
 * @param {Boolean} refocus Whether a closed panel gives the focus back to its button.
 * @returns {Promise<void>}
 */
const setPanelOpen = async(open, refocus) => {
    const region = document.querySelector(SELECTORS.REGION);
    const panel = region.querySelector(SELECTORS.PANEL);
    const button = region.querySelector(SELECTORS.FILTERSBUTTON);
    if (panel.hidden === !open || (open && state.panelopening)) {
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
    setMenuOpen(false, false);
    state.draft = JSON.parse(JSON.stringify(state.filters));
    panel.querySelectorAll('[data-region="facetsearch"]').forEach((search) => {
        search.value = '';
    });
    drawDraft();
    // The panel stays hidden while it counts: a second press would start a second draft.
    state.panelopening = true;
    try {
        await countDraft();
    } finally {
        state.panelopening = false;
    }
    panel.hidden = false;
    fitLayer(panel);
    const first = [...panel.querySelectorAll('button, input')].find((control) => control.tabIndex >= 0
        && !control.closest('[hidden]'));
    if (first) {
        first.focus();
    }
};

/**
 * Record a pressed panel option in the draft. A multi-value facet toggles the
 * value; a single-value one chooses it, and pressing the chosen row of a
 * searched list releases it (the list has no "Any" row).
 *
 * @param {Element} option The option button.
 * @returns {Promise<void>}
 */
const onDraftOption = (option) => {
    const group = option.closest(SELECTORS.FACET);
    const key = group.dataset.facet;
    const value = option.dataset.value;
    if (group.dataset.multi === '1') {
        const values = new Set(state.draft[key] || []);
        if (values.has(value)) {
            values.delete(value);
        } else {
            values.add(value);
        }
        state.draft[key] = [...values];
    } else if (optionOn(option) && option.getAttribute('role') !== 'radio') {
        state.draft[key] = '';
    } else {
        state.draft[key] = value;
    }
    if (!activeEntries({[key]: state.draft[key]}).length) {
        delete state.draft[key];
    }
    drawDraft();
    return countDraft();
};

/**
 * Keyboard inside the Filters panel: Escape closes it and returns to its
 * button; the arrows move and choose in a single-value facet.
 *
 * @param {KeyboardEvent} event The key event.
 */
const onPanelKey = (event) => {
    if (event.key === 'Escape') {
        event.preventDefault();
        setPanelOpen(false, true).catch(Notification.exception);
        return;
    }
    const next = moveRadio(event, SELECTORS.FACETOPTION);
    if (next) {
        onDraftOption(next).catch(Notification.exception);
    }
};

/**
 * The visibility a row holds now: its unsaved one, or the saved one.
 *
 * @param {Object} row The row context.
 * @returns {String} The visibility.
 */
const effectiveVisibility = (row) => {
    const key = row.groupid + ':core_visibility';
    return state.dirty.has(key) ? String(state.dirty.get(key)) : String(row.visibility);
};

/**
 * Whether one field of a model row may take a staged value, and its saved
 * value if so: the cell must be an editor in that row, as the table draws it.
 *
 * @param {Object} row The row context.
 * @param {String} field The field, core_<name> or cf_<shortname>.
 * @returns {Object} {saved: the saved value} or {skip: "locked", "unavailable" or "other"}.
 */
const stageTarget = (row, field) => {
    if (field === 'core_name') {
        return row.nameeditable ? {saved: row.rawname} : {skip: 'other'};
    }
    const cells = [row.idcell, ...row.cells];
    // A locked visibility or participation is drawn as text with its lock, and carries no field.
    const key = field.replace(/^core_/, '');
    if (cells.some((item) => item.iscore && item.key === key && item.islocked)) {
        return {skip: 'locked'};
    }
    const cell = cells.find((item) => item.field === field);
    if (!cell || (cell.iscore ? !cell.iseditor : (cell.isreadonly || cell.withheld))) {
        return {skip: 'other'};
    }
    if (AVAILABILITY_FIELDS.includes(field) && HIDING_VISIBILITIES.includes(effectiveVisibility(row))) {
        return {skip: 'unavailable'};
    }
    if (cell.ischeckbox) {
        return {saved: cell.checked ? '1' : '0'};
    }
    return {saved: String(cell.value)};
};

/**
 * Which of the selected rows a value of one field would be staged on, and
 * how many are skipped for each reason. Only the selection is read: it holds
 * rows of the page on screen alone.
 *
 * @param {String} field The field, core_<name> or cf_<shortname>.
 * @returns {Object} {targets: list of {id, saved}, skipped: Map reason => count}.
 */
const planStage = (field) => {
    const plan = {targets: [], skipped: new Map()};
    state.picked.forEach((id) => {
        const row = state.rows.get(id);
        if (!row) {
            return;
        }
        const target = stageTarget(row, field);
        if (target.skip) {
            plan.skipped.set(target.skip, (plan.skipped.get(target.skip) || 0) + 1);
        } else {
            plan.targets.push({id, saved: target.saved});
        }
    });
    return plan;
};

/**
 * Stage one value on some rows as unsaved edits, exactly as an inline edit
 * would: the model's dirty set takes it, a value equal to the saved one
 * clears the cell, and nothing is written until the save. A visibility that
 * hides the membership drops the rows' unsaved participation and messaging,
 * as the editor does. The column opens for this visit if it is hidden.
 *
 * @param {Array} targets The rows, {id, saved}, from planStage().
 * @param {String} field The field, core_<name> or cf_<shortname>.
 * @param {String} value The value.
 * @returns {Promise<void>}
 */
const stageValue = async(targets, field, value) => {
    targets.forEach(({id, saved}) => {
        const key = id + ':' + field;
        // A refusal described the previous value, not this one.
        state.errors.delete(key);
        if (value === saved) {
            state.dirty.delete(key);
        } else {
            state.dirty.set(key, value);
        }
        if (field === 'core_visibility' && HIDING_VISIBILITIES.includes(value)) {
            AVAILABILITY_FIELDS.forEach((name) => {
                state.dirty.delete(id + ':' + name);
                state.errors.delete(id + ':' + name);
            });
        }
    });
    const column = columnOfField(field);
    if (!columnShown(column)) {
        state.opened.add(column);
    }
    await render();
};

/**
 * The parts of the "Set a value..." dialog.
 *
 * @returns {Object} {wrap, select, holder}.
 */
const setParts = () => {
    const wrap = document.querySelector(SELECTORS.REGION + ' ' + SELECTORS.SETDIALOG);
    return {wrap, select: wrap.querySelector(SELECTORS.SETFIELD), holder: wrap.querySelector(SELECTORS.SETWRAP)};
};

/**
 * The partial and context the dialog draws one field's value editor with:
 * the cell of a row where it is an editor, emptied, so the editor has the
 * cells' own bounds and options.
 *
 * @param {String} field The field, core_<name> or cf_<shortname>.
 * @returns {Object|null} {template, cell}, or null when no row edits it.
 */
const editorContext = (field) => {
    const rows = [...state.picked, ...state.rows.keys()].map((id) => state.rows.get(id)).filter(Boolean);
    if (field === 'core_name') {
        const named = rows.find((row) => row.nameeditable);
        return named ? {
            template: CORE_EDITOR,
            cell: {iseditor: true, istextinput: true, maxlength: named.namemaxlength, value: ''},
        } : null;
    }
    const cell = rows.map((row) => [row.idcell, ...row.cells].find((item) => item.field === field
        && (item.iscore ? item.iseditor : !item.isreadonly && !item.withheld))).find(Boolean);
    if (!cell) {
        return null;
    }
    return {
        template: cell.iscore ? CORE_EDITOR : FIELD_EDITOR,
        cell: {
            ...cell,
            value: '',
            checked: false,
            disabled: false,
            isunavailable: false,
            editorlabel: '',
            // The reveal button names the dialog's field, not one group's.
            revealname: cell.revealshow,
            options: (cell.options || []).map((option) => ({...option, selected: false})),
        },
    };
};

/**
 * The string that says why some selected rows are skipped.
 *
 * @param {String} field The field.
 * @param {String} reason "locked", "unavailable" or "other".
 * @returns {String} The string id.
 */
const skipString = (field, reason) => {
    if (reason === 'locked') {
        return field === 'core_participation' ? 'setvalueskiplockedparticipation' : 'setvalueskiplockedvisibility';
    }
    return reason === 'unavailable' ? 'setvalueskipunavailable' : 'setvalueskipother';
};

/**
 * Draw what the dialog will do with the field chosen: how many selected rows
 * are skipped and why, a note for a field core keeps unique, and the commit,
 * which names how many rows take the value.
 *
 * @returns {Promise<void>}
 */
const drawSetPlan = async() => {
    const {wrap, select, holder} = setParts();
    const field = select.value;
    const plan = planStage(field);
    const skipped = wrap.querySelector(SELECTORS.SETSKIPPED);
    const lines = await Promise.all([...plan.skipped.entries()].map(([reason, count]) =>
        getString(skipString(field, reason), 'local_groupdist', count)));
    skipped.textContent = lines.join(' ');
    skipped.hidden = lines.length === 0;
    const unique = wrap.querySelector(SELECTORS.SETUNIQUE);
    unique.hidden = !UNIQUE_FIELDS.includes(field) || plan.targets.length < 2;
    if (!unique.hidden) {
        unique.textContent = await getString('setvalueunique', 'local_groupdist', select.selectedOptions[0].textContent.trim());
    }
    const commit = wrap.querySelector(SELECTORS.SETCOMMIT);
    commit.textContent = await getString('setvaluecommit', 'local_groupdist', plan.targets.length);
    commit.disabled = plan.targets.length === 0 || !holder.querySelector('[data-fieldtype]');
};

/**
 * Draw the value editor of the field chosen, with the partial its cells use.
 *
 * @returns {Promise<void>}
 */
const drawSetEditor = async() => {
    const {wrap, select, holder} = setParts();
    const context = editorContext(select.value);
    holder.replaceChildren();
    if (context) {
        const {html, js} = await Templates.renderForPromise(context.template, context.cell);
        Templates.replaceNodeContents(holder, html, js);
        // The dialog's own label names the editor; the cell's pencil and "Not available" note do not belong here.
        holder.querySelectorAll('.local-groupdist-editedmark, [data-region="unavailable"]').forEach((item) => item.remove());
        const editor = holder.querySelector('[data-fieldtype]');
        if (editor) {
            editor.id = 'local-groupdist-setvalueinput';
            editor.removeAttribute('aria-label');
            editor.removeAttribute('data-saved');
            wrap.querySelector(SELECTORS.SETLABEL).htmlFor = editor.id;
        }
    }
    await drawSetPlan();
};

/**
 * Open "Set a value..." over the selected rows: the title names how many, the
 * body names the first few, then the field and its value editor.
 *
 * @param {Element} button The dock button, which takes the focus back.
 * @returns {Promise<void>}
 */
const openSetValue = async(button) => {
    const ids = state.pageids.filter((id) => state.picked.has(id));
    if (!ids.length) {
        return;
    }
    const {wrap, select} = setParts();
    state.setopener = button;
    state.setchosen = false;
    // A secret column (the enrolment key, a password field) is an editor only while the page holds its values.
    [...select.options].forEach((option) => {
        const off = option.dataset.secret === '1' && !state.loadedkeys.has(option.dataset.colkey);
        option.hidden = off;
        option.disabled = off;
    });
    if (!select.selectedOptions.length || select.selectedOptions[0].disabled) {
        const first = [...select.options].find((option) => !option.disabled);
        select.value = first ? first.value : '';
    }
    wrap.querySelector(SELECTORS.SETTITLE).textContent = ids.length === 1
        ? await getString('setvaluetitleone', 'local_groupdist')
        : await getString('setvaluetitle', 'local_groupdist', ids.length);
    const names = ids.slice(0, SET_NAMES_SHOWN).map((id) => {
        const item = document.createElement('li');
        item.textContent = state.rows.get(id).name;
        return item;
    });
    if (ids.length > SET_NAMES_SHOWN) {
        const more = document.createElement('li');
        more.textContent = await getString('setvaluemore', 'local_groupdist', ids.length - SET_NAMES_SHOWN);
        names.push(more);
    }
    wrap.querySelector(SELECTORS.SETGROUPS).replaceChildren(...names);
    await drawSetEditor();
    wrap.hidden = false;
    wrap.querySelector(SELECTORS.SETTITLE).focus();
};

/**
 * Close "Set a value..." without acting.
 *
 * @param {Boolean} refocus Whether the focus goes back to the dock button.
 */
const closeSetValue = (refocus) => {
    const {wrap, holder} = setParts();
    if (wrap.hidden) {
        return;
    }
    wrap.hidden = true;
    holder.replaceChildren();
    // A closed dialog keeps no title, so it is never found by one.
    wrap.querySelector(SELECTORS.SETTITLE).textContent = '';
    if (refocus && state.setopener && state.setopener.isConnected) {
        state.setopener.focus();
    }
};

/**
 * Ask a question in core's save and cancel dialog.
 *
 * @param {String} title The title.
 * @param {String} body The question, as HTML: escape any name in it first.
 * @param {String} savelabel The label of the button that answers yes.
 * @returns {Promise<Boolean>} Whether the reader answered yes.
 */
const confirmChoice = async(title, body, savelabel) => {
    const backlabel = await getString('back', 'core');
    return new Promise((resolve) => {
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
};

/**
 * Commit "Set a value...": stage the value on the selected rows whose cell is
 * editable, after asking first when it turns messaging on for more than
 * MESSAGING_CONFIRM_ABOVE groups (O5). It stages only: no request is made,
 * and the save writes the staged cells like any other edit. It acts once,
 * whatever the number of presses.
 *
 * @returns {Promise<void>}
 */
const commitSetValue = async() => {
    if (state.committing) {
        return;
    }
    state.committing = true;
    try {
        const {select, holder} = setParts();
        const field = select.value;
        const value = cellValue(holder);
        const plan = planStage(field);
        if (!plan.targets.length || !holder.querySelector('[data-fieldtype]')) {
            return;
        }
        const changing = plan.targets.filter((target) => target.saved !== value).length;
        if (field === 'core_messaging' && value === '1' && changing > MESSAGING_CONFIRM_ABOVE) {
            const [title, question, label] = await Promise.all([
                getString('setmessagingconfirmtitle', 'local_groupdist'),
                getString('setmessagingconfirm', 'local_groupdist', changing),
                getString('setmessagingconfirmbutton', 'local_groupdist', changing),
            ]);
            if (!await confirmChoice(title, question, label)) {
                return;
            }
        }
        closeSetValue(false);
        await stageValue(plan.targets, field, value);
        if (state.setopener && state.setopener.isConnected) {
            state.setopener.focus();
        }
    } finally {
        state.committing = false;
    }
};

/**
 * Keyboard inside "Set a value...": Escape closes it and returns to the dock;
 * Tab and Shift+Tab wrap inside it, as it is modal (D135).
 *
 * @param {KeyboardEvent} event The key event.
 */
const onSetValueKey = (event) => {
    const {wrap} = setParts();
    if (event.key === 'Escape') {
        event.preventDefault();
        closeSetValue(true);
        return;
    }
    if (event.key !== 'Tab') {
        return;
    }
    const controls = [...wrap.querySelectorAll('button, select, input')]
        .filter((control) => !control.disabled && control.getClientRects().length > 0);
    if (!controls.length) {
        return;
    }
    const first = controls[0];
    const last = controls[controls.length - 1];
    const active = document.activeElement;
    if (event.shiftKey && (active === first || active === wrap.querySelector(SELECTORS.SETTITLE))) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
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
    // The editor beside the button: in a cell, or in "Set a value...".
    const field = button.closest('.local-groupdist-editor').querySelector('[data-fieldtype]');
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
    const popover = state.popover;
    if (!state.lock || !popover || popover.hidden) {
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
    const above = top + box.height > window.innerHeight - margin && anchor.top - margin - box.height >= margin;
    if (above) {
        top = anchor.top - margin - box.height;
    }
    // The opening moves in from the lock's side (D184).
    popover.classList.toggle('is-above', above);
    const left = Math.min(Math.max(anchor.left, margin), window.innerWidth - box.width - margin);
    popover.style.top = Math.max(top, margin) + 'px';
    popover.style.left = Math.max(left, margin) + 'px';
};

/**
 * Close the lock popover and put it back into the page (D181), so a settings
 * modal that closes does not take it along.
 *
 * @param {Boolean} refocus Whether the focus goes back to the lock.
 */
const closeLockPopover = (refocus) => {
    const popover = state.popover;
    if (!popover || popover.hidden) {
        return;
    }
    popover.hidden = true;
    if (popover.parentElement !== state.popoverhome) {
        state.popoverhome.append(popover);
    }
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
 * The facts a lock's popover states: the group, how many members it has and
 * its stored visibility. The settings modal's lock carries them
 * (local_groupdist/form_lock); the table's reads them from its row.
 *
 * @param {Element} lock The lock button.
 * @returns {Object} groupid, name (plain), members and visibility, as strings.
 */
const lockFacts = (lock) => {
    if (lock.dataset.groupid) {
        return {
            groupid: lock.dataset.groupid,
            name: lock.dataset.groupname,
            members: lock.dataset.members,
            visibility: lock.dataset.visibility,
        };
    }
    const row = lock.closest('tr');
    return {
        groupid: row.dataset.groupid,
        name: row.querySelector(SELECTORS.EDITGROUP).dataset.groupname,
        members: row.dataset.members,
        visibility: row.dataset.visibility,
    };
};

/**
 * Open the lock popover for one lock, in the table or in the settings modal:
 * why the setting is locked for this group, the four visibilities with the
 * group's own marked, and how to change it anyway. A second press on the same
 * lock closes it. A modal's lock takes the popover into the modal (D181): core
 * traps the focus there, and the popover must sit above the modal's backdrop.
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
    const popover = state.popover;
    const facts = lockFacts(lock);
    const kind = lock.dataset.lockkind;
    const title = popover.querySelector('[data-region="locktitle"]');
    title.textContent = title.dataset[kind];
    popover.querySelector('[data-region="locklead"]').textContent = await getString('locklead', 'local_groupdist', {
        group: facts.name,
        members: facts.members,
    });
    popover.querySelector('[data-region="lockvisibility"]').hidden = kind !== 'visibility';
    popover.querySelector('[data-region="lockparticipation"]').hidden = kind !== 'participation';
    popover.querySelectorAll('[data-mode]').forEach((item) => {
        const current = item.dataset.mode === facts.visibility;
        item.classList.toggle('is-current', current);
        item.querySelector('[data-region="current"]').hidden = !current;
    });
    popover.querySelector('[data-region="lockmembers"]').href =
        Config.wwwroot + '/group/members.php?group=' + encodeURIComponent(facts.groupid);
    const host = lock.closest('.modal') || state.popoverhome;
    if (popover.parentElement !== host) {
        host.append(popover);
    }
    state.lock = lock;
    lock.setAttribute('aria-expanded', 'true');
    lock.setAttribute('aria-controls', popover.id);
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
    const popover = state.popover;
    if (event.key === 'Escape') {
        event.preventDefault();
        // Inside the settings modal, Escape closes the popover only: core's modal would close on it too.
        event.stopPropagation();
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
    const [title, body, savelabel] = await Promise.all([
        getString('editunsavedtitle', 'local_groupdist'),
        // The modal writes its body as HTML, so the group name is escaped before it goes in.
        getString('editunsavedquestion', 'local_groupdist', Mustache.escape(name)),
        getString('editunsavedsave', 'local_groupdist'),
    ]);
    if (!await confirmChoice(title, body, savelabel)) {
        return false;
    }
    await save(groupid);
    return !dirtyGroups().has(groupid);
};

/**
 * Wire the lock buttons the settings modal draws after a frozen setting
 * (local_groupdist/form_lock) to the table's popover. The form's body arrives
 * after the modal, so the press is listened for on the modal's root. The
 * popover closes before the modal does: on Escape, which core's modal answers
 * by closing, and when the modal is hidden by any other way.
 *
 * @param {Object} root The modal's root (jQuery).
 */
const watchModalLocks = (root) => {
    root[0].addEventListener('click', (event) => {
        const lock = event.target.closest(SELECTORS.LOCK);
        if (lock) {
            openLockPopover(lock).catch(Notification.exception);
        }
    });
    root[0].addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && state.lock) {
            // Core's modal closes on Escape from a bubbling handler on this root; stopping the event here, in the
            // capture phase, keeps it from reaching that handler, so the dialog and its unsaved edits stay.
            event.preventDefault();
            event.stopPropagation();
            closeLockPopover(true);
        }
    }, true);
    root.on(ModalEvents.hidden, () => closeLockPopover(false));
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
    modal.addEventListener(modal.events.LOADED, () => watchModalLocks(modal.modal.getRoot()));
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
    region.querySelectorAll(SELECTORS.PANEL + ' ' + SELECTORS.FACET).forEach((group) => {
        const options = new Map();
        group.querySelectorAll(SELECTORS.FACETOPTION).forEach((option) => {
            options.set(option.dataset.value, option.querySelector('[data-region="optionlabel"]').textContent.trim());
        });
        state.facets.set(group.dataset.facet, {
            label: group.querySelector('[data-region="facetlabel"]').textContent.trim(),
            multi: group.dataset.multi === '1',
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
    if (!onViewAction(action) && !onBulkAction(action)) {
        onFilterAction(action);
    }
};

/**
 * Act on a pressed control of the selection: the dock and its dialog.
 *
 * @param {Element} action The pressed element with a data-action.
 * @returns {Boolean} Whether it was one of them.
 */
const onBulkAction = (action) => {
    switch (action.dataset.action) {
        case 'clearselection': {
            const region = document.querySelector(SELECTORS.REGION);
            state.picked.clear();
            // The dock goes with the selection: the focus moves to the page's box.
            region.querySelector(SELECTORS.PICKPAGE).focus();
            track('selection', drawSelection).catch(Notification.exception);
            return true;
        }
        case 'opensetvalue':
            track('setvalue', () => openSetValue(action)).catch(Notification.exception);
            return true;
        case 'closesetvalue':
            closeSetValue(true);
            return true;
        case 'commitsetvalue':
            track('setvalue', commitSetValue).catch(Notification.exception);
            return true;
    }
    return false;
};

/**
 * Act on a pressed control of the view: scope, sort, search, pages, status line.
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
        case 'retryload':
            track('retryload', retryLoad).catch(Notification.exception);
            return true;
        case 'sort':
            sortBy(action.closest('th')).catch(Notification.exception);
            return true;
        case 'opensearch':
            setSearchOpen(true, true).catch(Notification.exception);
            return true;
        case 'clearsearch':
        case 'removesearch': {
            const search = region.querySelector(SELECTORS.SEARCH);
            search.value = '';
            region.querySelector(SELECTORS.CLEARSEARCH).hidden = true;
            state.search = '';
            state.page = 0;
            render().catch(Notification.exception);
            // The eraser keeps the field open; the chip's text is gone with it, so the focus goes to the search button.
            region.querySelector(action.dataset.action === 'clearsearch' ? SELECTORS.SEARCH : SELECTORS.OPENSEARCH).focus();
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
        case 'facetoption':
            onDraftOption(action).catch(Notification.exception);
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
    state.secretkeys = new Set(region.dataset.secretkeys.split(',').filter(Boolean));
    state.loadedkeys = new Set(region.dataset.loadedkeys.split(',').filter(Boolean));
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
            setPanelOpen(false, false).then(() => {
                // A press on nothing that takes the focus leaves it nowhere: give it back to Filters.
                const active = document.activeElement;
                if (!active || active === document.body || panel.contains(active)) {
                    region.querySelector(SELECTORS.FILTERSBUTTON).focus({preventScroll: true});
                }
                return undefined;
            }).catch(Notification.exception);
        }
        if (state.lock && !event.target.closest(SELECTORS.LOCKPOPOVER + ', ' + SELECTORS.LOCK)) {
            closeLockPopover(false);
        }
    });
    panel.addEventListener('keydown', onPanelKey);
    // Tabbing out of the panel and its button, to something else on the page, closes it where the focus went.
    const onPanelFocusOut = (event) => {
        const next = event.relatedTarget;
        if (panel.hidden || !next || !document.hasFocus()
                || next.closest(SELECTORS.PANEL + ', ' + SELECTORS.FILTERSBUTTON)) {
            return;
        }
        setPanelOpen(false, false).catch(Notification.exception);
    };
    panel.addEventListener('focusout', onPanelFocusOut);
    region.querySelector(SELECTORS.FILTERSBUTTON).addEventListener('focusout', onPanelFocusOut);
    const seg = region.querySelector(SELECTORS.SEG);
    if (seg) {
        seg.addEventListener('keydown', onScopeKey);
        drawThumb();
        // The platter is measured again whenever it is laid out at another size, not only when the window resizes.
        if (window.ResizeObserver) {
            new ResizeObserver(drawThumb).observe(seg);
        } else {
            window.addEventListener('resize', drawThumb);
        }
        // The cells widen when the theme's font arrives: measure again then.
        if (document.fonts) {
            document.fonts.ready.then(drawThumb).catch(Notification.exception);
        }
    }

    // The server draws the search field open, so it works without the script; folded here unless it holds a text (D44).
    const searchbox = region.querySelector(SELECTORS.SEARCHBOX);
    const searchinput = searchbox.querySelector(SELECTORS.SEARCH);
    state.search = searchinput.value.trim();
    searchbox.querySelector(SELECTORS.CLEARSEARCH).hidden = searchinput.value === '';
    if (state.search === '') {
        setSearchOpen(false, false).catch(Notification.exception);
    }
    searchinput.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            // The text stays in force, as a chip; the browser would erase it on Escape.
            event.preventDefault();
            setSearchOpen(false, true).catch(Notification.exception);
        }
    });
    searchbox.querySelector(SELECTORS.SEARCHFIELD).addEventListener('animationend', (event) => {
        event.currentTarget.classList.remove('is-opening');
    });
    searchbox.addEventListener('focusout', (event) => {
        // A window that lost the focus (alt-tab, another tab) reports no related target: nothing else took it.
        if (!document.hasFocus()) {
            return;
        }
        if (searchinput.value === '' && !searchbox.contains(event.relatedTarget)) {
            setSearchOpen(false, false).catch(Notification.exception);
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey && !typingIn(event.target)
                && document.querySelector(SELECTORS.COLUMNMENU).hidden) {
            event.preventDefault();
            setSearchOpen(true, true).catch(Notification.exception);
        }
    });

    const popover = region.querySelector(SELECTORS.LOCKPOPOVER);
    state.popover = popover;
    state.popoverhome = popover.parentElement;
    popover.addEventListener('keydown', onLockPopoverKey);
    popover.querySelector(SELECTORS.CLOSELOCK).addEventListener('click', () => closeLockPopover(true));
    // The popover follows its lock; a capture listener, so a scroll inside the table counts.
    window.addEventListener('scroll', placeLockPopover, true);
    window.addEventListener('resize', placeLockPopover);

    const dialog = region.querySelector(SELECTORS.SETDIALOG);
    dialog.addEventListener('keydown', onSetValueKey);
    // A press outside closes "Set a value..." only while it holds no choice (D135), as core's modal keeps a form.
    region.querySelector(SELECTORS.SETBACKDROP).addEventListener('click', () => {
        if (!state.setchosen) {
            closeSetValue(true);
        }
    });
    measureFooter();
    window.addEventListener('resize', measureFooter);
    // A layer that hangs from the bar is fitted again whenever the room under it changes.
    window.addEventListener('resize', fitLayers);
    window.addEventListener('scroll', fitLayers, true);
    watchFrame(region.querySelector(SELECTORS.GRIDFRAME));

    const table = region.querySelector(SELECTORS.TABLE);
    readWidths(table);
    table.addEventListener('pointerdown', onResizeDown);
    table.addEventListener('keydown', onResizeKey);
    table.addEventListener('dblclick', onResizeDoubleClick);
    table.addEventListener('click', (event) => {
        if (event.target.closest(SELECTORS.RESIZE)) {
            event.stopPropagation();
        }
    });

    let searchtimer = null;
    let searchpending = null;
    region.addEventListener('input', (event) => {
        if (event.target.closest(SELECTORS.SETDIALOG)) {
            state.setchosen = true;
            return;
        }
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
        if (event.target.closest(SELECTORS.SETDIALOG)) {
            state.setchosen = true;
            if (event.target.matches(SELECTORS.SETFIELD)) {
                track('setvalue', drawSetEditor).catch(Notification.exception);
            }
            return;
        }
        if (event.target.matches(SELECTORS.PICKROW)) {
            track('selection', () => pickRow(event.target)).catch(Notification.exception);
            return;
        }
        if (event.target.matches(SELECTORS.PICKPAGE)) {
            track('selection', () => pickPage(event.target.checked)).catch(Notification.exception);
            return;
        }
        const cell = event.target.closest(SELECTORS.CELL);
        if (cell && event.target.matches('select[data-fieldtype], input[data-fieldtype="checkbox"]')) {
            onCellEdit(cell).catch(Notification.exception);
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
        await loadView();
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};
