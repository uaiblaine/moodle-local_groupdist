var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * What the open search offers for a text, and in what order.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/suggest
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { normalise } from "./str";
const START_COUNT = 5;
const MATCH_COUNT = 8;
const ITEM_COUNT = 5;
const matchOf = /* @__PURE__ */ __name((text, term) => {
  let at = text.indexOf(term);
  if (at < 0) {
    return -1;
  }
  while (at >= 0) {
    if (at === 0 || !/[\p{L}\p{N}]/u.test(text.charAt(at - 1))) {
      return 0;
    }
    at = text.indexOf(term, at + 1);
  }
  return 1;
}, "matchOf");
const rankOf = /* @__PURE__ */ __name(({ label, group = "" }, term) => {
  const places = [matchOf(normalise(label), term), matchOf(normalise(group), term)];
  return [places[0] === 0, places[1] === 0, places[0] === 1, places[1] === 1].indexOf(true);
}, "rankOf");
const best = /* @__PURE__ */ __name((candidates, term, most) => candidates.map((suggestion) => ({ suggestion, rank: rankOf(suggestion, term) })).filter(({ rank }) => rank >= 0).sort((a, b) => a.rank - b.rank || (b.suggestion.count ?? -1) - (a.suggestion.count ?? -1)).slice(0, most).map(({ suggestion }) => suggestion), "best");
const offerFor = /* @__PURE__ */ __name(({ filters, items = [] }, text, min) => {
  const term = normalise(text);
  const useful = filters.filter(({ count }) => count !== 0);
  if (term.length < Math.max(min, 1)) {
    return {
      filters: useful.sort((a, b) => (b.count ?? -1) - (a.count ?? -1)).slice(0, START_COUNT),
      items: []
    };
  }
  return { filters: best(useful, term, MATCH_COUNT), items: best(items, term, ITEM_COUNT) };
}, "offerFor");
const markParts = /* @__PURE__ */ __name((text, typed) => {
  const term = normalise(typed);
  const letters = Array.from(text).flatMap((letter, place) => (normalise(letter) || (letter.trim() === "" ? " " : "")).split("").map((folded) => ({ folded, place })));
  const at = term === "" ? -1 : letters.map(({ folded }) => folded).join("").indexOf(term);
  if (at < 0) {
    return [text, "", ""];
  }
  const shown = Array.from(text);
  const start = letters[at].place;
  const end = letters[at + term.length - 1].place + 1;
  return [shown.slice(0, start).join(""), shown.slice(start, end).join(""), shown.slice(end).join("")];
}, "markParts");
export {
  markParts,
  offerFor
};
//# sourceMappingURL=suggest.dev.js.map
