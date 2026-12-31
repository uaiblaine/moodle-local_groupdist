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
 * What the bulk edit page filters its groups by, and what each option says it keeps.
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {counted, keeps, valuesOf} from '../src/bulkeditbar';
import type {Facts, Row} from '../src/bulkeditbar';
import type {Facet} from '../src/kit';

/**
 * A group with two members, no seats, no grouping and no picture, but for what is given.
 *
 * @param {object} rest What differs.
 * @returns {object} The row.
 */
const group = (rest: Partial<Row> = {}): Row => ({
    groupid: 1,
    members: 2,
    seats: '',
    visibility: 0,
    groupingids: [],
    pictureurl: '',
    cells: [],
    ...rest,
});
const none: Facts = {dirty: new Set(), refused: new Set()};
const facet = (key: string, ...values: string[]): Facet => (
    {key, label: key, kind: 'single', options: values.map((value) => ({value, label: value}))}
);
const counts = (facets: Facet[]): Record<string, number | undefined>[] => facets.map(({options}) => (
    Object.fromEntries(options.map(({value, count}) => [value, count]))
));

describe('what a group answers to a facet', () => {
    it.each([
        ['seats', {}, ['notset']],
        ['seats', {seats: '0'}, ['set']],
        ['capacity', {}, []],
        ['capacity', {seats: '1'}, ['over']],
        ['capacity', {seats: '2'}, ['full']],
        ['capacity', {seats: '3'}, ['free']],
        ['capacity', {seats: '0', members: 0}, ['full']],
        ['members', {members: 0}, ['empty']],
        ['members', {}, ['with']],
        ['visibility', {visibility: 2}, ['2']],
        ['grouping', {}, ['none']],
        ['grouping', {groupingids: [7, 9]}, ['7', '9']],
        ['picture', {}, ['without']],
        ['picture', {pictureurl: '/p.png'}, ['with']],
    ] as [string, Partial<Row>, string[]][])('%s of %j is %j', (key, rest, expected) => {
        expect(valuesOf(group(rest), key, none)).toEqual(expected);
    });

    it('reads a select and a check box field by its column, and nothing from a field the row does not carry', () => {
        const row = group({cells: [
            {key: 'cf1', value: '2'}, {key: 'cf2', value: ''}, {key: 'cf3', ischeckbox: true, checked: true},
            {key: 'cf4', ischeckbox: true, checked: false, value: '1'},
        ]});
        expect(['cf1', 'cf2', 'cf3', 'cf4', 'cf5'].map((key) => valuesOf(row, key, none)))
            .toEqual([['2'], ['0'], ['1'], ['0'], []]);
    });

    it('is under both of Changes with an edit and a refusal, and under neither with none', () => {
        const facts = {dirty: new Set(['1', '2']), refused: new Set(['1'])};
        expect([1, 2, 3].map((groupid) => valuesOf(group({groupid}), 'changes', facts)))
            .toEqual([['unsaved', 'refused'], ['unsaved'], []]);
    });
});

describe('what is in force', () => {
    it('keeps a group every facet keeps, by any value of a facet of several', () => {
        const row = group({visibility: 1, seats: '2'});
        expect(keeps(row, {}, none)).toBe(true);
        expect(keeps(row, {visibility: ['0', '1'], capacity: ['full']}, none)).toBe(true);
        expect(keeps(row, {visibility: ['0', '1'], capacity: ['free']}, none)).toBe(false);
        expect(keeps(row, {visibility: ['0', '2']}, none)).toBe(false);
    });

    it('is not narrowed by a facet with nothing chosen', () => {
        expect(keeps(group(), {capacity: []}, none)).toBe(true);
    });
});

describe('the counts', () => {
    const rows = [
        group({groupid: 1, seats: '2', groupingids: [7, 9]}),
        group({groupid: 2, seats: '5', groupingids: [7]}),
        group({groupid: 3, members: 0}),
    ];
    const facets = [facet('capacity', 'over', 'full', 'free'), facet('grouping', 'none', '7', '9'), facet('members', 'empty', 'with')];

    it('say how many groups each option would keep, a group of two groupings under both', () => {
        expect(counts(counted(facets, rows, {}, none))).toEqual([
            {over: 0, full: 1, free: 1}, {none: 1, 7: 2, 9: 1}, {empty: 1, with: 2},
        ]);
    });

    it('follow the other facets\' choices, never the facet\'s own', () => {
        expect(counts(counted(facets, rows, {capacity: ['full']}, none))).toEqual([
            {over: 0, full: 1, free: 1}, {none: 0, 7: 1, 9: 1}, {empty: 0, with: 1},
        ]);
    });

    it('are of the list a press gives', () => {
        counted(facets, rows, {}, none).forEach(({key, options}) => options.forEach(({value, count}) => {
            expect(rows.filter((row) => keeps(row, {[key]: [value]}, none))).toHaveLength(count ?? -1);
        }));
    });
});
