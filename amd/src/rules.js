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
 * Affinity rule builder: repeatable rows summed with an explicit AND
 * connector, list position = priority, reorderable by drag or buttons.
 *
 * Each row picks a type first (profile field, cohort, course group or grade
 * item). A grade item is offered only when the server listed some (the reader
 * may read every grade), and only the "Balance across groups" mode applies to
 * it: picking the type selects that mode and the others stay listed but
 * disabled. The server refuses a grade source with any other mode.
 *
 * The "Suited group" mode opens a second line on the row: which answer needs
 * something, and which group custom field says that a group has it. It is
 * listed disabled when the groups have no such field. A row of it left half
 * filled is still sent, so that the server can say which one it is.
 *
 * An address field, offered only where the server says that a distribution can
 * go by distance, takes the "Nearest group" mode and no other, and no other
 * field takes that mode. One rule goes by distance at most. Its second line
 * says how it measures, and below it the server says how many participants and
 * groups are located, asked again whenever the form's filters change.
 *
 * Cohorts are a bounded menu on small platforms and a debounced search
 * (local_groupdist_search_cohorts) beyond the menu limit, so thousands of
 * cohorts are never enumerated into the page. Course groups follow the same
 * two-mode shape (local_groupdist_search_groups), but for a different reason:
 * they are course-bounded and the server already holds the whole list, so the
 * bound is about a usable picker rather than about disclosure.
 *
 * A group this run distributes into is offered but disabled while the "ignore
 * users already in the selected groups" checkbox is ticked: that filter
 * removes every user who could carry the value, so such a rule would match
 * nobody. The checkbox is watched live, because it can be unticked after a
 * rule was picked.
 *
 * The builder owns the rows and mirrors them into flattened hidden inputs
 * (affinityrulesources[i] / affinityrulemodes[i]) that the server reads via
 * options::rules_from_post() — no JSON blob travels in the POST.
 *
 * @module     local_groupdist/rules
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString, getStrings} from 'core/str';

const SELECTORS = {
    REGION: '[data-region="local-groupdist-rules"]',
    ROWS: '[data-region="rows"]',
    INPUTS: '[data-region="inputs"]',
    RULE: '[data-region="rule"]',
    ADD: '[data-action="addrule"]',
    KIND: '[data-action="kind"]',
    SOURCE: '[data-action="source"]',
    MODE: '[data-action="mode"]',
    SOURCESEARCH: '[data-action="sourcesearch"]',
    SOURCERESULTS: '[data-region="sourceresults"]',
    SOURCESTATUS: '[data-region="sourcestatus"]',
    SOURCEPICK: '[data-region="sourcepick"]',
    CLEARSOURCE: '[data-action="clearsource"]',
    ANSWER: '[data-action="answer"]',
    CHOICE: '[data-choice]',
    NEAREST: '[data-nearest]',
    ARRIVALS: '[data-region="arrivals"]',
    COVERAGE: '[data-region="coverage"]',
    LOCATE: '[data-action="locate"]',
};

/** @var {Object} Input name of each rule key; options::POST_NAMES reads the same names. */
const INPUTNAMES = {
    source: 'affinityrulesources',
    mode: 'affinityrulemodes',
};

/** @var {Object} The names only a suited rule posts. */
const SUITEDINPUTNAMES = {
    answer: 'affinityruleanswers',
    negate: 'affinityrulenegates',
    unanswered: 'affinityruleunanswered',
    feature: 'affinityrulefeatures',
    without: 'affinityrulewithouts',
    must: 'affinityrulemusts',
};

/** @var {Object} The names only a nearest rule posts. */
const NEARESTINPUTNAMES = {
    tolerance: 'affinityruletolerances',
    far: 'affinityrulefars',
    arrivalcity: 'affinityrulearrivalcities',
    arrivalstate: 'affinityrulearrivalstates',
};

/** @var {String[]} The keys of a nearest rule that say where people who come from far arrive. */
const ARRIVALKEYS = ['arrivalcity', 'arrivalstate'];

/** @var {String[]} The form's controls that change who takes part, besides the selected groups. */
const FILTERS = ['roleid', 'cohortid', 'includeonlyactiveenrol', 'includefuture'];

/** @var {Object} A suited rule nobody has filled yet. */
const SUITEDDEFAULTS = {answer: '', negate: false, unanswered: false, feature: 0, without: false, must: false};

