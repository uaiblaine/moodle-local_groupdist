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
 * The bar on a page that is not React: an island over an element the page's template drew.
 *
 * The element carries the bar's data, everything in the props but the functions, as JSON in
 * data-local-groupdist-kit-props. The page keeps what is in force: a callback changes it there, and the page hands the
 * bar the data that changed with update(). The bar never reads the page, and the page never reaches into the bar.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/mount
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {createRoot} from 'react-dom/client';
import {FilterBar} from './FilterBar';
import type {
    Columns, FacetValues, Favourites, FilterBarProps, OnPreview, OrganiseGroup, Scope, Search, Suggestions, View,
} from './types';

/** The attribute that carries the data. */
const ATTRIBUTE = 'data-local-groupdist-kit-props';

/** The bar's props without a function in them: what JSON can carry. A slot given as null is not drawn. */
export type BarData = Pick<FilterBarProps, 'id' | 'label' | 'assets' | 'words' | 'count' | 'facets' | 'values' | 'downloads'
    | 'downloadsHeld' | 'narrow' | 'panelOpen'> & {
    scope?: Omit<Scope, 'onChange'> | null,
    favourites?: Omit<Favourites, 'onToggle'> | null,
    organise?: {group?: Omit<OrganiseGroup, 'onChange'>, sort?: Omit<OrganiseGroup, 'onChange'>} | null,
    columns?: Pick<Columns, 'catalogue' | 'shown' | 'sets' | 'isDefault' | 'hasWidths' | 'limit'> | null,
    view?: Omit<View, 'onChange'> | null,
    search?: Omit<Search, 'onChange' | 'suggestions'> & {
        suggestions?: Omit<Suggestions, 'onFilter' | 'onItem'>,
    } | null,
    extraChips?: {key: string, text: string}[],
};

/** What the page does with each press. One that belongs to a slot the page leaves out may be absent. */
export type BarCallbacks = {
    onFacets: (next: FacetValues) => void,
    onClearAll: () => void,
    onClearFilters?: () => void,
    onScope?: (value: string) => void,
    onFavourites?: () => void,
    onGroup?: (value: string) => void,
    onSort?: (value: string) => void,
    onColumns?: (shown: string[]) => void,
    onColumnSet?: (name: string) => void,
    onDefaultColumns?: () => void,
    onResetWidths?: () => void,
    onView?: (value: string) => void,
    onSearch?: (value: string) => void,
    onSuggestedFilter?: (key: string) => void,
    onSuggestedItem?: (key: string) => void,
    onRemoveChip?: (key: string) => void,
    onPreview?: OnPreview,
    onPanel?: (open: boolean) => void,
};

export type BarHandle = {
    /** Draw the bar again with the data that changed; what is not named stays. */
    update: (changed: Partial<BarData>) => void,
    unmount: () => void,
};

/**
 * The props of a bar, from its data and the page's callbacks.
 *
 * @param {object} data The data.
 * @param {object} callbacks The callbacks.
 * @returns {object} The props.
 */
