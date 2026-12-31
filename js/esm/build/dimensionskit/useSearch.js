import{useCallback as S,useEffect as d,useRef as f,useState as y}from"react";import{usePress as L}from"./usePress";/**
 * The search in place: when it opens and when it folds.
 *
 * The search opens on its button and on `/`. It folds on Escape, and when the reader leaves it, which waits for the
 * click of a press. A text left in it stays in force.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useSearch
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const T=e=>{const t=e?.getBoundingClientRect();return t!==void 0&&t.width>0&&t.bottom>0&&t.top<window.innerHeight},H=()=>{const e=document.activeElement;return e instanceof HTMLElement&&(e.isContentEditable||e.matches("input, textarea, select"))},M=e=>{const t=document.activeElement?.closest('[role="dialog"], [role="alertdialog"], dialog, .modal');return!!(t&&e&&!t.contains(e)&&!e.contains(t))},P=(e,t,m)=>{const p=f(null),v=f(null),s=f(!1),[E,c]=y(!1),{afterPress:h,forget:r}=L("local-groupdist-kit-fold"),a=t!==void 0,l=a&&E,u=S(()=>h(()=>c(!1)),[h]),i=S(()=>{r(),m(),c(!0),v.current?.focus()},[r,m]),b=()=>{r(),s.current=!0,c(!1)},g=()=>{r(),c(!1)};return d(()=>{s.current&&(s.current=!1,p.current?.focus())},[E]),d(()=>{if(!a)return;const n=o=>{o.key!=="/"||o.ctrlKey||o.metaKey||o.altKey||o.defaultPrevented||H()||M(e.current)||!T(e.current)||(o.preventDefault(),i())};return document.addEventListener("keydown",n),()=>document.removeEventListener("keydown",n)},[a,i,e]),d(()=>{if(!l)return;const n=o=>{e.current?.contains(o.target)||u()};return document.addEventListener("pointerdown",n,!0),()=>document.removeEventListener("pointerdown",n,!0)},[l,u,e]),{searching:l,openSearch:i,closeSearch:b,dropSearch:g,leaveSearch:n=>{(t===""||n!==null&&!e.current?.contains(n))&&u()},keepSearch:r,escape:n=>{n.key==="Escape"&&!n.defaultPrevented&&l&&(n.preventDefault(),b())},button:p,input:v}};export{P as useSearch};
