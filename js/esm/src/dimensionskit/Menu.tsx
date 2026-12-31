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
 * The menus a button of the bar opens: actions and groups of choices, or independent on/off choices.
 *
 * One item holds the tab stop, the chosen one until the arrows move it; an opened menu takes the focus on it. The
 * arrows go through every item of every section and wrap; an item with nothing to do is reached and does nothing. A
 * link to anything but a page of the web is such an item: the addresses come from the surface's data.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Menu
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useEffect, useId, useRef, useState} from 'react';
import type {KeyboardEvent, ReactElement} from 'react';
import {Icon} from './Icon';
import type {BarAssets} from './types';
import {useRoom} from './useRoom';

/** An action, a link, or one choice of a group. */
export type MenuItem = {
    /** Unique in the menu. */
    key: string,
    label: string,
    /** A key of the assets' icons. */
    icon?: string,
    /** A short note at the end of the item's line. */
    hint?: string,
    /** Whether the hint stands out ("New"). */
    marked?: boolean,
    checked?: boolean,
    disabled?: boolean,
    destructive?: boolean,
    /** The item is a link to this address, relative or of http or https; one of any other scheme is off. */
    href?: string,
    onSelect?: () => void,
};

/** Items between two separators; a section of choices is a radio group of its own. The note is ChoiceGroup's. */
export type MenuSection = {label?: string, choices?: boolean, note?: string, items: MenuItem[]};

/** Check boxes under one heading; the note, a line after them, says why those that are off cannot be turned on. */
export type ChoiceGroup = {label?: string, note?: string, items: MenuItem[]};

type Kind = 'menuitem' | 'menuitemradio' | 'menuitemcheckbox';

type LayerProps = {
    assets: BarAssets,
    /** The id the button's aria-controls names. */
    id: string,
    label: string,
    open: boolean,
    sections: (ChoiceGroup & {kind: Kind})[],
    onSelect: (item: MenuItem) => void,
};

type MenuProps = Omit<LayerProps, 'sections' | 'onSelect'> & {
    sections: MenuSection[],
    /** After an item was chosen: the menu's owner closes it. */
    onClose: () => void,
};

type ChoiceMenuProps = Omit<LayerProps, 'sections' | 'onSelect'> & {
    /** Groups of check boxes; a press toggles one and the menu stays open. */
    groups: ChoiceGroup[],
    /** After the check boxes. */
    actions?: MenuItem[],
};

/**
 * Move the focus between a menu's items: the up and down arrows, wrapping, Home and End. Space presses a link, which
 * the browser leaves to Enter.
 *
 * @param {object} event The keyboard event, on the menu.
 * @returns {void}
 */
const menuKeys = (event: KeyboardEvent<HTMLElement>): void => {
    const items = Array.from(event.currentTarget.querySelectorAll<HTMLElement>('[role^="menuitem"]'));
    const at = items.indexOf(document.activeElement as HTMLElement);
    const places: Record<string, number> = {
        ArrowDown: (at + 1) % items.length,
        ArrowUp: (Math.max(at, 0) - 1 + items.length) % items.length,
        Home: 0,
        End: items.length - 1,
    };
    if (event.key === ' ' && items[at] instanceof HTMLAnchorElement) {
        event.preventDefault();
        items[at].click();
    } else if (event.key in places && items.length > 0) {
        event.preventDefault();
        items[places[event.key]].focus();
    }
};

/**
 * Whether an address leads to a page of the web, read as the browser would read it: javascript: and data: do not.
 *
 * @param {string} href The address.
 * @returns {boolean} True for http and https, relative addresses included.
 */
const isWebAddress = (href: string): boolean => {
    try {
        return ['http:', 'https:'].includes(new URL(href, document.baseURI).protocol);
    } catch {
        return false;
    }
};

type ItemProps = {
    assets: BarAssets,
    item: MenuItem,
    kind: Kind,
    stop: boolean,
    /** The id of the line that says why the item is disabled. */
    reason?: string,
    onFocus: () => void,
    onSelect: () => void,
};

/**
 * One item: its icon or its check box, its label, its hint and, for the chosen one of a group, the tick.
 *
 * @param {object} props See ItemProps.
 * @returns {object} The button, or the link.
 */
