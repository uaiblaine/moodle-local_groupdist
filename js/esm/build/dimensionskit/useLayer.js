import{useCallback as d,useEffect as b,useState as E}from"react";import{usePress as N}from"./usePress";/**
 * The one open layer of a bar: which it is, and what closes it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useLayer
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const O=(g,i,m=null)=>{const[l,w]=E(m),[s,y]=E(m!==null),e=l===null?null:`${g}-${l}`,{afterPress:f}=N("local-groupdist-kit-layer"),o=d(n=>{y(!1),w(n)},[]),r=d(()=>e===null?null:i.current?.querySelector(`[aria-controls="${CSS.escape(e)}"]`)??null,[e,i]),u=d(()=>{r()?.focus(),o(null)},[r,o]);return b(()=>{if(e===null)return;const n=t=>{const a=t.target;if(s&&t.type==="focusin"){y(!document.getElementById(e)?.contains(a));return}const L=document.getElementById(e),v=r();L?.contains(a)||v?.contains(a)||(o(null),t.type==="pointerdown"&&f(()=>{const c=document.activeElement;(c===null||c===document.body||L?.contains(c))&&v?.focus({preventScroll:!0})}))},p=t=>{t.key==="Escape"&&!t.defaultPrevented&&(t.preventDefault(),u())};return document.addEventListener("pointerdown",n,!0),document.addEventListener("focusin",n,!0),document.addEventListener("keydown",p),()=>{document.removeEventListener("pointerdown",n,!0),document.removeEventListener("focusin",n,!0),document.removeEventListener("keydown",p)}},[e,s,r,o,u,f]),{layer:l,setLayer:o,closeLayer:u,restored:s}};export{O as useLayer};
