var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * A number that counts items: quiet beside what it counts, or loud on Filters.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Counter
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { num } from "./str";
const Counter = /* @__PURE__ */ __name(({ value, loud = false }) => {
  if (value === void 0) {
    return null;
  }
  return loud ? /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-badge", "aria-hidden": "true", hidden: value === 0, children: num(value) }, void 0, false, {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/Counter.tsx",
    lineNumber: 51,
    columnNumber: 11
  }) : /* @__PURE__ */ jsxDEV("small", { className: "local-groupdist-kit-counter", children: num(value) }, void 0, false, {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/Counter.tsx",
    lineNumber: 52,
    columnNumber: 11
  });
}, "Counter");
export {
  Counter
};
//# sourceMappingURL=Counter.dev.js.map
