var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { Fragment, jsxDEV } from "react/jsx-dev-runtime";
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
import { useEffect, useRef } from "react";
import { Icon } from "./Icon";
import { IconButton } from "./IconButton";
import { SuggestionList } from "./SuggestionList";
import { useSuggestions } from "./useSuggestions";
const SearchField = /* @__PURE__ */ __name(({
  assets,
  id,
  search,
  open,
  narrow = false,
  onOpen,
  onEscape,
  onClose,
  onLeave,
  onReturn,
  onPreview,
  button,
  input
}) => {
  const wasopen = useRef(open);
  const { offer, listed, active, typed, show, hide, choose, keys } = useSuggestions(search, open, onClose);
  useEffect(() => {
    if (open && !wasopen.current) {
      input.current?.focus();
    }
    wasopen.current = open;
  }, [open, input]);
  if (!open) {
    return /* @__PURE__ */ jsxDEV(IconButton, { assets, icon: "search", label: search.placeholder, onClick: onOpen, ref: button }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/SearchField.tsx",
      lineNumber: 77,
      columnNumber: 16
    });
  }
  const combobox = search.suggestions ? {
    role: "combobox ",
    "aria-autocomplete": "list",
    "aria-expanded": listed,
    "aria-controls": id,
    "aria-activedescendant": active >= 0 ? `${id}-${active}` : void 0
  } : {};
  const box = /* @__PURE__ */ jsxDEV(
    "span",
    {
      className: "local-groupdist-kit-search-field",
      onFocus: onReturn,
      onBlur: (event) => {
        if (!event.currentTarget.contains(event.relatedTarget)) {
          hide();
          onLeave(event.relatedTarget);
        }
      },
      children: [
        search.busy && search.value.trim().length >= search.min ? /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-spin", "aria-hidden": "true" }, void 0, false, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/SearchField.tsx",
          lineNumber: 103,
          columnNumber: 19
        }) : /* @__PURE__ */ jsxDEV(Icon, { assets, name: "search" }, void 0, false, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/SearchField.tsx",
          lineNumber: 104,
          columnNumber: 19
        }),
        /* @__PURE__ */ jsxDEV(
          "input",
          {
            ref: input,
            type: "search",
            className: "local-groupdist-kit-search-input",
            "aria-label": search.placeholder,
            placeholder: narrow && search.short ? search.short : search.placeholder,
            autoComplete: "off",
            ...combobox,
            value: search.value,
            onClick: show,
            onChange: (event) => {
              show();
              search.onChange(event.target.value);
            },
            onKeyDown: (event) => {
              keys(event);
              if (event.key === "Escape") {
                event.preventDefault();
                onEscape();
              }
            }
          },
          void 0,
          false,
          {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/SearchField.tsx",
            lineNumber: 105,
            columnNumber: 13
          }
        ),
        search.value !== "" ? /* @__PURE__ */ jsxDEV(
          "button",
          {
            type: "button",
            className: "local-groupdist-kit-eraser",
            "aria-label": assets.strings.cleartext,
            "data-local-groupdist-kit-tip": assets.strings.cleartext,
            onMouseDown: (event) => event.preventDefault(),
            onClick: () => {
              search.onChange("");
              show();
              input.current?.focus();
            },
            children: /* @__PURE__ */ jsxDEV(Icon, { assets, name: "eraser" }, void 0, false, {
              fileName: "public/local/groupdist/js/esm/src/dimensionskit/SearchField.tsx",
              lineNumber: 141,
              columnNumber: 21
            })
          },
          void 0,
          false,
          {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/SearchField.tsx",
            lineNumber: 129,
            columnNumber: 17
          }
        ) : null
      ]
    },
    void 0,
    true,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/SearchField.tsx",
      lineNumber: 91,
      columnNumber: 9
    }
  );
  return /* @__PURE__ */ jsxDEV(Fragment, { children: [
    box,
    listed ? /* @__PURE__ */ jsxDEV(
      SuggestionList,
      {
        assets,
        id,
        label: search.placeholder,
        offer,
        itemsLabel: search.suggestions?.itemsLabel,
        typed,
        active,
        onChoose: choose,
        onPreview
      },
      void 0,
      false,
      {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/SearchField.tsx",
        lineNumber: 151,
        columnNumber: 17
      }
    ) : null
  ] }, void 0, true, {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/SearchField.tsx",
    lineNumber: 148,
    columnNumber: 9
  });
}, "SearchField");
export {
  SearchField
};
//# sourceMappingURL=SearchField.dev.js.map
