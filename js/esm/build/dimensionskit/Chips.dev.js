var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * The filters in force, each removed with one press, then "Clear all" from two up.
 *
 * The row stays in the page while it is empty, hidden: a chip that goes leaves the keyboard on the chip that takes
 * its place, or where the row's owner says when none is left.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Chips
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useRef } from "react";
import { useKeptFocus } from "./focus";
import { Icon } from "./Icon";
import { fill } from "./str";
const Chips = /* @__PURE__ */ __name(({ assets, chips, onClearAll, aside, fallback }) => {
  const row = useRef(null);
  const keepFocus = useKeptFocus();
  const chipAt = /* @__PURE__ */ __name((place) => {
    const left = row.current?.querySelectorAll(".local-groupdist-kit-chip") ?? [];
    return left[Math.min(place, left.length - 1)] ?? fallback?.() ?? null;
  }, "chipAt");
  return /* @__PURE__ */ jsxDEV(
    "div",
    {
      className: "local-groupdist-kit-chips",
      "data-region": "local-groupdist-kit-chips",
      hidden: chips.length === 0 && !aside,
      ref: row,
      children: [
        chips.map((chip, place) => /* @__PURE__ */ jsxDEV(
          "button",
          {
            type: "button",
            className: "local-groupdist-kit-chip",
            "aria-label": fill(assets.strings.removefilter, chip.text),
            onClick: () => {
              keepFocus(() => chipAt(place));
              chip.onRemove();
            },
            children: [
              /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-chip-text", children: chip.text }, void 0, false, {
                fileName: "public/local/groupdist/js/esm/src/dimensionskit/Chips.tsx",
                lineNumber: 85,
                columnNumber: 21
              }),
              /* @__PURE__ */ jsxDEV(Icon, { assets, name: "remove" }, void 0, false, {
                fileName: "public/local/groupdist/js/esm/src/dimensionskit/Chips.tsx",
                lineNumber: 86,
                columnNumber: 21
              })
            ]
          },
          chip.key,
          true,
          {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/Chips.tsx",
            lineNumber: 75,
            columnNumber: 17
          }
        )),
        chips.length > 1 ? /* @__PURE__ */ jsxDEV(
          "button",
          {
            type: "button",
            className: "local-groupdist-kit-clearall",
            onClick: () => {
              keepFocus(() => chipAt(0));
              onClearAll();
            },
            children: assets.strings.clearall
          },
          void 0,
          false,
          {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/Chips.tsx",
            lineNumber: 90,
            columnNumber: 17
          }
        ) : null,
        aside
      ]
    },
    void 0,
    true,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Chips.tsx",
      lineNumber: 68,
      columnNumber: 9
    }
  );
}, "Chips");
export {
  Chips
};
//# sourceMappingURL=Chips.dev.js.map