/** @var {Object} Search web service per source kind. */
const SEARCHMETHOD = {
    cohort: {method: 'local_groupdist_search_cohorts', key: 'cohorts', empty: 'rulesearchnoresults'},
    group: {method: 'local_groupdist_search_groups', key: 'groups', empty: 'rulesearchnogroups'},
};

const SEARCHDELAY = 300;

// Lang strings of a rule row that carry the rule number, keyed by their context name.
const ROWLABELS = [
    {key: 'ruletypelabel', name: 'typelabel'},
    {key: 'rulefieldlabel', name: 'fieldlabel'},
    {key: 'rulecohortlabel', name: 'cohortlabel'},
    {key: 'ruleclearsource', name: 'clearlabel'},
    {key: 'rulecohortsearchlabel', name: 'cohortsearchlabel'},
    {key: 'rulegrouplabel', name: 'grouplabel'},
    {key: 'rulegroupsearchlabel', name: 'groupsearchlabel'},
    {key: 'rulegradelabel', name: 'gradelabel'},
    {key: 'rulemodelabel', name: 'modelabel'},
    {key: 'rulemoveup', name: 'moveuplabel'},
    {key: 'rulemovedown', name: 'movedownlabel'},
    {key: 'ruledelete', name: 'deletelabel'},
    {key: 'rulesearchresults', name: 'resultslabel'},
    {key: 'rulenegatelabel', name: 'negatelabel'},
    {key: 'ruleanswerlabel', name: 'answerlabel'},
    {key: 'rulewithlabel', name: 'withlabel'},
    {key: 'rulefeaturelabel', name: 'featurelabel'},
    {key: 'rulemustlabel', name: 'mustlabel'},
    {key: 'ruleunansweredlabel', name: 'unansweredlabel'},
    {key: 'ruletolerancelabel', name: 'tolerancelabel'},
    {key: 'rulefarlabel', name: 'farlabel'},
];

// Placeholder passed to getString() once at init and replaced by each group's
// name at render time, so optionsFor() stays synchronous while the whole label,
// word order included, stays in the language pack.
const NAMETOKEN = '%%name%%';

const state = {
    root: null,
    fields: [],
    cohorts: [],
    cohortsearch: false,
    groups: [],
    groupsearch: false,
    grades: [],
    features: [],
    // What a nearest rule starts with and what its menus offer; null when no address field is offered.
    nearest: null,
    nearesttaken: '',
    destinations: [],
    destinationblocked: '',
    courseid: 0,
    maxrules: 10,
    rules: [],
    // The rules as the rows on screen show them: a row's position is its rule's here.
    drawn: [],
    // Raised by every redraw: one overtaken by a later one draws nothing.
    renders: 0,
    // Where the keyboard goes when the rows are redrawn ({@see focusTarget()}).
    focus: null,
    dragindex: null,
    searchtimer: null,
    // Raised by every source search and by closing its list: an earlier answer is dropped.
    searchrequest: 0,
    // The question the coverage on screen answers, as JSON; '' without a rule by distance.
    coveragekey: '',
    // The answer, null until it arrives.
    coverage: null,
    coveragetimer: null,
    // Raised by every question about the coverage: an earlier answer is dropped.
    coveragerequest: 0,
    // Raised by every drawing of it: one overtaken by a later one draws nothing.
    coveragedraws: 0,
};

/**
 * Whether a nearest rule measures anybody from where they arrive.
 *
 * @param {Object} rule The rule.
 * @returns {Boolean} False when its distance is "never".
 */
const hasFar = (rule) => String(rule.far) !== '0';

/**
 * Whether a source is an address field.
 *
 * @param {String} source The source key.
 * @returns {Boolean} True for a field that only a nearest rule takes.
 */
const isAddress = (source) => state.fields.some((field) => field.isaddress && field.value === source);

/**
 * Give a rule the mode its source takes: an address goes by distance, and nothing else does.
 *
 * @param {Object} rule The rule, whose source or type has just changed.
 */
const fitMode = (rule) => {
    if (isAddress(rule.source)) {
        rule.mode = 'nearest';
    } else if (rule.mode === 'nearest') {
        rule.mode = 'together';
    }
};

/**
 * Mirror the rules into the flattened hidden inputs the server reads.
 *
 * Rows without a chosen source are skipped — they are drafts, not rules.
 */