const Item = ({assets, item, kind, stop, reason, onFocus, onSelect}: ItemProps): ReactElement => {
    const inside = (
        <>
            {kind === 'menuitemcheckbox' ? (
                <span className="local-groupdist-kit-box" aria-hidden="true"><Icon assets={assets} name="tick" /></span>
            ) : <Icon assets={assets} name={item.icon ?? ''} />}
            <span className="local-groupdist-kit-menu-label">{item.label}</span>
            {item.hint ? (
                <>
                    {' '}
                    <span
                        className={'local-groupdist-kit-menu-hint' + (item.marked ? ' local-groupdist-kit-menu-hint--new' : '')}
                    >
                        {item.hint}
                    </span>
                </>
            ) : null}
            {kind === 'menuitemradio' ? <Icon assets={assets} name="tick" className="local-groupdist-kit-tick" /> : null}
        </>
    );
    const shared = {
        className: 'local-groupdist-kit-menu-item' + (item.destructive ? ' local-groupdist-kit-menu-item--danger' : ''),
        role: kind,
        tabIndex: stop ? 0 : -1,
        'aria-disabled': item.disabled ? true : undefined,
        'aria-describedby': reason,
        onFocus,
        onClick: onSelect,
    };

    return item.href === undefined ? (
        <button
            type="button"
            aria-checked={kind === 'menuitem' ? undefined : Boolean(item.checked)}
            {...shared}
        >
            {inside}
        </button>
    ) : (
        // Core underlines every link of a dark page but those of its own menus, which it knows by this class.
        <a href={item.disabled ? undefined : item.href} {...shared} className={`${shared.className} dropdown-item`}>{inside}</a>
    );
};

/**
 * The layer both menus draw.
 *
 * @param {object} props See LayerProps.
 * @returns {object} The menu.
 */
const Layer = ({assets, id, label, open, sections: given, onSelect}: LayerProps): ReactElement => {
    const uid = useId();
    const layer = useRef<HTMLDivElement | null>(null);
    const [visited, setVisited] = useState<string | null>(null);
    useRoom(layer, open);
    const sections = given.map((section) => ({...section, items: section.items.map((item) => (
        item.href === undefined || isWebAddress(item.href) ? item : {...item, disabled: true}
    ))}));
    const items = sections.flatMap((section) => section.items);
    const usable = items.filter((item) => !item.disabled);
    const stop = (items.find((item) => item.key === visited)
        ?? usable.find((item) => item.checked) ?? usable[0] ?? items[0])?.key;

    useEffect(() => {
        if (open) {
            layer.current?.querySelector<HTMLElement>('[tabindex="0"]')?.focus();
        } else {
            setVisited(null);
        }
    }, [open]);

    return (
        <div
            className="local-groupdist-kit-menu"
            id={id}
            role="menu"
            aria-label={label}
            hidden={!open}
            ref={layer}
            onKeyDown={menuKeys}
        >
            {sections.map((section, place) => {
                const head = `${uid}-${place}`;
                const note = `${head}-note`;

                return (
                    <div
                        key={head}
                        className="local-groupdist-kit-menu-section"
                        role={section.label ? 'group' : 'presentation'}
                        aria-labelledby={section.label ? head : undefined}
                    >
                        {place > 0 ? <div className="local-groupdist-kit-menu-sep" role="separator" /> : null}
                        {section.label
                            ? <div className="local-groupdist-kit-menu-head" id={head} role="presentation">{section.label}</div>
                            : null}
                        {section.items.map((item) => (
                            <Item
                                key={item.key}
                                assets={assets}
                                item={item}
                                kind={section.kind}
                                stop={item.key === stop}
                                reason={section.note && item.disabled && !item.checked ? note : undefined}
                                onFocus={() => setVisited(item.key)}
                                onSelect={() => {
                                    if (!item.disabled) {
                                        onSelect(item);
                                    }
                                }}
                            />
                        ))}
                        {section.note
                            ? <div className="local-groupdist-kit-menu-note" id={note} role="presentation">{section.note}</div>
                            : null}
                    </div>
                );
            })}
        </div>
    );
};

/**
 * A menu of actions, links and groups of choices: a press on an item runs it and closes the menu.
 *
 * @param {object} props See MenuProps.
 * @returns {object} The menu.
 */
export const Menu = ({sections, onClose, ...rest}: MenuProps): ReactElement => (
    <Layer
        {...rest}
        sections={sections.filter((section) => section.items.length > 0).map(({label, choices, note, items}) => (
            {label, kind: choices ? 'menuitemradio' : 'menuitem', note, items}
        ))}
        onSelect={(item) => {
            item.onSelect?.();
            onClose();
        }}
    />
);

/**
 * A menu of independent on/off choices, and what acts on them all: it stays open under the presses.
 *
 * @param {object} props See ChoiceMenuProps.
 * @returns {object} The menu.
 */
export const ChoiceMenu = ({groups, actions = [], ...rest}: ChoiceMenuProps): ReactElement => (
    <Layer
        {...rest}
        sections={[
            ...groups.map((group) => ({...group, kind: 'menuitemcheckbox' as const})),
            {kind: 'menuitem' as const, items: actions},
        ].filter((section) => section.items.length > 0)}
        onSelect={(item) => item.onSelect?.()}
    />
);
