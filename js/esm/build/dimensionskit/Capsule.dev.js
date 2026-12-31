var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * The bar's capsule of icon buttons: the favourites star, Filters, then Organise, Columns, View and Download, each menu
 * under its own button.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Capsule
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { columnActions, columnGroups, linkItems, organiseSections, viewChoices, viewSections } from "./barMenus";
import { IconButton } from "./IconButton";
import { ChoiceMenu, Menu } from "./Menu";
import { fill, num } from "./str";
const Capsule = /* @__PURE__ */ __name(({
  id,
  assets,
  favourites,
  organise,
  columns,
  view,
  downloads,
  downloadsHeld,
  inforce,
  filters,
  onPreview,
  layer,
  setLayer,
  closeLayer
}) => {
  const { strings } = assets;
  const hasdownloads = downloads.length > 0 || downloadsHeld;
  if (inforce === null && !hasdownloads && ![favourites, organise, columns, view].some(Boolean)) {
    return null;
  }
  const opener = /* @__PURE__ */ __name((name, button, drawn) => {
    const ismenu = drawn !== void 0;
    return /* @__PURE__ */ jsxDEV("span", { className: "local-groupdist-kit-anchor", children: [
      /* @__PURE__ */ jsxDEV(
        IconButton,
        {
          assets,
          ...button,
          chevron: ismenu,
          popup: ismenu ? "menu" : "dialog",
          expanded: layer === name && !button.held,
          controls: `${id}-${name}`,
          onClick: () => setLayer(layer === name ? null : name),
          onKeyDown: (event) => {
            if (ismenu && (event.key === "ArrowDown" || event.key === "ArrowUp")) {
              event.preventDefault();
              setLayer(name);
            }
          },
          ref: name === "filters" ? filters : void 0
        },
        void 0,
        false,
        {
          fileName: "public/local/groupdist/js/esm/src/dimensionskit/Capsule.tsx",
          lineNumber: 72,
          columnNumber: 17
        }
      ),
      drawn
    ] }, void 0, true, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Capsule.tsx",
      lineNumber: 71,
      columnNumber: 13
    });
  }, "opener");
  const menu = /* @__PURE__ */ __name((name, label) => ({ assets, id: `${id}-${name}`, label, open: layer === name }), "menu");
  const views = view ? viewChoices(assets, view) : [];
  return /* @__PURE__ */ jsxDEV("div", { className: "local-groupdist-kit-capsule", children: [
    favourites ? /* @__PURE__ */ jsxDEV(
      IconButton,
      {
        assets,
        icon: favourites.pressed ? "staron" : "star",
        label: favourites.count === void 0 ? strings.favourites : fill(strings.favouritescount, num(favourites.count)),
        tip: strings.favourites,
        pressed: favourites.pressed,
        preview: { criterion: { kind: "favourites" }, onPreview },
        onClick: favourites.onToggle
      },
      void 0,
      false,
      {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/Capsule.tsx",
        lineNumber: 106,
        columnNumber: 17
      }
    ) : null,
    inforce === null ? null : opener("filters", {
      icon: "filter",
      label: inforce > 0 ? fill(strings.filtersinforce, num(inforce)) : strings.filters,
      badge: inforce
    }),
    organise ? opener("organise", { icon: "organise", label: strings.organise }, /* @__PURE__ */ jsxDEV(Menu, { ...menu("organise", strings.organise), sections: organiseSections(assets, organise), onClose: closeLayer }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Capsule.tsx",
      lineNumber: 124,
      columnNumber: 17
    })) : null,
    columns ? opener("columns", { icon: "columns", label: strings.columns }, /* @__PURE__ */ jsxDEV(
      ChoiceMenu,
      {
        ...menu("columns", strings.columns),
        groups: columnGroups(assets, columns),
        actions: columnActions(assets, columns)
      },
      void 0,
      false,
      {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/Capsule.tsx",
        lineNumber: 127,
        columnNumber: 17
      }
    )) : null,
    view ? opener("view", {
      icon: (views.find((choice) => choice.value === view.value) ?? views[0])?.icon ?? "list",
      label: strings.view
    }, /* @__PURE__ */ jsxDEV(Menu, { ...menu("view", strings.view), sections: viewSections(assets, view), onClose: closeLayer }, void 0, false, {
      fileName: "public/local/groupdist/js/esm/src/dimensionskit/Capsule.tsx",
      lineNumber: 137,
      columnNumber: 17
    })) : null,
    hasdownloads ? opener("download", { icon: "download", label: strings.download, held: downloadsHeld }, /* @__PURE__ */ jsxDEV(
      Menu,
      {
        ...menu("download", strings.download),
        open: layer === "download" && !downloadsHeld,
        sections: [{ items: linkItems(downloads, "download") }],
        onClose: closeLayer
      },
      void 0,
      false,
      {
        fileName: "public/local/groupdist/js/esm/src/dimensionskit/Capsule.tsx",
        lineNumber: 140,
        columnNumber: 17
      }
    )) : null
  ] }, void 0, true, {
    fileName: "public/local/groupdist/js/esm/src/dimensionskit/Capsule.tsx",
    lineNumber: 104,
    columnNumber: 9
  });
}, "Capsule");
export {
  Capsule
};
//# sourceMappingURL=Capsule.dev.js.map
