var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * The room an open layer has: from its own top edge down to the window's end.
 *
 * A bar low on the page leaves less than the layer's largest height under it, and the layer's foot fell under the
 * window's edge. Its height follows the room as the page scrolls and the window changes, down to a floor under which
 * the page scrolls instead.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useRoom
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useLayoutEffect } from "react";
const ROOM = "--local-groupdist-kit-room";
const SHARE = 0.7;
const MARGIN = 8;
const FLOOR = 256;
const useRoom = /* @__PURE__ */ __name((layer, open) => {
  useLayoutEffect(() => {
    const element = layer.current;
    if (!open || !element) {
      return void 0;
    }
    const fit = /* @__PURE__ */ __name(() => {
      const under = window.innerHeight - element.getBoundingClientRect().top - MARGIN;
      element.style.setProperty(ROOM, `${Math.min(window.innerHeight * SHARE, Math.max(under, FLOOR))}px`);
    }, "fit");
    fit();
    window.addEventListener("resize", fit);
    window.addEventListener("scroll", fit, true);
    return () => {
      window.removeEventListener("resize", fit);
      window.removeEventListener("scroll", fit, true);
      element.style.removeProperty(ROOM);
    };
  }, [layer, open]);
}, "useRoom");
export {
  useRoom
};
//# sourceMappingURL=useRoom.dev.js.map