const syncInputs = () => {
    const region = state.root.querySelector(SELECTORS.INPUTS);
    region.textContent = '';
    let index = 0;
    state.rules.forEach((rule) => {
        if (rule.source === '') {
            return;
        }
        const own = {suited: SUITEDINPUTNAMES, nearest: NEARESTINPUTNAMES}[rule.mode] || {};
        Object.entries({...INPUTNAMES, ...own}).forEach(([key, name]) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name + '[' + index + ']';
            input.value = typeof rule[key] === 'boolean' ? Number(rule[key]) : rule[key];
            if (ARRIVALKEYS.includes(key) && !hasFar(rule)) {
                // A box that is not shown is not sent: nobody could correct it.
                input.value = '';
            }
            region.append(input);
        });
        index++;
    });
};

/**
 * Move a rule to another position and re-render.
 *
 * @param {Number} from Source index.
 * @param {Number} to Target index.
 * @param {Array|null} actions The moved rule's controls to focus, the first enabled one; null for a drag.
 */
const move = (from, to, actions = null) => {
    if (to < 0 || to >= state.rules.length || from === to) {
        return;
    }
    const [rule] = state.rules.splice(from, 1);
    state.rules.splice(to, 0, rule);
    render(actions && {rule, actions});
};

/**
 * Whether a source key names one of the groups this run distributes into.
 *
 * @param {String} source The source key.
 * @returns {Boolean} True when it is a destination of this run.
 */
const isDestination = (source) => state.destinations.indexOf(source) !== -1;

/**
 * The option label for one source, marked when it is a destination of this run.
 *
 * @param {String} source The source key.
 * @param {String} name The group's own name.
 * @returns {String} The label to show.
 */
const optionLabel = (source, name) => {
    if (!isDestination(source)) {
        return name;
    }
    return state.destinationblocked.replace(NAMETOKEN, name);
};

/**
 * Whether the picker for a source kind is a search box rather than a menu.
 *
 * @param {String} kind The row kind.
 * @returns {Boolean} True in search mode.
 */
const searchModeFor = (kind) => {
    if (kind === 'cohort') {
        return state.cohortsearch;
    }
    if (kind === 'group') {
        return state.groupsearch;
    }
    return false;
};

/**
 * The select options for one row, decorated for the row's kind.
 *
 * @param {Object} rule The rule the row represents.
 * @returns {Array} Option objects for the template.
 */
const optionsFor = (rule) => {
    let source = state.fields;
    if (rule.kind === 'cohort') {
        source = state.cohorts;
    } else if (rule.kind === 'group') {
        source = state.groups;
    } else if (rule.kind === 'grade') {
        source = state.grades;
    }
    // One rule goes by distance at most, so every address waits for that one to go.
    const taken = state.rules.some((other) => other !== rule && isAddress(other.source));
    return source.map((option) => {
        const waits = taken && Boolean(option.isaddress) && option.value !== rule.source;
        return {
            value: option.value,
            label: waits ? state.nearesttaken.replace(NAMETOKEN, option.label) : optionLabel(option.value, option.label),
            selected: option.value === rule.source,
            // A destination stays listed but disabled, so the reader finds it and
            // its label says why it cannot be used: whether the ignore-grouped
            // filter is on or off, no candidate being placed holds its value.
            disabled: waits || (isDestination(option.value) && option.value !== rule.source),
        };
    });
};

/**
 * The answers the row's field can hold, decorated for its answer menu.
 *
 * @param {Object} rule The rule the row represents.
 * @returns {Array} Option objects; empty when the answer is typed.
 */
const answersFor = (rule) => {
    const field = rule.kind === 'field' && state.fields.find((option) => option.value === rule.source);
    return ((field && field.answers) || []).map((answer) => ({...answer, selected: answer.value === rule.answer}));
};

/**
 * What the second line of a suited row needs.
 *
 * @param {Object} rule The rule the row represents.
 * @returns {Object} The template context of the line.
 */
const suitedContext = (rule) => {
    const answers = answersFor(rule);
    return {
        ismember: rule.kind === 'cohort' || rule.kind === 'group',
        negate: rule.negate,
        answers,
        hasanswers: answers.length > 0,
        answer: rule.answer,
        without: rule.without,
        features: state.features.map((feature) => ({
            value: feature.id,
            label: feature.label,
            selected: feature.id === rule.feature,
        })),
        must: rule.must,
        unanswered: rule.unanswered,
    };
};

