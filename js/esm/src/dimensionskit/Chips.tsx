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
 * The filters in force, each removed with one press, then "Clear all" from two up.
 *
 * The row stays in the page while it is empty, hidden: a chip that goes leaves the keyboard on the chip that takes
 * its place, or where the row's owner says when none is left.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Chips
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useRef} from 'react';
import type {ReactElement, ReactNode} from 'react';
import {useKeptFocus} from './focus';
import {Icon} from './Icon';
import {fill} from './str';
import type {BarAssets, Chip} from './types';

type ChipsProps = {
    assets: BarAssets,
    chips: Chip[],
    onClearAll: () => void,
    /** After the chips, drawn with no chip too. */
    aside?: ReactNode,
    /** What takes the keyboard when the last chip has gone. */
    fallback?: () => HTMLElement | null,
};

/**
 * The row.
 *
 * @param {object} props See ChipsProps.
 * @returns {object} The row.
 */
export const Chips = ({assets, chips, onClearAll, aside, fallback}: ChipsProps): ReactElement => {
    const row = useRef<HTMLDivElement | null>(null);
    const keepFocus = useKeptFocus();
    /**
     * The chip now at a place, the last one past the end.
     *
     * @param {number} place The place.
     * @returns {object|null} The chip's button.
     */
    const chipAt = (place: number): HTMLElement | null => {
        const left = row.current?.querySelectorAll<HTMLElement>('.local-groupdist-kit-chip') ?? [];

        return left[Math.min(place, left.length - 1)] ?? fallback?.() ?? null;
    };

    return (
        <div
            className="local-groupdist-kit-chips"
            data-region="local-groupdist-kit-chips"
            hidden={chips.length === 0 && !aside}
            ref={row}
        >
            {chips.map((chip, place) => (
                <button
                    key={chip.key}
                    type="button"
                    className="local-groupdist-kit-chip"
                    aria-label={fill(assets.strings.removefilter, chip.text)}
                    onClick={() => {
                        keepFocus(() => chipAt(place));
                        chip.onRemove();
                    }}
                >
                    <span className="local-groupdist-kit-chip-text">{chip.text}</span>
                    <Icon assets={assets} name="remove" />
                </button>
            ))}
            {chips.length > 1 ? (
                <button
                    type="button"
                    className="local-groupdist-kit-clearall"
                    onClick={() => {
                        keepFocus(() => chipAt(0));
                        onClearAll();
                    }}
                >
                    {assets.strings.clearall}
                </button>
            ) : null}
            {aside}
        </div>
    );
};
