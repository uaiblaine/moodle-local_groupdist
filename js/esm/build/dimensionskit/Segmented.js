import{useCallback as v,useEffect as h,useLayoutEffect as b,useRef as g,useState as y}from"react";import{Counter as S}from"./Counter";import{radioKeys as k}from"./focus";import{previews as w}from"./preview";import{jsx as l,jsxs as f}from"react/jsx-runtime";/**
 * A segmented control: one of two to four visible values, each with its count where the surface counts.
 *
 * A radio group with one tab stop. The chosen cell's ground is one thumb that slides to it; until the cells have a
 * size to measure, the chosen cell carries the ground itself.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Segmented
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const E=o=>{const t=o?.querySelector('[aria-checked="true"]');if(!o||!t||t.offsetWidth===0)return null;const i=window.getComputedStyle(o).direction==="rtl"?t.offsetLeft+t.offsetWidth-o.clientWidth:t.offsetLeft;return{width:t.offsetWidth,height:t.offsetHeight,transform:`translate(${i}px, ${t.offsetTop}px)`}},x=({label:o,value:t,cells:i,onChange:c,onPreview:d})=>{const r=g(null),[a,p]=y(null),s=i.filter(e=>e.count!==0||e.value===t),m=s.some(e=>e.value===t)?t:s[0]?.value,u=v(()=>{const e=E(r.current);p(n=>JSON.stringify(n)===JSON.stringify(e)?n:e)},[]);return b(u),h(()=>{if(!r.current||typeof ResizeObserver>"u")return;const e=new ResizeObserver(u);return e.observe(r.current),()=>e.disconnect()},[u]),f("div",{className:"local-groupdist-kit-root local-groupdist-kit-seg"+(a?" local-groupdist-kit-seg--thumb":""),role:"radiogroup","aria-label":o,ref:r,onKeyDown:e=>k(e,n=>c(s[n].value)),children:[a?l("span",{className:"local-groupdist-kit-seg-thumb","aria-hidden":"true",style:a}):null,s.map(e=>f("button",{type:"button",className:"local-groupdist-kit-seg-cell",role:"radio","aria-checked":e.value===t,tabIndex:e.value===m?0:-1,onClick:()=>c(e.value),...w(d,{kind:"scope",value:e.value}),children:[l("span",{children:e.label})," ",l(S,{value:e.count})]},e.value))]})};export{x as Segmented};
