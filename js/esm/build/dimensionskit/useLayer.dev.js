var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * The one open layer of a bar: which it is, and what closes it. A layer the bar no longer offers is closed, not hidden:
 * it takes no key while it is away and does not open by itself when it is offered again.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useLayer
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useCallback, useEffect, useLayoutEffect, useState } from "react";
import { usePress } from "./usePress";
const useLayer = /* @__PURE__ */ __name((id, root, offered, first = null) => {
  const [layer, setNow] = useState(first);
  const [restored, setRestored] = useState(first !== null);
  const [withdrawn, setWithdrawn] = useState(null);
  const layerid = layer === null ? null : `${id}-${layer}`;
  const { afterPress } = usePress("local-groupdist-kit-layer");
  const setLayer = useCallback((next) => {
    setRestored(false);
    setNow(next);
  }, []);
  if (layer !== null && !offered[layer]) {
    setLayer(null);
    setWithdrawn(layer);
  }
  useLayoutEffect(() => {
    if (withdrawn !== null) {
      const gone = `${id}-${withdrawn}`;
      if (document.getElementById(gone)?.contains(document.activeElement)) {
        root.current?.querySelector(`[aria-controls="${CSS.escape(gone)}"]`)?.focus();
      }
      setWithdrawn(null);
    }
  }, [id, root, withdrawn]);
  const trigger = useCallback(() => layerid === null ? null : root.current?.querySelector(`[aria-controls="${CSS.escape(layerid)}"]`) ?? null, [layerid, root]);
  const closeLayer = useCallback(() => {
    trigger()?.focus();
    setLayer(null);
  }, [trigger, setLayer]);
  useEffect(() => {
    if (layerid === null) {
      return void 0;
    }
    const elsewhere = /* @__PURE__ */ __name((event) => {
      const target = event.target;
      if (restored && event.type === "focusin") {
        setRestored(!document.getElementById(layerid)?.contains(target));
        return;
      }
      const open = document.getElementById(layerid);
      const button = trigger();
      if (open?.contains(target) || button?.contains(target)) {
        return;
      }
      setLayer(null);
      if (event.type === "pointerdown") {
        afterPress(() => {
          const active = document.activeElement;
          if (active === null || active === document.body || open?.contains(active)) {
            button?.focus({ preventScroll: true });
          }
        });
      }
    }, "elsewhere");
    const escape = /* @__PURE__ */ __name((event) => {
      if (event.key === "Escape" && !event.defaultPrevented) {
        event.preventDefault();
        closeLayer();
      }
    }, "escape");
    document.addEventListener("pointerdown", elsewhere, true);
    document.addEventListener("focusin", elsewhere, true);
    document.addEventListener("keydown", escape);
    return () => {
      document.removeEventListener("pointerdown", elsewhere, true);
      document.removeEventListener("focusin", elsewhere, true);
      document.removeEventListener("keydown", escape);
    };
  }, [layerid, restored, trigger, setLayer, closeLayer, afterPress]);
  return { layer, setLayer, closeLayer, restored };
}, "useLayer");
export {
  useLayer
};
//# sourceMappingURL=useLayer.dev.js.map
