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
 * The bar's capsule of icon buttons: the favourites star, Filters, then Organise, Columns, View and Download, each menu
 * under its own button.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Capsule
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type {ReactElement, ReactNode, Ref} from 'react';
import {columnActions, columnGroups, linkItems, organiseSections, viewChoices, viewSections} from './barMenus';
import {IconButton} from './IconButton';
import {ChoiceMenu, Menu} from './Menu';
import {fill, num} from './str';
import type {FilterBarProps} from './types';
import type {LayerName, OpenLayer} from './useLayer';

type CapsuleProps = Pick<FilterBarProps, 'id' | 'assets' | 'favourites' | 'organise' | 'columns' | 'view'
    | 'onPreview'> & Pick<OpenLayer, 'layer' | 'setLayer' | 'closeLayer'> & {
    downloads: NonNullable<FilterBarProps['downloads']>,
    downloadsHeld: boolean,
    /** The number of filters in force; null for a bar without a panel, which has no Filters. */
    inforce: number | null,
    filters: Ref<HTMLButtonElement>,
};

/**
 * The capsule.
 *
 * @param {object} props See CapsuleProps.
 * @returns {object|null} The capsule, or nothing for a bar with none of its buttons.
 */
export const Capsule = ({id, assets, favourites, organise, columns, view, downloads, downloadsHeld, inforce, filters, onPreview,
        layer, setLayer, closeLayer}: CapsuleProps): ReactElement | null => {
    const {strings} = assets;
    const hasdownloads = downloads.length > 0 || downloadsHeld;
    if (inforce === null && !hasdownloads && ![favourites, organise, columns, view].some(Boolean)) {
        return null;
    }

    /**
     * A button of the capsule that opens a layer, and the layer.
     *
     * @param {string} name The layer.
     * @param {object} button The button's icon and name, its count, and whether it is held.
     * @param {object} drawn The layer, for a menu, which hangs under its button.
     * @returns {object} The two.
     */
    const opener = (name: LayerName, button: {icon: string, label: string, badge?: number, held?: boolean},
            drawn?: ReactNode): ReactElement => {
        const ismenu = drawn !== undefined;

        return (
            <span className="local-groupdist-kit-anchor">
                <IconButton
                    assets={assets}
                    {...button}
                    chevron={ismenu}
                    popup={ismenu ? 'menu' : 'dialog'}
                    expanded={layer === name && !button.held}
                    controls={`${id}-${name}`}
                    onClick={() => setLayer(layer === name ? null : name)}
                    onKeyDown={(event) => {
                        if (ismenu && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
                            event.preventDefault();
                            setLayer(name);
                        }
                    }}
                    ref={name === 'filters' ? filters : undefined}
                />
                {drawn}
            </span>
        );
    };
    /**
     * What a menu needs beside its items.
     *
     * @param {string} name The menu.
     * @param {string} label Its name.
     * @returns {object} The props.
     */
    const menu = (name: LayerName, label: string) => ({assets, id: `${id}-${name}`, label, open: layer === name});

    const views = view ? viewChoices(assets, view) : [];

    return (
        <div className="local-groupdist-kit-capsule">
            {favourites ? (
                <IconButton
                    assets={assets}
                    icon={favourites.pressed ? 'staron' : 'star'}
                    label={favourites.count === undefined
                        ? strings.favourites
                        : fill(strings.favouritescount, num(favourites.count))}
                    tip={strings.favourites}
                    pressed={favourites.pressed}
                    preview={{criterion: {kind: 'favourites'}, onPreview}}
                    onClick={favourites.onToggle}
                />
            ) : null}
            {inforce === null ? null : opener('filters', {
                icon: 'filter',
                label: inforce > 0 ? fill(strings.filtersinforce, num(inforce)) : strings.filters,
                badge: inforce,
            })}
            {organise ? opener('organise', {icon: 'organise', label: strings.organise}, (
                <Menu {...menu('organise', strings.organise)} sections={organiseSections(assets, organise)} onClose={closeLayer} />
            )) : null}
            {columns ? opener('columns', {icon: 'columns', label: strings.columns}, (
                <ChoiceMenu
                    {...menu('columns', strings.columns)}
                    groups={columnGroups(assets, columns)}
                    actions={columnActions(assets, columns)}
                />
            )) : null}
            {view ? opener('view', {
                icon: (views.find((choice) => choice.value === view.value) ?? views[0])?.icon ?? 'list',
                label: strings.view,
            }, (
                <Menu {...menu('view', strings.view)} sections={viewSections(assets, view)} onClose={closeLayer} />
            )) : null}
            {hasdownloads ? opener('download', {icon: 'download', label: strings.download, held: downloadsHeld}, (
                <Menu
                    {...menu('download', strings.download)}
                    open={layer === 'download' && !downloadsHeld}
                    sections={[{items: linkItems(downloads, 'download')}]}
                    onClose={closeLayer}
                />
            )) : null}
        </div>
    );
};
