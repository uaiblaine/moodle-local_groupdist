var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * The search in place: when it opens and when it folds.
 *
 * The search opens on its button and on `/`. It folds on Escape, and when the reader leaves it, which waits for the
 * click of a press. A text left in it stays in force.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useSearch
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useCallback, useEffect, useRef, useState } from "react";
import { usePress } from "./usePress";
const isOnScreen = /* @__PURE__ */ __name((bar) => {
  const box = bar?.getBoundingClientRect();
  return box !== void 0 && box.width > 0 && box.bottom > 0 && box.top < window.innerHeight;
}, "isOnScreen");
const isTyping = /* @__PURE__ */ __name(() => {
  const focused = document.activeElement;
  return focused instanceof HTMLElement && (focused.isContentEditable || focused.matches("input, textarea, select"));
}, "isTyping");
const isElsewhere = /* @__PURE__ */ __name((bar) => {
  const dialogue = document.activeElement?.closest('[role="dialog"], [role="alertdialog"], dialog, .modal');
  return Boolean(dialogue && bar && !dialogue.contains(bar) && !bar.contains(dialogue));
}, "isElsewhere");
const useSearch = /* @__PURE__ */ __name((root, text, closeLayers) => {
  const button = useRef(null);
  const input = useRef(null);
  const refocus = useRef(false);
  const [open, setOpen] = useState(false);
  const { afterPress, forget } = usePress("local-groupdist-kit-fold");
  const hassearch = text !== void 0;
  const searching = hassearch && open;
  const foldSearch = useCallback(() => afterPress(() => setOpen(false)), [afterPress]);
  const openSearch = useCallback(() => {
    forget();
    closeLayers();
    setOpen(true);
    input.current?.focus();
  }, [forget, closeLayers]);
  const closeSearch = /* @__PURE__ */ __name(() => {
    forget();
    refocus.current = true;
    setOpen(false);
  }, "closeSearch");
  const dropSearch = /* @__PURE__ */ __name(() => {
    forget();
    setOpen(false);
  }, "dropSearch");
  useEffect(() => {
    if (refocus.current) {
      refocus.current = false;
      button.current?.focus();
    }
  }, [open]);
  useEffect(() => {
    if (!hassearch) {
      return void 0;
    }
    const slash = /* @__PURE__ */ __name((event) => {
      if (event.key !== "/" || event.ctrlKey || event.metaKey || event.altKey || event.defaultPrevented || isTyping() || isElsewhere(root.current) || !isOnScreen(root.current)) {
        return;
      }
      event.preventDefault();
      openSearch();
    }, "slash");
    document.addEventListener("keydown", slash);
    return () => document.removeEventListener("keydown", slash);
  }, [hassearch, openSearch, root]);
  useEffect(() => {
    if (!searching) {
      return void 0;
    }
    const outside = /* @__PURE__ */ __name((event) => {
      if (!root.current?.contains(event.target)) {
        foldSearch();
      }
    }, "outside");
    document.addEventListener("pointerdown", outside, true);
    return () => document.removeEventListener("pointerdown", outside, true);
  }, [searching, foldSearch, root]);
  const leaveSearch = /* @__PURE__ */ __name((next) => {
    if (text === "" || next !== null && !root.current?.contains(next)) {
      foldSearch();
    }
  }, "leaveSearch");
  const escape = /* @__PURE__ */ __name((event) => {
    if (event.key === "Escape" && !event.defaultPrevented && searching) {
      event.preventDefault();
      closeSearch();
    }
  }, "escape");
  return { searching, openSearch, closeSearch, dropSearch, leaveSearch, keepSearch: forget, escape, button, input };
}, "useSearch");
export {
  useSearch
};
//# sourceMappingURL=useSearch.dev.js.map
