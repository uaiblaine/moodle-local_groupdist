var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * Where the keyboard goes: along a group of choices, and after the control it was on has gone.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/focus
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useCallback, useEffect, useRef } from "react";
const nextPlace = /* @__PURE__ */ __name((event, at, length) => {
  const rtl = window.getComputedStyle(event.currentTarget).direction === "rtl";
  switch (event.key) {
    case "Home":
      return 0;
    case "End":
      return length - 1;
    case "ArrowDown":
    case (rtl ? "ArrowLeft" : "ArrowRight"):
      return (at + 1) % length;
    case "ArrowUp":
    case (rtl ? "ArrowRight" : "ArrowLeft"):
      return (Math.max(at, 0) - 1 + length) % length;
    default:
      return -1;
  }
}, "nextPlace");
const radioKeys = /* @__PURE__ */ __name((event, choose) => {
  const radios = Array.from(event.currentTarget.querySelectorAll('[role="radio"]'));
  const next = radios.length === 0 ? -1 : nextPlace(event, radios.indexOf(document.activeElement), radios.length);
  if (next < 0) {
    return;
  }
  event.preventDefault();
  choose(next);
  radios[next].focus();
}, "radioKeys");
const useKeptFocus = /* @__PURE__ */ __name(() => {
  const waiting = useRef(null);
  useEffect(() => {
    const active = document.activeElement;
    if (waiting.current && (active === null || active === document.body)) {
      const target = waiting.current();
      waiting.current = null;
      target?.focus();
    }
  });
  useEffect(() => {
    const drop = /* @__PURE__ */ __name(() => {
      waiting.current = null;
    }, "drop");
    document.addEventListener("pointerdown", drop, true);
    document.addEventListener("keydown", drop, true);
    return () => {
      document.removeEventListener("pointerdown", drop, true);
      document.removeEventListener("keydown", drop, true);
    };
  }, []);
  return useCallback((find) => {
    waiting.current = find;
  }, []);
}, "useKeptFocus");
export {
  radioKeys,
  useKeptFocus
};
//# sourceMappingURL=focus.dev.js.map
