var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * The filter bar of the bulk edit page: the family's bar, and what this page filters its groups by.
 *
 * amd/src/bulkedit.js holds the groups and draws the table; it loads this module through bulkedit_bar.js. A facet's rule is
 * written once, in valuesOf(): what a group answers to one facet decides both whether a choice keeps it and which
 * option it is counted under, so a count never promises another list than the one a press gives.
 *
 * @module     local_groupdist/bulkeditbar
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { mount } from "./kit";
const capacityOf = /* @__PURE__ */ __name(({ members, seats }) => {
  const places = parseInt(seats, 10);
  if (Number.isNaN(places)) {
    return [];
  }
  if (members === places) {
    return ["full"];
  }
  return [members > places ? "over" : "free"];
}, "capacityOf");
const fieldOf = /* @__PURE__ */ __name((row, key) => {
  const cell = row.cells.find((entry) => entry.key === key);
  if (!cell) {
    return [];
  }
  if (cell.ischeckbox) {
    return [cell.checked ? "1" : "0"];
  }
  return [cell.value || "0"];
}, "fieldOf");
const valuesOf = /* @__PURE__ */ __name((row, key, facts) => {
  const id = String(row.groupid);
  switch (key) {
    case "seats":
      return [row.seats === "" ? "notset" : "set"];
    case "capacity":
      return capacityOf(row);
    case "members":
      return [row.members === 0 ? "empty" : "with"];
    case "visibility":
      return [String(row.visibility)];
    case "grouping":
      return row.groupingids.length === 0 ? ["none"] : row.groupingids.map(String);
    case "picture":
      return [row.pictureurl === "" ? "without" : "with"];
    case "changes":
      return [...facts.dirty.has(id) ? ["unsaved"] : [], ...facts.refused.has(id) ? ["refused"] : []];
    default:
      return fieldOf(row, key);
  }
}, "valuesOf");
const keeps = /* @__PURE__ */ __name((row, filters, facts, except) => Object.entries(filters).every(([key, chosen]) => key === except || chosen.length === 0 || valuesOf(row, key, facts).some((value) => chosen.includes(value))), "keeps");
const counted = /* @__PURE__ */ __name((facets, rows, filters, facts) => facets.map((facet) => {
  const tally = /* @__PURE__ */ new Map();
  rows.filter((row) => keeps(row, filters, facts, facet.key)).forEach((row) => {
    valuesOf(row, facet.key, facts).forEach((value) => tally.set(value, (tally.get(value) ?? 0) + 1));
  });
  return { ...facet, options: facet.options.map((option) => ({ ...option, count: tally.get(option.value) ?? 0 })) };
}), "counted");
export {
  counted,
  keeps,
  mount,
  valuesOf
};
//# sourceMappingURL=bulkeditbar.dev.js.map
