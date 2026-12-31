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
 * The filter bar: the scope, the count, a capsule of icon buttons, the search in place, and the chips in force.
 *
 * One layer is open at a time. A layer closes on Escape, which gives the focus back to its button, and on a press or
 * a focus anywhere but in it and on its button. Several bars may share a page, drawn by this module or by another
 * copy of it, so they agree through the document alone: `/` belongs to the first bar on screen that takes it.
 *
 * At the narrow step (a container under 576 px, or one the line does not fit) the scope goes to a line of its own, the
 * menus hang from the controls' end and the open search takes the line. The panel is a sheet on a narrow screen alone:
 * in a side column of a wide one it hangs under the controls, as wide as the column.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/FilterBar
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useCallback, useEffect, useLayoutEffect, useRef, useState} from 'react';
import type {ReactElement, RefObject} from 'react';
import {createPortal} from 'react-dom';
import {Capsule} from './Capsule';
import {Chips} from './Chips';
import {FilterPanel, withFacet} from './FilterPanel';
import {SearchField} from './SearchField';
import {Segmented} from './Segmented';
import {fill, fillObject, num} from './str';
import type {BarAssets, BarCount, Chip, FilterBarProps, SurfaceWords} from './types';
import {useLayer} from './useLayer';
import type {LayerName} from './useLayer';
import {useSearch} from './useSearch';
import {useTips} from './useTips';

/** The width, in px, under which the bar is at its narrow step: its container's. Under it, a screen's is a phone's. */
const NARROW = 576;

/** The gap on either side of the spacer between the scope and the controls, in px. */
const GAPS = 16;

/**
 * What the scope and the controls take side by side; the open search is left out, or opening it would fold the bar.
 *
 * @param {object} bar The bar, drawn at its full step.
 * @returns {number} The width, in px; 0 for a bar without a scope, whose controls are its one part.
 */
const lineWidth = (bar: HTMLElement): number => {
    const parts = Array.from(bar.children)
        .filter((part) => part.matches('.local-groupdist-kit-seg, .local-groupdist-kit-bar-controls'));

    return parts.length < 2 ? 0 : parts.reduce((sum, part) => sum + part.getBoundingClientRect().width, GAPS);
};

/**
 * Whether the bar is at its narrow step, followed as its container changes: under the step's width, or where the scope
 * and the controls do not fit on one line. The widest line drawn so far decides, so a count that changes never unfolds it.
 *
 * @param {object} root The bar.
 * @param {boolean|undefined} given The answer of a view that measures for itself.
 * @returns {boolean} True at the narrow step.
 */
const useNarrow = (root: RefObject<HTMLElement | null>, given: boolean | undefined): boolean => {
    const [narrow, setNarrow] = useState(false);
    const needed = useRef(NARROW);
    // After every render: a label, a cell or a count may have changed what the line takes.
    useLayoutEffect(() => {
        const bar = root.current;
        if (given === undefined && bar && !narrow && !bar.matches('.local-groupdist-kit-bar--searching')) {
            needed.current = Math.max(needed.current, lineWidth(bar));
            const {width} = bar.getBoundingClientRect();
            setNarrow(width > 0 && width < needed.current);
        }
    });
    useLayoutEffect(() => {
        const bar = root.current;
        if (given !== undefined || !bar) {
            return undefined;
        }
        /**
         * Measure; a bar that is not laid out keeps its step.
         *
         * @returns {void}
         */
        const measure = (): void => {
            const width = bar.getBoundingClientRect().width;
            if (width > 0) {
                setNarrow(width < needed.current);
            }
        };
        measure();
        if (typeof ResizeObserver === 'undefined') {
            return undefined;
        }
        const observer = new ResizeObserver(measure);
        observer.observe(bar);

        return () => observer.disconnect();
    }, [root, given]);

    return given ?? narrow;
};

/**
 * Whether the screen itself is narrow, followed as it changes.
 *
 * @returns {boolean} True under the narrow step's width.
 */
const useNarrowScreen = (): boolean => {
    const [narrow, setNarrow] = useState(() => window.innerWidth < NARROW);
    useEffect(() => {
        /**
         * Measure.
         *
         * @returns {void}
         */
        const measure = (): void => setNarrow(window.innerWidth < NARROW);
        window.addEventListener('resize', measure);

        return () => window.removeEventListener('resize', measure);
    }, []);

    return narrow;
};

