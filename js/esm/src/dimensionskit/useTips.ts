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
 * The bar's tooltips, put off by Escape until the reader comes to a button again.
 *
 * A tooltip shown by hover or focus must be dismissible without moving either (WCAG 1.4.13), and the Escape that closes
 * a menu gives the focus back to its button, which would raise that button's tooltip. The key is only listened to: it
 * still closes whatever is open.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useTips
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useEffect, useState} from 'react';
import type {PointerEvent} from 'react';

export type Tips = {
    /** Whether Escape has put them off. */
    off: boolean,
    /** For the bar's onPointerOver: the pointer coming onto a button from outside it puts them back. */
    pointed: (event: PointerEvent<HTMLElement>) => void,
};

/**
 * Follow the tooltips of a bar.
 *
 * @returns {object} Whether they are off, and what puts them back.
 */
export const useTips = (): Tips => {
    const [off, setOff] = useState(false);
    useEffect(() => {
        /**
         * Escape puts them off; a Tab brings the reader to another button.
         *
         * @param {object} event The keyboard event.
         * @returns {void}
         */
        const key = (event: KeyboardEvent): void => {
            if (event.key === 'Escape' || event.key === 'Tab') {
                setOff(event.key === 'Escape');
            }
        };
        // Captured, so a handler that stops the key does not hide it.
        document.addEventListener('keydown', key, true);

        return () => document.removeEventListener('keydown', key, true);
    }, []);

    return {
        off,
        /**
         * The pointer moved onto something of the bar; a move inside a button is no coming back.
         *
         * @param {object} event The pointer event.
         * @returns {void}
         */
        pointed: ({target, relatedTarget}) => {
            const host = target instanceof Element ? target.closest('[data-local-groupdist-kit-tip]') : null;
            if (host && !(relatedTarget instanceof Node && host.contains(relatedTarget))) {
                setOff(false);
            }
        },
    };
};
