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
 * The filter bar of the bulk edit page: the family's bar, and what this page filters its groups by.
 *
 * amd/src/bulkedit.js holds the groups and draws the table; it loads this module through bulkedit_bar.js. A facet's rule is
 * written once, in valuesOf(): what a group answers to one facet decides both whether a choice keeps it and which
 * option it is counted under, so a count never promises another list than the one a press gives.
 *
 * @module     local_groupdist/bulkeditbar
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type {Facet, FacetValues} from './kit';

export {mount} from './kit';

/** What a filter reads of a group; the rows web service sends more. */
export type Row = {
    groupid: number,
    members: number,
    /** The saved seats, '' when not set. */
    seats: string,
    visibility: number,
    groupingids: number[],
    pictureurl: string,
    cells: {key: string, ischeckbox?: boolean, checked?: boolean, value?: string}[],
};

/** The ids of the groups with unsaved edits, and of those with a refused one. */
export type Facts = {dirty: Set<string>, refused: Set<string>};

/**
 * How a group stands against its seats; one without seats is in none of the three.
 *
 * @param {object} row The group.
 * @returns {string[]} The option, or none.
 */
const capacityOf = ({members, seats}: Row): string[] => {
    const places = parseInt(seats, 10);
    if (Number.isNaN(places)) {
        return [];
    }
    if (members === places) {
        return ['full'];
    }

    return [members > places ? 'over' : 'free'];
};

/**
 * What a group holds in a custom select or check box field: "0" is not set, or a box left empty.
 *
 * @param {object} row The group.
 * @param {string} key The column's key.
 * @returns {string[]} The option, or none for a field the row does not carry.
 */
const fieldOf = (row: Row, key: string): string[] => {
    const cell = row.cells.find((entry) => entry.key === key);
    if (!cell) {
        return [];
    }
    if (cell.ischeckbox) {
        return [cell.checked ? '1' : '0'];
    }

    return [cell.value || '0'];
};

/**
 * The options of a facet a group is under, on its saved values.
 *
 * @param {object} row The group.
 * @param {string} key The facet: one of the page's own, or a custom field's column.
 * @param {object} facts The groups with edits.
 * @returns {string[]} The options' values.
 */
export const valuesOf = (row: Row, key: string, facts: Facts): string[] => {
    const id = String(row.groupid);
    switch (key) {
        case 'seats':
            return [row.seats === '' ? 'notset' : 'set'];
        case 'capacity':
            return capacityOf(row);
        case 'members':
            return [row.members === 0 ? 'empty' : 'with'];
        case 'visibility':
            return [String(row.visibility)];
        case 'grouping':
            return row.groupingids.length === 0 ? ['none'] : row.groupingids.map(String);
        case 'picture':
            return [row.pictureurl === '' ? 'without' : 'with'];
        case 'changes':
            return [...(facts.dirty.has(id) ? ['unsaved'] : []), ...(facts.refused.has(id) ? ['refused'] : [])];
        default:
            return fieldOf(row, key);
    }
};

/**
 * Whether what is in force keeps a group: every facet with a choice, by any of its values.
 *
 * @param {object} row The group.
 * @param {object} filters What is in force, by facet.
 * @param {object} facts The groups with edits.
 * @param {string|undefined} except A facet left out.
 * @returns {boolean} True when it stays on the list.
 */
export const keeps = (row: Row, filters: FacetValues, facts: Facts, except?: string): boolean => Object.entries(filters)
    .every(([key, chosen]) => key === except || chosen.length === 0
        || valuesOf(row, key, facts).some((value) => chosen.includes(value)));

/**
 * The facets, each option with the number of groups it would keep beside the other facets' choices.
 *
 * @param {Array} facets The facets, not counted.
 * @param {Array} rows The groups the scope and the search keep.
 * @param {object} filters What is in force, by facet.
 * @param {object} facts The groups with edits.
 * @returns {Array} The facets, counted.
 */
export const counted = (facets: Facet[], rows: Row[], filters: FacetValues, facts: Facts): Facet[] => facets.map((facet) => {
    const tally = new Map<string, number>();
    rows.filter((row) => keeps(row, filters, facts, facet.key)).forEach((row) => {
        valuesOf(row, facet.key, facts).forEach((value) => tally.set(value, (tally.get(value) ?? 0) + 1));
    });

    return {...facet, options: facet.options.map((option) => ({...option, count: tally.get(option.value) ?? 0}))};
});
