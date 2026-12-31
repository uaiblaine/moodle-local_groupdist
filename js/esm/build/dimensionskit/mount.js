import{createRoot as g}from"react-dom/client";import{FilterBar as l}from"./FilterBar";import{jsx as m}from"react/jsx-runtime";/**
 * The bar on a page that is not React: an island over an element the page's template drew.
 *
 * The element carries the bar's data, everything in the props but the functions, as JSON in
 * data-local-groupdist-kit-props. The page keeps what is in force: a callback changes it there, and the page hands the
 * bar the data that changed with update(). The bar never reads the page, and the page never reaches into the bar.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/mount
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const p="data-local-groupdist-kit-props",v=({scope:r,favourites:u,organise:n,columns:i,view:s,search:t,extraChips:a,...d},o)=>({...d,onFacets:o.onFacets,onClearAll:o.onClearAll,onClearFilters:o.onClearFilters,onPreview:o.onPreview,onPanel:o.onPanel,scope:r?{...r,onChange:e=>o.onScope?.(e)}:void 0,favourites:u?{...u,onToggle:()=>o.onFavourites?.()}:void 0,organise:n?{group:n.group&&{...n.group,onChange:e=>o.onGroup?.(e)},sort:n.sort&&{...n.sort,onChange:e=>o.onSort?.(e)}}:void 0,columns:i?{...i,onChange:e=>o.onColumns?.(e),onSet:o.onColumnSet,onDefault:()=>o.onDefaultColumns?.(),onResetWidths:o.onResetWidths}:void 0,view:s?{...s,onChange:e=>o.onView?.(e)}:void 0,search:t?{...t,onChange:e=>o.onSearch?.(e),suggestions:t.suggestions?{...t.suggestions,onFilter:e=>o.onSuggestedFilter?.(e),onItem:e=>o.onSuggestedItem?.(e)}:void 0}:void 0,extraChips:a?.map(e=>({...e,onRemove:()=>o.onRemoveChip?.(e.key)}))}),F=(r,u)=>{let n=JSON.parse(r.getAttribute(p)??"");const i=g(r),s=()=>i.render(m(l,{...v(n,u)}));return s(),{update:t=>{n={...n,...t},s()},unmount:()=>i.unmount()}};export{F as mount};
