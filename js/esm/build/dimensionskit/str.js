/**
 * Words and numbers: filling the strings the props carry, and comparing what a reader types.
 *
 * The strings arrive translated with their placeholders ("{$a} more"), and only the client knows the value. A value
 * goes into its sentence here, before any markup: the finished sentence is a text node or an attribute.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/str
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const i=(n,t)=>(n??"").split("{$a}").join(t),s=(n,t)=>(n??"").replace(/\{\$a->(\w+)\}/g,(r,e)=>Object.hasOwn(t,e)?t[e]:r),g=(n,t,r,e=o(r))=>i(r===1&&n[`${t}_one`]?n[`${t}_one`]:n[t],e);function o(n){try{return new Intl.NumberFormat(document.documentElement.lang||void 0).format(n)}catch{return String(n)}}const c=n=>n.normalize("NFD").replace(/\p{M}/gu,"").toLocaleLowerCase().trim();export{i as fill,g as fillCount,s as fillObject,c as normalise,o as num};
