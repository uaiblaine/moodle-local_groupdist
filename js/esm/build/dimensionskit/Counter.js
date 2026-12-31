import{num as t}from"./str";import{jsx as n}from"react/jsx-runtime";/**
 * A number that counts items: quiet beside what it counts, or loud on Filters.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Counter
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const l=({value:e,loud:o=!1})=>e===void 0?null:o?n("span",{className:"local-groupdist-kit-badge","aria-hidden":"true",hidden:e===0,children:t(e)}):n("small",{className:"local-groupdist-kit-counter",children:t(e)});export{l as Counter};
