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
 * The one open layer of a bar: which it is, and what closes it. A layer the bar no longer offers is closed, not hidden:
 * it takes no key while it is away and does not open by itself when it is offered again.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useLayer
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useCallback, useEffect, useLayoutEffect, useState} from 'react';
import type {RefObject} from 'react';
import {usePress} from './usePress';

export type LayerName = 'filters' | 'organise' | 'columns' | 'view' | 'download';

export type OpenLayer = {
    layer: LayerName | null,
    /** Open one, or none; the focus stays where the reader put it. */
    setLayer: (layer: LayerName | null) => void,
    /** Close the open one and give the focus back to its button. */
    closeLayer: () => void,
    /** Whether the layer is still the one the bar was first drawn with, where the reader has not been yet. */
    restored: boolean,
};

/**
 * Follow the open layer of a bar. A layer's id is the bar's, a hyphen and its name, which its button's aria-controls
 * names.
 *
 * @param {string} id The bar's id.
 * @param {object} root The bar.
 * @param {object} offered The layers whose button the bar draws and that open for now.
 * @param {string|null} first The layer the bar is first drawn with.
 * @returns {object} The layer and what changes it.
 */
export const useLayer = (id: string, root: RefObject<HTMLElement | null>, offered: Record<LayerName, boolean>,
        first: LayerName | null = null): OpenLayer => {
    const [layer, setNow] = useState<LayerName | null>(first);
    const [restored, setRestored] = useState(first !== null);
    const [withdrawn, setWithdrawn] = useState<LayerName | null>(null);
    const layerid = layer === null ? null : `${id}-${layer}`;
    const {afterPress} = usePress('local-groupdist-kit-layer');

    /**
     * Open one, or none.
     *
     * @param {string|null} next The layer.
     * @returns {void}
     */
    const setLayer = useCallback((next: LayerName | null): void => {
        setRestored(false);
        setNow(next);
    }, []);

    // While it renders, so the bar is never drawn, nor a key taken, with a layer that has gone.
    if (layer !== null && !offered[layer]) {
        setLayer(null);
        setWithdrawn(layer);
    }
    // The keyboard was in it: its button takes it, where the bar still draws one.
    useLayoutEffect(() => {
        if (withdrawn !== null) {
            const gone = `${id}-${withdrawn}`;
            if (document.getElementById(gone)?.contains(document.activeElement)) {
                root.current?.querySelector<HTMLElement>(`[aria-controls="${CSS.escape(gone)}"]`)?.focus();
            }
            setWithdrawn(null);
        }
    }, [id, root, withdrawn]);

    /**
     * The open layer's button.
     *
     * @returns {object|null} The button.
     */
    const trigger = useCallback((): HTMLElement | null => (
        layerid === null ? null : root.current?.querySelector<HTMLElement>(`[aria-controls="${CSS.escape(layerid)}"]`) ?? null
    ), [layerid, root]);

    /**
     * Close the open layer and give the focus back to its button.
     *
     * @returns {void}
     */
    const closeLayer = useCallback((): void => {
        trigger()?.focus();
        setLayer(null);
    }, [trigger, setLayer]);

    useEffect(() => {
        if (layerid === null) {
            return undefined;
        }
        /**
         * Close the layer when the reader goes elsewhere, in this bar, in another or on the page.
         *
         * @param {object} event The press or the focus.
         * @returns {void}
         */
        const elsewhere = (event: Event): void => {
            const target = event.target as Node;
            // The focus leaves only a layer it has been in: the page may move it as it draws a restored one.
            if (restored && event.type === 'focusin') {
                setRestored(!document.getElementById(layerid)?.contains(target));

                return;
            }
            const open = document.getElementById(layerid);
            const button = trigger();
            if (open?.contains(target) || button?.contains(target)) {
                return;
            }
            setLayer(null);
            if (event.type === 'pointerdown') {
                // A press on what takes no focus leaves the keyboard nowhere, or in the layer that has gone.
                afterPress(() => {
                    const active = document.activeElement;
                    if (active === null || active === document.body || open?.contains(active)) {
                        button?.focus({preventScroll: true});
                    }
                });
            }
        };
        /**
         * Escape closes it wherever the focus is: a press in the layer may have left it on nothing.
         *
         * @param {object} event The keyboard event.
         * @returns {void}
         */
        const escape = (event: globalThis.KeyboardEvent): void => {
            if (event.key === 'Escape' && !event.defaultPrevented) {
                event.preventDefault();
                closeLayer();
            }
        };
        // Captured, so a handler that stops the event does not hide it.
        document.addEventListener('pointerdown', elsewhere, true);
        document.addEventListener('focusin', elsewhere, true);
        document.addEventListener('keydown', escape);

        return () => {
            document.removeEventListener('pointerdown', elsewhere, true);
            document.removeEventListener('focusin', elsewhere, true);
            document.removeEventListener('keydown', escape);
        };
    }, [layerid, restored, trigger, setLayer, closeLayer, afterPress]);

    return {layer, setLayer, closeLayer, restored};
};