/**
 * The options of one menu of kilometres.
 *
 * A number the menu does not offer, posted back by a form with an error, stays
 * in it: the rule must show what it holds.
 *
 * @param {Object} rule The rule the row represents.
 * @param {String} key Either tolerance or far.
 * @returns {Promise<Array>} Option objects for the template.
 */
const kilometresFor = async(rule, key) => {
    const chosen = String(rule[key]);
    const offered = state.nearest ? state.nearest.choices[key].map(String) : [];
    const values = [...new Set([...offered, chosen])].sort((a, b) => a - b);
    const labels = await getStrings(values.map((value) => (key === 'far' && value === '0'
        ? {key: 'rulefarnever', component: 'local_groupdist'}
        : {key: 'nearestkm', component: 'local_groupdist', param: value})));
    return values.map((value, index) => ({value, label: labels[index], selected: value === chosen}));
};

/**
 * What the second line of a nearest row needs.
 *
 * @param {Object} rule The rule the row represents.
 * @returns {Promise<Object>} The template context of the line.
 */
const nearestContext = async(rule) => ({
    tolerances: await kilometresFor(rule, 'tolerance'),
    fars: await kilometresFor(rule, 'far'),
    hasfar: hasFar(rule),
    arrivalcity: rule.arrivalcity,
    arrivalstate: rule.arrivalstate,
});

/**
 * What a search found, as announced beside its list.
 *
 * @param {Number} count How many sources match.
 * @param {String} empty The string saying that none does.
 * @returns {Promise<String>} The sentence.
 */
const foundText = (count, empty) => {
    if (count === 0) {
        return getString(empty, 'local_groupdist');
    }
    return getString(count === 1 ? 'rulesearchcountone' : 'rulesearchcount', 'local_groupdist', count);
};

/**
 * Render the suggestion list for one search row, whichever kind it is.
 *
 * @param {Element} row The row element.
 * @param {Number} index The rule index the row represents.
 * @param {String} kind The row kind captured when the search was scheduled.
 * @param {String} query The search text.
 * @returns {Promise<void>}
 */
const searchSources = async(row, index, kind, query) => {
    // The kind was captured when the keystroke was scheduled: by the time the
    // debounce fires, the row may be gone or switched to another kind, and
    // then its stale result is dropped.
    const search = SEARCHMETHOD[kind];
    if (!search || !state.rules[index] || state.rules[index].kind !== kind) {
        return;
    }
    const results = row.querySelector(SELECTORS.SOURCERESULTS);
    if (!results) {
        return;
    }
    const status = row.querySelector(SELECTORS.SOURCESTATUS);
    const request = ++state.searchrequest;
    let matches = [];
    let found = '';
    try {
        const response = await Ajax.call([{
            methodname: search.method,
            args: {courseid: state.courseid, query},
        }])[0];
        if (request !== state.searchrequest) {
            return;
        }
        matches = response[search.key];
        found = await foundText(matches.length, search.empty);
    } catch (error) {
        if (request === state.searchrequest) {
            Notification.exception(error);
        }
        return;
    }
    if (request !== state.searchrequest) {
        return;
    }

    results.textContent = '';
    if (!matches.length) {
        const empty = document.createElement('span');
        empty.className = 'list-group-item small text-muted';
        empty.textContent = found;
        results.appendChild(empty);
    }
    matches.forEach((match) => {
        const option = document.createElement('button');
        option.type = 'button';
        option.className = 'list-group-item list-group-item-action small';
        const blocked = isDestination(match.value);
        option.disabled = blocked;
        option.textContent = optionLabel(match.value, match.label);
        option.addEventListener('click', () => {
            if (blocked || !state.rules[index] || state.rules[index].kind !== kind) {
                return;
            }
            state.rules[index].source = match.value;
            state.rules[index].label = match.label;
            render({rule: state.rules[index], actions: ['clearsource']});
        });
        results.appendChild(option);
    });
    results.hidden = false;
    status.textContent = found;
};

/**
 * Hide every open suggestion list, and drop the search still to answer.
 *
 * Called on Escape in a picker and on any click outside one; otherwise a list
 * stays open until the next re-render replaces its row.
 */
