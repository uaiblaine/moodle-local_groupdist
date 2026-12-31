var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { Fragment, jsxDEV } from "react/jsx-dev-runtime";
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
import { useEffect, useId, useRef, useState } from "react";
import { Counter } from "./Counter";
import { radioKeys, useKeptFocus } from "./focus";
import { Icon } from "./Icon";
import { previews } from "./preview";
import { fill, num, normalise } from "./str";
import { useRoom } from "./useRoom";
const FEW = 8;
const CAP = 50;
const withFacet = /* @__PURE__ */ __name((values, key, chosen) => {
  const next = { ...values, [key]: chosen };
  if (chosen.length === 0) {
    delete next[key];
  }
  return next;
}, "withFacet");
const optionsOf = /* @__PURE__ */ __name((facet, chosen) => facet.options.filter((option) => option.count !== 0 || chosen.includes(option.value)), "optionsOf");
const toggled = /* @__PURE__ */ __name((facet, chosen, value) => {
  if (chosen.includes(value)) {
    return chosen.filter((entry) => entry !== value);
  }
  return facet.kind === "single" ? [value] : [...chosen, value];
}, "toggled");
const SearchedList = /* @__PURE__ */ __name(({ assets, facet, shown, chosen, headid, onChoose, onPreview }) => {
  const { strings } = assets;
  const [query, setQuery] = useState("");
  const [grouping, setGrouping] = useState("");
  const find = useRef(null);
  const keepFocus = useKeptFocus();
  const groupings = (facet.groupings ?? []).length > 1 ? facet.groupings ?? [] : [];
  const inside = groupings.find((entry) => entry.id === grouping)?.options ?? null;
  const sought = normalise(query);
  const pinned = shown.filter((option) => chosen.includes(option.value));
  const rest = shown.filter((option) => !chosen.includes(option.value) && normalise(option.label).includes(sought) && (inside === null || inside.includes(option.value)));
  const label = fill(facet.find?.label ?? strings.searchoptions, num(facet.total ?? facet.options.length));
  return /* @__PURE__ */ jsxDEV(Fragment, { children: [
    /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-fpanel-find", children: [
      /* @__PURE__ */ jsxDEV(
        "input",
        {
          ref: find,
          type: "search",
          className: "form-control form-control-sm",
          placeholder: label,
          "aria-label": label,
          autoComplete: "off",
          value: query,
          onChange: (event) => setQuery(event.target.value)
        },
        void 0,
        false,
        {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
          lineNumber: 146,
          columnNumber: 17
        }
      ),
      groupings.length > 0 ? /* @__PURE__ */ jsxDEV(
        "select",
        {
          className: "form-select form-select-sm",
          "aria-label": strings.grouping,
          value: grouping,
          onChange: (event) => setGrouping(event.target.value),
          children: [
            /* @__PURE__ */ jsxDEV("option", { value: "", children: strings.allgroupings }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
              lineNumber: 163,
              columnNumber: 25
            }),
            groupings.map((entry) => /* @__PURE__ */ jsxDEV("option", { value: entry.id, children: entry.name }, entry.id, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
              lineNumber: 164,
              columnNumber: 51
            }))
          ]
        },
        void 0,
        true,
        {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
          lineNumber: 157,
          columnNumber: 21
        }
      ) : null
    ] }, void 0, true, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
      lineNumber: 145,
      columnNumber: 13
    }),
    /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-fpanel-list", role: "group", "aria-labelledby": headid, children: [
      [...pinned, ...rest.slice(0, CAP)].map((option) => /* @__PURE__ */ jsxDEV(
        "button",
        {
          type: "button",
          className: "local-groupdist-kit-fpanel-row",
          "aria-pressed": chosen.includes(option.value),
          onClick: () => {
            keepFocus(() => find.current);
            onChoose(toggled(facet, chosen, option.value));
          },
          ...previews(onPreview, { kind: "facet", facet: facet.key, value: option.value }),
          children: [
            /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-box", "aria-hidden": "true", children: /* @__PURE__ */ jsxDEV(Icon, { assets, name: "tick" }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
              lineNumber: 183,
              columnNumber: 86
            }) }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
              lineNumber: 183,
              columnNumber: 25
            }),
            /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-fpanel-label", children: option.label }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
              lineNumber: 184,
              columnNumber: 25
            }),
            " ",
            /* @__PURE__ */ jsxDEV(Counter, { value: option.count }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
              lineNumber: 185,
              columnNumber: 25
            })
          ]
        },
        option.value,
        true,
        {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
          lineNumber: 170,
          columnNumber: 21
        }
      )),
      rest.length > CAP ? /* @__PURE__ */ jsxDEV("p", { className: "local-groupdist-kit-note", children: fill(groupings.length > 0 ? strings.moregrouping : strings.more, num(rest.length - CAP)) }, void 0, false, {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
        lineNumber: 189,
        columnNumber: 21
      }) : null,
      pinned.length + rest.length === 0 ? /* @__PURE__ */ jsxDEV("p", { className: "local-groupdist-kit-note", children: facet.find?.nomatch ?? strings.nomatch }, void 0, false, {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
        lineNumber: 194,
        columnNumber: 23
      }) : null
    ] }, void 0, true, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
      lineNumber: 168,
      columnNumber: 13
    })
  ] }, void 0, true, {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
    lineNumber: 144,
    columnNumber: 9
  });
}, "SearchedList");
const Options = /* @__PURE__ */ __name(({ assets, facet, shown, chosen, headid, onChoose, onPreview }) => {
  const single = facet.kind === "single";
  const options = single ? [{ value: "", label: assets.strings.any }, ...shown] : shown;
  const current = chosen[0] ?? "";
  const stop = shown.some((option) => option.value === current) ? current : "";
  const press = /* @__PURE__ */ __name((value) => {
    if (single) {
      onChoose(value === "" ? [] : [value]);
    } else {
      onChoose(toggled(facet, chosen, value));
    }
  }, "press");
  return /* @__PURE__ */ jsxDEV(
    "div",
    {
      className: "local-groupdist-kit-fpanel-opts",
      role: single ? "radiogroup" : "group",
      "aria-labelledby": headid,
      onKeyDown: single ? (event) => radioKeys(event, (place) => press(options[place].value)) : void 0,
      children: options.map((option) => /* @__PURE__ */ jsxDEV(
        "button",
        {
          type: "button",
          className: "local-groupdist-kit-fpanel-opt",
          onClick: () => press(option.value),
          ...option.value === "" ? {} : previews(onPreview, { kind: "facet", facet: facet.key, value: option.value }),
          ...single ? {
            "role": "radio",
            "aria-checked": option.value === current,
            "tabIndex": option.value === stop ? 0 : -1
          } : { "aria-pressed": chosen.includes(option.value) },
          children: [
            /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-fpanel-label", children: option.label }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
              lineNumber: 247,
              columnNumber: 21
            }),
            " ",
            /* @__PURE__ */ jsxDEV(Counter, { value: option.count }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
              lineNumber: 248,
              columnNumber: 21
            })
          ]
        },
        option.value,
        true,
        {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
          lineNumber: 235,
          columnNumber: 17
        }
      ))
    },
    void 0,
    false,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
      lineNumber: 228,
      columnNumber: 9
    }
  );
}, "Options");
const FacetGroup = /* @__PURE__ */ __name(({ assets, facet, chosen, onChoose, onPreview }) => {
  const headid = useId();
  const shown = optionsOf(facet, chosen);
  const Body = facet.options.length > FEW ? SearchedList : Options;
  return shown.length === 0 ? null : /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-fpanel-group", children: [
    /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-fpanel-head", id: headid, children: facet.label }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
      lineNumber: 268,
      columnNumber: 13
    }),
    /* @__PURE__ */ jsxDEV(
      Body,
      {
        assets,
        facet,
        shown,
        chosen,
        headid,
        onChoose,
        onPreview
      },
      void 0,
      false,
      {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
        lineNumber: 269,
        columnNumber: 13
      }
    ),
    facet.note ? /* @__PURE__ */ jsxDEV("p", { className: "local-groupdist-kit-note", children: facet.note }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
      lineNumber: 278,
      columnNumber: 27
    }) : null
  ] }, void 0, true, {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
    lineNumber: 267,
    columnNumber: 9
  });
}, "FacetGroup");
const FilterPanel = /* @__PURE__ */ __name(({
  assets,
  id,
  open,
  sheet = false,
  restored = false,
  facets,
  values,
  total,
  note,
  onChange,
  onClear,
  onShow,
  onPreview
}) => {
  const { strings } = assets;
  const panel = useRef(null);
  const keepFocus = useKeptFocus();
  useRoom(panel, open && !sheet);
  const counted = facets.some((facet) => facet.options.some((option) => option.count !== void 0));
  const nothing = facets.length > 0 && facets.every((facet) => optionsOf(facet, values[facet.key] ?? []).length === 0);
  useEffect(() => {
    if (open && !restored) {
      panel.current?.focus();
    }
  }, [open, sheet]);
  return /* @__PURE__ */ jsxDEV(
    "div",
    {
      className: "local-groupdist-kit-fpanel" + (sheet ? " local-groupdist-kit-fpanel--sheet" : ""),
      id,
      role: "dialog",
      "aria-label": strings.filters,
      tabIndex: -1,
      hidden: !open,
      ref: panel,
      children: [
        /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-fpanel-body", children: [
          facets.map((facet) => /* @__PURE__ */ jsxDEV(
            FacetGroup,
            {
              assets,
              facet,
              chosen: values[facet.key] ?? [],
              onChoose: (chosen) => {
                keepFocus(() => panel.current);
                onChange(withFacet(values, facet.key, chosen));
              },
              onPreview
            },
            facet.key,
            false,
            {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
              lineNumber: 315,
              columnNumber: 21
            }
          )),
          nothing ? /* @__PURE__ */ jsxDEV("p", { className: "local-groupdist-kit-note", children: strings.nomatch }, void 0, false, {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
            lineNumber: 328,
            columnNumber: 28
          }) : null,
          note ? /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-note", children: note }, void 0, false, {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
            lineNumber: 329,
            columnNumber: 25
          }) : null
        ] }, void 0, true, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
          lineNumber: 313,
          columnNumber: 13
        }),
        /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-fpanel-foot", children: [
          /* @__PURE__ */ jsxDEV("button", { type: "button", className: "btn btn-sm btn-outline-secondary", onClick: onClear, children: strings.clearfilters }, void 0, false, {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
            lineNumber: 332,
            columnNumber: 17
          }),
          /* @__PURE__ */ jsxDEV("button", { type: "button", className: "btn btn-sm btn-primary", onClick: onShow, children: total !== null && counted ? fill(strings.showcount, num(total)) : strings.show }, void 0, false, {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
            lineNumber: 335,
            columnNumber: 17
          })
        ] }, void 0, true, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
          lineNumber: 331,
          columnNumber: 13
        })
      ]
    },
    void 0,
    true,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/FilterPanel.tsx",
      lineNumber: 304,
      columnNumber: 9
    }
  );
}, "FilterPanel");
export {
  FilterPanel,
  withFacet
};
//# sourceMappingURL=FilterPanel.dev.js.map
