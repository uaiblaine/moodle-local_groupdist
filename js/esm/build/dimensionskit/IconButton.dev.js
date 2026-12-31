var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * A control with an icon and no visible word: its accessible name, and the tooltip that repeats it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/IconButton
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { Counter } from "./Counter";
import { Icon } from "./Icon";
import { previews } from "./preview";
const IconButton = /* @__PURE__ */ __name(({
  assets,
  icon,
  label,
  tip,
  chevron = false,
  badge,
  pressed,
  popup,
  expanded,
  controls,
  held = false,
  preview,
  onClick,
  onKeyDown,
  ref
}) => /* @__PURE__ */ jsxDEV(
  "button",
  {
    type: "button",
    className: "local-groupdist-kit-iconbtn",
    "aria-label": label,
    "data-local-groupdist-kit-tip": tip ?? label,
    "aria-pressed": pressed,
    "aria-haspopup": popup,
    "aria-expanded": expanded,
    "aria-controls": controls,
    "aria-disabled": held || void 0,
    ref,
    onClick: held ? void 0 : onClick,
    onKeyDown: held ? void 0 : onKeyDown,
    ...preview ? previews(preview.onPreview, preview.criterion) : {},
    children: [
      /* @__PURE__ */ jsxDEV(Icon, { assets, name: icon }, void 0, false, {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/IconButton.tsx",
        lineNumber: 82,
        columnNumber: 9
      }),
      chevron ? /* @__PURE__ */ jsxDEV(Icon, { assets, name: "chevron", className: "local-groupdist-kit-chevron" }, void 0, false, {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/IconButton.tsx",
        lineNumber: 83,
        columnNumber: 20
      }) : null,
      /* @__PURE__ */ jsxDEV(Counter, { value: badge, loud: true }, void 0, false, {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/IconButton.tsx",
        lineNumber: 84,
        columnNumber: 9
      })
    ]
  },
  void 0,
  true,
  {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/IconButton.tsx",
    lineNumber: 67,
    columnNumber: 5
  }
), "IconButton");
export {
  IconButton
};
//# sourceMappingURL=IconButton.dev.js.map
