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
 * The room an open layer has: from its own top edge down to the window's end.
 *
 * A bar low on the page leaves less than the layer's largest height under it, and the layer's foot fell under the
 * window's edge. Its height follows the room as the page scrolls and the window changes, down to a floor under which
 * the page scrolls instead.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useRoom
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useLayoutEffect} from 'react';
import type {RefObject} from 'react';

/** The custom property the stylesheet reads the layer's largest height from. */
const ROOM = '--local-groupdist-kit-room';

/** The most of the window's height a layer takes; the stylesheet says the same where this has not run. */
const SHARE = 0.7;

/** What stays between the layer and the window's end, in px. */
const MARGIN = 8;

/** The least a layer is cut to, in px; a window too low for it gives its share. */
const FLOOR = 256;

/**
 * Keep an open layer inside the window.
 *
 * @param {object} layer The layer.
 * @param {boolean} open Whether it is open where it hangs; a sheet is not.
 * @returns {void}
 */
export const useRoom = (layer: RefObject<HTMLElement | null>, open: boolean): void => {
    useLayoutEffect(() => {
        const element = layer.current;
        if (!open || !element) {
            return undefined;
        }
        /**
         * Measure the room as it is now.
         *
         * @returns {void}
         */
        const fit = (): void => {
            const under = window.innerHeight - element.getBoundingClientRect().top - MARGIN;
            element.style.setProperty(ROOM, `${Math.min(window.innerHeight * SHARE, Math.max(under, FLOOR))}px`);
        };
        fit();
        window.addEventListener('resize', fit);
        // Captured: the page may scroll in an element of its own, and a scroll does not bubble.
        window.addEventListener('scroll', fit, true);

        return () => {
            window.removeEventListener('resize', fit);
            window.removeEventListener('scroll', fit, true);
            element.style.removeProperty(ROOM);
        };
    }, [layer, open]);
};
