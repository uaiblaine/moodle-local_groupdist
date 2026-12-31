import{useLayoutEffect as s}from"react";/**
 * The room an open layer has: from its own top edge down to the window's end.
 *
 * A bar low on the page leaves less than the layer's largest height under it, and the layer's foot fell under the
 * window's edge. Its height follows the room as the page scrolls and the window changes, down to a floor under which
 * the page scrolls instead.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useRoom
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const r="--local-groupdist-kit-room",c=.7,d=8,l=256,u=(n,o)=>{s(()=>{const t=n.current;if(!o||!t)return;const e=()=>{const i=window.innerHeight-t.getBoundingClientRect().top-d;t.style.setProperty(r,`${Math.min(window.innerHeight*c,Math.max(i,l))}px`)};return e(),window.addEventListener("resize",e),window.addEventListener("scroll",e,!0),()=>{window.removeEventListener("resize",e),window.removeEventListener("scroll",e,!0),t.style.removeProperty(r)}},[n,o])};export{u as useRoom};
