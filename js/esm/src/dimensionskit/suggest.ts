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
 * What the open search offers for a text, and in what order.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/suggest
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {normalise} from './str';
import type {Suggestion, Suggestions} from './types';

/** How many filters are offered to start with, how many for a typed text, and how many items after them. */
const START_COUNT = 5;
const MATCH_COUNT = 8;
const ITEM_COUNT = 5;

/** What is offered: the filters, then the items. */
export type Offer = {filters: Suggestion[], items: Suggestion[]};

/**
 * How well a normalised text matches a normalised term.
 *
 * @param {string} text The text.
 * @param {string} term The term.
 * @returns {number} 0 where a word starts with it, 1 where it is inside a word, -1 where it is not there.
 */
const matchOf = (text: string, term: string): number => {
    let at = text.indexOf(term);
    if (at < 0) {
        return -1;
    }
    while (at >= 0) {
        if (at === 0 || !/[\p{L}\p{N}]/u.test(text.charAt(at - 1))) {
            return 0;
        }
        at = text.indexOf(term, at + 1);
    }

    return 1;
};

/**
 * The rank of a suggestion for a term: its label's word start, its group's, inside its label, inside its group.
 *
 * @param {object} suggestion The suggestion.
 * @param {string} term The normalised term.
 * @returns {number} The rank, the lower the better; -1 where neither holds the term.
 */
const rankOf = ({label, group = ''}: Suggestion, term: string): number => {
    const places = [matchOf(normalise(label), term), matchOf(normalise(group), term)];

    return [places[0] === 0, places[1] === 0, places[0] === 1, places[1] === 1].indexOf(true);
};

/**
 * The best suggestions for a term, the given order kept between equals.
 *
 * @param {Array} candidates The suggestions.
 * @param {string} term The normalised term.
 * @param {number} most How many at most.
 * @returns {Array} The best ones, in order.
 */
const best = (candidates: Suggestion[], term: string, most: number): Suggestion[] => candidates
    .map((suggestion) => ({suggestion, rank: rankOf(suggestion, term)}))
    .filter(({rank}) => rank >= 0)
    .sort((a, b) => a.rank - b.rank || (b.suggestion.count ?? -1) - (a.suggestion.count ?? -1))
    .slice(0, most)
    .map(({suggestion}) => suggestion);

/**
 * What to offer for what is in the field.
 *
 * @param {object} suggestions The candidates.
 * @param {string} text What is in the field.
 * @param {number} min The fewest characters that search; a shorter text offers what an empty field does.
 * @returns {object} The filters and the items.
 */
export const offerFor = ({filters, items = []}: Suggestions, text: string, min: number): Offer => {
    const term = normalise(text);
    const useful = filters.filter(({count}) => count !== 0);
    if (term.length < Math.max(min, 1)) {
        return {
            filters: useful.sort((a, b) => (b.count ?? -1) - (a.count ?? -1)).slice(0, START_COUNT),
            items: [],
        };
    }

    return {filters: best(useful, term, MATCH_COUNT), items: best(items, term, ITEM_COUNT)};
};

/**
 * A text cut where a term matches it, in the text's own spelling: a term typed without accents marks the accented
 * letters it found.
 *
 * @param {string} text The text as shown.
 * @param {string} typed What is in the field.
 * @returns {Array} What comes before the match, the match, and what comes after; the match is empty for none.
 */
export const markParts = (text: string, typed: string): [string, string, string] => {
    const term = normalise(typed);
    // The text as it is compared, each UTF-16 unit with the place of the letter it came from: a unit and not a letter,
    // since that is what indexOf() and length count, and an emoji has two.
    const letters = Array.from(text).flatMap((letter, place) => (
        (normalise(letter) || (letter.trim() === '' ? ' ' : '')).split('').map((folded) => ({folded, place}))
    ));
    const at = term === '' ? -1 : letters.map(({folded}) => folded).join('').indexOf(term);
    if (at < 0) {
        return [text, '', ''];
    }
    const shown = Array.from(text);
    const start = letters[at].place;
    const end = letters[at + term.length - 1].place + 1;

    return [shown.slice(0, start).join(''), shown.slice(start, end).join(''), shown.slice(end).join('')];
};
