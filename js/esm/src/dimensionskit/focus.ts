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
 * Where the keyboard goes: along a group of choices, and after the control it was on has gone.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/focus
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useCallback, useEffect, useRef} from 'react';
import type {KeyboardEvent} from 'react';

/**
 * The next place along a radio group for a key: the arrows, wrapping, Home and End.
 *
 * The left and right arrows follow the screen, so they swap in a right-to-left page.
 *
 * @param {object} event The keyboard event, on the group.
 * @param {number} at The place now, -1 for none.
 * @param {number} length The number of places.
 * @returns {number} The next place, or -1 for a key that moves nothing.
 */
const nextPlace = (event: KeyboardEvent<HTMLElement>, at: number, length: number): number => {
    const rtl = window.getComputedStyle(event.currentTarget).direction === 'rtl';
    switch (event.key) {
        case 'Home':
            return 0;
        case 'End':
            return length - 1;
        case 'ArrowDown':
        case rtl ? 'ArrowLeft' : 'ArrowRight':
            return (at + 1) % length;
        case 'ArrowUp':
        case rtl ? 'ArrowRight' : 'ArrowLeft':
            return (Math.max(at, 0) - 1 + length) % length;
        default:
            return -1;
    }
};

/**
 * The keys of a radio group whose radios are buttons: the focus moves to another radio, which is chosen.
 *
 * It starts from the radio that has the focus, not from the value in force: a surface that asks its server first
 * may not have changed the value yet when the next arrow comes.
 *
 * @param {object} event The keyboard event, on the group.
 * @param {Function} choose Chooses the radio at a place.
 * @returns {void}
 */
export const radioKeys = (event: KeyboardEvent<HTMLElement>, choose: (place: number) => void): void => {
    const radios = Array.from(event.currentTarget.querySelectorAll<HTMLElement>('[role="radio"]'));
    const next = radios.length === 0 ? -1 : nextPlace(event, radios.indexOf(document.activeElement as HTMLElement), radios.length);
    if (next < 0) {
        return;
    }
    event.preventDefault();
    choose(next);
    radios[next].focus();
};

/**
 * Keep the keyboard on the page when the control it was on is redrawn or removed.
 *
 * @returns {Function} Takes what finds the control to focus, for a render that leaves the focus on nothing. The
 *     reader's next press or key drops it, so it never takes the focus from where they went.
 */
export const useKeptFocus = (): ((find: () => HTMLElement | null | undefined) => void) => {
    const waiting = useRef<(() => HTMLElement | null | undefined) | null>(null);

    useEffect(() => {
        const active = document.activeElement;
        if (waiting.current && (active === null || active === document.body)) {
            const target = waiting.current();
            waiting.current = null;
            target?.focus();
        }
    });
    useEffect(() => {
        /**
         * The reader went on: nothing is owed to the control that has gone.
         *
         * @returns {void}
         */
        const drop = (): void => {
            waiting.current = null;
        };
        document.addEventListener('pointerdown', drop, true);
        document.addEventListener('keydown', drop, true);

        return () => {
            document.removeEventListener('pointerdown', drop, true);
            document.removeEventListener('keydown', drop, true);
        };
    }, []);

    return useCallback((find) => {
        waiting.current = find;
    }, []);
};
