import{useCallback as m,useEffect as w,useRef as d}from"react";import{hold as E}from"./pending";/**
 * What must wait for the pointer to come up: a change of layout a press causes.
 *
 * A browser sends the click to what the press and the release have in common. A layout that moves between the
 * two (a field folding as the press takes its focus) puts something else under the pointer, and the click is
 * lost. So such a change runs as the click arrives, its target settled and its handlers still to run; without a
 * press it runs at once, which is the keyboard's path.
 *
 * On a touch screen the focus moves, and the click is aimed, after the finger has left: the release alone does
 * not end a press, its click does.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/usePress
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const L=400,p=2e3,g=i=>{const n=d(!1),o=d(null),u=d(null),r=m(()=>{o.current=null,u.current?.(),u.current=null},[]),l=m(t=>{if(!n.current){t();return}o.current=t,u.current??=E(i)},[i]);return w(()=>{let t=0;const e=()=>{window.clearTimeout(t),n.current=!1;try{o.current?.()}finally{r()}},c=()=>{window.clearTimeout(t),n.current=!0,t=window.setTimeout(e,p)},s=()=>{window.clearTimeout(t),t=window.setTimeout(e,L)},v=a=>{a.key==="Tab"&&e()};return document.addEventListener("pointerdown",c,!0),document.addEventListener("pointerup",s,!0),document.addEventListener("click",e,!0),document.addEventListener("contextmenu",e,!0),document.addEventListener("pointercancel",e,!0),document.addEventListener("dragend",e,!0),window.addEventListener("blur",e),document.addEventListener("keydown",v,!0),()=>{document.removeEventListener("pointerdown",c,!0),document.removeEventListener("pointerup",s,!0),document.removeEventListener("click",e,!0),document.removeEventListener("contextmenu",e,!0),document.removeEventListener("pointercancel",e,!0),document.removeEventListener("dragend",e,!0),window.removeEventListener("blur",e),document.removeEventListener("keydown",v,!0),window.clearTimeout(t),n.current=!1,r()}},[r]),{afterPress:l,forget:r}};export{g as usePress};
