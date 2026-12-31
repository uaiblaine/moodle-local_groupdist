import{useCallback as u,useEffect as o,useRef as c}from"react";/**
 * Where the keyboard goes: along a group of choices, and after the control it was on has gone.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/focus
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const d=(t,e,r)=>{const n=window.getComputedStyle(t.currentTarget).direction==="rtl";switch(t.key){case"Home":return 0;case"End":return r-1;case"ArrowDown":case(n?"ArrowLeft":"ArrowRight"):return(e+1)%r;case"ArrowUp":case(n?"ArrowRight":"ArrowLeft"):return(Math.max(e,0)-1+r)%r;default:return-1}},i=(t,e)=>{const r=Array.from(t.currentTarget.querySelectorAll('[role="radio"]')),n=r.length===0?-1:d(t,r.indexOf(document.activeElement),r.length);n<0||(t.preventDefault(),e(n),r[n].focus())},a=()=>{const t=c(null);return o(()=>{const e=document.activeElement;if(t.current&&(e===null||e===document.body)){const r=t.current();t.current=null,r?.focus()}}),o(()=>{const e=()=>{t.current=null};return document.addEventListener("pointerdown",e,!0),document.addEventListener("keydown",e,!0),()=>{document.removeEventListener("pointerdown",e,!0),document.removeEventListener("keydown",e,!0)}},[]),u(e=>{t.current=e},[])};export{i as radioKeys,a as useKeptFocus};
