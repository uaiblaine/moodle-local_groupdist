import{useEffect as i,useState as r}from"react";/**
 * The bar's tooltips, put off by Escape until the reader comes to a button again.
 *
 * A tooltip shown by hover or focus must be dismissible without moving either (WCAG 1.4.13), and the Escape that closes
 * a menu gives the focus back to its button, which would raise that button's tooltip. The key is only listened to: it
 * still closes whatever is open.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useTips
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const c=()=>{const[s,o]=r(!1);return i(()=>{const t=e=>{(e.key==="Escape"||e.key==="Tab")&&o(e.key==="Escape")};return document.addEventListener("keydown",t,!0),()=>document.removeEventListener("keydown",t,!0)},[]),{off:s,pointed:({target:t,relatedTarget:e})=>{const n=t instanceof Element?t.closest("[data-local-groupdist-kit-tip]"):null;n&&!(e instanceof Node&&n.contains(e))&&o(!1)}}};export{c as useTips};
