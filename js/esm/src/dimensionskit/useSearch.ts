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
 * The search in place: when it opens and when it folds.
 *
 * The search opens on its button and on `/`. It folds on Escape, and when the reader leaves it, which waits for the
 * click of a press. A text left in it stays in force.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useSearch
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useCallback, useEffect, useRef, useState} from 'react';
import type {KeyboardEvent, RefObject} from 'react';
import {usePress} from './usePress';

export type SearchInPlace = {
    searching: boolean,
    openSearch: () => void,
    /** Close it and give the focus back to its button. */
    closeSearch: () => void,
    /** Close it and leave the focus alone. */
    dropSearch: () => void,
    leaveSearch: (next: Element | null) => void,
    /** The reader is back in the field: drop the fold that still waits. */
    keepSearch: () => void,
    /** Escape on any control of the bar, while no layer is open. */
    escape: (event: KeyboardEvent<HTMLElement>) => void,
    button: RefObject<HTMLButtonElement | null>,
    input: RefObject<HTMLInputElement | null>,
};

/**
 * Whether a bar is on screen and laid out.
 *
 * @param {object|null} bar The bar.
 * @returns {boolean} True when some of it shows.
 */
const isOnScreen = (bar: HTMLElement | null): boolean => {
    const box = bar?.getBoundingClientRect();

    return box !== undefined && box.width > 0 && box.bottom > 0 && box.top < window.innerHeight;
};

/**
 * Whether a key press is typing: it goes to a field.
 *
 * @returns {boolean} True when the focus is in one.
 */
const isTyping = (): boolean => {
    const focused = document.activeElement;

    return focused instanceof HTMLElement && (focused.isContentEditable || focused.matches('input, textarea, select'));
};

/**
 * Whether the reader is in a dialogue the bar is not part of: the page behind it is out of reach.
 *
 * @param {object|null} bar The bar.
 * @returns {boolean} True when the focus is in one.
 */
const isElsewhere = (bar: HTMLElement | null): boolean => {
    const dialogue = document.activeElement?.closest('[role="dialog"], [role="alertdialog"], dialog, .modal');

    return Boolean(dialogue && bar && !dialogue.contains(bar) && !bar.contains(dialogue));
};

/**
 * Follow the search of a bar.
 *
 * @param {object} root The bar.
 * @param {string|undefined} text The text in force, undefined for a bar without a search.
 * @param {Function} closeLayers Closes the bar's open layer, the same function for the bar's life.
 * @returns {object} Whether it is open, and what opens and folds it.
 */
export const useSearch = (root: RefObject<HTMLElement | null>, text: string | undefined,
        closeLayers: () => void): SearchInPlace => {
    const button = useRef<HTMLButtonElement | null>(null);
    const input = useRef<HTMLInputElement | null>(null);
    const refocus = useRef(false);
    const [open, setOpen] = useState(false);
    const {afterPress, forget} = usePress('local-groupdist-kit-fold');
    const hassearch = text !== undefined;
    const searching = hassearch && open;

    /**
     * Fold the search because the reader left it. Its chip comes in and the controls beside it move, so under a
     * press it waits for the click.
     *
     * @returns {void}
     */
    const foldSearch = useCallback((): void => afterPress(() => setOpen(false)), [afterPress]);

    /**
     * Open the search, or go back to the open one; a fold that still waits for an earlier press is dropped.
     *
     * @returns {void}
     */
    const openSearch = useCallback((): void => {
        forget();
        closeLayers();
        setOpen(true);
        input.current?.focus();
    }, [forget, closeLayers]);

    /**
     * Close the search at once, its text staying in force, and give the focus back to its button.
     *
     * @returns {void}
     */
    const closeSearch = (): void => {
        forget();
        refocus.current = true;
        setOpen(false);
    };

    /**
     * Close the search at once, the focus left to whoever closes it.
     *
     * @returns {void}
     */
    const dropSearch = (): void => {
        forget();
        setOpen(false);
    };

    useEffect(() => {
        if (refocus.current) {
            refocus.current = false;
            button.current?.focus();
        }
    }, [open]);

    useEffect(() => {
        if (!hassearch) {
            return undefined;
        }
        /**
         * `/` opens the search of the first bar on screen, unless it is being typed.
         *
         * @param {object} event The keyboard event.
         * @returns {void}
         */
        const slash = (event: globalThis.KeyboardEvent): void => {
            if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey || event.defaultPrevented
                    || isTyping() || isElsewhere(root.current) || !isOnScreen(root.current)) {
                return;
            }
            event.preventDefault();
            openSearch();
        };
        document.addEventListener('keydown', slash);

        return () => document.removeEventListener('keydown', slash);
    }, [hassearch, openSearch, root]);

    useEffect(() => {
        if (!searching) {
            return undefined;
        }
        /**
         * A press outside the bar is leaving the search, whether or not it takes the focus.
         *
         * @param {object} event The press.
         * @returns {void}
         */
        const outside = (event: Event): void => {
            if (!root.current?.contains(event.target as Node)) {
                foldSearch();
            }
        };
        document.addEventListener('pointerdown', outside, true);

        return () => document.removeEventListener('pointerdown', outside, true);
    }, [searching, foldSearch, root]);

    /**
     * The focus left the field. An empty one folds; one with text stays while the reader is on the bar, or nowhere
     * on the page (another window).
     *
     * @param {object|null} next What took the focus.
     * @returns {void}
     */
    const leaveSearch = (next: Element | null): void => {
        if (text === '' || (next !== null && !root.current?.contains(next))) {
            foldSearch();
        }
    };

    /**
     * Escape on a control of the bar closes the open search, unless the field took it first.
     *
     * @param {object} event The keyboard event.
     * @returns {void}
     */
    const escape = (event: KeyboardEvent<HTMLElement>): void => {
        if (event.key === 'Escape' && !event.defaultPrevented && searching) {
            event.preventDefault();
            closeSearch();
        }
    };

    return {searching, openSearch, closeSearch, dropSearch, leaveSearch, keepSearch: forget, escape, button, input};
};
