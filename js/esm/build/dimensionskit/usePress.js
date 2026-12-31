import{useCallback as l,useEffect as w,useRef as i}from"react";import{hold as p}from"./pending";/**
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
 */const f=400,T=d=>{const n=i(!1),o=i(null),u=i(null),r=l(()=>{o.current=null,u.current?.(),u.current=null},[]),m=l(e=>{if(!n.current){e();return}o.current=e,u.current??=p(d)},[d]);return w(()=>{let e=0;const t=()=>{window.clearTimeout(e),n.current=!1,o.current?.(),r()},c=()=>{window.clearTimeout(e),n.current=!0},s=()=>{window.clearTimeout(e),e=window.setTimeout(t,f)},v=a=>{a.key==="Tab"&&t()};return document.addEventListener("pointerdown",c,!0),document.addEventListener("pointerup",s,!0),document.addEventListener("click",t,!0),document.addEventListener("contextmenu",t,!0),document.addEventListener("pointercancel",t,!0),document.addEventListener("keydown",v,!0),()=>{document.removeEventListener("pointerdown",c,!0),document.removeEventListener("pointerup",s,!0),document.removeEventListener("click",t,!0),document.removeEventListener("contextmenu",t,!0),document.removeEventListener("pointercancel",t,!0),document.removeEventListener("keydown",v,!0),window.clearTimeout(e),n.current=!1,r()}},[r]),{afterPress:m,forget:r}};export{T as usePress};
