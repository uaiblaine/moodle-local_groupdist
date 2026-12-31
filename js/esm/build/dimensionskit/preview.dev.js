var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * What a control would keep, said while the reader points at it or the keyboard is on it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/preview
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const previews = /* @__PURE__ */ __name((onPreview, criterion) => {
  if (!onPreview) {
    return {};
  }
  const light = /* @__PURE__ */ __name(() => onPreview(criterion), "light");
  const clear = /* @__PURE__ */ __name(() => onPreview(null), "clear");
  return {
    /**
     * The pointer came onto the control.
     *
     * @param {object} event The pointer event.
     * @returns {void}
     */
    onPointerEnter: /* @__PURE__ */ __name((event) => {
      if (event.pointerType === "mouse" || event.pointerType === "pen") {
        light();
      }
    }, "onPointerEnter"),
    onPointerLeave: clear,
    onFocus: light,
    onBlur: clear
  };
}, "previews");
export {
  previews
};
//# sourceMappingURL=preview.dev.js.map
