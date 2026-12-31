import{useCallback as y,useEffect as $,useLayoutEffect as k,useState as f}from"react";import{usePress as T}from"./usePress";/**
 * The one open layer of a bar: which it is, and what closes it. A layer the bar no longer offers is closed, not hidden:
 * it takes no key while it is away and does not open by itself when it is offered again.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useLayer
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const M=(a,l,b,L=null)=>{const[o,S]=f(L),[s,p]=f(L!==null),[c,v]=f(null),n=o===null?null:`${a}-${o}`,{afterPress:E}=T("local-groupdist-kit-layer"),r=y(e=>{p(!1),S(e)},[]);o!==null&&!b[o]&&(r(null),v(o)),k(()=>{if(c!==null){const e=`${a}-${c}`;document.getElementById(e)?.contains(document.activeElement)&&l.current?.querySelector(`[aria-controls="${CSS.escape(e)}"]`)?.focus(),v(null)}},[a,l,c]);const u=y(()=>n===null?null:l.current?.querySelector(`[aria-controls="${CSS.escape(n)}"]`)??null,[n,l]),i=y(()=>{u()?.focus(),r(null)},[u,r]);return $(()=>{if(n===null)return;const e=t=>{const d=t.target;if(s&&t.type==="focusin"){p(!document.getElementById(n)?.contains(d));return}const w=document.getElementById(n),N=u();w?.contains(d)||N?.contains(d)||(r(null),t.type==="pointerdown"&&E(()=>{const m=document.activeElement;(m===null||m===document.body||w?.contains(m))&&N?.focus({preventScroll:!0})}))},g=t=>{t.key==="Escape"&&!t.defaultPrevented&&(t.preventDefault(),i())};return document.addEventListener("pointerdown",e,!0),document.addEventListener("focusin",e,!0),document.addEventListener("keydown",g),()=>{document.removeEventListener("pointerdown",e,!0),document.removeEventListener("focusin",e,!0),document.removeEventListener("keydown",g)}},[n,s,u,r,i,E]),{layer:o,setLayer:r,closeLayer:i,restored:s}};export{M as useLayer};
