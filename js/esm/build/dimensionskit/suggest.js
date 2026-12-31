import{normalise as c}from"./str";/**
 * What the open search offers for a text, and in what order.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/suggest
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const p=5,O=8,S=5,f=(r,s)=>{let n=r.indexOf(s);if(n<0)return-1;for(;n>=0;){if(n===0||!/[\p{L}\p{N}]/u.test(r.charAt(n-1)))return 0;n=r.indexOf(s,n+1)}return 1},h=({label:r,group:s=""},n)=>{const t=[f(c(r),n),f(c(s),n)];return[t[0]===0,t[1]===0,t[0]===1,t[1]===1].indexOf(!0)},a=(r,s,n)=>r.map(t=>({suggestion:t,rank:h(t,s)})).filter(({rank:t})=>t>=0).sort((t,e)=>t.rank-e.rank||(e.suggestion.count??-1)-(t.suggestion.count??-1)).slice(0,n).map(({suggestion:t})=>t),d=({filters:r,items:s=[]},n,t)=>{const e=c(n),i=r.filter(({count:o})=>o!==0);return e.length<Math.max(t,1)?{filters:i.sort((o,g)=>(g.count??-1)-(o.count??-1)).slice(0,p),items:[]}:{filters:a(i,e,O),items:a(s,e,S)}},k=(r,s)=>{const n=c(s),t=Array.from(r).flatMap((u,m)=>(c(u)||(u.trim()===""?" ":"")).split("").map(l=>({folded:l,place:m}))),e=n===""?-1:t.map(({folded:u})=>u).join("").indexOf(n);if(e<0)return[r,"",""];const i=Array.from(r),o=t[e].place,g=t[e+n.length-1].place+1;return[i.slice(0,o).join(""),i.slice(o,g).join(""),i.slice(g).join("")]};export{k as markParts,d as offerFor};
