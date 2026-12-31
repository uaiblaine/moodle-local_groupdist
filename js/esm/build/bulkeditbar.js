import{mount as b}from"./kit";/**
 * The filter bar of the bulk edit page: the family's bar, and what this page filters its groups by.
 *
 * amd/src/bulkedit.js holds the groups and draws the table; it loads this module through bulkedit_bar.js. A facet's rule is
 * written once, in valuesOf(): what a group answers to one facet decides both whether a choice keeps it and which
 * option it is counted under, so a count never promises another list than the one a press gives.
 *
 * @module     local_groupdist/bulkeditbar
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const o=({members:e,seats:r})=>{const t=parseInt(r,10);return Number.isNaN(t)?[]:e===t?["full"]:[e>t?"over":"free"]},g=(e,r)=>{const t=e.cells.find(s=>s.key===r);return t?t.ischeckbox?[t.checked?"1":"0"]:[t.value||"0"]:[]},a=(e,r,t)=>{const s=String(e.groupid);switch(r){case"seats":return[e.seats===""?"notset":"set"];case"capacity":return o(e);case"members":return[e.members===0?"empty":"with"];case"visibility":return[String(e.visibility)];case"grouping":return e.groupingids.length===0?["none"]:e.groupingids.map(String);case"picture":return[e.pictureurl===""?"without":"with"];case"changes":return[...t.dirty.has(s)?["unsaved"]:[],...t.refused.has(s)?["refused"]:[]];default:return g(e,r)}},l=(e,r,t,s)=>Object.entries(r).every(([i,u])=>i===s||u.length===0||a(e,i,t).some(n=>u.includes(n))),p=(e,r,t,s)=>e.map(i=>{const u=new Map;return r.filter(n=>l(n,t,s,i.key)).forEach(n=>{a(n,i.key,s).forEach(c=>u.set(c,(u.get(c)??0)+1))}),{...i,options:i.options.map(n=>({...n,count:u.get(n.value)??0}))}});export{p as counted,l as keeps,b as mount,a as valuesOf};
