var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * What the bar's four menus hold, from the props a surface gives: Organise, Columns, View and Download.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/barMenus
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const linkItems = /* @__PURE__ */ __name((links, icon) => links.map((link, place) => ({
  key: `link-${place}`,
  label: link.label,
  icon: link.icon ?? icon,
  href: link.href
})), "linkItems");
const organiseSections = /* @__PURE__ */ __name(({ strings }, organise) => {
  const section = /* @__PURE__ */ __name((label, group) => ({
    label,
    choices: true,
    note: group?.choices.find((choice) => choice.unavailable)?.unavailable,
    items: (group?.choices ?? []).map((choice) => ({
      key: `${label}-${choice.value}`,
      label: choice.label,
      icon: choice.icon,
      checked: choice.value === group?.value,
      disabled: Boolean(choice.unavailable),
      /**
       * Hand over the choice.
       *
       * @returns {void}
       */
      onSelect: /* @__PURE__ */ __name(() => group?.onChange(choice.value), "onSelect")
    }))
  }), "section");
  return [section(strings.groupby, organise.group), section(strings.sortby, organise.sort)];
}, "organiseSections");
const viewChoices = /* @__PURE__ */ __name(({ strings }, view) => {
  const own = {
    auto: strings.viewauto,
    table: strings.table,
    cards: strings.cards,
    list: strings.list
  };
  const automatic = view.automatic ? [{ value: "auto", hint: strings.viewautohint }] : [];
  return [...automatic, ...view.choices].map((choice) => ({
    ...choice,
    label: choice.label ?? own[choice.value] ?? choice.value,
    icon: choice.icon ?? choice.value
  }));
}, "viewChoices");
const viewSections = /* @__PURE__ */ __name((assets, view) => {
  const plain = [];
  const separated = [];
  viewChoices(assets, view).forEach((choice) => (choice.separated ? separated : plain).push({
    key: `view-${choice.value}`,
    label: choice.label,
    icon: choice.icon,
    hint: choice.hint,
    checked: choice.value === view.value,
    /**
     * Hand over the view.
     *
     * @returns {void}
     */
    onSelect: /* @__PURE__ */ __name(() => view.onChange(choice.value), "onSelect")
  }));
  return [
    { choices: true, items: plain },
    { choices: true, items: separated },
    { items: linkItems(view.links ?? [], "table") }
  ];
}, "viewSections");
const columnGroups = /* @__PURE__ */ __name(({ strings }, columns) => {
  const { limit } = columns;
  const shown = new Set(columns.shown);
  const optional = columns.catalogue.filter((column) => !column.fixed && shown.has(column.key)).length;
  const full = limit !== void 0 && optional >= limit.most;
  const fewest = optional <= (limit?.least ?? 0);
  const toggle = /* @__PURE__ */ __name((key) => columns.onChange(columns.catalogue.filter((column) => column.fixed || (column.key === key ? !shown.has(key) : shown.has(column.key))).map((column) => column.key)), "toggle");
  const headings = [...new Set(columns.catalogue.map((column) => column.heading))];
  return [
    {
      label: strings.columnsets,
      items: (columns.sets ?? []).map((set) => ({
        key: `set-${set.name}`,
        label: set.label,
        checked: set.active,
        /**
         * Hand over the set, unless it is the one in force.
         *
         * @returns {void}
         */
        onSelect: /* @__PURE__ */ __name(() => {
          if (!set.active) {
            columns.onSet?.(set.name);
          }
        }, "onSelect")
      }))
    },
    ...headings.map((heading) => ({
      label: heading,
      note: full ? limit.note : void 0,
      items: columns.catalogue.filter((column) => column.heading === heading).map((column) => ({
        key: `column-${column.key}`,
        label: column.label,
        hint: column.hint ?? (column.fixed && strings.alwaysshown || column.isnew && strings.new || void 0),
        marked: column.isnew && !column.hint && !column.fixed,
        checked: column.fixed || shown.has(column.key),
        disabled: column.fixed || (shown.has(column.key) ? fewest : full),
        /**
         * Turn the column on or off.
         *
         * @returns {void}
         */
        onSelect: /* @__PURE__ */ __name(() => toggle(column.key), "onSelect")
      }))
    }))
  ];
}, "columnGroups");
const columnActions = /* @__PURE__ */ __name(({ strings }, columns) => [
  {
    key: "default",
    label: strings.defaultcolumns,
    icon: "columns",
    disabled: columns.isDefault,
    onSelect: columns.onDefault
  },
  ...columns.onResetWidths ? [{
    key: "widths",
    label: strings.resetwidths,
    icon: "reset",
    disabled: !columns.hasWidths,
    onSelect: columns.onResetWidths
  }] : []
], "columnActions");
export {
  columnActions,
  columnGroups,
  linkItems,
  organiseSections,
  viewChoices,
  viewSections
};
//# sourceMappingURL=barMenus.dev.js.map
