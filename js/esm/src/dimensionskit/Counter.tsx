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
 * A number that counts items: quiet beside what it counts, or loud on Filters.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Counter
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type {ReactElement} from 'react';
import {num} from './str';

type CounterProps = {
    /** Undefined for "not counted", which draws nothing. */
    value?: number,
    /**
     * The round count at the corner of a button. It is hidden at zero, and from assistive technology always: the
     * button's name says it.
     */
    loud?: boolean,
};

/**
 * The count.
 *
 * @param {object} props See CounterProps.
 * @returns {object|null} The count.
 */
export const Counter = ({value, loud = false}: CounterProps): ReactElement | null => {
    if (value === undefined) {
        return null;
    }

    return loud
        ? <span className="local-groupdist-kit-badge" aria-hidden="true" hidden={value === 0}>{num(value)}</span>
        : <small className="local-groupdist-kit-counter">{num(value)}</small>;
};
