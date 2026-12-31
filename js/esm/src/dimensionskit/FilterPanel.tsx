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
 * The filter panel: a group per facet, and a foot that clears or closes. Each press applies at once.
 *
 * A facet of up to eight options draws them: a radio group led by "Any" for one value, pressed toggles for several.
 * A longer one is a searched list of at most fifty rows, the chosen ones on top. An option that would list nothing
 * is left out unless it is chosen, and so is a facet with no option to draw; where that leaves no facet, the panel says
 * that no option matches.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/FilterPanel
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useEffect, useId, useRef, useState} from 'react';
import type {ReactElement, ReactNode} from 'react';
import {Counter} from './Counter';
import {radioKeys, useKeptFocus} from './focus';
import {Icon} from './Icon';
import {previews} from './preview';
import {fill, num, normalise} from './str';
import type {BarAssets, Facet, FacetOption, FacetValues, OnPreview} from './types';
import {useRoom} from './useRoom';

/** A facet with more options than this is searched. */
const FEW = 8;

/** The most rows a searched list draws beside the chosen ones. */
const CAP = 50;

type FilterPanelProps = {
    assets: BarAssets,
    /** The id the Filters button's aria-controls names. */
    id: string,
    open: boolean,
    /** Whether it is a sheet from the bottom of the screen, not a popover under the bar. */
    sheet?: boolean,
    /** Whether it is open as the reader left it, and leaves the focus where it is. */
    restored?: boolean,
    facets: Facet[],
    values: FacetValues,
    /** The number "Show" states; null for none. */
    total: number | null,
    note?: ReactNode,
    onChange: (next: FacetValues) => void,
    onClear: () => void,
    onShow: () => void,
    onPreview?: OnPreview,
};

/**
 * The values in force after one facet changed; a facet left with none has no key.
 *
 * @param {object} values The values in force.
 * @param {string} key The facet.
 * @param {string[]} chosen Its values now.
 * @returns {object} The values.
 */
export const withFacet = (values: FacetValues, key: string, chosen: string[]): FacetValues => {
    const next = {...values, [key]: chosen};
    if (chosen.length === 0) {
        delete next[key];
    }

    return next;
};

/**
 * The options of a facet to draw: those that would list something, and the chosen ones.
 *
 * @param {object} facet The facet.
 * @param {string[]} chosen Its values in force.
 * @returns {Array} The options.
 */
const optionsOf = (facet: Facet, chosen: string[]): FacetOption[] =>
    facet.options.filter((option) => option.count !== 0 || chosen.includes(option.value));

type GroupProps = {
    assets: BarAssets,
    facet: Facet,
    /** The options to draw. */
    shown: FacetOption[],
    chosen: string[],
    headid: string,
    onChoose: (chosen: string[]) => void,
    onPreview?: OnPreview,
};

/**
 * What a facet holds after a press on an option that can be released by a second press.
 *
 * @param {object} facet The facet.
 * @param {string[]} chosen Its values now.
 * @param {string} value The option.
 * @returns {string[]} Its values after the press.
 */
const toggled = (facet: Facet, chosen: string[], value: string): string[] => {
    if (chosen.includes(value)) {
        return chosen.filter((entry) => entry !== value);
    }

    return facet.kind === 'single' ? [value] : [...chosen, value];
};

/**
 * A facet of many options: a search, a select of its groupings where it has more than one, and the list.
 *
 * @param {object} props See GroupProps.
 * @returns {object} The fields and the list.
 */
const SearchedList = ({assets, facet, shown, chosen, headid, onChoose, onPreview}: GroupProps): ReactElement => {
    const {strings} = assets;
    const [query, setQuery] = useState('');
    const [grouping, setGrouping] = useState('');
    const find = useRef<HTMLInputElement | null>(null);
    const keepFocus = useKeptFocus();

    const groupings = (facet.groupings ?? []).length > 1 ? facet.groupings ?? [] : [];
    const inside = groupings.find((entry) => entry.id === grouping)?.options ?? null;
    const sought = normalise(query);
    const pinned = shown.filter((option) => chosen.includes(option.value));
    const rest = shown.filter((option) => !chosen.includes(option.value)
        && normalise(option.label).includes(sought)
        && (inside === null || inside.includes(option.value)));
    const label = fill(facet.find?.label ?? strings.searchoptions, num(facet.total ?? facet.options.length));

    return (
        <>
            <div className="local-groupdist-kit-fpanel-find">
                <input
                    ref={find}
                    type="search"
                    className="form-control form-control-sm"
                    placeholder={label}
                    aria-label={label}
                    autoComplete="off"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                />
                {groupings.length > 0 ? (
                    <select
                        className="form-select form-select-sm"
                        aria-label={strings.grouping}
                        value={grouping}
                        onChange={(event) => setGrouping(event.target.value)}
                    >
                        <option value="">{strings.allgroupings}</option>
                        {groupings.map((entry) => <option key={entry.id} value={entry.id}>{entry.name}</option>)}
                    </select>
                ) : null}
            </div>
            <div className="local-groupdist-kit-fpanel-list" role="group" aria-labelledby={headid}>
                {[...pinned, ...rest.slice(0, CAP)].map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        className="local-groupdist-kit-fpanel-row"
                        aria-pressed={chosen.includes(option.value)}
                        onClick={() => {
                            // React keeps the focus on a row that moves; one released under a search it does not
                            // match leaves the list.
                            keepFocus(() => find.current);
                            onChoose(toggled(facet, chosen, option.value));
                        }}
                        {...previews(onPreview, {kind: 'facet', facet: facet.key, value: option.value})}
                    >
                        <span className="local-groupdist-kit-box" aria-hidden="true"><Icon assets={assets} name="tick" /></span>
                        <span className="local-groupdist-kit-fpanel-label">{option.label}</span>{' '}
                        <Counter value={option.count} />
                    </button>
                ))}
                {rest.length > CAP ? (
                    <p className="local-groupdist-kit-note">
                        {fill(groupings.length > 0 ? strings.moregrouping : strings.more, num(rest.length - CAP))}
                    </p>
                ) : null}
                {pinned.length + rest.length === 0
                    ? <p className="local-groupdist-kit-note">{facet.find?.nomatch ?? strings.nomatch}</p>
                    : null}
            </div>
        </>
    );
};

