var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * The suggestions of an open search: what is offered, which option is active, and what the field's keys do.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useSuggestions
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useEffect, useState } from "react";
import { normalise } from "./str";
import { offerFor } from "./suggest";
const NOTHING = { filters: [], items: [] };
const useSuggestions = /* @__PURE__ */ __name(({ value, min, suggestions, onChange }, open, onClose) => {
  const [asked, setAsked] = useState(true);
  const [active, setActive] = useState(-1);
  const offer = suggestions && open ? offerFor(suggestions, value, min) : NOTHING;
  const length = offer.filters.length + offer.items.length;
  const listed = asked && length > 0;
  const current = listed && active < length ? active : -1;
  useEffect(() => {
    setAsked(true);
    setActive(-1);
  }, [open]);
  useEffect(() => setActive(-1), [value]);
  const choose = /* @__PURE__ */ __name((place) => {
    const filter = offer.filters[place];
    const item = offer.items[place - offer.filters.length];
    setActive(-1);
    if (filter) {
      if (value !== "") {
        onChange("");
      }
      suggestions?.onFilter(filter.key);
    } else if (item) {
      onClose();
      suggestions?.onItem?.(item.key);
    }
  }, "choose");
  return {
    offer,
    listed,
    active: current,
    typed: normalise(value).length < Math.max(min, 1) ? "" : value,
    /**
     * Draw the list.
     *
     * @returns {void}
     */
    show: /* @__PURE__ */ __name(() => setAsked(true), "show"),
    /**
     * Take the list down.
     *
     * @returns {void}
     */
    hide: /* @__PURE__ */ __name(() => {
      setAsked(false);
      setActive(-1);
    }, "hide"),
    choose,
    /**
     * The arrows walk the options, Enter and Space choose the active one. Without one, Space is typed.
     *
     * @param {object} event The keyboard event.
     * @returns {void}
     */
    keys: /* @__PURE__ */ __name((event) => {
      if (length === 0) {
        return;
      }
      if (event.key === "ArrowDown") {
        event.preventDefault();
        setAsked(true);
        setActive(listed ? (current + 1) % length : 0);
      } else if (event.key === "ArrowUp" && listed) {
        event.preventDefault();
        setActive(Math.max(current - 1, -1));
      } else if ((event.key === "Enter" || event.key === " ") && current >= 0) {
        event.preventDefault();
        choose(current);
      }
    }, "keys")
  };
}, "useSuggestions");
export {
  useSuggestions
};
//# sourceMappingURL=useSuggestions.dev.js.map