const closeResults = () => {
    if (!state.root) {
        return;
    }
    window.clearTimeout(state.searchtimer);
    state.searchrequest++;
    state.root.querySelectorAll(SELECTORS.SOURCERESULTS).forEach((list) => {
        list.hidden = true;
    });
    state.root.querySelectorAll(SELECTORS.SOURCESTATUS).forEach((status) => {
        status.textContent = '';
    });
};

/**
 * Keep Enter in a text box from pressing the form's first button, the preview.
 *
 * @param {Element} control The control; a menu keeps its own Enter.
 */
const keepEnter = (control) => control.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && control.tagName === 'INPUT') {
        event.preventDefault();
    }
});

/**
 * Wire the second line of a suited row, when it has one.
 *
 * None of its controls changes what the row shows, so none of them redraws it:
 * the menus keep their own choice and the typed answer its caret.
 *
 * @param {Element} row The row element.
 * @param {Number} index The rule index the row represents.
 */
const wireSuited = (row, index) => {
    row.querySelectorAll(SELECTORS.CHOICE).forEach((menu) => {
        menu.addEventListener('change', () => {
            state.rules[index][menu.dataset.choice] = menu.value === '1';
            syncInputs();
        });
    });
    const feature = row.querySelector('[data-action="feature"]');
    if (feature) {
        feature.addEventListener('change', () => {
            state.rules[index].feature = parseInt(feature.value, 10) || 0;
            syncInputs();
        });
    }
    const answer = row.querySelector(SELECTORS.ANSWER);
    if (answer) {
        // A text box reports each keystroke with input, a menu its choice with change.
        ['input', 'change'].forEach((name) => answer.addEventListener(name, () => {
            state.rules[index].answer = answer.value;
            syncInputs();
        }));
        keepEnter(answer);
    }
};

/**
 * Wire the second line of a nearest row, when it has one.
 *
 * Like a suited row's, none of its controls redraws the row: the two arrival
 * points are shown and hidden where they are.
 *
 * @param {Element} row The row element.
 * @param {Number} index The rule index the row represents.
 */
const wireNearest = (row, index) => {
    row.querySelectorAll(SELECTORS.NEAREST).forEach((control) => {
        ['input', 'change'].forEach((name) => control.addEventListener(name, () => {
            state.rules[index][control.dataset.nearest] = control.value;
            row.querySelector(SELECTORS.ARRIVALS).hidden = !hasFar(state.rules[index]);
            syncInputs();
        }));
        keepEnter(control);
    });
};

/**
 * What the coverage is asked about: the address field of the rule by distance, and who takes part.
 *
 * @returns {Object|null} The arguments of the web services; null without such a rule.
 */
const coverageArgs = () => {
    const rule = state.rules.find(({mode, source}) => mode === 'nearest' && isAddress(source));
    const form = state.root.closest('form');
    if (!rule || !form) {
        return null;
    }
    const control = (name) => form.querySelector('[name="' + name + '"]');
    const ticked = (name, missing) => (control(name) ? control(name).checked : missing);
    return {
        courseid: state.courseid,
        groupids: control('groupids').value,
        source: rule.source,
        roleid: parseInt(control('roleid').value, 10) || 0,
        cohortid: parseInt(control('cohortid').value, 10) || 0,
        // The two boxes are there only for who may see suspended enrolments; the server decides for the others.
        onlyactive: ticked('includeonlyactiveenrol', true),
        includefuture: ticked('includefuture', false),
    };
};

/**
 * Draw the coverage under the rule by distance, from the last answer.
 *
 * @returns {Promise<void>}
 */
const drawCoverage = async() => {
    const draw = ++state.coveragedraws;
    let html = '';
    if (state.coverage) {
        const rendered = await Templates.renderForPromise('local_groupdist/rules_coverage', state.coverage);
        html = rendered.html;
    } else if (state.coveragekey !== '') {
        html = await getString('coveragewait', 'local_groupdist');
    }
    const region = state.root.querySelector(SELECTORS.COVERAGE);
    if (draw !== state.coveragedraws || !region) {
        return;
    }
    // The button goes away with its own answer, so the keyboard stays on the figures it changed.
    const held = region.contains(document.activeElement);
    region.innerHTML = html;
    if (held) {
        region.focus();
    }
    const button = region.querySelector(SELECTORS.LOCATE);
    if (button) {
        button.addEventListener('click', () => locate(button));
    }
};

/**
 * Ask for the coverage and draw it, unless something else was asked meanwhile.
 *
 * @param {Object} args What it is asked about.
 * @returns {Promise<void>}
 */
