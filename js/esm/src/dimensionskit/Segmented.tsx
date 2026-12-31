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
 * A segmented control: one of two to four visible values, each with its count where the surface counts.
 *
 * A radio group with one tab stop. The chosen cell's ground is one thumb that slides to it; until the cells have a
 * size to measure, the chosen cell carries the ground itself.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Segmented
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useCallback, useEffect, useLayoutEffect, useRef, useState} from 'react';
import type {CSSProperties, ReactElement} from 'react';
import {Counter} from './Counter';
import {radioKeys} from './focus';
import {previews} from './preview';
import type {OnPreview, Scope} from './types';

/**
 * Where the thumb goes: over the chosen cell, measured from the start edge the thumb is anchored to.
 *
 * @param {object|null} group The radio group.
 * @returns {object|null} The thumb's style, or null while nothing is laid out or chosen.
 */
const thumbOver = (group: HTMLElement | null): CSSProperties | null => {
    const cell = group?.querySelector<HTMLElement>('[aria-checked="true"]');
    if (!group || !cell || cell.offsetWidth === 0) {
        return null;
    }
    const x = window.getComputedStyle(group).direction === 'rtl'
        ? cell.offsetLeft + cell.offsetWidth - group.clientWidth
        : cell.offsetLeft;

    return {width: cell.offsetWidth, height: cell.offsetHeight, transform: `translate(${x}px, ${cell.offsetTop}px)`};
};

/**
 * The control.
 *
 * @param {object} props The group's name, the value, the cells and the callback (see Scope), and the bar's preview.
 * @returns {object} The radio group.
 */
export const Segmented = ({label, value, cells, onChange, onPreview}: Scope & {onPreview?: OnPreview}): ReactElement => {
    const group = useRef<HTMLDivElement | null>(null);
    const [thumb, setThumb] = useState<CSSProperties | null>(null);
    const shown = cells.filter((cell) => cell.count !== 0 || cell.value === value);
    // With no cell chosen the first one takes the tab stop, or the group would be out of the keyboard's reach.
    const stop = shown.some((cell) => cell.value === value) ? value : shown[0]?.value;

    const measure = useCallback((): void => {
        const next = thumbOver(group.current);
        setThumb((now) => (JSON.stringify(now) === JSON.stringify(next) ? now : next));
    }, []);
    // After every render: a label, a count or the language may have changed a cell's width.
    useLayoutEffect(measure);
    useEffect(() => {
        if (!group.current || typeof ResizeObserver === 'undefined') {
            return undefined;
        }
        const observer = new ResizeObserver(measure);
        observer.observe(group.current);

        return () => observer.disconnect();
    }, [measure]);

    return (
        <div
            // Its own root: a page draws it outside a bar too, where nothing else declares the tokens.
            className={'local-groupdist-kit-root local-groupdist-kit-seg' + (thumb ? ' local-groupdist-kit-seg--thumb' : '')}
            role="radiogroup"
            aria-label={label}
            ref={group}
            onKeyDown={(event) => radioKeys(event, (place) => onChange(shown[place].value))}
        >
            {thumb ? <span className="local-groupdist-kit-seg-thumb" aria-hidden="true" style={thumb} /> : null}
            {shown.map((cell) => (
                <button
                    key={cell.value}
                    type="button"
                    className="local-groupdist-kit-seg-cell"
                    role="radio"
                    aria-checked={cell.value === value}
                    tabIndex={cell.value === stop ? 0 : -1}
                    onClick={() => onChange(cell.value)}
                    {...previews(onPreview, {kind: 'scope', value: cell.value})}
                >
                    <span>{cell.label}</span>{' '}
                    <Counter value={cell.count} />
                </button>
            ))}
        </div>
    );
};
