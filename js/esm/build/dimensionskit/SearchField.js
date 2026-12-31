import{useEffect as F,useRef as O}from"react";import{Icon as p}from"./Icon";import{IconButton as P}from"./IconButton";import{SuggestionList as T}from"./SuggestionList";import{useSuggestions as B}from"./useSuggestions";import{Fragment as D,jsx as t,jsxs as d}from"react/jsx-runtime";/**
 * The search in place: a button that opens into a field, and the eraser that empties the field and keeps it open.
 *
 * Its owner decides when it folds, since that moves what is around it; Escape alone folds it at once from here, the
 * text staying in force, and gives the keyboard back to the button. Where the surface offers suggestions the field is
 * the combobox of the list under it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/SearchField
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const A=({assets:n,id:r,search:e,open:a,narrow:m=!1,onOpen:f,onEscape:g,onClose:b,onLeave:v,onReturn:h,onPreview:y,button:E,input:l})=>{const c=O(a),{offer:k,listed:u,active:s,typed:w,show:i,hide:C,choose:S,keys:x}=B(e,a,b);if(F(()=>{a&&!c.current&&l.current?.focus(),c.current=a},[a,l]),!a)return t(P,{assets:n,icon:"search",label:e.placeholder,onClick:f,ref:E});const L=e.suggestions?{role:"combobox ","aria-autocomplete":"list","aria-expanded":u,"aria-controls":r,"aria-activedescendant":s>=0?`${r}-${s}`:void 0}:{},R=d("span",{className:"local-groupdist-kit-search-field",onFocus:h,onBlur:o=>{o.currentTarget.contains(o.relatedTarget)||(C(),v(o.relatedTarget))},children:[e.busy&&e.value.trim().length>=e.min?t("span",{className:"local-groupdist-kit-spin","aria-hidden":"true"}):t(p,{assets:n,name:"search"}),t("input",{ref:l,type:"search",className:"local-groupdist-kit-search-input","aria-label":e.placeholder,placeholder:m&&e.short?e.short:e.placeholder,autoComplete:"off",...L,value:e.value,onClick:i,onChange:o=>{i(),e.onChange(o.target.value)},onKeyDown:o=>{x(o),o.key==="Escape"&&(o.preventDefault(),g())}}),e.value!==""?t("button",{type:"button",className:"local-groupdist-kit-eraser","aria-label":n.strings.cleartext,"data-local-groupdist-kit-tip":n.strings.cleartext,onMouseDown:o=>o.preventDefault(),onClick:()=>{e.onChange(""),i(),l.current?.focus()},children:t(p,{assets:n,name:"eraser"})}):null]});return d(D,{children:[R,u?t(T,{assets:n,id:r,label:e.placeholder,offer:k,itemsLabel:e.suggestions?.itemsLabel,typed:w,active:s,onChoose:S,onPreview:y}):null]})};export{A as SearchField};
