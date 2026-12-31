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
 * An icon of the assets, always decorative: the control it is in has the name.
 *
 * The only place that writes HTML. It takes a key of the assets' icons and no markup, so nothing but what PHP's
 * renderer wrote there can reach it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Icon
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useMemo} from 'react';
import type {ReactElement} from 'react';
import type {BarAssets} from './types';

type IconProps = {
    assets: BarAssets,
    /** A key of the assets' icons; one they do not have draws nothing. */
    name: string,
    className?: string,
};

/**
 * The icon.
 *
 * @param {object} props See IconProps.
 * @returns {object|null} The icon.
 */
export const Icon = ({assets, name, className = ''}: IconProps): ReactElement | null => {
    const html = Object.hasOwn(assets.icons, name) ? assets.icons[name] : null;
    // React writes the HTML again for every new object, the same text included. That replaces the glyph under a
    // pointer, and a click whose glyph left the page between the press and the release reaches no handler.
    const markup = useMemo(() => ({__html: html ?? ''}), [html]);

    return html === null ? null : (
        <span
            className={`local-groupdist-kit-icon ${className}`.trim()}
            aria-hidden="true"
            dangerouslySetInnerHTML={markup}
        />
    );
};