/**
 * Where the sheet is drawn. It leaves the bar, so no ancestor clips it or draws over it: for the dialogue the bar is in,
 * or for the page.
 *
 * The bar's place is known once it is in the page and not while it is first drawn, so the sheet comes in the render that
 * follows at once, before anything is painted: a sheet under the page's body would be behind a native dialogue.
 *
 * @param {object} root The bar.
 * @param {boolean} sheet Whether the panel is a sheet now.
 * @returns {object|null} The element, null until it is known and while there is no sheet.
 */
const useSheetHost = (root: RefObject<HTMLElement | null>, sheet: boolean): Element | null => {
    const [host, setHost] = useState<Element | null>(null);
    useLayoutEffect(() => {
        setHost(sheet ? root.current?.closest('.modal, dialog') ?? document.body : null);
    }, [root, sheet]);

    return host;
};

/**
 * The count: "{n} {things}" or the surface's sentence, and at the narrow step the bare number, the sentence staying
 * for assistive technology.
 *
 * @param {object} props The assets, the count, the surface's nouns and the step.
 * @returns {object} The count, empty while there is none.
 */
const Count = ({assets, count, words, narrow}: {assets: BarAssets, count: BarCount, words: SurfaceWords,
        narrow: boolean}): ReactElement => {
    const {total, text, spoken, silent} = count;
    const things = total === 1 && words.thingsOne ? words.thingsOne : words.things;
    const sentence = text ?? (total === null ? '' : fillObject(assets.strings.count, {count: num(total), things}));
    const drawn = narrow && text === undefined && total !== null ? num(total) : sentence;
    const heard = spoken ?? sentence;

    return (
        <span
            className="local-groupdist-kit-bar-count"
            data-region="local-groupdist-kit-total"
            aria-live={silent ? undefined : 'polite'}
        >
            {drawn === heard ? drawn : (
                <>
                    <span aria-hidden="true">{drawn}</span>
                    <span className="visually-hidden">{heard}</span>
                </>
            )}
        </span>
    );
};

/**
 * The filters in force: a chip per value of each facet, then the surface's own.
 *
 * @param {object} props The bar's props.
 * @returns {Array} The chips.
 */
const filterChips = ({assets, facets = [], values, onFacets, extraChips = []}: FilterBarProps): Chip[] => [
    ...facets.flatMap((facet) => (values[facet.key] ?? []).map((value) => ({
        // JSON, so a key and a value never run together into another pair's.
        key: JSON.stringify([facet.key, value]),
        text: fillObject(assets.strings.facetchip, {
            facet: facet.label,
            value: facet.options.find((option) => option.value === value)?.label ?? value,
        }),
        /**
         * Release this value and keep the others.
         *
         * @returns {void}
         */
        onRemove: () => onFacets(withFacet(values, facet.key, values[facet.key].filter((entry) => entry !== value))),
    }))),
    ...extraChips.map((chip) => ({...chip, key: `extra-${chip.key}`})),
];

/**
 * The star's chip, while it is pressed. It is no filter of the panel's, so Filters does not count it.
 *
 * @param {object} props The bar's props.
 * @returns {Array} The chip, or none.
 */
const favouriteChips = ({assets, favourites}: FilterBarProps): Chip[] => (
    favourites?.pressed ? [{key: 'favourites', text: assets.strings.favourites, onRemove: favourites.onToggle}] : []
);

/**
 * The search's chip, for a text in force: one long enough to search.
 *
 * @param {object} props The bar's props.
 * @returns {Array} The chip, or none.
 */
const searchChips = ({assets, search}: FilterBarProps): Chip[] => {
    const text = search?.value.trim() ?? '';

    return search && text !== '' && text.length >= search.min
        ? [{
            key: 'search',
            text: fill(assets.strings.searchchip, text),
            /**
             * Empty the search.
             *
             * @returns {void}
             */
            onRemove: () => search.onChange(''),
        }]
        : [];
};

/**
 * The layers that can be open now: those whose button is drawn and not held.
 *
 * @param {object} props The bar's props.
 * @param {boolean} haspanel Whether the bar has a panel.
 * @returns {object} True for each one that can.
 */
const offeredLayers = ({organise, columns, view, downloads = [], downloadsHeld}: FilterBarProps,
        haspanel: boolean): Record<LayerName, boolean> => ({
    filters: haspanel,
    organise: Boolean(organise),
    columns: Boolean(columns),
    view: Boolean(view),
    download: downloads.length > 0 && !downloadsHeld,
});

