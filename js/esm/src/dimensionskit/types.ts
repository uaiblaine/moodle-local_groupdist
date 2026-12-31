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
 * The props contract: what a surface hands the filter bar and its parts, and what they hand back.
 *
 * The surface owns what is in force, its counts and where it is kept; the bar owns what is transient (the open
 * layer, the open search, the focus). A slot that is absent is not drawn. Every string is plain text, never HTML:
 * it becomes a text node or an attribute. The one HTML is the icons of the assets, which PHP's renderer wrote.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/types
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import type {ReactNode} from 'react';

/** The words the server sends in the page's language; assets::export() names each one. */
export type StringKey =
    'allgroupings' | 'alwaysshown' | 'any' | 'cards' | 'clearall' | 'clearfilters' | 'cleartext' | 'columns' | 'columnsets'
    | 'count' | 'defaultcolumns' | 'download' | 'facetchip' | 'favourites' | 'favouritescount' | 'filters' | 'filtersinforce'
    | 'groupby' | 'grouping' | 'list' | 'more' | 'moregrouping' | 'new' | 'nomatch' | 'organise' | 'removefilter'
    | 'resetwidths' | 'searchchip' | 'searchoptions' | 'show' | 'showcount' | 'sortby' | 'startfilter' | 'table' | 'view'
    | 'viewauto' | 'viewautohint';

/** The icons the parts draw; assets::export() renders each one. */
export type IconKey =
    'auto' | 'cards' | 'chevron' | 'columns' | 'download' | 'eraser' | 'filter' | 'list' | 'organise' | 'remove' | 'reset'
    | 'search' | 'star' | 'staron' | 'table' | 'tick';

/**
 * What assets::export() answers. A surface adds icons of its own under keys of its own, rendered the same way, and
 * names them in the props that take an icon.
 */
export interface BarAssets {
    strings: Record<StringKey, string>;
    icons: Record<IconKey, string> & Record<string, string>;
}

/** The surface's nouns. */
export interface SurfaceWords {
    /** The plural noun of what the list holds, for "{n} {things}". */
    things: string;
    /** The singular, for exactly one; the plural stands in when absent. */
    thingsOne?: string;
}

/** The number of items the list shows. */
export interface BarCount {
    /** Null while it is not known, or where the surface never knows it: no count, and "Show" without a number. */
    total: number | null;
    /** In place of "{n} {things}", for a surface that states something else ("12 enrolment methods"). */
    text?: string;
    /** What a screen reader hears where it differs from what is drawn. */
    spoken?: string;
    /** The surface says the count in a live region of its own; without this the bar's is one, and it would be said twice. */
    silent?: boolean;
}

/** One cell of a segmented control. A cell counting zero is drawn only while it is the chosen one. */
export interface Cell {
    value: string;
    label: string;
    count?: number;
}

export interface Scope {
    label: string;
    value: string;
    cells: Cell[];
    onChange(value: string): void;
}

/** The reader's favourites alone: a toggle of its own, beside the scope and the facets and never one of them. */
export interface Favourites {
    pressed: boolean;
    /** How many items it would keep; said in its name. */
    count?: number;
    onToggle(): void;
}

/** One option of a facet; without a count it is "not counted", which is not zero. */
export interface FacetOption {
    value: string;
    label: string;
    count?: number;
}

/** A set of a facet's options, offered in a select above its searched list. */
export interface Grouping {
    id: string;
    name: string;
    options: string[];
}

export interface Facet {
    key: string;
    label: string;
    /** One value (a radio group led by "Any") or several (pressed toggles). */
    kind: 'single' | 'multi';
    options: FacetOption[];
    /** Every option the facet has, when the server sent only some. */
    total?: number;
    /** A line under the options, such as what the server left out. */
    note?: string;
    /** The searched list's words, over eight options; {$a} in the label is the number of options. */
    find?: {label: string, nomatch: string};
    groupings?: Grouping[];
}

/** What is in force, by facet key. A facet with nothing in force has no key. */
export type FacetValues = Record<string, string[]>;

/** A filter in force that no facet of the bar makes. */
export interface Chip {
    key: string;
    text: string;
    onRemove(): void;
}

export interface Column {
    key: string;
    label: string;
    /** Cannot be turned off. */
    fixed?: boolean;
    /** A short note at the end of the item's line. */
    hint?: string;
    /** From a growing catalogue, and not seen yet by this reader. */
    isnew?: boolean;
    /** The heading it is under, for a catalogue of several kinds; the columns of one heading are together. */
    heading?: string;
}

/** How many of the columns that can be turned off may be shown at once. */
export interface ColumnLimit {
    /** With as few as this shown, none of them can be turned off. */
    least?: number;
    /** With as many as this shown, no other can be turned on, and the note says why. */
    most: number;
    note: string;
}

export interface Columns {
    catalogue: Column[];
    shown: string[];
    /** Named sets of columns, offered before the catalogue. */
    sets?: {name: string, label: string, active?: boolean}[];
    /** Whether the default columns are the ones shown: "Default columns" has nothing to do. */
    isDefault?: boolean;
    /** Whether the reader has changed a width: without it "Reset column widths" has nothing to do. */
    hasWidths?: boolean;
    limit?: ColumnLimit;
    /** The columns shown now, in the catalogue's order, the fixed ones included. */
    onChange(shown: string[]): void;
    onSet?(name: string): void;
    onDefault(): void;
    /** Absent: the menu has no "Reset column widths". */
    onResetWidths?(): void;
}

