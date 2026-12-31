var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * An icon of the assets, always decorative: the control it is in has the name.
 *
 * The only place that writes HTML. It takes a key of the assets' icons and no markup, so nothing but what PHP's
 * renderer wrote there can reach it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Icon
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useMemo } from "react";
const Icon = /* @__PURE__ */ __name(({ assets, name, className = "" }) => {
  const html = Object.hasOwn(assets.icons, name) ? assets.icons[name] : null;
  const markup = useMemo(() => ({ __html: html ?? "" }), [html]);
  return html === null ? null : /* @__PURE__ */ jsxDEV(
    "span",
    {
      className: `local-groupdist-kit-icon ${className}`.trim(),
      "aria-hidden": "true",
      dangerouslySetInnerHTML: markup
    },
    void 0,
    false,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Icon.tsx",
      lineNumber: 53,
      columnNumber: 9
    }
  );
}, "Icon");
export {
  Icon
};
//# sourceMappingURL=Icon.dev.js.map
