var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { Fragment, jsxDEV } from "react/jsx-dev-runtime";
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
import { useEffect, useRef } from "react";
import { previews } from "./preview";
import { num } from "./str";
import { markParts } from "./suggest";
const Option = /* @__PURE__ */ __name(({ id, suggestion, typed, active, onChoose, criterion, onPreview }) => {
  const { label, group, count } = suggestion;
  const [before, match, after] = markParts(label, typed);
  const option = useRef(null);
  useEffect(() => {
    if (active) {
      option.current?.scrollIntoView?.({ block: "nearest" });
    }
  }, [active]);
  return /* @__PURE__ */ jsxDEV(
    "div",
    {
      className: "local-groupdist-kit-suggest-option",
      id,
      role: "option",
      "aria-selected": active,
      ref: option,
      onClick: onChoose,
      ...previews(onPreview, criterion),
      children: [
        /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-suggest-label", title: label, children: [
          before,
          match === "" ? null : /* @__PURE__ */ jsxDEV("mark", { className: "local-groupdist-kit-suggest-mark", children: match }, void 0, false, {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
            lineNumber: 91,
            columnNumber: 40
          }),
          after
        ] }, void 0, true, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
          lineNumber: 89,
          columnNumber: 13
        }),
        group ? /* @__PURE__ */ jsxDEV(Fragment, { children: [
          " ",
          /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-suggest-group", children: group }, void 0, false, {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
            lineNumber: 94,
            columnNumber: 29
          })
        ] }, void 0, true, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
          lineNumber: 94,
          columnNumber: 22
        }) : null,
        count === void 0 ? null : /* @__PURE__ */ jsxDEV(Fragment, { children: [
          " ",
          /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-suggest-count", children: num(count) }, void 0, false, {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
            lineNumber: 95,
            columnNumber: 50
          })
        ] }, void 0, true, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
          lineNumber: 95,
          columnNumber: 43
        })
      ]
    },
    void 0,
    true,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
      lineNumber: 80,
      columnNumber: 9
    }
  );
}, "Option");
const useActivePreview = /* @__PURE__ */ __name((criterion, onPreview) => {
  const tell = useRef(onPreview);
  useEffect(() => {
    tell.current = onPreview;
  });
  useEffect(() => tell.current?.(criterion), [JSON.stringify(criterion)]);
  useEffect(() => () => tell.current?.(null), []);
}, "useActivePreview");
const SuggestionList = /* @__PURE__ */ __name(({
  assets,
  id,
  label,
  offer,
  itemsLabel,
  typed,
  active,
  onChoose,
  onPreview
}) => {
  const groups = [
    {
      name: "filters",
      kind: "filter",
      head: typed === "" ? assets.strings.startfilter : assets.strings.filters,
      from: 0,
      list: offer.filters
    },
    { name: "items", kind: "item", head: itemsLabel, from: offer.filters.length, list: offer.items }
  ].filter(({ list }) => list.length > 0);
  const criteria = groups.flatMap(({ kind, list }) => list.map(({ key }) => ({ kind, key })));
  useActivePreview(criteria[active] ?? null, onPreview);
  return /* @__PURE__ */ jsxDEV(
    "div",
    {
      className: "local-groupdist-kit-suggest",
      id,
      role: "listbox",
      "aria-label": label,
      onMouseDown: (event) => event.preventDefault(),
      children: groups.map(({ name, head, from, list }) => /* @__PURE__ */ jsxDEV(
        "div",
        {
          role: head ? "group" : "presentation",
          "aria-labelledby": head ? `${id}-${name}` : void 0,
          children: [
            head ? /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-menu-head", id: `${id}-${name}`, role: "presentation", children: head }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
              lineNumber: 152,
              columnNumber: 27
            }) : null,
            list.map((suggestion, place) => /* @__PURE__ */ jsxDEV(
              Option,
              {
                id: `${id}-${from + place}`,
                suggestion,
                typed,
                active: from + place === active,
                onChoose: () => onChoose(from + place),
                criterion: criteria[from + place],
                onPreview
              },
              suggestion.key,
              false,
              {
                fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
                lineNumber: 155,
                columnNumber: 25
              }
            ))
          ]
        },
        name,
        true,
        {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
          lineNumber: 146,
          columnNumber: 17
        }
      ))
    },
    void 0,
    false,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/SuggestionList.tsx",
      lineNumber: 138,
      columnNumber: 9
    }
  );
}, "SuggestionList");
export {
  SuggestionList
};
//# sourceMappingURL=SuggestionList.dev.js.map
