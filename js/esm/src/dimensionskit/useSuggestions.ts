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
 * The suggestions of an open search: what is offered, which option is active, and what the field's keys do.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useSuggestions
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useEffect, useState} from 'react';
import type {KeyboardEvent} from 'react';
import {normalise} from './str';
import {offerFor} from './suggest';
import type {Offer} from './suggest';
import type {Search} from './types';

export type OpenSuggestions = {
    offer: Offer,
    /** Whether the list is drawn: asked for, with something to offer. */
    listed: boolean,
    /** The place of the active option, -1 for none. */
    active: number,
    /** What was typed, empty for a text too short to search. */
    typed: string,
    show: () => void,
    hide: () => void,
    choose: (place: number) => void,
    /** The field's keys; one it takes is prevented. */
    keys: (event: KeyboardEvent<HTMLElement>) => void,
};

/** Nothing to offer: a bar without suggestions, or a closed search. */
const NOTHING: Offer = {filters: [], items: []};

/**
 * Follow the suggestions.
 *
 * @param {object} search The search.
 * @param {boolean} open Whether the field is open; the list opens with it.
 * @param {Function} onClose Closes the search, for an item chosen.
 * @returns {object} The suggestions and what changes them.
 */
export const useSuggestions = ({value, min, suggestions, onChange}: Search, open: boolean,
        onClose: () => void): OpenSuggestions => {
    const [asked, setAsked] = useState(true);
    const [active, setActive] = useState(-1);
    const offer = suggestions && open ? offerFor(suggestions, value, min) : NOTHING;
    const length = offer.filters.length + offer.items.length;
    const listed = asked && length > 0;
    const current = listed && active < length ? active : -1;

    useEffect(() => {
        setAsked(true);
        setActive(-1);
    }, [open]);
    useEffect(() => setActive(-1), [value]);

    /**
     * Choose an option: a filter once the text is out of its way, the list staying for the next; an item, and the
     * search closes.
     *
     * @param {number} place The option's place.
     * @returns {void}
     */
    const choose = (place: number): void => {
        const filter = offer.filters[place];
        const item = offer.items[place - offer.filters.length];
        setActive(-1);
        if (filter) {
            if (value !== '') {
                onChange('');
            }
            suggestions?.onFilter(filter.key);
        } else if (item) {
            onClose();
            suggestions?.onItem?.(item.key);
        }
    };

    return {
        offer,
        listed,
        active: current,
        typed: normalise(value).length < Math.max(min, 1) ? '' : value,
        /**
         * Draw the list.
         *
         * @returns {void}
         */
        show: () => setAsked(true),
        /**
         * Take the list down.
         *
         * @returns {void}
         */
        hide: () => {
            setAsked(false);
            setActive(-1);
        },
        choose,
        /**
         * The arrows walk the options, Enter and Space choose the active one. Without one, Space is typed.
         *
         * @param {object} event The keyboard event.
         * @returns {void}
         */
        keys: (event) => {
            if (length === 0) {
                return;
            }
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setAsked(true);
                setActive(listed ? (current + 1) % length : 0);
            } else if (event.key === 'ArrowUp' && listed) {
                event.preventDefault();
                setActive(Math.max(current - 1, -1));
            } else if ((event.key === 'Enter' || event.key === ' ') && current >= 0) {
                event.preventDefault();
                choose(current);
            }
        },
    };
};
