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
 * What a control would keep, said while the reader points at it or the keyboard is on it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/preview
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type {PointerEvent} from 'react';
import type {Criterion, OnPreview} from './types';

type PreviewHandlers = {
    onPointerEnter?: (event: PointerEvent<HTMLElement>) => void,
    onPointerLeave?: () => void,
    onFocus?: () => void,
    onBlur?: () => void,
};

/**
 * The handlers that preview a criterion on the control that stands for it.
 *
 * A finger previews nothing: it has no hover, and the browser brackets each tap with an enter and a leave.
 *
 * @param {Function|undefined} onPreview The surface's callback; a surface without one gets no handler.
 * @param {object} criterion What the control would put in force.
 * @returns {object} The control's props.
 */
export const previews = (onPreview: OnPreview | undefined, criterion: Criterion): PreviewHandlers => {
    if (!onPreview) {
        return {};
    }
    /**
     * Preview what the control stands for.
     *
     * @returns {void}
     */
    const light = (): void => onPreview(criterion);
    /**
     * Preview nothing.
     *
     * @returns {void}
     */
    const clear = (): void => onPreview(null);

    return {
        /**
         * The pointer came onto the control.
         *
         * @param {object} event The pointer event.
         * @returns {void}
         */
        onPointerEnter: (event) => {
            if (event.pointerType === 'mouse' || event.pointerType === 'pen') {
                light();
            }
        },
        onPointerLeave: clear,
        onFocus: light,
        onBlur: clear,
    };
};
