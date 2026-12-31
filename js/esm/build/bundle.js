import{useEffect as bt,useId as kt,useRef as wt,useState as Et}from"react";import{useMemo as mt}from"react";import{jsx as ft}from"react/jsx-runtime";var L=({assets:t,name:e,className:n=""})=>{let o=Object.hasOwn(t.icons,e)?t.icons[e]:null,r=mt(()=>({__html:o??""}),[o]);return o===null?null:ft("span",{className:`local-groupdist-kit-icon ${n}`.trim(),"aria-hidden":"true",dangerouslySetInnerHTML:r})};import{useLayoutEffect as gt}from"react";var Le="--local-groupdist-kit-room",vt=.7,ht=8,yt=256,W=(t,e)=>{gt(()=>{let n=t.current;if(!e||!n)return;let o=()=>{let r=window.innerHeight-n.getBoundingClientRect().top-ht;n.style.setProperty(Le,`${Math.min(window.innerHeight*vt,Math.max(r,yt))}px`)};return o(),window.addEventListener("resize",o),window.addEventListener("scroll",o,!0),()=>{window.removeEventListener("resize",o),window.removeEventListener("scroll",o,!0),n.style.removeProperty(Le)}},[t,e])};import{Fragment as Se,jsx as C,jsxs as Q}from"react/jsx-runtime";var Ct=t=>{let e=Array.from(t.currentTarget.querySelectorAll('[role^="menuitem"]')),n=e.indexOf(document.activeElement),o={ArrowDown:(n+1)%e.length,ArrowUp:(Math.max(n,0)-1+e.length)%e.length,Home:0,End:e.length-1};t.key===" "&&e[n]instanceof HTMLAnchorElement?(t.preventDefault(),e[n].click()):t.key in o&&e.length>0&&(t.preventDefault(),e[o[t.key]].focus())},Lt=t=>{try{return["http:","https:"].includes(new URL(t,document.baseURI).protocol)}catch{return!1}},St=({assets:t,item:e,kind:n,stop:o,reason:r,onFocus:s,onSelect:i})=>{let l=Q(Se,{children:[n==="menuitemcheckbox"?C("span",{className:"local-groupdist-kit-box","aria-hidden":"true",children:C(L,{assets:t,name:"tick"})}):C(L,{assets:t,name:e.icon??""}),C("span",{className:"local-groupdist-kit-menu-label",children:e.label}),e.hint?Q(Se,{children:[" ",C("span",{className:"local-groupdist-kit-menu-hint"+(e.marked?" local-groupdist-kit-menu-hint--new":""),children:e.hint})]}):null,n==="menuitemradio"?C(L,{assets:t,name:"tick",className:"local-groupdist-kit-tick"}):null]}),u={className:"local-groupdist-kit-menu-item"+(e.destructive?" local-groupdist-kit-menu-item--danger":""),role:n,tabIndex:o?0:-1,"aria-disabled":e.disabled?!0:void 0,"aria-describedby":r,onFocus:s,onClick:i};return e.href===void 0?C("button",{type:"button","aria-checked":n==="menuitem"?void 0:!!e.checked,...u,children:l}):C("a",{href:e.disabled?void 0:e.href,...u,className:`${u.className} dropdown-item`,children:l})},Pe=({assets:t,id:e,label:n,open:o,sections:r,onSelect:s})=>{let i=kt(),l=wt(null),[u,a]=Et(null);W(l,o);let c=r.map(m=>({...m,items:m.items.map(v=>v.href===void 0||Lt(v.href)?v:{...v,disabled:!0})})),d=c.flatMap(m=>m.items),p=d.filter(m=>!m.disabled),f=(d.find(m=>m.key===u)??p.find(m=>m.checked)??p[0]??d[0])?.key;return bt(()=>{o?l.current?.querySelector('[tabindex="0"]')?.focus():a(null)},[o]),C("div",{className:"local-groupdist-kit-menu",id:e,role:"menu","aria-label":n,hidden:!o,ref:l,onKeyDown:Ct,children:c.map((m,v)=>{let y=`${i}-${v}`,k=`${y}-note`;return Q("div",{className:"local-groupdist-kit-menu-section",role:m.label?"group":"presentation","aria-labelledby":m.label?y:void 0,children:[v>0?C("div",{className:"local-groupdist-kit-menu-sep",role:"separator"}):null,m.label?C("div",{className:"local-groupdist-kit-menu-head",id:y,role:"presentation",children:m.label}):null,m.items.map(g=>C(St,{assets:t,item:g,kind:m.kind,stop:g.key===f,reason:m.note&&g.disabled&&!g.checked?k:void 0,onFocus:()=>a(g.key),onSelect:()=>{g.disabled||s(g)}},g.key)),m.note?C("div",{className:"local-groupdist-kit-menu-note",id:k,role:"presentation",children:m.note}):null]},y)})})},$=({sections:t,onClose:e,...n})=>C(Pe,{...n,sections:t.filter(o=>o.items.length>0).map(({label:o,choices:r,note:s,items:i})=>({label:o,kind:r?"menuitemradio":"menuitem",note:s,items:i})),onSelect:o=>{o.onSelect?.(),e()}}),X=({groups:t,actions:e=[],...n})=>C(Pe,{...n,sections:[...t.map(o=>({...o,kind:"menuitemcheckbox"})),{kind:"menuitem",items:e}].filter(o=>o.items.length>0),onSelect:o=>o.onSelect?.()});import{useRef as Rt}from"react";import{useCallback as Pt,useEffect as xe,useRef as xt}from"react";var Ot=(t,e,n)=>{let o=window.getComputedStyle(t.currentTarget).direction==="rtl";switch(t.key){case"Home":return 0;case"End":return n-1;case"ArrowDown":case(o?"ArrowLeft":"ArrowRight"):return(e+1)%n;case"ArrowUp":case(o?"ArrowRight":"ArrowLeft"):return(Math.max(e,0)-1+n)%n;default:return-1}},j=(t,e)=>{let n=Array.from(t.currentTarget.querySelectorAll('[role="radio"]')),o=n.length===0?-1:Ot(t,n.indexOf(document.activeElement),n.length);o<0||(t.preventDefault(),e(o),n[o].focus())},K=()=>{let t=xt(null);return xe(()=>{let e=document.activeElement;if(t.current&&(e===null||e===document.body)){let n=t.current();t.current=null,n?.focus()}}),xe(()=>{let e=()=>{t.current=null};return document.addEventListener("pointerdown",e,!0),document.addEventListener("keydown",e,!0),()=>{document.removeEventListener("pointerdown",e,!0),document.removeEventListener("keydown",e,!0)}},[]),Pt(e=>{t.current=e},[])};var P=(t,e)=>(t??"").split("{$a}").join(e),_=(t,e)=>(t??"").replace(/\{\$a->(\w+)\}/g,(n,o)=>Object.hasOwn(e,o)?e[o]:n);function E(t){try{return new Intl.NumberFormat(document.documentElement.lang||void 0).format(t)}catch{return String(t)}}var O=t=>t.normalize("NFD").replace(/\p{M}/gu,"").toLocaleLowerCase().trim();import{jsx as Y,jsxs as Oe}from"react/jsx-runtime";var Z=({assets:t,chips:e,onClearAll:n,aside:o,fallback:r})=>{let s=Rt(null),i=K(),l=u=>{let a=s.current?.querySelectorAll(".local-groupdist-kit-chip")??[];return a[Math.min(u,a.length-1)]??r?.()??null};return Oe("div",{className:"local-groupdist-kit-chips","data-region":"local-groupdist-kit-chips",hidden:e.length===0&&!o,ref:s,children:[e.map((u,a)=>Oe("button",{type:"button",className:"local-groupdist-kit-chip","aria-label":P(t.strings.removefilter,u.text),onClick:()=>{i(()=>l(a)),u.onRemove()},children:[Y("span",{className:"local-groupdist-kit-chip-text",children:u.text}),Y(L,{assets:t,name:"remove"})]},u.key)),e.length>1?Y("button",{type:"button",className:"local-groupdist-kit-clearall",onClick:()=>{i(()=>l(0)),n()},children:t.strings.clearall}):null,o]})};import{jsx as Re}from"react/jsx-runtime";var B=({value:t,loud:e=!1})=>t===void 0?null:e?Re("span",{className:"local-groupdist-kit-badge","aria-hidden":"true",hidden:t===0,children:E(t)}):Re("small",{className:"local-groupdist-kit-counter",children:E(t)});import{useCallback as pn,useEffect as rt,useLayoutEffect as fe,useRef as q,useState as ve}from"react";import{createPortal as mn}from"react-dom";var ee=(t,e)=>t.map((n,o)=>({key:`link-${o}`,label:n.label,icon:n.icon??e,href:n.href})),Ne=({strings:t},e)=>{let n=(o,r)=>({label:o,choices:!0,note:r?.choices.find(s=>s.unavailable)?.unavailable,items:(r?.choices??[]).map(s=>({key:`${o}-${s.value}`,label:s.label,icon:s.icon,checked:s.value===r?.value,disabled:!!s.unavailable,onSelect:()=>r?.onChange(s.value)}))});return[n(t.groupby,e.group),n(t.sortby,e.sort)]},te=({strings:t},e)=>{let n={auto:t.viewauto,table:t.table,cards:t.cards,list:t.list};return[...e.automatic?[{value:"auto",hint:t.viewautohint}]:[],...e.choices].map(r=>({...r,label:r.label??n[r.value]??r.value,icon:r.icon??r.value}))},Me=(t,e)=>{let n=[],o=[];return te(t,e).forEach(r=>(r.separated?o:n).push({key:`view-${r.value}`,label:r.label,icon:r.icon,hint:r.hint,checked:r.value===e.value,onSelect:()=>e.onChange(r.value)})),[{choices:!0,items:n},{choices:!0,items:o},{items:ee(e.links??[],"table")}]},Te=({strings:t},e)=>{let{limit:n}=e,o=new Set(e.shown),r=e.catalogue.filter(a=>!a.fixed&&o.has(a.key)).length,s=n!==void 0&&r>=n.most,i=r<=(n?.least??0),l=a=>e.onChange(e.catalogue.filter(c=>c.fixed||(c.key===a?!o.has(a):o.has(c.key))).map(c=>c.key)),u=[...new Set(e.catalogue.map(a=>a.heading))];return[{label:t.columnsets,items:(e.sets??[]).map(a=>({key:`set-${a.name}`,label:a.label,checked:a.active,onSelect:()=>{a.active||e.onSet?.(a.name)}}))},...u.map(a=>({label:a,note:s?n.note:void 0,items:e.catalogue.filter(c=>c.heading===a).map(c=>({key:`column-${c.key}`,label:c.label,hint:c.hint??(c.fixed&&t.alwaysshown||c.isnew&&t.new||void 0),marked:c.isnew&&!c.hint&&!c.fixed,checked:c.fixed||o.has(c.key),disabled:c.fixed||(o.has(c.key)?i:s),onSelect:()=>l(c.key)}))}))]},Be=({strings:t},e)=>[{key:"default",label:t.defaultcolumns,icon:"columns",disabled:e.isDefault,onSelect:e.onDefault},...e.onResetWidths?[{key:"widths",label:t.resetwidths,icon:"reset",disabled:!e.hasWidths,onSelect:e.onResetWidths}]:[]];var T=(t,e)=>{if(!t)return{};let n=()=>t(e),o=()=>t(null);return{onPointerEnter:r=>{(r.pointerType==="mouse"||r.pointerType==="pen")&&n()},onPointerLeave:o,onFocus:n,onBlur:o}};import{jsx as ne,jsxs as Nt}from"react/jsx-runtime";var A=({assets:t,icon:e,label:n,tip:o,chevron:r=!1,badge:s,pressed:i,popup:l,expanded:u,controls:a,held:c=!1,preview:d,onClick:p,onKeyDown:f,ref:m})=>Nt("button",{type:"button",className:"local-groupdist-kit-iconbtn","aria-label":n,"data-local-groupdist-kit-tip":o??n,"aria-pressed":i,"aria-haspopup":l,"aria-expanded":u,"aria-controls":a,"aria-disabled":c||void 0,ref:m,onClick:c?void 0:p,onKeyDown:c?void 0:f,...d?T(d.onPreview,d.criterion):{},children:[ne(L,{assets:t,name:e}),r?ne(L,{assets:t,name:"chevron",className:"local-groupdist-kit-chevron"}):null,ne(B,{value:s,loud:!0})]});import{jsx as I,jsxs as Fe}from"react/jsx-runtime";var He=({id:t,assets:e,favourites:n,organise:o,columns:r,view:s,downloads:i,downloadsHeld:l,inforce:u,filters:a,onPreview:c,layer:d,setLayer:p,closeLayer:f})=>{let{strings:m}=e,v=i.length>0||l;if(u===null&&!v&&![n,o,r,s].some(Boolean))return null;let y=(b,h,x)=>{let M=x!==void 0;return Fe("span",{className:"local-groupdist-kit-anchor",children:[I(A,{assets:e,...h,chevron:M,popup:M?"menu":"dialog",expanded:d===b,controls:`${t}-${b}`,onClick:()=>p(d===b?null:b),onKeyDown:F=>{M&&(F.key==="ArrowDown"||F.key==="ArrowUp")&&(F.preventDefault(),p(b))},ref:b==="filters"?a:void 0}),x]})},k=(b,h)=>({assets:e,id:`${t}-${b}`,label:h,open:d===b}),g=s?te(e,s):[];return Fe("div",{className:"local-groupdist-kit-capsule",children:[n?I(A,{assets:e,icon:n.pressed?"staron":"star",label:n.count===void 0?m.favourites:P(m.favouritescount,E(n.count)),tip:m.favourites,pressed:n.pressed,preview:{criterion:{kind:"favourites"},onPreview:c},onClick:n.onToggle}):null,u===null?null:y("filters",{icon:"filter",label:u>0?P(m.filtersinforce,E(u)):m.filters,badge:u}),o?y("organise",{icon:"organise",label:m.organise},I($,{...k("organise",m.organise),sections:Ne(e,o),onClose:f})):null,r?y("columns",{icon:"columns",label:m.columns},I(X,{...k("columns",m.columns),groups:Te(e,r),actions:Be(e,r)})):null,s?y("view",{icon:(g.find(b=>b.value===s.value)??g[0])?.icon??"list",label:m.view},I($,{...k("view",m.view),sections:Me(e,s),onClose:f})):null,v?y("download",{icon:"download",label:m.download,held:l},I($,{...k("download",m.download),sections:[{items:ee(i,"download")}],onClose:f})):null]})};import{useEffect as Mt,useId as Tt,useRef as Ie,useState as Ae}from"react";import{Fragment as It,jsx as w,jsxs as N}from"react/jsx-runtime";var Bt=8,oe=50,re=(t,e,n)=>{let o={...t,[e]:n};return n.length===0&&delete o[e],o},De=(t,e)=>t.options.filter(n=>n.count!==0||e.includes(n.value)),$e=(t,e,n)=>e.includes(n)?e.filter(o=>o!==n):t.kind==="single"?[n]:[...e,n],Ft=({assets:t,facet:e,shown:n,chosen:o,headid:r,onChoose:s,onPreview:i})=>{let{strings:l}=t,[u,a]=Ae(""),[c,d]=Ae(""),p=Ie(null),f=K(),m=(e.groupings??[]).length>1?e.groupings??[]:[],v=m.find(h=>h.id===c)?.options??null,y=O(u),k=n.filter(h=>o.includes(h.value)),g=n.filter(h=>!o.includes(h.value)&&O(h.label).includes(y)&&(v===null||v.includes(h.value))),b=P(e.find?.label??l.searchoptions,E(e.total??e.options.length));return N(It,{children:[N("div",{className:"local-groupdist-kit-fpanel-find",children:[w("input",{ref:p,type:"search",className:"form-control form-control-sm",placeholder:b,"aria-label":b,autoComplete:"off",value:u,onChange:h=>a(h.target.value)}),m.length>0?N("select",{className:"form-select form-select-sm","aria-label":l.grouping,value:c,onChange:h=>d(h.target.value),children:[w("option",{value:"",children:l.allgroupings}),m.map(h=>w("option",{value:h.id,children:h.name},h.id))]}):null]}),N("div",{className:"local-groupdist-kit-fpanel-list",role:"group","aria-labelledby":r,children:[[...k,...g.slice(0,oe)].map(h=>N("button",{type:"button",className:"local-groupdist-kit-fpanel-row","aria-pressed":o.includes(h.value),onClick:()=>{f(()=>p.current),s($e(e,o,h.value))},...T(i,{kind:"facet",facet:e.key,value:h.value}),children:[w("span",{className:"local-groupdist-kit-box","aria-hidden":"true",children:w(L,{assets:t,name:"tick"})}),w("span",{className:"local-groupdist-kit-fpanel-label",children:h.label})," ",w(B,{value:h.count})]},h.value)),g.length>oe?w("p",{className:"local-groupdist-kit-note",children:P(m.length>0?l.moregrouping:l.more,E(g.length-oe))}):null,k.length+g.length===0?w("p",{className:"local-groupdist-kit-note",children:e.find?.nomatch??l.nomatch}):null]})]})},Ht=({assets:t,facet:e,shown:n,chosen:o,headid:r,onChoose:s,onPreview:i})=>{let l=e.kind==="single",u=l?[{value:"",label:t.strings.any},...n]:n,a=o[0]??"",c=n.some(p=>p.value===a)?a:"",d=p=>{s(l?p===""?[]:[p]:$e(e,o,p))};return w("div",{className:"local-groupdist-kit-fpanel-opts",role:l?"radiogroup":"group","aria-labelledby":r,onKeyDown:l?p=>j(p,f=>d(u[f].value)):void 0,children:u.map(p=>N("button",{type:"button",className:"local-groupdist-kit-fpanel-opt",onClick:()=>d(p.value),...p.value===""?{}:T(i,{kind:"facet",facet:e.key,value:p.value}),...l?{role:"radio","aria-checked":p.value===a,tabIndex:p.value===c?0:-1}:{"aria-pressed":o.includes(p.value)},children:[w("span",{className:"local-groupdist-kit-fpanel-label",children:p.label})," ",w(B,{value:p.count})]},p.value))})},At=({assets:t,facet:e,chosen:n,onChoose:o,onPreview:r})=>{let s=Tt(),i=De(e,n),l=e.options.length>Bt?Ft:Ht;return i.length===0?null:N("div",{className:"local-groupdist-kit-fpanel-group",children:[w("div",{className:"local-groupdist-kit-fpanel-head",id:s,children:e.label}),w(l,{assets:t,facet:e,shown:i,chosen:n,headid:s,onChoose:o,onPreview:r}),e.note?w("p",{className:"local-groupdist-kit-note",children:e.note}):null]})},se=({assets:t,id:e,open:n,sheet:o=!1,restored:r=!1,facets:s,values:i,total:l,note:u,onChange:a,onClear:c,onShow:d,onPreview:p})=>{let{strings:f}=t,m=Ie(null),v=K();W(m,n&&!o);let y=s.some(g=>g.options.some(b=>b.count!==void 0)),k=s.length>0&&s.every(g=>De(g,i[g.key]??[]).length===0);return Mt(()=>{n&&!r&&m.current?.focus()},[n,o]),N("div",{className:"local-groupdist-kit-fpanel"+(o?" local-groupdist-kit-fpanel--sheet":""),id:e,role:"dialog","aria-label":f.filters,tabIndex:-1,hidden:!n,ref:m,children:[N("div",{className:"local-groupdist-kit-fpanel-body",children:[s.map(g=>w(At,{assets:t,facet:g,chosen:i[g.key]??[],onChoose:b=>{v(()=>m.current),a(re(i,g.key,b))},onPreview:p},g.key)),k?w("p",{className:"local-groupdist-kit-note",children:f.nomatch}):null,u?w("div",{className:"local-groupdist-kit-note",children:u}):null]}),N("div",{className:"local-groupdist-kit-fpanel-foot",children:[w("button",{type:"button",className:"btn btn-sm btn-outline-secondary",onClick:c,children:f.clearfilters}),w("button",{type:"button",className:"btn btn-sm btn-primary",onClick:d,children:l!==null&&y?P(f.showcount,E(l)):f.show})]})]})};import{useEffect as _t,useRef as Ut}from"react";import{useEffect as U,useRef as _e}from"react";var Dt=5,$t=8,Kt=5,Ke=(t,e)=>{let n=t.indexOf(e);if(n<0)return-1;for(;n>=0;){if(n===0||!/[\p{L}\p{N}]/u.test(t.charAt(n-1)))return 0;n=t.indexOf(e,n+1)}return 1},Gt=({label:t,group:e=""},n)=>{let o=[Ke(O(t),n),Ke(O(e),n)];return[o[0]===0,o[1]===0,o[0]===1,o[1]===1].indexOf(!0)},Ge=(t,e,n)=>t.map(o=>({suggestion:o,rank:Gt(o,e)})).filter(({rank:o})=>o>=0).sort((o,r)=>o.rank-r.rank||(r.suggestion.count??-1)-(o.suggestion.count??-1)).slice(0,n).map(({suggestion:o})=>o),Ve=({filters:t,items:e=[]},n,o)=>{let r=O(n),s=t.filter(({count:i})=>i!==0);return r.length<Math.max(o,1)?{filters:s.sort((i,l)=>(l.count??-1)-(i.count??-1)).slice(0,Dt),items:[]}:{filters:Ge(s,r,$t),items:Ge(e,r,Kt)}},We=(t,e)=>{let n=O(e),o=Array.from(t).flatMap((u,a)=>(O(u)||(u.trim()===""?" ":"")).split("").map(c=>({folded:c,place:a}))),r=n===""?-1:o.map(({folded:u})=>u).join("").indexOf(n);if(r<0)return[t,"",""];let s=Array.from(t),i=o[r].place,l=o[r+n.length-1].place+1;return[s.slice(0,i).join(""),s.slice(i,l).join(""),s.slice(l).join("")]};import{Fragment as je,jsx as D,jsxs as G}from"react/jsx-runtime";var Vt=({id:t,suggestion:e,typed:n,active:o,onChoose:r,criterion:s,onPreview:i})=>{let{label:l,group:u,count:a}=e,[c,d,p]=We(l,n),f=_e(null);return U(()=>{o&&f.current?.scrollIntoView?.({block:"nearest"})},[o]),G("div",{className:"local-groupdist-kit-suggest-option",id:t,role:"option","aria-selected":o,ref:f,onClick:r,...T(i,s),children:[G("span",{className:"local-groupdist-kit-suggest-label",title:l,children:[c,d===""?null:D("mark",{className:"local-groupdist-kit-suggest-mark",children:d}),p]}),u?G(je,{children:[" ",D("span",{className:"local-groupdist-kit-suggest-group",children:u})]}):null,a===void 0?null:G(je,{children:[" ",D("span",{className:"local-groupdist-kit-suggest-count",children:E(a)})]})]})},Wt=(t,e)=>{let n=_e(e);U(()=>{n.current=e}),U(()=>n.current?.(t),[JSON.stringify(t)]),U(()=>()=>n.current?.(null),[])},Ue=({assets:t,id:e,label:n,offer:o,itemsLabel:r,typed:s,active:i,onChoose:l,onPreview:u})=>{let a=[{name:"filters",kind:"filter",head:s===""?t.strings.startfilter:t.strings.filters,from:0,list:o.filters},{name:"items",kind:"item",head:r,from:o.filters.length,list:o.items}].filter(({list:d})=>d.length>0),c=a.flatMap(({kind:d,list:p})=>p.map(({key:f})=>({kind:d,key:f})));return Wt(c[i]??null,u),D("div",{className:"local-groupdist-kit-suggest",id:e,role:"listbox","aria-label":n,onMouseDown:d=>d.preventDefault(),children:a.map(({name:d,head:p,from:f,list:m})=>G("div",{role:p?"group":"presentation","aria-labelledby":p?`${e}-${d}`:void 0,children:[p?D("div",{className:"local-groupdist-kit-menu-head",id:`${e}-${d}`,role:"presentation",children:p}):null,m.map((v,y)=>D(Vt,{id:`${e}-${f+y}`,suggestion:v,typed:s,active:f+y===i,onChoose:()=>l(f+y),criterion:c[f+y],onPreview:u},v.key))]},d))})};import{useEffect as qe,useState as ze}from"react";var jt={filters:[],items:[]},Je=({value:t,min:e,suggestions:n,onChange:o},r,s)=>{let[i,l]=ze(!0),[u,a]=ze(-1),c=n&&r?Ve(n,t,e):jt,d=c.filters.length+c.items.length,p=i&&d>0,f=p&&u<d?u:-1;qe(()=>{l(!0),a(-1)},[r]),qe(()=>a(-1),[t]);let m=v=>{let y=c.filters[v],k=c.items[v-c.filters.length];a(-1),y?(t!==""&&o(""),n?.onFilter(y.key)):k&&(s(),n?.onItem?.(k.key))};return{offer:c,listed:p,active:f,typed:O(t).length<Math.max(e,1)?"":t,show:()=>l(!0),hide:()=>{l(!1),a(-1)},choose:m,keys:v=>{d!==0&&(v.key==="ArrowDown"?(v.preventDefault(),l(!0),a(p?(f+1)%d:0)):v.key==="ArrowUp"&&p?(v.preventDefault(),a(Math.max(f-1,-1))):(v.key==="Enter"||v.key===" ")&&f>=0&&(v.preventDefault(),m(f)))}}};import{Fragment as qt,jsx as H,jsxs as Qe}from"react/jsx-runtime";var ie=({assets:t,id:e,search:n,open:o,narrow:r=!1,onOpen:s,onEscape:i,onClose:l,onLeave:u,onReturn:a,onPreview:c,button:d,input:p})=>{let f=Ut(o),{offer:m,listed:v,active:y,typed:k,show:g,hide:b,choose:h,keys:x}=Je(n,o,l);if(_t(()=>{o&&!f.current&&p.current?.focus(),f.current=o},[o,p]),!o)return H(A,{assets:t,icon:"search",label:n.placeholder,onClick:s,ref:d});let M=n.suggestions?{role:"combobox ","aria-autocomplete":"list","aria-expanded":v,"aria-controls":e,"aria-activedescendant":y>=0?`${e}-${y}`:void 0}:{},F=Qe("span",{className:"local-groupdist-kit-search-field",onFocus:a,onBlur:S=>{S.currentTarget.contains(S.relatedTarget)||(b(),u(S.relatedTarget))},children:[n.busy&&n.value.trim().length>=n.min?H("span",{className:"local-groupdist-kit-spin","aria-hidden":"true"}):H(L,{assets:t,name:"search"}),H("input",{ref:p,type:"search",className:"local-groupdist-kit-search-input","aria-label":n.placeholder,placeholder:r&&n.short?n.short:n.placeholder,autoComplete:"off",...M,value:n.value,onClick:g,onChange:S=>{g(),n.onChange(S.target.value)},onKeyDown:S=>{x(S),S.key==="Escape"&&(S.preventDefault(),i())}}),n.value!==""?H("button",{type:"button",className:"local-groupdist-kit-eraser","aria-label":t.strings.cleartext,"data-local-groupdist-kit-tip":t.strings.cleartext,onMouseDown:S=>S.preventDefault(),onClick:()=>{n.onChange(""),g(),p.current?.focus()},children:H(L,{assets:t,name:"eraser"})}):null]});return Qe(qt,{children:[F,v?H(Ue,{assets:t,id:e,label:n.placeholder,offer:m,itemsLabel:n.suggestions?.itemsLabel,typed:k,active:y,onChoose:h,onPreview:c}):null]})};import{useCallback as zt,useEffect as Jt,useLayoutEffect as Qt,useRef as Xt,useState as Yt}from"react";import{jsx as le,jsxs as Xe}from"react/jsx-runtime";var Zt=t=>{let e=t?.querySelector('[aria-checked="true"]');if(!t||!e||e.offsetWidth===0)return null;let n=window.getComputedStyle(t).direction==="rtl"?e.offsetLeft+e.offsetWidth-t.clientWidth:e.offsetLeft;return{width:e.offsetWidth,height:e.offsetHeight,transform:`translate(${n}px, ${e.offsetTop}px)`}},ae=({label:t,value:e,cells:n,onChange:o,onPreview:r})=>{let s=Xt(null),[i,l]=Yt(null),u=n.filter(d=>d.count!==0||d.value===e),a=u.some(d=>d.value===e)?e:u[0]?.value,c=zt(()=>{let d=Zt(s.current);l(p=>JSON.stringify(p)===JSON.stringify(d)?p:d)},[]);return Qt(c),Jt(()=>{if(!s.current||typeof ResizeObserver>"u")return;let d=new ResizeObserver(c);return d.observe(s.current),()=>d.disconnect()},[c]),Xe("div",{className:"local-groupdist-kit-root local-groupdist-kit-seg"+(i?" local-groupdist-kit-seg--thumb":""),role:"radiogroup","aria-label":t,ref:s,onKeyDown:d=>j(d,p=>o(u[p].value)),children:[i?le("span",{className:"local-groupdist-kit-seg-thumb","aria-hidden":"true",style:i}):null,u.map(d=>Xe("button",{type:"button",className:"local-groupdist-kit-seg-cell",role:"radio","aria-checked":d.value===e,tabIndex:d.value===a?0:-1,onClick:()=>o(d.value),...T(r,{kind:"scope",value:d.value}),children:[le("span",{children:d.label})," ",le(B,{value:d.count})]},d.value))]})};import{useCallback as ce,useEffect as on,useLayoutEffect as rn,useState as de}from"react";import{useCallback as Ze,useEffect as en,useRef as ue}from"react";var Ye=t=>{let e=window.M?.util;e?.js_pending(t);let n=!0;return()=>{n&&(n=!1,e?.js_complete(t))}};var tn=400,nn=2e3,V=t=>{let e=ue(!1),n=ue(null),o=ue(null),r=Ze(()=>{n.current=null,o.current?.(),o.current=null},[]),s=Ze(i=>{if(!e.current){i();return}n.current=i,o.current??=Ye(t)},[t]);return en(()=>{let i=0,l=()=>{window.clearTimeout(i),e.current=!1;try{n.current?.()}finally{r()}},u=()=>{window.clearTimeout(i),e.current=!0,i=window.setTimeout(l,nn)},a=()=>{window.clearTimeout(i),i=window.setTimeout(l,tn)},c=d=>{d.key==="Tab"&&l()};return document.addEventListener("pointerdown",u,!0),document.addEventListener("pointerup",a,!0),document.addEventListener("click",l,!0),document.addEventListener("contextmenu",l,!0),document.addEventListener("pointercancel",l,!0),document.addEventListener("dragend",l,!0),window.addEventListener("blur",l),document.addEventListener("keydown",c,!0),()=>{document.removeEventListener("pointerdown",u,!0),document.removeEventListener("pointerup",a,!0),document.removeEventListener("click",l,!0),document.removeEventListener("contextmenu",l,!0),document.removeEventListener("pointercancel",l,!0),document.removeEventListener("dragend",l,!0),window.removeEventListener("blur",l),document.removeEventListener("keydown",c,!0),window.clearTimeout(i),e.current=!1,r()}},[r]),{afterPress:s,forget:r}};var et=(t,e,n,o=null)=>{let[r,s]=de(o),[i,l]=de(o!==null),[u,a]=de(null),c=r===null?null:`${t}-${r}`,{afterPress:d}=V("local-groupdist-kit-layer"),p=ce(v=>{l(!1),s(v)},[]);r!==null&&!n[r]&&(p(null),a(r)),rn(()=>{if(u!==null){let v=`${t}-${u}`;document.getElementById(v)?.contains(document.activeElement)&&e.current?.querySelector(`[aria-controls="${CSS.escape(v)}"]`)?.focus(),a(null)}},[t,e,u]);let f=ce(()=>c===null?null:e.current?.querySelector(`[aria-controls="${CSS.escape(c)}"]`)??null,[c,e]),m=ce(()=>{f()?.focus(),p(null)},[f,p]);return on(()=>{if(c===null)return;let v=k=>{let g=k.target;if(i&&k.type==="focusin"){l(!document.getElementById(c)?.contains(g));return}let b=document.getElementById(c),h=f();b?.contains(g)||h?.contains(g)||(p(null),k.type==="pointerdown"&&d(()=>{let x=document.activeElement;(x===null||x===document.body||b?.contains(x))&&h?.focus({preventScroll:!0})}))},y=k=>{k.key==="Escape"&&!k.defaultPrevented&&(k.preventDefault(),m())};return document.addEventListener("pointerdown",v,!0),document.addEventListener("focusin",v,!0),document.addEventListener("keydown",y),()=>{document.removeEventListener("pointerdown",v,!0),document.removeEventListener("focusin",v,!0),document.removeEventListener("keydown",y)}},[c,i,f,p,m,d]),{layer:r,setLayer:p,closeLayer:m,restored:i}};import{useCallback as tt,useEffect as pe,useRef as me,useState as sn}from"react";var ln=t=>{let e=t?.getBoundingClientRect();return e!==void 0&&e.width>0&&e.bottom>0&&e.top<window.innerHeight},an=()=>{let t=document.activeElement;return t instanceof HTMLElement&&(t.isContentEditable||t.matches("input, textarea, select"))},un=t=>{let e=document.activeElement?.closest('[role="dialog"], [role="alertdialog"], dialog, .modal');return!!(e&&t&&!e.contains(t)&&!t.contains(e))},nt=(t,e,n)=>{let o=me(null),r=me(null),s=me(!1),[i,l]=sn(!1),{afterPress:u,forget:a}=V("local-groupdist-kit-fold"),c=e!==void 0,d=c&&i,p=tt(()=>u(()=>l(!1)),[u]),f=tt(()=>{a(),n(),l(!0),r.current?.focus()},[a,n]),m=()=>{a(),s.current=!0,l(!1)},v=()=>{a(),l(!1)};return pe(()=>{s.current&&(s.current=!1,o.current?.focus())},[i]),pe(()=>{if(!c)return;let g=b=>{b.key!=="/"||b.ctrlKey||b.metaKey||b.altKey||b.defaultPrevented||an()||un(t.current)||!ln(t.current)||(b.preventDefault(),f())};return document.addEventListener("keydown",g),()=>document.removeEventListener("keydown",g)},[c,f,t]),pe(()=>{if(!d)return;let g=b=>{t.current?.contains(b.target)||p()};return document.addEventListener("pointerdown",g,!0),()=>document.removeEventListener("pointerdown",g,!0)},[d,p,t]),{searching:d,openSearch:f,closeSearch:m,dropSearch:v,leaveSearch:g=>{(e===""||g!==null&&!t.current?.contains(g))&&p()},keepSearch:a,escape:g=>{g.key==="Escape"&&!g.defaultPrevented&&d&&(g.preventDefault(),m())},button:o,input:r}};import{useEffect as cn,useState as dn}from"react";var ot=()=>{let[t,e]=dn(!1);return cn(()=>{let n=o=>{(o.key==="Escape"||o.key==="Tab")&&e(o.key==="Escape")};return document.addEventListener("keydown",n,!0),()=>document.removeEventListener("keydown",n,!0)},[]),{off:t,pointed:({target:n,relatedTarget:o})=>{let r=n instanceof Element?n.closest("[data-local-groupdist-kit-tip]"):null;r&&!(o instanceof Node&&r.contains(o))&&e(!1)}}};import{Fragment as Ln,jsx as R,jsxs as z}from"react/jsx-runtime";var ge=576,fn=16,gn=t=>{let e=Array.from(t.children).filter(n=>n.matches(".local-groupdist-kit-seg, .local-groupdist-kit-bar-controls"));return e.length<2?0:e.reduce((n,o)=>n+o.getBoundingClientRect().width,fn)},vn=(t,e)=>{let[n,o]=ve(!1),r=q(ge);return fe(()=>{let s=t.current;if(e===void 0&&s&&!n&&!s.matches(".local-groupdist-kit-bar--searching")){r.current=Math.max(r.current,gn(s));let{width:i}=s.getBoundingClientRect();o(i>0&&i<r.current)}}),fe(()=>{let s=t.current;if(e!==void 0||!s)return;let i=()=>{let u=s.getBoundingClientRect().width;u>0&&o(u<r.current)};if(i(),typeof ResizeObserver>"u")return;let l=new ResizeObserver(i);return l.observe(s),()=>l.disconnect()},[t,e]),e??n},hn=()=>{let[t,e]=ve(()=>window.innerWidth<ge);return rt(()=>{let n=()=>e(window.innerWidth<ge);return window.addEventListener("resize",n),()=>window.removeEventListener("resize",n)},[]),t},yn=(t,e)=>{let[n,o]=ve(null);return fe(()=>{o(e?t.current?.closest(".modal, dialog")??document.body:null)},[t,e]),n},bn=({assets:t,count:e,words:n,narrow:o})=>{let{total:r,text:s,spoken:i,silent:l}=e,u=r===1&&n.thingsOne?n.thingsOne:n.things,a=s??(r===null?"":_(t.strings.count,{count:E(r),things:u})),c=o&&s===void 0&&r!==null?E(r):a,d=i??a;return R("span",{className:"local-groupdist-kit-bar-count","data-region":"local-groupdist-kit-total","aria-live":l?void 0:"polite",children:c===d?c:z(Ln,{children:[R("span",{"aria-hidden":"true",children:c}),R("span",{className:"visually-hidden",children:d})]})})},kn=({assets:t,facets:e=[],values:n,onFacets:o,extraChips:r=[]})=>[...e.flatMap(s=>(n[s.key]??[]).map(i=>({key:JSON.stringify([s.key,i]),text:_(t.strings.facetchip,{facet:s.label,value:s.options.find(l=>l.value===i)?.label??i}),onRemove:()=>o(re(n,s.key,n[s.key].filter(l=>l!==i)))}))),...r.map(s=>({...s,key:`extra-${s.key}`}))],wn=({assets:t,favourites:e})=>e?.pressed?[{key:"favourites",text:t.strings.favourites,onRemove:e.onToggle}]:[],En=({assets:t,search:e})=>{let n=e?.value.trim()??"";return e&&n!==""&&n.length>=e.min?[{key:"search",text:P(t.strings.searchchip,n),onRemove:()=>e.onChange("")}]:[]},Cn=({organise:t,columns:e,view:n,downloads:o=[],downloadsHeld:r},s)=>({filters:s,organise:!!t,columns:!!e,view:!!n,download:o.length>0&&!r}),he=t=>{let{id:e,assets:n,count:o,onFacets:r,onPanel:s,onPreview:i,scope:l,favourites:u,facets:a=[],search:c}=t,d=q(null),p=q(null),f=vn(d,t.narrow),m=hn(),v=a.length>0||!!t.panelNote,{layer:y,setLayer:k,closeLayer:g,restored:b}=et(e,d,Cn(t,v),t.panelOpen&&v?"filters":null),h=y==="filters",x=ot(),{searching:M,openSearch:F,closeSearch:S,dropSearch:at,leaveSearch:ut,keepSearch:ct,escape:dt,button:ye,input:be}=nt(d,c?.value,pn(()=>k(null),[k])),ke=q(h);rt(()=>{ke.current!==h&&(ke.current=h,s?.(h))},[h,s]);let we=kn(t),pt=[...wn(t),...we,...M?[]:En(t)],J=f&&m&&h,Ee=yn(d,J),Ce=v?R(se,{assets:n,id:`${e}-filters`,open:h,sheet:J,restored:b,facets:a,values:t.values,total:o.total,note:t.panelNote,onChange:r,onClear:()=>t.onClearFilters?t.onClearFilters():r({}),onShow:g,onPreview:i}):null;return z("div",{className:"local-groupdist-kit-bar"+(f?" local-groupdist-kit-bar--narrow":"")+(M?" local-groupdist-kit-bar--searching":"")+(x.off?" local-groupdist-kit-bar--quiet":""),id:e,"data-region":"local-groupdist-kit-bar",role:"group","aria-label":t.label,ref:d,onKeyDown:y===null?dt:void 0,onPointerOver:x.pointed,children:[l?R(ae,{...l,onPreview:i}):null,R("span",{className:"local-groupdist-kit-bar-spacer"}),z("div",{className:"local-groupdist-kit-bar-controls",children:[z("div",{className:"local-groupdist-kit-bar-cluster",children:[R(bn,{assets:n,count:o,words:t.words,narrow:f}),R(He,{id:e,assets:n,favourites:u,organise:t.organise,columns:t.columns,view:t.view,downloads:t.downloads??[],downloadsHeld:t.downloadsHeld??!1,inforce:v?we.length:null,filters:p,onPreview:i,layer:y,setLayer:k,closeLayer:g})]}),c?R("div",{className:"local-groupdist-kit-capsule local-groupdist-kit-search",children:R(ie,{assets:n,id:`${e}-suggestions`,search:c,open:M,narrow:f,onOpen:F,onEscape:S,onClose:at,onLeave:ut,onReturn:ct,onPreview:i,button:ye,input:be})}):null,J?Ee&&mn(Ce,Ee):Ce]}),R(Z,{assets:n,chips:pt,onClearAll:t.onClearAll,aside:t.aside,fallback:()=>ye.current??be.current??p.current})]})};import{createRoot as Sn}from"react-dom/client";import{jsx as On}from"react/jsx-runtime";var st="data-local-groupdist-kit-props",Pn=({scope:t,favourites:e,organise:n,columns:o,view:r,search:s,extraChips:i,...l},u)=>({...l,onFacets:u.onFacets,onClearAll:u.onClearAll,onClearFilters:u.onClearFilters,onPreview:u.onPreview,onPanel:u.onPanel,scope:t?{...t,onChange:a=>u.onScope?.(a)}:void 0,favourites:e?{...e,onToggle:()=>u.onFavourites?.()}:void 0,organise:n?{group:n.group&&{...n.group,onChange:a=>u.onGroup?.(a)},sort:n.sort&&{...n.sort,onChange:a=>u.onSort?.(a)}}:void 0,columns:o?{...o,onChange:a=>u.onColumns?.(a),onSet:u.onColumnSet,onDefault:()=>u.onDefaultColumns?.(),onResetWidths:u.onResetWidths}:void 0,view:r?{...r,onChange:a=>u.onView?.(a)}:void 0,search:s?{...s,onChange:a=>u.onSearch?.(a),suggestions:s.suggestions?{...s.suggestions,onFilter:a=>u.onSuggestedFilter?.(a),onItem:a=>u.onSuggestedItem?.(a)}:void 0}:void 0,extraChips:i?.map(a=>({...a,onRemove:()=>u.onRemoveChip?.(a.key)}))}),xn=t=>{let e=null,n;try{e=JSON.parse(t.getAttribute(st)??"")}catch(o){n=o}if(e===null||typeof e!="object"||Array.isArray(e))throw new Error(`The filter bar cannot be drawn: ${st} does not hold its data.`,{cause:n});return e},it=(t,e)=>{let n=xn(t),o=Sn(t),r=()=>o.render(On(he,{...Pn(n,e)}));return r(),{update:s=>{n={...n,...s},r()},unmount:()=>o.unmount()}};var Rn=({members:t,seats:e})=>{let n=parseInt(e,10);return Number.isNaN(n)?[]:t===n?["full"]:[t>n?"over":"free"]},Nn=(t,e)=>{let n=t.cells.find(o=>o.key===e);return n?n.ischeckbox?[n.checked?"1":"0"]:[n.value||"0"]:[]},lt=(t,e,n)=>{let o=String(t.groupid);switch(e){case"seats":return[t.seats===""?"notset":"set"];case"capacity":return Rn(t);case"members":return[t.members===0?"empty":"with"];case"visibility":return[String(t.visibility)];case"grouping":return t.groupingids.length===0?["none"]:t.groupingids.map(String);case"picture":return[t.pictureurl===""?"without":"with"];case"changes":return[...n.dirty.has(o)?["unsaved"]:[],...n.refused.has(o)?["refused"]:[]];default:return Nn(t,e)}},Mn=(t,e,n,o)=>Object.entries(e).every(([r,s])=>r===o||s.length===0||lt(t,r,n).some(i=>s.includes(i))),Dr=(t,e,n,o)=>t.map(r=>{let s=new Map;return e.filter(i=>Mn(i,n,o,r.key)).forEach(i=>{lt(i,r.key,o).forEach(l=>s.set(l,(s.get(l)??0)+1))}),{...r,options:r.options.map(i=>({...i,count:s.get(i.value)??0}))}});export{Dr as counted,Mn as keeps,it as mount,lt as valuesOf};
/**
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
 */
