var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * The bar's tooltips, put off by Escape until the reader comes to a button again.
 *
 * A tooltip shown by hover or focus must be dismissible without moving either (WCAG 1.4.13), and the Escape that closes
 * a menu gives the focus back to its button, which would raise that button's tooltip. The key is only listened to: it
 * still closes whatever is open.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useTips
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useEffect, useState } from "react";
const useTips = /* @__PURE__ */ __name(() => {
  const [off, setOff] = useState(false);
  useEffect(() => {
    const key = /* @__PURE__ */ __name((event) => {
      if (event.key === "Escape" || event.key === "Tab") {
        setOff(event.key === "Escape");
      }
    }, "key");
    document.addEventListener("keydown", key, true);
    return () => document.removeEventListener("keydown", key, true);
  }, []);
  return {
    off,
    /**
     * The pointer moved onto something of the bar; a move inside a button is no coming back.
     *
     * @param {object} event The pointer event.
     * @returns {void}
     */
    pointed: /* @__PURE__ */ __name(({ target, relatedTarget }) => {
      const host = target instanceof Element ? target.closest("[data-local-groupdist-kit-tip]") : null;
      if (host && !(relatedTarget instanceof Node && host.contains(relatedTarget))) {
        setOff(false);
      }
    }, "pointed")
  };
}, "useTips");
export {
  useTips
};
//# sourceMappingURL=useTips.dev.js.map
