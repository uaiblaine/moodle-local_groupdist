import{useEffect as h,useState as u}from"react";import{normalise as v}from"./str";import{offerFor as O}from"./suggest";/**
 * The suggestions of an open search: what is offered, which option is active, and what the field's keys do.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useSuggestions
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const S={filters:[],items:[]},A=({value:o,min:c,suggestions:i,onChange:k},l,g)=>{const[b,f]=u(!0),[p,t]=u(-1),r=i&&l?O(i,o,c):S,n=r.filters.length+r.items.length,m=b&&n>0,s=m&&p<n?p:-1;h(()=>{f(!0),t(-1)},[l]),h(()=>t(-1),[o]);const a=e=>{const y=r.filters[e],d=r.items[e-r.filters.length];t(-1),y?(o!==""&&k(""),i?.onFilter(y.key)):d&&(g(),i?.onItem?.(d.key))};return{offer:r,listed:m,active:s,typed:v(o).length<Math.max(c,1)?"":o,show:()=>f(!0),hide:()=>{f(!1),t(-1)},choose:a,keys:e=>{n!==0&&(e.key==="ArrowDown"?(e.preventDefault(),f(!0),t(m?(s+1)%n:0)):e.key==="ArrowUp"&&m?(e.preventDefault(),t(Math.max(s-1,-1))):(e.key==="Enter"||e.key===" ")&&s>=0&&(e.preventDefault(),a(s)))}}};export{A as useSuggestions};
