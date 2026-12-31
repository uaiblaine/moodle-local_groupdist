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
 * What must wait for the pointer to come up: a change of layout a press causes.
 *
 * A browser sends the click to what the press and the release have in common. A layout that moves between the
 * two (a field folding as the press takes its focus) puts something else under the pointer, and the click is
 * lost. So such a change runs as the click arrives, its target settled and its handlers still to run; without a
 * press it runs at once, which is the keyboard's path.
 *
 * On a touch screen the focus moves, and the click is aimed, after the finger has left: the release alone does
 * not end a press, its click does.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/usePress
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useCallback, useEffect, useRef} from 'react';
import {hold} from './pending';

/**
 * How long a release waits for its click, in ms: past the 300 to 350 ms a touch browser takes to rule out a
 * double tap. A press that ends in no click (a drag, a tap on what takes none) ends after it.
 */
const CLICK_WAIT = 400;

/**
 * How long a press lasts with no release heard, in ms: longer than any press that means a click. A pointer held down,
 * or one whose release the page never hears of, keeps no change waiting.
 */
const HOLD_MAX = 2000;

/** The two things a component does with a press. */
type Press = {
    /** Run a change now, or once the press in course has ended; the last one given wins. */
    afterPress: (change: () => void) => void,
    /** Drop the change that waits. */
    forget: () => void,
};

/**
 * Follow the page's presses.
 *
 * @param {string} key The name the wait is counted under for Behat; see hold().
 * @returns {object} afterPress() and forget(), the same functions for the component's life.
 */
export const usePress = (key: string): Press => {
    const pressed = useRef(false);
    const waiting = useRef<(() => void) | null>(null);
    const release = useRef<(() => void) | null>(null);

    const forget = useCallback((): void => {
        waiting.current = null;
        release.current?.();
        release.current = null;
    }, []);

    const afterPress = useCallback((change: () => void): void => {
        if (!pressed.current) {
            change();

            return;
        }
        waiting.current = change;
        release.current ??= hold(key);
    }, [key]);

    useEffect(() => {
        let timer = 0;
        /**
         * The press is over, by its click or by what says there will be none: what waited runs, before the
         * click's own handlers, which find the page as the change left it.
         *
         * @returns {void}
         */
        const end = (): void => {
            window.clearTimeout(timer);
            pressed.current = false;
            try {
                waiting.current?.();
            } finally {
                forget();
            }
        };
        /**
         * A press begins.
         *
         * @returns {void}
         */
        const pointerdown = (): void => {
            window.clearTimeout(timer);
            pressed.current = true;
            // The one timer is this press's: its release, its end or the next press takes the bound off.
            timer = window.setTimeout(end, HOLD_MAX);
        };
        /**
         * The pointer is up: its click is still to come, or never will.
         *
         * @returns {void}
         */
        const pointerup = (): void => {
            window.clearTimeout(timer);
            timer = window.setTimeout(end, CLICK_WAIT);
        };
        /**
         * The Tab key is about to move the focus: nothing it causes waits for a pointer.
         *
         * @param {object} event The keyboard event.
         * @returns {void}
         */
        const keydown = (event: globalThis.KeyboardEvent): void => {
            if (event.key === 'Tab') {
                end();
            }
        };
        // Captured, so a handler that stops the event does not hide the press.
        document.addEventListener('pointerdown', pointerdown, true);
        document.addEventListener('pointerup', pointerup, true);
        document.addEventListener('click', end, true);
        document.addEventListener('contextmenu', end, true);
        document.addEventListener('pointercancel', end, true);
        // A link or an image dragged and dropped: no release and no click come, and not every browser cancels the pointer.
        document.addEventListener('dragend', end, true);
        // Another window, or a frame, has the reader: a release there is not heard here. Not captured, or it would be the
        // blur of every element.
        window.addEventListener('blur', end);
        document.addEventListener('keydown', keydown, true);

        return () => {
            document.removeEventListener('pointerdown', pointerdown, true);
            document.removeEventListener('pointerup', pointerup, true);
            document.removeEventListener('click', end, true);
            document.removeEventListener('contextmenu', end, true);
            document.removeEventListener('pointercancel', end, true);
            document.removeEventListener('dragend', end, true);
            window.removeEventListener('blur', end);
            document.removeEventListener('keydown', keydown, true);
            window.clearTimeout(timer);
            pressed.current = false;
            forget();
        };
    }, [forget]);

    return {afterPress, forget};
};