/**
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
 */
/**
 * The menus a button of the bar opens: actions and groups of choices, or independent on/off choices.
 *
 * One item holds the tab stop, the chosen one until the arrows move it; an opened menu takes the focus on it. The
 * arrows go through every item of every section and wrap; an item with nothing to do is reached and does nothing. A
 * link to anything but a page of the web is such an item: the addresses come from the surface's data.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Menu
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * Where the keyboard goes: along a group of choices, and after the control it was on has gone.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/focus
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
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
 */
/**
 * The filters in force, each removed with one press, then "Clear all" from two up.
 *
 * The row stays in the page while it is empty, hidden: a chip that goes leaves the keyboard on the chip that takes
 * its place, or where the row's owner says when none is left.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Chips
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * A number that counts items: quiet beside what it counts, or loud on Filters.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Counter
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * What the bar's four menus hold, from the props a surface gives: Organise, Columns, View and Download.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/barMenus
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * What a control would keep, said while the reader points at it or the keyboard is on it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/preview
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * A control with an icon and no visible word: its accessible name, and the tooltip that repeats it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/IconButton
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * The bar's capsule of icon buttons: the favourites star, Filters, then Organise, Columns, View and Download, each menu
 * under its own button.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Capsule
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * The filter panel: a group per facet, and a foot that clears or closes. Each press applies at once.
 *
 * A facet of up to eight options draws them: a radio group led by "Any" for one value, pressed toggles for several.
 * A longer one is a searched list of at most fifty rows, the chosen ones on top. An option that would list nothing
 * is left out unless it is chosen, and so is a facet with no option to draw; where that leaves no facet, the panel says
 * that no option matches.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/FilterPanel
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * What the open search offers for a text, and in what order.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/suggest
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * The list under the open search: filters to put in force, then items to go to.
 *
 * The focus stays in the field, whose aria-activedescendant names the active option: a press here never takes it.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/SuggestionList
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * The suggestions of an open search: what is offered, which option is active, and what the field's keys do.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useSuggestions
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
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
 */
