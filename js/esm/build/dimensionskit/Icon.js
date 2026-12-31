import{useMemo as r}from"react";import{jsx as l}from"react/jsx-runtime";/**
 * An icon of the assets, always decorative: the control it is in has the name.
 *
 * The only place that writes HTML. It takes a key of the assets' icons and no markup, so nothing but what PHP's
 * renderer wrote there can reach it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Icon
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const c=({assets:s,name:e,className:n=""})=>{const t=Object.hasOwn(s.icons,e)?s.icons[e]:null,o=r(()=>({__html:t??""}),[t]);return t===null?null:l("span",{className:`local-groupdist-kit-icon ${n}`.trim(),"aria-hidden":"true",dangerouslySetInnerHTML:o})};export{c as Icon};