const loadCoverage = async(args) => {
    const pending = new Pending('local_groupdist/rules:coverage');
    const request = ++state.coveragerequest;
    try {
        const answer = await Ajax.call([{methodname: 'local_groupdist_get_address_coverage', args}])[0];
        if (request === state.coveragerequest) {
            state.coverage = {...answer, queued: ''};
            await drawCoverage();
        }
    } catch (error) {
        if (request === state.coveragerequest) {
            // The figures only help to choose: without them the form works, and the next change asks again.
            window.console.warn(error);
            state.coveragekey = '';
            state.coverage = {summary: await getString('coveragefailed', 'local_groupdist')};
            await drawCoverage();
        }
    }
    pending.resolve();
};

/**
 * Bring the coverage up to date with the rules and the form's filters.
 *
 * The same question is not asked twice: a row drawn again shows the answer it had.
 */
const refreshCoverage = () => {
    const args = coverageArgs();
    const key = args ? JSON.stringify(args) : '';
    if (key !== state.coveragekey) {
        window.clearTimeout(state.coveragetimer);
        state.coveragerequest++;
        state.coveragekey = key;
        state.coverage = null;
        if (args) {
            state.coveragetimer = window.setTimeout(() => loadCoverage(args), SEARCHDELAY);
        }
    }
    drawCoverage();
};

/**
 * Ask for the expired locations again, and say what became of it.
 *
 * @param {Element} button The button, marked rather than disabled while it works, so that it keeps the focus.
 * @returns {Promise<void>}
 */
const locate = async(button) => {
    if (button.hasAttribute('aria-disabled')) {
        return;
    }
    // Safari does not focus a button it presses.
    button.focus();
    button.setAttribute('aria-disabled', 'true');
    button.classList.add('disabled');
    const pending = new Pending('local_groupdist/rules:locate');
    const request = state.coveragerequest;
    try {
        const answer = await Ajax.call([{methodname: 'local_groupdist_locate_addresses', args: coverageArgs()}])[0];
        if (request === state.coveragerequest) {
            state.coverage = {...state.coverage, canlocate: false, queued: answer.message};
            await drawCoverage();
        }
    } catch (error) {
        button.removeAttribute('aria-disabled');
        button.classList.remove('disabled');
        Notification.exception(error);
    }
    pending.resolve();
};

/**
 * Wire one rendered row's controls to the state.
 *
 * @param {Element} row The row element.
 * @param {Number} index The rule index the row represents.
 */
const wireRow = (row, index) => {
    row.querySelector(SELECTORS.KIND).addEventListener('change', (event) => {
        state.rules[index].kind = event.target.value;
        state.rules[index].source = '';
        state.rules[index].label = '';
        state.rules[index].answer = '';
        if (event.target.value === 'grade') {
            // The only mode a grade takes; the menu disables the others.
            state.rules[index].mode = 'balance';
        }
        fitMode(state.rules[index]);
        render();
    });
    const source = row.querySelector(SELECTORS.SOURCE);
    if (source) {
        source.addEventListener('change', (event) => {
            state.rules[index].source = event.target.value;
            // An answer belongs to the field it was chosen for.
            state.rules[index].answer = '';
            fitMode(state.rules[index]);
            render();
        });
    }
    const search = row.querySelector(SELECTORS.SOURCESEARCH);
    if (search) {
        const kind = state.rules[index].kind;
        search.addEventListener('input', (event) => {
            const query = event.target.value.trim();
            window.clearTimeout(state.searchtimer);
            state.searchtimer = window.setTimeout(() => searchSources(row, index, kind, query), SEARCHDELAY);
        });
        search.closest(SELECTORS.SOURCEPICK).addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeResults();
                search.focus();
            }
        });
    }
    const clear = row.querySelector(SELECTORS.CLEARSOURCE);
    if (clear) {
        clear.addEventListener('click', () => {
            state.rules[index].source = '';
            state.rules[index].label = '';
            render({rule: state.rules[index], actions: ['sourcesearch']});
        });
    }
    row.querySelector(SELECTORS.MODE).addEventListener('change', (event) => {
        state.rules[index].mode = event.target.value;
        render();
    });
    wireSuited(row, index);
    wireNearest(row, index);
    row.querySelector('[data-action="moveup"]').addEventListener('click', () => {
        move(index, index - 1, ['moveup', 'movedown']);
    });
    row.querySelector('[data-action="movedown"]').addEventListener('click', () => {
        move(index, index + 1, ['movedown', 'moveup']);
    });
    row.querySelector('[data-action="delete"]').addEventListener('click', () => {
        state.rules.splice(index, 1);
        // The rule that took its place, else the one above; with none left, the "Add rule" button.
        render({rule: state.rules[index] || state.rules[index - 1] || null, actions: ['delete']});
    });

    row.addEventListener('dragstart', () => {
        state.dragindex = index;
        row.classList.add('opacity-50');
    });
    row.addEventListener('dragend', () => {
        state.dragindex = null;
        render();
    });
    row.addEventListener('dragover', (event) => {
        event.preventDefault();
        row.classList.add('border-primary');
    });
    row.addEventListener('dragleave', () => {
        row.classList.remove('border-primary');
    });
    row.addEventListener('drop', (event) => {
        event.preventDefault();
        if (state.dragindex !== null) {
            move(state.dragindex, index);
        }
    });
};