/**
 * A segmented control: one of two to four visible values, each with its count where the surface counts.
 *
 * A radio group with one tab stop. The chosen cell's ground is one thumb that slides to it; until the cells have a
 * size to measure, the chosen cell carries the ground itself.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/Segmented
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * A synchronous hold on Moodle's pending-JavaScript counter, the one Behat waits on.
 *
 * M.util.js_pending is what core/pending itself calls; it is on every page and takes effect at once.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/pending
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * What must wait for the pointer to come up: a change of layout a press causes.
 *
 * A browser sends the click to what the press and the release have in common. A layout that moves between the
 * two (a field folding as the press takes its focus) puts something else under the pointer, and the click is
 * lost. So such a change runs as the click arrives, its target settled and its handlers still to run; without a
 * press it runs at once, which is the keyboard's path.
 *
 * On a touch screen the focus moves, and the click is aimed, after the finger has left: the release alone does
 * not end a press, its click does.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/usePress
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * The one open layer of a bar: which it is, and what closes it. A layer the bar no longer offers is closed, not hidden:
 * it takes no key while it is away and does not open by itself when it is offered again.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/useLayer
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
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
 */
/**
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
 */
/**
 * The filter bar: the scope, the count, a capsule of icon buttons, the search in place, and the chips in force.
 *
 * One layer is open at a time. A layer closes on Escape, which gives the focus back to its button, and on a press or
 * a focus anywhere but in it and on its button. Several bars may share a page, drawn by this module or by another
 * copy of it, so they agree through the document alone: `/` belongs to the first bar on screen that takes it.
 *
 * At the narrow step (a container under 576 px, or one the line does not fit) the scope goes to a line of its own, the
 * menus hang from the controls' end and the open search takes the line. The panel is a sheet on a narrow screen alone:
 * in a side column of a wide one it hangs under the controls, as wide as the column.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/FilterBar
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * The bar on a page that is not React: an island over an element the page's template drew.
 *
 * The element carries the bar's data, everything in the props but the functions, as JSON in
 * data-local-groupdist-kit-props. The page keeps what is in force: a callback changes it there, and the page hands the
 * bar the data that changed with update(). The bar never reads the page, and the page never reaches into the bar.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/mount
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * The kit's one public module: the filter bar, its parts, and what a surface needs to feed them.
 *
 * The colours and sizes come from tokens the bar, a menu, the panel and the segmented control declare on themselves.
 * Any other part drawn outside a bar goes inside an element of the class local-groupdist-kit-root, or it is drawn bare.
 *
 * Generated copy of local_dimensionskit: change it there and run mdl kit sync, never here.
 *
 * @module     local_groupdist/dimensionskit/index
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * The plugin's one door to the filter bar kit: nothing else imports the folder.
 *
 * @module     local_groupdist/kit
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * The filter bar of the bulk edit page: the family's bar, and what this page filters its groups by.
 *
 * amd/src/bulkedit.js holds the groups and draws the table; it loads this module through bulkedit_bar.js. A facet's rule is
 * written once, in valuesOf(): what a group answers to one facet decides both whether a choice keeps it and which
 * option it is counted under, so a count never promises another list than the one a press gives.
 *
 * @module     local_groupdist/bulkeditbar
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
//# sourceMappingURL=bundle.js.map
