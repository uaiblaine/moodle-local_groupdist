var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * Words and numbers: filling the strings the props carry, and comparing what a reader types.
 *
 * The strings arrive translated with their placeholders ("{$a} more"), and only the client knows the value. A value
 * goes into its sentence here, before any markup: the finished sentence is a text node or an attribute.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/str
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const fill = /* @__PURE__ */ __name((template, value) => (template ?? "").split("{$a}").join(value), "fill");
const fillObject = /* @__PURE__ */ __name((template, values) => (template ?? "").replace(/\{\$a->(\w+)\}/g, (whole, name) => Object.hasOwn(values, name) ? values[name] : whole), "fillObject");
const fillCount = /* @__PURE__ */ __name((strings, key, count, shown = num(count)) => fill(count === 1 && strings[`${key}_one`] ? strings[`${key}_one`] : strings[key], shown), "fillCount");
function num(value) {
  try {
    return new Intl.NumberFormat(document.documentElement.lang || void 0).format(value);
  } catch {
    return String(value);
  }
}
__name(num, "num");
const normalise = /* @__PURE__ */ __name((text) => text.normalize("NFD").replace(/\p{M}/gu, "").toLocaleLowerCase().trim(), "normalise");
export {
  fill,
  fillCount,
  fillObject,
  normalise,
  num
};
//# sourceMappingURL=str.dev.js.map
