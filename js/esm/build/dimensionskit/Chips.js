import{useRef as u}from"react";import{useKeptFocus as d}from"./focus";import{Icon as f}from"./Icon";import{fill as g}from"./str";import{jsx as r,jsxs as p}from"react/jsx-runtime";/**
 * The filters in force, each removed with one press, then "Clear all" from two up.
 *
 * The row stays in the page while it is empty, hidden: a chip that goes leaves the keyboard on the chip that takes
 * its place, or where the row's owner says when none is left.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Chips
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const C=({assets:l,chips:o,onClearAll:c,aside:n,fallback:m})=>{const s=u(null),i=d(),a=t=>{const e=s.current?.querySelectorAll(".local-groupdist-kit-chip")??[];return e[Math.min(t,e.length-1)]??m?.()??null};return p("div",{className:"local-groupdist-kit-chips","data-region":"local-groupdist-kit-chips",hidden:o.length===0&&!n,ref:s,children:[o.map((t,e)=>p("button",{type:"button",className:"local-groupdist-kit-chip","aria-label":g(l.strings.removefilter,t.text),onClick:()=>{i(()=>a(e)),t.onRemove()},children:[r("span",{className:"local-groupdist-kit-chip-text",children:t.text}),r(f,{assets:l,name:"remove"})]},t.key)),o.length>1?r("button",{type:"button",className:"local-groupdist-kit-clearall",onClick:()=>{i(()=>a(0)),c()},children:l.strings.clearall}):null,n]})};export{C as Chips};
