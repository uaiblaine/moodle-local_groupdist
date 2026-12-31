var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * What must wait for the pointer to come up: a change of layout a press causes.
 *
 * A browser sends the click to what the press and the release have in common. A layout that moves between the
 * two (a field folding as the press takes its focus) puts something else under the pointer, and the click is
 * lost. So such a change runs as the click arrives, its target settled and its handlers still to run; without a
 * press it runs at once, which is the keyboard's path.
 *
 * On a touch screen the focus moves, and the click is aimed, after the finger has left: the release alone does
 * not end a press, its click does.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/usePress
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useCallback, useEffect, useRef } from "react";
import { hold } from "./pending";
const CLICK_WAIT = 400;
const HOLD_MAX = 2e3;
const usePress = /* @__PURE__ */ __name((key) => {
  const pressed = useRef(false);
  const waiting = useRef(null);
  const release = useRef(null);
  const forget = useCallback(() => {
    waiting.current = null;
    release.current?.();
    release.current = null;
  }, []);
  const afterPress = useCallback((change) => {
    if (!pressed.current) {
      change();
      return;
    }
    waiting.current = change;
    release.current ??= hold(key);
  }, [key]);
  useEffect(() => {
    let timer = 0;
    const end = /* @__PURE__ */ __name(() => {
      window.clearTimeout(timer);
      pressed.current = false;
      try {
        waiting.current?.();
      } finally {
        forget();
      }
    }, "end");
    const pointerdown = /* @__PURE__ */ __name(() => {
      window.clearTimeout(timer);
      pressed.current = true;
      timer = window.setTimeout(end, HOLD_MAX);
    }, "pointerdown");
    const pointerup = /* @__PURE__ */ __name(() => {
      window.clearTimeout(timer);
      timer = window.setTimeout(end, CLICK_WAIT);
    }, "pointerup");
    const keydown = /* @__PURE__ */ __name((event) => {
      if (event.key === "Tab") {
        end();
      }
    }, "keydown");
    document.addEventListener("pointerdown", pointerdown, true);
    document.addEventListener("pointerup", pointerup, true);
    document.addEventListener("click", end, true);
    document.addEventListener("contextmenu", end, true);
    document.addEventListener("pointercancel", end, true);
    document.addEventListener("dragend", end, true);
    window.addEventListener("blur", end);
    document.addEventListener("keydown", keydown, true);
    return () => {
      document.removeEventListener("pointerdown", pointerdown, true);
      document.removeEventListener("pointerup", pointerup, true);
      document.removeEventListener("click", end, true);
      document.removeEventListener("contextmenu", end, true);
      document.removeEventListener("pointercancel", end, true);
      document.removeEventListener("dragend", end, true);
      window.removeEventListener("blur", end);
      document.removeEventListener("keydown", keydown, true);
      window.clearTimeout(timer);
      pressed.current = false;
      forget();
    };
  }, [forget]);
  return { afterPress, forget };
}, "usePress");
export {
  usePress
};
//# sourceMappingURL=usePress.dev.js.map
