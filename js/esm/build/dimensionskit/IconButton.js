import{Counter as g}from"./Counter";import{Icon as a}from"./Icon";import{previews as y}from"./preview";import{jsx as n,jsxs as E}from"react/jsx-runtime";/**
 * A control with an icon and no visible word: its accessible name, and the tooltip that repeats it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/IconButton
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const P=({assets:t,icon:i,label:r,tip:s,chevron:l=!1,badge:p,pressed:d,popup:u,expanded:c,controls:m,held:e=!1,preview:o,onClick:b,onKeyDown:f,ref:v})=>E("button",{type:"button",className:"local-groupdist-kit-iconbtn","aria-label":r,"data-local-groupdist-kit-tip":s??r,"aria-pressed":d,"aria-haspopup":u,"aria-expanded":c,"aria-controls":m,"aria-disabled":e||void 0,ref:v,onClick:e?void 0:b,onKeyDown:e?void 0:f,...o?y(o.onPreview,o.criterion):{},children:[n(a,{assets:t,name:i}),l?n(a,{assets:t,name:"chevron",className:"local-groupdist-kit-chevron"}):null,n(g,{value:p,loud:!0})]});export{P as IconButton};
