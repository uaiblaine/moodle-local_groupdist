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
 * A control with an icon and no visible word: its accessible name, and the tooltip that repeats it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/IconButton
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type {KeyboardEventHandler, MouseEventHandler, ReactElement, Ref} from 'react';
import {Counter} from './Counter';
import {Icon} from './Icon';
import {previews} from './preview';
import type {BarAssets, Criterion, OnPreview} from './types';

export type IconButtonProps = {
    assets: BarAssets,
    /** A key of the assets' icons. */
    icon: string,
    /** The accessible name. */
    label: string,
    /** The tooltip, where it says something else (what a press on a toggle does next); the name when absent. */
    tip?: string,
    /** Whether a chevron follows the icon: the button opens a menu. */
    chevron?: boolean,
    /** The loud count at the corner; the name says it too. */
    badge?: number,
    /** A toggle's state. */
    pressed?: boolean,
    /** What the button opens, whether it is open, and the id of that layer. */
    popup?: 'menu' | 'dialog',
    expanded?: boolean,
    controls?: string,
    /** It has nothing to do for now: it keeps its place, its name and the tab stop, and a press does nothing. */
    held?: boolean,
    /** What the button would put in force, and who is told while it is pointed at. */
    preview?: {criterion: Criterion, onPreview?: OnPreview},
    onClick: MouseEventHandler<HTMLButtonElement>,
    onKeyDown?: KeyboardEventHandler<HTMLButtonElement>,
    ref?: Ref<HTMLButtonElement>,
};

/**
 * The button.
 *
 * @param {object} props See IconButtonProps.
 * @returns {object} The button.
 */
export const IconButton = ({assets, icon, label, tip, chevron = false, badge, pressed, popup, expanded, controls,
        held = false, preview, onClick, onKeyDown, ref}: IconButtonProps): ReactElement => (
    <button
        type="button"
        className="local-groupdist-kit-iconbtn"
        aria-label={label}
        data-local-groupdist-kit-tip={tip ?? label}
        aria-pressed={pressed}
        aria-haspopup={popup}
        aria-expanded={expanded}
        aria-controls={controls}
        aria-disabled={held || undefined}
        ref={ref}
        onClick={held ? undefined : onClick}
        onKeyDown={held ? undefined : onKeyDown}
        {...(preview ? previews(preview.onPreview, preview.criterion) : {})}
    >
        <Icon assets={assets} name={icon} />
        {chevron ? <Icon assets={assets} name="chevron" className="local-groupdist-kit-chevron" /> : null}
        <Counter value={badge} loud />
    </button>
);
