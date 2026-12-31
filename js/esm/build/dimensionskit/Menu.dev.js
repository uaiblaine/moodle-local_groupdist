var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { Fragment, jsxDEV } from "react/jsx-dev-runtime";
/**
 * The menus a button of the bar opens: actions and groups of choices, or independent on/off choices.
 *
 * One item holds the tab stop, the chosen one until the arrows move it; an opened menu takes the focus on it. The
 * arrows go through every item of every section and wrap; an item with nothing to do is reached and does nothing. A
 * link to anything but a page of the web is such an item: the addresses come from the surface's data.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Menu
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useEffect, useId, useRef, useState } from "react";
import { Icon } from "./Icon";
import { useRoom } from "./useRoom";
const menuKeys = /* @__PURE__ */ __name((event) => {
  const items = Array.from(event.currentTarget.querySelectorAll('[role^="menuitem"]'));
  const at = items.indexOf(document.activeElement);
  const places = {
    ArrowDown: (at + 1) % items.length,
    ArrowUp: (Math.max(at, 0) - 1 + items.length) % items.length,
    Home: 0,
    End: items.length - 1
  };
  if (event.key === " " && items[at] instanceof HTMLAnchorElement) {
    event.preventDefault();
    items[at].click();
  } else if (event.key in places && items.length > 0) {
    event.preventDefault();
    items[places[event.key]].focus();
  }
}, "menuKeys");
const isWebAddress = /* @__PURE__ */ __name((href) => {
  try {
    return ["http:", "https:"].includes(new URL(href, document.baseURI).protocol);
  } catch {
    return false;
  }
}, "isWebAddress");
const Item = /* @__PURE__ */ __name(({ assets, item, kind, stop, reason, onFocus, onSelect }) => {
  const inside = /* @__PURE__ */ jsxDEV(Fragment, { children: [
    kind === "menuitemcheckbox" ? /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-box", "aria-hidden": "true", children: /* @__PURE__ */ jsxDEV(Icon, { assets, name: "tick" }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
      lineNumber: 146,
      columnNumber: 78
    }) }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
      lineNumber: 146,
      columnNumber: 17
    }) : /* @__PURE__ */ jsxDEV(Icon, { assets, name: item.icon ?? "" }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
      lineNumber: 147,
      columnNumber: 17
    }),
    /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-menu-label", children: item.label }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
      lineNumber: 148,
      columnNumber: 13
    }),
    item.hint ? /* @__PURE__ */ jsxDEV(Fragment, { children: [
      " ",
      /* @__PURE__ */ jsxDEV(
        "span",
        {
          className: "local-groupdist-kit-menu-hint" + (item.marked ? " local-groupdist-kit-menu-hint--new" : ""),
          children: item.hint
        },
        void 0,
        false,
        {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
          lineNumber: 152,
          columnNumber: 21
        }
      )
    ] }, void 0, true, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
      lineNumber: 150,
      columnNumber: 17
    }) : null,
    kind === "menuitemradio" ? /* @__PURE__ */ jsxDEV(Icon, { assets, name: "tick", className: "local-groupdist-kit-tick" }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
      lineNumber: 159,
      columnNumber: 41
    }) : null
  ] }, void 0, true, {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
    lineNumber: 144,
    columnNumber: 9
  });
  const shared = {
    className: "local-groupdist-kit-menu-item" + (item.destructive ? " local-groupdist-kit-menu-item--danger" : ""),
    role: kind,
    tabIndex: stop ? 0 : -1,
    "aria-disabled": item.disabled ? true : void 0,
    "aria-describedby": reason,
    onFocus,
    onClick: onSelect
  };
  return item.href === void 0 ? /* @__PURE__ */ jsxDEV(
    "button",
    {
      type: "button",
      "aria-checked": kind === "menuitem" ? void 0 : Boolean(item.checked),
      ...shared,
      children: inside
    },
    void 0,
    false,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
      lineNumber: 173,
      columnNumber: 9
    }
  ) : (
    // Core underlines every link of a dark page but those of its own menus, which it knows by this class.
    /* @__PURE__ */ jsxDEV("a", { href: item.disabled ? void 0 : item.href, ...shared, className: `${shared.className} dropdown-item`, children: inside }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
      lineNumber: 182,
      columnNumber: 9
    })
  );
}, "Item");
const Layer = /* @__PURE__ */ __name(({ assets, id, label, open, sections: given, onSelect }) => {
  const uid = useId();
  const layer = useRef(null);
  const [visited, setVisited] = useState(null);
  useRoom(layer, open);
  const sections = given.map((section) => ({ ...section, items: section.items.map((item) => item.href === void 0 || isWebAddress(item.href) ? item : { ...item, disabled: true }) }));
  const items = sections.flatMap((section) => section.items);
  const usable = items.filter((item) => !item.disabled);
  const stop = (items.find((item) => item.key === visited) ?? usable.find((item) => item.checked) ?? usable[0] ?? items[0])?.key;
  useEffect(() => {
    if (open) {
      layer.current?.querySelector('[tabindex="0"]')?.focus();
    } else {
      setVisited(null);
    }
  }, [open]);
  return /* @__PURE__ */ jsxDEV(
    "div",
    {
      className: "local-groupdist-kit-menu",
      id,
      role: "menu",
      "aria-label": label,
      hidden: !open,
      ref: layer,
      onKeyDown: menuKeys,
      children: sections.map((section, place) => {
        const head = `${uid}-${place}`;
        const note = `${head}-note`;
        return /* @__PURE__ */ jsxDEV(
          "div",
          {
            className: "local-groupdist-kit-menu-section",
            role: section.label ? "group" : "presentation",
            "aria-labelledby": section.label ? head : void 0,
            children: [
              place > 0 ? /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-menu-sep", role: "separator" }, void 0, false, {
                fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
                lineNumber: 234,
                columnNumber: 38
              }) : null,
              section.label ? /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-menu-head", id: head, role: "presentation", children: section.label }, void 0, false, {
                fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
                lineNumber: 236,
                columnNumber: 31
              }) : null,
              section.items.map((item) => /* @__PURE__ */ jsxDEV(
                Item,
                {
                  assets,
                  item,
                  kind: section.kind,
                  stop: item.key === stop,
                  reason: section.note && item.disabled && !item.checked ? note : void 0,
                  onFocus: () => setVisited(item.key),
                  onSelect: () => {
                    if (!item.disabled) {
                      onSelect(item);
                    }
                  }
                },
                item.key,
                false,
                {
                  fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
                  lineNumber: 239,
                  columnNumber: 29
                }
              )),
              section.note ? /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-menu-note", id: note, role: "presentation", children: section.note }, void 0, false, {
                fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
                lineNumber: 255,
                columnNumber: 31
              }) : null
            ]
          },
          head,
          true,
          {
            fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
            lineNumber: 228,
            columnNumber: 21
          }
        );
      })
    },
    void 0,
    false,
    {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
      lineNumber: 214,
      columnNumber: 9
    }
  );
}, "Layer");
const Menu = /* @__PURE__ */ __name(({ sections, onClose, ...rest }) => /* @__PURE__ */ jsxDEV(
  Layer,
  {
    ...rest,
    sections: sections.filter((section) => section.items.length > 0).map(({ label, choices, note, items }) => ({ label, kind: choices ? "menuitemradio" : "menuitem", note, items })),
    onSelect: (item) => {
      item.onSelect?.();
      onClose();
    }
  },
  void 0,
  false,
  {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
    lineNumber: 271,
    columnNumber: 5
  }
), "Menu");
const ChoiceMenu = /* @__PURE__ */ __name(({ groups, actions = [], ...rest }) => /* @__PURE__ */ jsxDEV(
  Layer,
  {
    ...rest,
    sections: [
      ...groups.map((group) => ({ ...group, kind: "menuitemcheckbox" })),
      { kind: "menuitem", items: actions }
    ].filter((section) => section.items.length > 0),
    onSelect: (item) => item.onSelect?.()
  },
  void 0,
  false,
  {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/Menu.tsx",
    lineNumber: 290,
    columnNumber: 5
  }
), "ChoiceMenu");
export {
  ChoiceMenu,
  Menu
};
//# sourceMappingURL=Menu.dev.js.map
