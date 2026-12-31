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
 * The search in place: a button that opens into a field, and the eraser that empties the field and keeps it open.
 *
 * Its owner decides when it folds, since that moves what is around it; Escape alone folds it at once from here, the
 * text staying in force, and gives the keyboard back to the button. Where the surface offers suggestions the field is
 * the combobox of the list under it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/SearchField
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useEffect, useRef} from 'react';
import type {FocusEvent, ReactElement, RefObject} from 'react';
import {Icon} from './Icon';
import {IconButton} from './IconButton';
import {SuggestionList} from './SuggestionList';
import type {BarAssets, OnPreview, Search} from './types';
import {useSuggestions} from './useSuggestions';

type SearchFieldProps = {
    assets: BarAssets,
    /** The id of the list of suggestions. */
    id: string,
    search: Search,
    open: boolean,
    /** Whether the short placeholder is drawn; the name keeps the whole one. */
    narrow?: boolean,
    onOpen: () => void,
    onEscape: () => void,
    /** An item of the suggestions was chosen: fold, and leave the focus to the surface. */
    onClose: () => void,
    /** The focus left the field and its eraser, for this element or, when null, for nothing on the page. */
    onLeave: (next: Element | null) => void,
    /** The focus is in the field, or in its eraser: a fold that waits for an earlier press is not owed any more. */
    onReturn?: () => void,
    onPreview?: OnPreview,
    button: RefObject<HTMLButtonElement | null>,
    input: RefObject<HTMLInputElement | null>,
};

/**
 * The button, or the open field.
 *
 * @param {object} props See SearchFieldProps.
 * @returns {object} The control.
 */
export const SearchField = ({assets, id, search, open, narrow = false, onOpen, onEscape, onClose, onLeave,
        onReturn, onPreview, button, input}: SearchFieldProps): ReactElement => {
    const wasopen = useRef(open);
    const {offer, listed, active, typed, show, hide, choose, keys} = useSuggestions(search, open, onClose);
    useEffect(() => {
        if (open && !wasopen.current) {
            input.current?.focus();
        }
        wasopen.current = open;
    }, [open, input]);

    if (!open) {
        return <IconButton assets={assets} icon="search" label={search.placeholder} onClick={onOpen} ref={button} />;
    }

    // The space at the end is meant: theme_boost/aria drives every [role="combobox"] with keys and presses of its own,
    // and does not match this value, which a browser reads as the same role.
    const combobox = search.suggestions ? {
        role: 'combobox ',
        'aria-autocomplete': 'list' as const,
        'aria-expanded': listed,
        'aria-controls': id,
        'aria-activedescendant': active >= 0 ? `${id}-${active}` : undefined,
    } : {};

    const box = (
        <span
            className="local-groupdist-kit-search-field"
            onFocus={onReturn}
            onBlur={(event: FocusEvent<HTMLSpanElement>) => {
                if (!event.currentTarget.contains(event.relatedTarget)) {
                    // It lies over the page and moves nothing, so it does not wait for the click.
                    hide();
                    onLeave(event.relatedTarget);
                }
            }}
        >
            {search.busy && search.value.trim().length >= search.min
                ? <span className="local-groupdist-kit-spin" aria-hidden="true" />
                : <Icon assets={assets} name="search" />}
            <input
                ref={input}
                type="search"
                className="local-groupdist-kit-search-input"
                aria-label={search.placeholder}
                placeholder={narrow && search.short ? search.short : search.placeholder}
                autoComplete="off"
                {...combobox}
                value={search.value}
                onClick={show}
                onChange={(event) => {
                    show();
                    search.onChange(event.target.value);
                }}
                onKeyDown={(event) => {
                    keys(event);
                    if (event.key === 'Escape') {
                        // The browser would empty a search field on this key.
                        event.preventDefault();
                        onEscape();
                    }
                }}
            />
            {search.value !== '' ? (
                <button
                    type="button"
                    className="local-groupdist-kit-eraser"
                    aria-label={assets.strings.cleartext}
                    data-local-groupdist-kit-tip={assets.strings.cleartext}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => {
                        search.onChange('');
                        show();
                        input.current?.focus();
                    }}
                >
                    <Icon assets={assets} name="eraser" />
                </button>
            ) : null}
        </span>
    );

    return (
        <>
            {box}
            {listed ? (
                <SuggestionList
                    assets={assets}
                    id={id}
                    label={search.placeholder}
                    offer={offer}
                    itemsLabel={search.suggestions?.itemsLabel}
                    typed={typed}
                    active={active}
                    onChoose={choose}
                    onPreview={onPreview}
                />
            ) : null}
        </>
    );
};
