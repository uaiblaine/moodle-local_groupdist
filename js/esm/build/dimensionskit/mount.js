import{createRoot as l}from"react-dom/client";import{FilterBar as p}from"./FilterBar";import{jsx as C}from"react/jsx-runtime";/**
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
 */const u="data-local-groupdist-kit-props",v=({scope:r,favourites:t,organise:n,columns:i,view:a,search:s,extraChips:d,...g},e)=>({...g,onFacets:e.onFacets,onClearAll:e.onClearAll,onClearFilters:e.onClearFilters,onPreview:e.onPreview,onPanel:e.onPanel,scope:r?{...r,onChange:o=>e.onScope?.(o)}:void 0,favourites:t?{...t,onToggle:()=>e.onFavourites?.()}:void 0,organise:n?{group:n.group&&{...n.group,onChange:o=>e.onGroup?.(o)},sort:n.sort&&{...n.sort,onChange:o=>e.onSort?.(o)}}:void 0,columns:i?{...i,onChange:o=>e.onColumns?.(o),onSet:e.onColumnSet,onDefault:()=>e.onDefaultColumns?.(),onResetWidths:e.onResetWidths}:void 0,view:a?{...a,onChange:o=>e.onView?.(o)}:void 0,search:s?{...s,onChange:o=>e.onSearch?.(o),suggestions:s.suggestions?{...s.suggestions,onFilter:o=>e.onSuggestedFilter?.(o),onItem:o=>e.onSuggestedItem?.(o)}:void 0}:void 0,extraChips:d?.map(o=>({...o,onRemove:()=>e.onRemoveChip?.(o.key)}))}),m=r=>{let t=null,n;try{t=JSON.parse(r.getAttribute(u)??"")}catch(i){n=i}if(t===null||typeof t!="object"||Array.isArray(t))throw new Error(`The filter bar cannot be drawn: ${u} does not hold its data.`,{cause:n});return t},F=(r,t)=>{let n=m(r);const i=l(r),a=()=>i.render(C(p,{...v(n,t)}));return a(),{update:s=>{n={...n,...s},a()},unmount:()=>i.unmount()}};export{F as mount};