/**
 * Where the keyboard goes once the rows on screen are replaced.
 *
 * An action that removes or disables the control it was given from says where
 * to go; any other redraw keeps the control the keyboard is on. A keyboard
 * that has left the builder is not brought back.
 *
 * @param {Element} rows The rows' container, still holding the old rows.
 * @returns {Object|null} Keys rule (null for the "Add rule" button) and actions; null to leave the focus alone.
 */
const focusTarget = (rows) => {
    const active = document.activeElement;
    const wanted = state.focus;
    state.focus = null;
    // A control removed or disabled under the keyboard, and a button Safari pressed without focusing it, leave the body.
    if (wanted && (active === wanted.from || active === document.body)) {
        return wanted;
    }
    if (!rows.contains(active)) {
        return null;
    }
    const position = [...rows.querySelectorAll(SELECTORS.RULE)].indexOf(active.closest(SELECTORS.RULE));
    return {rule: state.drawn[position], actions: [active.dataset.action || 'sourcesearch']};
};

/**
 * Focus a rule's control on the new rows.
 *
 * @param {Element} rows The rows' container, holding the new rows.
 * @param {Object|null} target What focusTarget() answered.
 */
const placeFocus = (rows, target) => {
    if (!target) {
        return;
    }
    const row = rows.querySelectorAll(SELECTORS.RULE)[state.drawn.indexOf(target.rule)];
    const control = row && [...target.actions, 'kind']
        .map((action) => row.querySelector('[data-action="' + action + '"]'))
        .find((element) => element && !element.disabled);
    (control || state.root.querySelector(SELECTORS.ADD)).focus();
};

/**
 * Render every row from the state and re-sync the hidden inputs.
 *
 * @param {Object|null} focus Where the keyboard goes: keys rule (null for the "Add rule"
 *     button) and actions, the first enabled control of which takes it. Null keeps its place.
 * @returns {Promise<void>}
 */
const render = async(focus = null) => {
    const pending = new Pending('local_groupdist/rules:render');
    const number = ++state.renders;
    if (focus) {
        state.focus = {...focus, from: document.activeElement};
    }
    const rows = state.root.querySelector(SELECTORS.ROWS);
    // The row labels carry the rule number, so they are built here from the plain number and
    // printed by the template with double stashes (no string helper takes a variable).
    const labels = await Promise.all(state.rules.map((rule, index) => getStrings(
        ROWLABELS.map(({key}) => ({key, component: 'local_groupdist', param: index + 1}))
    )));
    const nearest = await Promise.all(state.rules.map((rule) => (rule.mode === 'nearest' ? nearestContext(rule) : false)));
    const rendered = await Promise.all(state.rules.map((rule, index) => Templates.renderForPromise(
        'local_groupdist/rules_row',
        {
            ...Object.fromEntries(ROWLABELS.map(({name}, position) => [name, labels[index][position]])),
            index: index + 1,
            isapart: rule.mode === 'apart',
            isbalance: rule.mode === 'balance',
            issuited: rule.mode === 'suited',
            isnearest: rule.mode === 'nearest',
            notfirst: index > 0,
            isfirst: index === 0,
            islast: index === state.rules.length - 1,
            isfield: rule.kind === 'field',
            iscohort: rule.kind === 'cohort',
            isgroup: rule.kind === 'group',
            isgrade: rule.kind === 'grade',
            hasgrades: state.grades.length > 0,
            searchmode: searchModeFor(rule.kind),
            chosenlabel: (searchModeFor(rule.kind) && rule.source !== '') ? rule.label : '',
            query: '',
            together: rule.mode === 'together',
            apart: rule.mode === 'apart',
            balance: rule.mode === 'balance',
            suited: rule.mode === 'suited' ? suitedContext(rule) : false,
            nearest: nearest[index],
            hasfeatures: state.features.length > 0,
            options: optionsFor(rule),
        }
    )));

    // A later redraw draws the newer state, and takes the focus with it.
    if (number !== state.renders) {
        pending.resolve();
        return;
    }
    const target = focusTarget(rows);
    state.drawn = [...state.rules];
    rows.textContent = '';
    rendered.forEach(({html, js}, index) => {
        Templates.appendNodeContents(rows, html, js);
        wireRow(rows.querySelectorAll(SELECTORS.RULE)[index], index);
    });

    state.root.querySelector(SELECTORS.ADD).disabled = state.rules.length >= state.maxrules;
    placeFocus(rows, target);
    syncInputs();
    refreshCoverage();
    pending.resolve();
};

