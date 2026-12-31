var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { Fragment, jsxDEV } from "react/jsx-dev-runtime";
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
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { Capsule } from "./Capsule";
import { Chips } from "./Chips";
import { FilterPanel, withFacet } from "./FilterPanel";
import { SearchField } from "./SearchField";
import { Segmented } from "./Segmented";
import { fill, fillObject, num } from "./str";
import { useLayer } from "./useLayer";
import { useSearch } from "./useSearch";
import { useTips } from "./useTips";
const NARROW = 576;
const GAPS = 16;
const lineWidth = /* @__PURE__ */ __name((bar) => {
  const parts = Array.from(bar.children).filter((part) => part.matches(".local-groupdist-kit-seg, .local-groupdist-kit-bar-controls"));
  return parts.length < 2 ? 0 : parts.reduce((sum, part) => sum + part.getBoundingClientRect().width, GAPS);
}, "lineWidth");
const useNarrow = /* @__PURE__ */ __name((root, given) => {
  const [narrow, setNarrow] = useState(false);
  const needed = useRef(NARROW);
  useLayoutEffect(() => {
    const bar = root.current;
    if (given === void 0 && bar && !narrow && !bar.matches(".local-groupdist-kit-bar--searching")) {
      needed.current = Math.max(needed.current, lineWidth(bar));
      const { width } = bar.getBoundingClientRect();
      setNarrow(width > 0 && width < needed.current);
    }
  });
  useLayoutEffect(() => {
    const bar = root.current;
    if (given !== void 0 || !bar) {
      return void 0;
    }
    const measure = /* @__PURE__ */ __name(() => {
      const width = bar.getBoundingClientRect().width;
      if (width > 0) {
        setNarrow(width < needed.current);
      }
    }, "measure");
    measure();
    if (typeof ResizeObserver === "undefined") {
      return void 0;
    }
    const observer = new ResizeObserver(measure);
    observer.observe(bar);
    return () => observer.disconnect();
  }, [root, given]);
  return given ?? narrow;
}, "useNarrow");
const useNarrowScreen = /* @__PURE__ */ __name(() => {
  const [narrow, setNarrow] = useState(() => window.innerWidth < NARROW);
  useEffect(() => {
    const measure = /* @__PURE__ */ __name(() => setNarrow(window.innerWidth < NARROW), "measure");
    window.addEventListener("resize", measure);
    return () => window.removeEventListener("resize", measure);
  }, []);
  return narrow;
}, "useNarrowScreen");
const useSheetHost = /* @__PURE__ */ __name((root, sheet) => {
  const [host, setHost] = useState(null);
  useLayoutEffect(() => {
    setHost(sheet ? root.current?.closest(".modal, dialog") ?? document.body : null);
  }, [root, sheet]);
  return host;
}, "useSheetHost");
const Count = /* @__PURE__ */ __name(({ assets, count, words, narrow }) => {
  const { total, text, spoken, silent } = count;
  const things = total === 1 && words.thingsOne ? words.thingsOne : words.things;
  const sentence = text ?? (total === null ? "" : fillObject(assets.strings.count, { count: num(total), things }));
  const drawn = narrow && text === void 0 && total !== null ? num(total) : sentence;
  const heard = spoken ?? sentence;
  return /* @__PURE__ */ jsxDEV(
    "span",
    {
      className: "local-groupdist-kit-bar-count",
      "data-region": "local-groupdist-kit-total",
      "aria-live": silent ? void 0 : "polite",
      children: drawn === heard ? drawn : /* @__PURE__ */ jsxDEV(Fragment, { children: [
        /* @__PURE__ */ jsxDEV("span", { "aria-hidden": "true", children: drawn }, void 0, false, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
          lineNumber: 182,
          columnNumber: 21
        }),
        /* @__PURE__ */ jsxDEV("span", { className: "visually-hidden", children: heard }, void 0, false, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
          lineNumber: 183,
          columnNumber: 21
        })
      ] }, void 0, true, {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
        lineNumber: 181,
        columnNumber: 17
      })
    },
    void 0,
    false,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
      lineNumber: 175,
      columnNumber: 9
    }
  );
}, "Count");
const filterChips = /* @__PURE__ */ __name(({ assets, facets = [], values, onFacets, extraChips = [] }) => [
  ...facets.flatMap((facet) => (values[facet.key] ?? []).map((value) => ({
    // JSON, so a key and a value never run together into another pair's.
    key: JSON.stringify([facet.key, value]),
    text: fillObject(assets.strings.facetchip, {
      facet: facet.label,
      value: facet.options.find((option) => option.value === value)?.label ?? value
    }),
    /**
     * Release this value and keep the others.
     *
     * @returns {void}
     */
    onRemove: /* @__PURE__ */ __name(() => onFacets(withFacet(values, facet.key, values[facet.key].filter((entry) => entry !== value))), "onRemove")
  }))),
  ...extraChips.map((chip) => ({ ...chip, key: `extra-${chip.key}` }))
], "filterChips");
const favouriteChips = /* @__PURE__ */ __name(({ assets, favourites }) => favourites?.pressed ? [{ key: "favourites", text: assets.strings.favourites, onRemove: favourites.onToggle }] : [], "favouriteChips");
const searchChips = /* @__PURE__ */ __name(({ assets, search }) => {
  const text = search?.value.trim() ?? "";
  return search && text !== "" && text.length >= search.min ? [{
    key: "search",
    text: fill(assets.strings.searchchip, text),
    /**
     * Empty the search.
     *
     * @returns {void}
     */
    onRemove: /* @__PURE__ */ __name(() => search.onChange(""), "onRemove")
  }] : [];
}, "searchChips");
const offeredLayers = /* @__PURE__ */ __name(({ organise, columns, view, downloads = [], downloadsHeld }, haspanel) => ({
  filters: haspanel,
  organise: Boolean(organise),
  columns: Boolean(columns),
  view: Boolean(view),
  download: downloads.length > 0 && !downloadsHeld
}), "offeredLayers");
const FilterBar = /* @__PURE__ */ __name((props) => {
  const { id, assets, count, onFacets, onPanel, onPreview, scope, favourites, facets = [], search } = props;
  const root = useRef(null);
  const filters = useRef(null);
  const narrow = useNarrow(root, props.narrow);
  const narrowscreen = useNarrowScreen();
  const haspanel = facets.length > 0 || Boolean(props.panelNote);
  const { layer, setLayer, closeLayer, restored } = useLayer(
    id,
    root,
    offeredLayers(props, haspanel),
    props.panelOpen && haspanel ? "filters" : null
  );
  const panelopen = layer === "filters";
  const tips = useTips();
  const { searching, openSearch, closeSearch, dropSearch, leaveSearch, keepSearch, escape, button, input } = useSearch(
    root,
    search?.value,
    useCallback(() => setLayer(null), [setLayer])
  );
  const toldpanel = useRef(panelopen);
  useEffect(() => {
    if (toldpanel.current !== panelopen) {
      toldpanel.current = panelopen;
      onPanel?.(panelopen);
    }
  }, [panelopen, onPanel]);
  const inforce = filterChips(props);
  const chips = [...favouriteChips(props), ...inforce, ...searching ? [] : searchChips(props)];
  const sheet = narrow && narrowscreen && panelopen;
  const sheethost = useSheetHost(root, sheet);
  const panel = haspanel ? /* @__PURE__ */ jsxDEV(
    FilterPanel,
    {
      assets,
      id: `${id}-filters`,
      open: panelopen,
      sheet,
      restored,
      facets,
      values: props.values,
      total: count.total,
      note: props.panelNote,
      onChange: onFacets,
      onClear: () => props.onClearFilters ? props.onClearFilters() : onFacets({}),
      onShow: closeLayer,
      onPreview
    },
    void 0,
    false,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
      lineNumber: 304,
      columnNumber: 9
    }
  ) : null;
  return /* @__PURE__ */ jsxDEV(
    "div",
    {
      className: "local-groupdist-kit-bar" + (narrow ? " local-groupdist-kit-bar--narrow" : "") + (searching ? " local-groupdist-kit-bar--searching" : "") + (tips.off ? " local-groupdist-kit-bar--quiet" : ""),
      id,
      "data-region": "local-groupdist-kit-bar",
      role: "group",
      "aria-label": props.label,
      ref: root,
      onKeyDown: layer === null ? escape : void 0,
      onPointerOver: tips.pointed,
      children: [
        scope ? /* @__PURE__ */ jsxDEV(Segmented, { ...scope, onPreview }, void 0, false, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
          lineNumber: 334,
          columnNumber: 22
        }) : null,
        /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-bar-spacer" }, void 0, false, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
          lineNumber: 335,
          columnNumber: 13
        }),
        /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-bar-controls", children: [
          /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-bar-cluster", children: [
            /* @__PURE__ */ jsxDEV(Count, { assets, count, words: props.words, narrow }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
              lineNumber: 338,
              columnNumber: 21
            }),
            /* @__PURE__ */ jsxDEV(
              Capsule,
              {
                id,
                assets,
                favourites,
                organise: props.organise,
                columns: props.columns,
                view: props.view,
                downloads: props.downloads ?? [],
                downloadsHeld: props.downloadsHeld ?? false,
                inforce: haspanel ? inforce.length : null,
                filters,
                onPreview,
                layer,
                setLayer,
                closeLayer
              },
              void 0,
              false,
              {
                fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
                lineNumber: 339,
                columnNumber: 21
              }
            )
          ] }, void 0, true, {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
            lineNumber: 337,
            columnNumber: 17
          }),
          search ? /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-capsule local-groupdist-kit-search", children: /* @__PURE__ */ jsxDEV(
            SearchField,
            {
              assets,
              id: `${id}-suggestions`,
              search,
              open: searching,
              narrow,
              onOpen: openSearch,
              onEscape: closeSearch,
              onClose: dropSearch,
              onLeave: leaveSearch,
              onReturn: keepSearch,
              onPreview,
              button,
              input
            },
            void 0,
            false,
            {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
              lineNumber: 358,
              columnNumber: 25
            }
          ) }, void 0, false, {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
            lineNumber: 357,
            columnNumber: 21
          }) : null,
          sheet ? sheethost && createPortal(panel, sheethost) : panel
        ] }, void 0, true, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
          lineNumber: 336,
          columnNumber: 13
        }),
        /* @__PURE__ */ jsxDEV(
          Chips,
          {
            assets,
            chips,
            onClearAll: props.onClearAll,
            aside: props.aside,
            fallback: () => button.current ?? input.current ?? filters.current
          },
          void 0,
          false,
          {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
            lineNumber: 377,
            columnNumber: 13
          }
        )
      ]
    },
    void 0,
    true,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterBar.tsx",
      lineNumber: 322,
      columnNumber: 9
    }
  );
}, "FilterBar");
export {
  FilterBar
};
//# sourceMappingURL=FilterBar.dev.js.map
