var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * A segmented control: one of two to four visible values, each with its count where the surface counts.
 *
 * A radio group with one tab stop. The chosen cell's ground is one thumb that slides to it; until the cells have a
 * size to measure, the chosen cell carries the ground itself.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Segmented
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from "react";
import { Counter } from "./Counter";
import { radioKeys } from "./focus";
import { previews } from "./preview";
const thumbOver = /* @__PURE__ */ __name((group) => {
  const cell = group?.querySelector('[aria-checked="true"]');
  if (!group || !cell || cell.offsetWidth === 0) {
    return null;
  }
  const x = window.getComputedStyle(group).direction === "rtl" ? cell.offsetLeft + cell.offsetWidth - group.clientWidth : cell.offsetLeft;
  return { width: cell.offsetWidth, height: cell.offsetHeight, transform: `translate(${x}px, ${cell.offsetTop}px)` };
}, "thumbOver");
const Segmented = /* @__PURE__ */ __name(({ label, value, cells, onChange, onPreview }) => {
  const group = useRef(null);
  const [thumb, setThumb] = useState(null);
  const shown = cells.filter((cell) => cell.count !== 0 || cell.value === value);
  const stop = shown.some((cell) => cell.value === value) ? value : shown[0]?.value;
  const measure = useCallback(() => {
    const next = thumbOver(group.current);
    setThumb((now) => JSON.stringify(now) === JSON.stringify(next) ? now : next);
  }, []);
  useLayoutEffect(measure);
  useEffect(() => {
    if (!group.current || typeof ResizeObserver === "undefined") {
      return void 0;
    }
    const observer = new ResizeObserver(measure);
    observer.observe(group.current);
    return () => observer.disconnect();
  }, [measure]);
  return /* @__PURE__ */ jsxDEV(
    "div",
    {
      className: "local-groupdist-kit-root local-groupdist-kit-seg" + (thumb ? " local-groupdist-kit-seg--thumb" : ""),
      role: "radiogroup",
      "aria-label": label,
      ref: group,
      onKeyDown: (event) => radioKeys(event, (place) => onChange(shown[place].value)),
      children: [
        thumb ? /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-seg-thumb", "aria-hidden": "true", style: thumb }, void 0, false, {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/Segmented.tsx",
          lineNumber: 92,
          columnNumber: 22
        }) : null,
        shown.map((cell) => /* @__PURE__ */ jsxDEV(
          "button",
          {
            type: "button",
            className: "local-groupdist-kit-seg-cell",
            role: "radio",
            "aria-checked": cell.value === value,
            tabIndex: cell.value === stop ? 0 : -1,
            onClick: () => onChange(cell.value),
            ...previews(onPreview, { kind: "scope", value: cell.value }),
            children: [
              /* @__PURE__ */ jsxDEV("span", { children: cell.label }, void 0, false, {
                fileName: "public/local/groupdist/js/esm/src/dimensionskit/Segmented.tsx",
                lineNumber: 104,
                columnNumber: 21
              }),
              " ",
              /* @__PURE__ */ jsxDEV(Counter, { value: cell.count }, void 0, false, {
                fileName: "public/local/groupdist/js/esm/src/dimensionskit/Segmented.tsx",
                lineNumber: 105,
                columnNumber: 21
              })
            ]
          },
          cell.value,
          true,
          {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/Segmented.tsx",
            lineNumber: 94,
            columnNumber: 17
          }
        ))
      ]
    },
    void 0,
    true,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Segmented.tsx",
      lineNumber: 84,
      columnNumber: 9
    }
  );
}, "Segmented");
export {
  Segmented
};
//# sourceMappingURL=Segmented.dev.js.map