/**
 * Derive the row type of an initial rule from its source key.
 *
 * A key this does not recognise falls back to 'field', which renders a select
 * that does not contain it — so every source encoding the server accepts must
 * appear here, or a stored rule silently loses its source on the first
 * re-render.
 *
 * @param {String} source The source key.
 * @returns {String} One of 'cohort', 'group', 'grade' or 'field'.
 */
const kindOf = (source) => {
    if (source.startsWith('cohort_')) {
        return 'cohort';
    }
    if (source.startsWith('group_')) {
        return 'group';
    }
    if (source.startsWith('grade_')) {
        return 'grade';
    }
    return 'field';
};

/**
 * Initialise the builder from its mount's data attributes.
 *
 * @returns {Promise<void>}
 */
export const init = async() => {
    state.root = document.querySelector(SELECTORS.REGION);
    if (!state.root) {
        return;
    }
    state.fields = JSON.parse(state.root.dataset.fields);
    state.cohorts = JSON.parse(state.root.dataset.cohorts);
    state.cohortsearch = state.root.dataset.cohortsearch === '1';
    state.groups = JSON.parse(state.root.dataset.groups);
    state.groupsearch = state.root.dataset.groupsearch === '1';
    state.grades = JSON.parse(state.root.dataset.grades || '[]');
    state.features = JSON.parse(state.root.dataset.features || '[]');
    state.nearest = JSON.parse(state.root.dataset.nearest || 'null');
    state.destinations = JSON.parse(state.root.dataset.destinations).map((id) => 'group_' + id);
    state.courseid = parseInt(state.root.dataset.courseid, 10);
    state.maxrules = parseInt(state.root.dataset.maxrules, 10) || 10;
    // Every rule of the state carries the keys of both modes with parameters.
    const defaults = {...SUITEDDEFAULTS, arrivalcity: '', arrivalstate: '', ...(state.nearest ? state.nearest.defaults : {})};
    state.rules = JSON.parse(state.root.dataset.rules).map((rule) => ({
        ...defaults,
        ...rule,
        kind: kindOf(rule.source),
        source: rule.source,
        mode: rule.mode,
        label: rule.label || '',
    }));

    state.destinationblocked = await getString('rulegroupdestinationblocked', 'local_groupdist', NAMETOKEN);
    if (state.nearest) {
        state.nearesttaken = await getString('ruleaddresstaken', 'local_groupdist', NAMETOKEN);
        state.root.closest('form').addEventListener('change', (event) => {
            if (FILTERS.includes(event.target.name)) {
                refreshCoverage();
            }
        });
    }

    state.root.querySelector(SELECTORS.ADD).addEventListener('click', () => {
        const rule = {...defaults, kind: 'field', source: '', mode: 'together', label: ''};
        state.rules.push(rule);
        render({rule, actions: ['kind']});
    });
    /* Clicking anywhere outside a picker closes its suggestion list. Bound
       once on the document rather than per row, because render() rebuilds
       every row and per-row handlers would accumulate. */
    document.addEventListener('click', (event) => {
        if (!event.target.closest(SELECTORS.SOURCEPICK)) {
            closeResults();
        }
    });
    await render();
};