/**
 * The bar.
 *
 * @param {object} props See FilterBarProps.
 * @returns {object} The bar.
 */
export const FilterBar = (props: FilterBarProps): ReactElement => {
    const {id, assets, count, onFacets, onPanel, onPreview, scope, favourites, facets = [], search} = props;
    const root = useRef<HTMLDivElement | null>(null);
    const filters = useRef<HTMLButtonElement | null>(null);
    const narrow = useNarrow(root, props.narrow);
    const narrowscreen = useNarrowScreen();
    const haspanel = facets.length > 0 || Boolean(props.panelNote);
    const {layer, setLayer, closeLayer, restored} = useLayer(
        id,
        root,
        offeredLayers(props, haspanel),
        props.panelOpen && haspanel ? 'filters' : null,
    );
    const panelopen = layer === 'filters';
    const tips = useTips();
    const {searching, openSearch, closeSearch, dropSearch, leaveSearch, keepSearch, escape, button, input} = useSearch(
        root,
        search?.value,
        useCallback(() => setLayer(null), [setLayer]),
    );

    const toldpanel = useRef(panelopen);
    useEffect(() => {
        if (toldpanel.current !== panelopen) {
            toldpanel.current = panelopen;
            onPanel?.(panelopen);
        }
    }, [panelopen, onPanel]);

    const inforce = filterChips(props);
    // The open field says its own text; a chip beside it would say it twice.
    const chips = [...favouriteChips(props), ...inforce, ...(searching ? [] : searchChips(props))];
    const sheet = narrow && narrowscreen && panelopen;
    const sheethost = useSheetHost(root, sheet);
    const panel = haspanel ? (
        <FilterPanel
            assets={assets}
            id={`${id}-filters`}
            open={panelopen}
            sheet={sheet}
            restored={restored}
            facets={facets}
            values={props.values}
            total={count.total}
            note={props.panelNote}
            onChange={onFacets}
            onClear={() => (props.onClearFilters ? props.onClearFilters() : onFacets({}))}
            onShow={closeLayer}
            onPreview={onPreview}
        />
    ) : null;

    return (
        <div
            className={'local-groupdist-kit-bar' + (narrow ? ' local-groupdist-kit-bar--narrow' : '')
                + (searching ? ' local-groupdist-kit-bar--searching' : '')
                + (tips.off ? ' local-groupdist-kit-bar--quiet' : '')}
            id={id}
            data-region="local-groupdist-kit-bar"
            role="group"
            aria-label={props.label}
            ref={root}
            onKeyDown={layer === null ? escape : undefined}
            onPointerOver={tips.pointed}
        >
            {scope ? <Segmented {...scope} onPreview={onPreview} /> : null}
            <span className="local-groupdist-kit-bar-spacer" />
            <div className="local-groupdist-kit-bar-controls">
                <div className="local-groupdist-kit-bar-cluster">
                    <Count assets={assets} count={count} words={props.words} narrow={narrow} />
                    <Capsule
                        id={id}
                        assets={assets}
                        favourites={favourites}
                        organise={props.organise}
                        columns={props.columns}
                        view={props.view}
                        downloads={props.downloads ?? []}
                        downloadsHeld={props.downloadsHeld ?? false}
                        inforce={haspanel ? inforce.length : null}
                        filters={filters}
                        onPreview={onPreview}
                        layer={layer}
                        setLayer={setLayer}
                        closeLayer={closeLayer}
                    />
                </div>
                {search ? (
                    <div className="local-groupdist-kit-capsule local-groupdist-kit-search">
                        <SearchField
                            assets={assets}
                            id={`${id}-suggestions`}
                            search={search}
                            open={searching}
                            narrow={narrow}
                            onOpen={openSearch}
                            onEscape={closeSearch}
                            onClose={dropSearch}
                            onLeave={leaveSearch}
                            onReturn={keepSearch}
                            onPreview={onPreview}
                            button={button}
                            input={input}
                        />
                    </div>
                ) : null}
                {sheet ? sheethost && createPortal(panel, sheethost) : panel}
            </div>
            <Chips
                assets={assets}
                chips={chips}
                onClearAll={props.onClearAll}
                aside={props.aside}
                fallback={() => button.current ?? input.current ?? filters.current}
            />
        </div>
    );
};