const toProps = ({scope, favourites, organise, columns, view, search, extraChips, ...data}: BarData,
        callbacks: BarCallbacks): FilterBarProps => ({
    ...data,
    onFacets: callbacks.onFacets,
    onClearAll: callbacks.onClearAll,
    onClearFilters: callbacks.onClearFilters,
    onPreview: callbacks.onPreview,
    onPanel: callbacks.onPanel,
    scope: scope ? {
        ...scope,
        /**
         * Hand over the scope chosen.
         *
         * @param {string} value The scope.
         * @returns {void}
         */
        onChange: (value) => callbacks.onScope?.(value),
    } : undefined,
    favourites: favourites ? {
        ...favourites,
        /**
         * Say the star was pressed.
         *
         * @returns {void}
         */
        onToggle: () => callbacks.onFavourites?.(),
    } : undefined,
    organise: organise ? {
        group: organise.group && {
            ...organise.group,
            /**
             * Hand over how the list is grouped.
             *
             * @param {string} value The choice.
             * @returns {void}
             */
            onChange: (value) => callbacks.onGroup?.(value),
        },
        sort: organise.sort && {
            ...organise.sort,
            /**
             * Hand over the order.
             *
             * @param {string} value The choice.
             * @returns {void}
             */
            onChange: (value) => callbacks.onSort?.(value),
        },
    } : undefined,
    columns: columns ? {
        ...columns,
        /**
         * Hand over the columns shown.
         *
         * @param {string[]} shown The columns.
         * @returns {void}
         */
        onChange: (shown) => callbacks.onColumns?.(shown),
        onSet: callbacks.onColumnSet,
        /**
         * Ask for the default columns.
         *
         * @returns {void}
         */
        onDefault: () => callbacks.onDefaultColumns?.(),
        onResetWidths: callbacks.onResetWidths,
    } : undefined,
    view: view ? {
        ...view,
        /**
         * Hand over the view chosen.
         *
         * @param {string} value The view.
         * @returns {void}
         */
        onChange: (value) => callbacks.onView?.(value),
    } : undefined,
    search: search ? {
        ...search,
        /**
         * Hand over the text as it is typed.
         *
         * @param {string} value The text.
         * @returns {void}
         */
        onChange: (value) => callbacks.onSearch?.(value),
        suggestions: search.suggestions ? {
            ...search.suggestions,
            /**
             * Hand over the filter chosen.
             *
             * @param {string} key The filter.
             * @returns {void}
             */
            onFilter: (key) => callbacks.onSuggestedFilter?.(key),
            /**
             * Hand over the item chosen.
             *
             * @param {string} key The item.
             * @returns {void}
             */
            onItem: (key) => callbacks.onSuggestedItem?.(key),
        } : undefined,
    } : undefined,
    extraChips: extraChips?.map((chip) => ({
        ...chip,
        /**
         * Name the chip released.
         *
         * @returns {void}
         */
        onRemove: () => callbacks.onRemoveChip?.(chip.key),
    })),
});

/**
 * The data an element carries. An element without it is a fault of the page's template, which no reader can act on, so
 * it is an error the page's own script hears, and the element keeps what the template drew.
 *
 * @param {object} element The element.
 * @returns {object} The data.
 * @throws {Error} Naming the attribute, where it is missing or holds no object.
 */
const readData = (element: HTMLElement): BarData => {
    let data: unknown = null;
    let cause: unknown;
    try {
        data = JSON.parse(element.getAttribute(ATTRIBUTE) ?? '');
    } catch (error) {
        cause = error;
    }
    if (data === null || typeof data !== 'object' || Array.isArray(data)) {
        throw new Error(`The filter bar cannot be drawn: ${ATTRIBUTE} does not hold its data.`, {cause});
    }

    return data as BarData;
};

/**
 * Draw a bar in place of an element's content.
 *
 * @param {object} element The element, with the data in its attribute.
 * @param {object} callbacks What the page does with each press.
 * @returns {object} The handle that redraws the bar and takes it away.
 * @throws {Error} Where the element does not carry the data.
 */
export const mount = (element: HTMLElement, callbacks: BarCallbacks): BarHandle => {
    let data = readData(element);
    const root = createRoot(element);
    /**
     * Draw the bar with the data as it is now.
     *
     * @returns {void}
     */
    const draw = (): void => root.render(<FilterBar {...toProps(data, callbacks)} />);
    draw();

    return {
        /**
         * Draw the bar again with the data that changed.
         *
         * @param {object} changed What changed.
         * @returns {void}
         */
        update: (changed) => {
            data = {...data, ...changed};
            draw();
        },
        /**
         * Take the bar away.
         *
         * @returns {void}
         */
        unmount: () => root.unmount(),
    };
};
