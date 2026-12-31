var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * A synchronous hold on Moodle's pending-JavaScript counter, the one Behat waits on.
 *
 * M.util.js_pending is what core/pending itself calls; it is on every page and takes effect at once.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/pending
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const hold = /* @__PURE__ */ __name((key) => {
  const util = window.M?.util;
  util?.js_pending(key);
  let held = true;
  return () => {
    if (held) {
      held = false;
      util?.js_complete(key);
    }
  };
}, "hold");
export {
  hold
};
//# sourceMappingURL=pending.dev.js.map