/** One choice of a group of the Organise menu; icon is a key of the assets' icons. */
export interface OrganiseChoice {
    value: string;
    label: string;
    icon: string;
    /** Why the list cannot be drawn this way for now: the choice keeps its place, off, and the group ends with this line. */
    unavailable?: string;
}

/** One independent choice of the Organise menu: how the list is grouped, or its order. */
export interface OrganiseGroup {
    value: string;
    choices: OrganiseChoice[];
    onChange(value: string): void;
}

/** How the list is grouped and its order. Choosing in one never changes the other; a group that is absent is not drawn. */
export interface Organise {
    group?: OrganiseGroup;
    sort?: OrganiseGroup;
}

/** A link of a menu; icon is a key of the assets' icons. */
export interface Link {
    label: string;
    /** Relative, or of http or https: a link of any other scheme is drawn off, leading nowhere. */
    href: string;
    icon?: string;
}

/**
 * One view of the list. For the bar's own views (auto, table, cards, list) the label and the icon are the bar's
 * unless given; any other view gives both.
 */
export interface ViewChoice {
    value: string;
    label?: string;
    hint?: string;
    /** A key of the assets' icons; the value itself when absent. */
    icon?: string;
    /** Drawn after a separator. */
    separated?: boolean;
}

export interface View {
    value: string;
    choices: ViewChoice[];
    /** Whether "Automatic" (value "auto") leads the choices. */
    automatic?: boolean;
    /** Other pages of the same list, last, after a separator. */
    links?: Link[];
    onChange(value: string): void;
}

/** A filter or an item the open search offers. */
export interface Suggestion {
    /** Unique among the filters, or among the items. */
    key: string;
    label: string;
    /** The group a filter belongs to, which a typed text matches too. */
    group?: string;
    /** What the filter would keep with no text typed; one that would keep nothing is not offered. */
    count?: number;
}

/**
 * What the open search offers. The surface hands every candidate over and the bar chooses among them: with no text the
 * filters that keep most, then whatever a typed text matches, word starts first.
 */
export interface Suggestions {
    /** Every filter not in force yet. */
    filters: Suggestion[];
    /** The items a text may name, in the list's order. */
    items?: Suggestion[];
    /** The heading over the items; none is drawn when absent. */
    itemsLabel?: string;
    /** A filter was chosen: the text has been emptied, and the search stays open for the next one. */
    onFilter(key: string): void;
    /** An item was chosen: the search has closed, its text staying in force. */
    onItem?(key: string): void;
}

export interface Search {
    value: string;
    /** The fewest characters that search; a shorter text is not in force and makes no chip. */
    min: number;
    /** What the search looks for, whole: the button's and the field's accessible name too. */
    placeholder: string;
    /** The placeholder at the narrow step. */
    short?: string;
    /** Whether an answer is on its way. */
    busy?: boolean;
    /** Absent: a plain text filter, with no list under the field. */
    suggestions?: Suggestions;
    onChange(value: string): void;
}

/** What one control of the bar would put in force, every other criterion kept. */
export type Criterion =
    | {kind: 'scope', value: string}
    | {kind: 'favourites'}
    | {kind: 'facet', facet: string, value: string}
    /** A filter or an item the open search offers, by its key. */
    | {kind: 'filter' | 'item', key: string};

/** Null when nothing is pointed at any more. */
export type OnPreview = (criterion: Criterion | null) => void;

export interface FilterBarProps {
    /** Unique on the page; the ids of the bar's layers start with it. */
    id: string;
    /** The bar's accessible name, unique on the page. */
    label: string;
    assets: BarAssets;
    words: SurfaceWords;
    count: BarCount;
    scope?: Scope;
    /** Absent while the reader has no favourite to keep. */
    favourites?: Favourites;
    facets?: Facet[];
    values: FacetValues;
    onFacets(next: FacetValues): void;
    /**
     * A control is pointed at with a mouse or a pen, or has the keyboard: the surface may light what it would keep. A press
     * ends no preview: the surface does, as it draws its list again under what is now in force.
     */
    onPreview?: OnPreview;
    /** Whether the panel is open when the bar is first drawn, as the reader left it. It does not take the focus then. */
    panelOpen?: boolean;
    /** The panel was opened or closed, for a surface that remembers it. */
    onPanel?(open: boolean): void;
    organise?: Organise;
    columns?: Columns;
    view?: View;
    downloads?: Link[];
    /** The list cannot be downloaded for now (it is not what the bar says): the button keeps its place and opens nothing. */
    downloadsHeld?: boolean;
    search?: Search;
    extraChips?: Chip[];
    /** At the end of the chips row, which it keeps drawn with no chip. */
    aside?: ReactNode;
    /** Under the panel's facets, in the panel's own quiet text: the sheet leaves the bar, and the surface's styles with it. */
    panelNote?: ReactNode;
    /** The panel's "Clear filters"; onFacets({}) when absent. */
    onClearFilters?(): void;
    /** Everything in force released, the search's text included. */
    onClearAll(): void;
    /** Whether the view is at its narrow step, from a view that measures its own container; the bar measures when absent. */
    narrow?: boolean;
}
