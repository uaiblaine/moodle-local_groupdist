/**
 * What a control would keep, said while the reader points at it or the keyboard is on it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/preview
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const i=(e,t)=>{if(!e)return{};const n=()=>e(t),o=()=>e(null);return{onPointerEnter:r=>{(r.pointerType==="mouse"||r.pointerType==="pen")&&n()},onPointerLeave:o,onFocus:n,onBlur:o}};export{i as previews};
