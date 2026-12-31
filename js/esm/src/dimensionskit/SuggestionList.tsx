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
 * The list under the open search: filters to put in force, then items to go to.
 *
 * The focus stays in the field, whose aria-activedescendant names the active option: a press here never takes it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/SuggestionList
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useEffect, useRef} from 'react';
import type {ReactElement} from 'react';
import {previews} from './preview';
import {num} from './str';
import {markParts} from './suggest';
import type {Offer} from './suggest';
import type {BarAssets, Criterion, OnPreview, Suggestion} from './types';

type SuggestionListProps = {
    assets: BarAssets,
    /** The id the field's aria-controls names; an option's is this, a hyphen and its place. */
    id: string,
    /** The field's accessible name, which the list takes. */
    label: string,
    offer: Offer,
    /** The heading over the items. */
    itemsLabel?: string,
    /** What was typed; empty while the list offers filters to start with. */
    typed: string,
    /** The place of the active option, -1 for none. */
    active: number,
    onChoose: (place: number) => void,
    onPreview?: OnPreview,
};

type OptionProps = {
    id: string,
    suggestion: Suggestion,
    typed: string,
    active: boolean,
    onChoose: () => void,
    criterion: Criterion,
    onPreview?: OnPreview,
};

/**
 * One option: its label, what was typed marked in it, its group and its count.
 *
 * @param {object} props See OptionProps.
 * @returns {object} The option.
 */
const Option = ({id, suggestion, typed, active, onChoose, criterion, onPreview}: OptionProps): ReactElement => {
    const {label, group, count} = suggestion;
    const [before, match, after] = markParts(label, typed);
    const option = useRef<HTMLDivElement | null>(null);
    useEffect(() => {
        if (active) {
            option.current?.scrollIntoView?.({block: 'nearest'});
        }
    }, [active]);

    return (
        <div
            className="local-groupdist-kit-suggest-option"
            id={id}
            role="option"
            aria-selected={active}
            ref={option}
            onClick={onChoose}
            {...previews(onPreview, criterion)}
        >
            <span className="local-groupdist-kit-suggest-label" title={label}>
                {before}
                {match === '' ? null : <mark className="local-groupdist-kit-suggest-mark">{match}</mark>}
                {after}
            </span>
            {group ? <>{' '}<span className="local-groupdist-kit-suggest-group">{group}</span></> : null}
            {count === undefined ? null : <>{' '}<span className="local-groupdist-kit-suggest-count">{num(count)}</span></>}
        </div>
    );
};

/**
 * Preview the active option, which has the keyboard without having the focus, and nothing once the list has gone.
 *
 * @param {object|null} criterion What the active option stands for, null for none.
 * @param {Function|undefined} onPreview The surface's callback.
 * @returns {void}
 */
const useActivePreview = (criterion: Criterion | null, onPreview: OnPreview | undefined): void => {
    const tell = useRef(onPreview);
    useEffect(() => {
        tell.current = onPreview;
    });
    useEffect(() => tell.current?.(criterion), [JSON.stringify(criterion)]);
    useEffect(() => () => tell.current?.(null), []);
};

/**
 * The list.
 *
 * @param {object} props See SuggestionListProps.
 * @returns {object} The list.
 */
export const SuggestionList = ({assets, id, label, offer, itemsLabel, typed, active,
        onChoose, onPreview}: SuggestionListProps): ReactElement => {
    const groups = [
        {
            name: 'filters',
            kind: 'filter' as const,
            head: typed === '' ? assets.strings.startfilter : assets.strings.filters,
            from: 0,
            list: offer.filters,
        },
        {name: 'items', kind: 'item' as const, head: itemsLabel, from: offer.filters.length, list: offer.items},
    ].filter(({list}) => list.length > 0);
    const criteria = groups.flatMap(({kind, list}) => list.map(({key}): Criterion => ({kind, key})));
    useActivePreview(criteria[active] ?? null, onPreview);

    return (
        <div
            className="local-groupdist-kit-suggest"
            id={id}
            role="listbox"
            aria-label={label}
            onMouseDown={(event) => event.preventDefault()}
        >
            {groups.map(({name, head, from, list}) => (
                <div
                    key={name}
                    role={head ? 'group' : 'presentation'}
                    aria-labelledby={head ? `${id}-${name}` : undefined}
                >
                    {head
                        ? <div className="local-groupdist-kit-menu-head" id={`${id}-${name}`} role="presentation">{head}</div>
                        : null}
                    {list.map((suggestion, place) => (
                        <Option
                            key={suggestion.key}
                            id={`${id}-${from + place}`}
                            suggestion={suggestion}
                            typed={typed}
                            active={from + place === active}
                            onChoose={() => onChoose(from + place)}
                            criterion={criteria[from + place]}
                            onPreview={onPreview}
                        />
                    ))}
                </div>
            ))}
        </div>
    );
};