/**
 * A facet of few options, all drawn.
 *
 * @param {object} props See GroupProps.
 * @returns {object} The options.
 */
const Options = ({assets, facet, shown, chosen, headid, onChoose, onPreview}: GroupProps): ReactElement => {
    const single = facet.kind === 'single';
    const options: FacetOption[] = single ? [{value: '', label: assets.strings.any}, ...shown] : shown;
    const current = chosen[0] ?? '';
    // A value in force that the server left out of the options has no radio: "Any" takes the tab stop, unchecked.
    const stop = shown.some((option) => option.value === current) ? current : '';
    /**
     * Press an option: the one choice of a radio group, or a toggle.
     *
     * @param {string} value The option, '' for "Any".
     * @returns {void}
     */
    const press = (value: string): void => {
        if (single) {
            onChoose(value === '' ? [] : [value]);
        } else {
            onChoose(toggled(facet, chosen, value));
        }
    };

    return (
        <div
            className="local-groupdist-kit-fpanel-opts"
            role={single ? 'radiogroup' : 'group'}
            aria-labelledby={headid}
            onKeyDown={single ? (event) => radioKeys(event, (place) => press(options[place].value)) : undefined}
        >
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    className="local-groupdist-kit-fpanel-opt"
                    onClick={() => press(option.value)}
                    {...(option.value === '' ? {} : previews(onPreview, {kind: 'facet', facet: facet.key, value: option.value}))}
                    {...(single ? {
                        'role': 'radio',
                        'aria-checked': option.value === current,
                        'tabIndex': option.value === stop ? 0 : -1,
                    } : {'aria-pressed': chosen.includes(option.value)})}
                >
                    <span className="local-groupdist-kit-fpanel-label">{option.label}</span>{' '}
                    <Counter value={option.count} />
                </button>
            ))}
        </div>
    );
};

/**
 * One facet: its heading on a line of its own, its options under it, and its note.
 *
 * @param {object} props The assets, the facet, its values, what a change of them does and the bar's preview.
 * @returns {object|null} The group, or nothing for a facet with no option to draw.
 */
const FacetGroup = ({assets, facet, chosen, onChoose, onPreview}: Omit<GroupProps, 'shown' | 'headid'>): ReactElement | null => {
    const headid = useId();
    const shown = optionsOf(facet, chosen);
    const Body = facet.options.length > FEW ? SearchedList : Options;

    return shown.length === 0 ? null : (
        <div className="local-groupdist-kit-fpanel-group">
            <div className="local-groupdist-kit-fpanel-head" id={headid}>{facet.label}</div>
            <Body
                assets={assets}
                facet={facet}
                shown={shown}
                chosen={chosen}
                headid={headid}
                onChoose={onChoose}
                onPreview={onPreview}
            />
            {facet.note ? <p className="local-groupdist-kit-note">{facet.note}</p> : null}
        </div>
    );
};

/**
 * The panel. It takes the focus when it opens, so the keyboard goes on inside it wherever it is drawn.
 *
 * @param {object} props See FilterPanelProps.
 * @returns {object} The panel.
 */
export const FilterPanel = ({assets, id, open, sheet = false, restored = false, facets, values, total, note, onChange, onClear,
        onShow, onPreview}: FilterPanelProps): ReactElement => {
    const {strings} = assets;
    const panel = useRef<HTMLDivElement | null>(null);
    const keepFocus = useKeptFocus();
    useRoom(panel, open && !sheet);
    const counted = facets.some((facet) => facet.options.some((option) => option.count !== undefined));
    const nothing = facets.length > 0 && facets.every((facet) => optionsOf(facet, values[facet.key] ?? []).length === 0);
    useEffect(() => {
        if (open && !restored) {
            panel.current?.focus();
        }
    }, [open, sheet]);

    return (
        <div
            className={'local-groupdist-kit-fpanel' + (sheet ? ' local-groupdist-kit-fpanel--sheet' : '')}
            id={id}
            role="dialog"
            aria-label={strings.filters}
            tabIndex={-1}
            hidden={!open}
            ref={panel}
        >
            <div className="local-groupdist-kit-fpanel-body">
                {facets.map((facet) => (
                    <FacetGroup
                        key={facet.key}
                        assets={assets}
                        facet={facet}
                        chosen={values[facet.key] ?? []}
                        onChoose={(chosen) => {
                            // The group may go with the choice, once it has nothing left to offer.
                            keepFocus(() => panel.current);
                            onChange(withFacet(values, facet.key, chosen));
                        }}
                        onPreview={onPreview}
                    />
                ))}
                {nothing ? <p className="local-groupdist-kit-note">{strings.nomatch}</p> : null}
                {note ? <div className="local-groupdist-kit-note">{note}</div> : null}
            </div>
            <div className="local-groupdist-kit-fpanel-foot">
                <button type="button" className="btn btn-sm btn-outline-secondary" onClick={onClear}>
                    {strings.clearfilters}
                </button>
                <button type="button" className="btn btn-sm btn-primary" onClick={onShow}>
                    {total !== null && counted ? fill(strings.showcount, num(total)) : strings.show}
                </button>
            </div>
        </div>
    );
};
