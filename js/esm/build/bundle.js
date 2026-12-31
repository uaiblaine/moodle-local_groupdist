import{useEffect as vt,useId as ht,useRef as yt,useState as bt}from"react";import{useMemo as ct}from"react";import{jsx as dt}from"react/jsx-runtime";var S=({assets:t,name:e,className:n=""})=>{let o=Object.hasOwn(t.icons,e)?t.icons[e]:null,r=ct(()=>({__html:o??""}),[o]);return o===null?null:dt("span",{className:`local-groupdist-kit-icon ${n}`.trim(),"aria-hidden":"true",dangerouslySetInnerHTML:r})};import{useLayoutEffect as pt}from"react";var ke="--local-groupdist-kit-room",mt=.7,ft=8,gt=256,W=(t,e)=>{pt(()=>{let n=t.current;if(!e||!n)return;let o=()=>{let r=window.innerHeight-n.getBoundingClientRect().top-ft;n.style.setProperty(ke,`${Math.min(window.innerHeight*mt,Math.max(r,gt))}px`)};return o(),window.addEventListener("resize",o),window.addEventListener("scroll",o,!0),()=>{window.removeEventListener("resize",o),window.removeEventListener("scroll",o,!0),n.style.removeProperty(ke)}},[t,e])};import{Fragment as we,jsx as C,jsxs as J}from"react/jsx-runtime";var kt=t=>{let e=Array.from(t.currentTarget.querySelectorAll('[role^="menuitem"]')),n=e.indexOf(document.activeElement),o={ArrowDown:(n+1)%e.length,ArrowUp:(Math.max(n,0)-1+e.length)%e.length,Home:0,End:e.length-1};t.key===" "&&e[n]instanceof HTMLAnchorElement?(t.preventDefault(),e[n].click()):t.key in o&&e.length>0&&(t.preventDefault(),e[o[t.key]].focus())},wt=({assets:t,item:e,kind:n,stop:o,reason:r,onFocus:s,onSelect:u})=>{let l=J(we,{children:[n==="menuitemcheckbox"?C("span",{className:"local-groupdist-kit-box","aria-hidden":"true",children:C(S,{assets:t,name:"tick"})}):C(S,{assets:t,name:e.icon??""}),C("span",{className:"local-groupdist-kit-menu-label",children:e.label}),e.hint?J(we,{children:[" ",C("span",{className:"local-groupdist-kit-menu-hint"+(e.marked?" local-groupdist-kit-menu-hint--new":""),children:e.hint})]}):null,n==="menuitemradio"?C(S,{assets:t,name:"tick",className:"local-groupdist-kit-tick"}):null]}),a={className:"local-groupdist-kit-menu-item"+(e.destructive?" local-groupdist-kit-menu-item--danger":""),role:n,tabIndex:o?0:-1,onFocus:s,onClick:u};return e.href===void 0?C("button",{type:"button","aria-checked":n==="menuitem"?void 0:!!e.checked,"aria-disabled":e.disabled?!0:void 0,"aria-describedby":r,...a,children:l}):C("a",{href:e.href,...a,className:`${a.className} dropdown-item`,children:l})},Ee=({assets:t,id:e,label:n,open:o,sections:r,onSelect:s})=>{let u=ht(),l=yt(null),[a,i]=bt(null);W(l,o);let d=r.flatMap(m=>m.items),c=d.filter(m=>!m.disabled),p=(d.find(m=>m.key===a)??c.find(m=>m.checked)??c[0]??d[0])?.key;return vt(()=>{o?l.current?.querySelector('[tabindex="0"]')?.focus():i(null)},[o]),C("div",{className:"local-groupdist-kit-menu",id:e,role:"menu","aria-label":n,hidden:!o,ref:l,onKeyDown:kt,children:r.map((m,f)=>{let g=`${u}-${f}`,b=`${g}-note`;return J("div",{className:"local-groupdist-kit-menu-section",role:m.label?"group":"presentation","aria-labelledby":m.label?g:void 0,children:[f>0?C("div",{className:"local-groupdist-kit-menu-sep",role:"separator"}):null,m.label?C("div",{className:"local-groupdist-kit-menu-head",id:g,role:"presentation",children:m.label}):null,m.items.map(h=>C(wt,{assets:t,item:h,kind:m.kind,stop:h.key===p,reason:m.note&&h.disabled&&!h.checked?b:void 0,onFocus:()=>i(h.key),onSelect:()=>{h.disabled||s(h)}},h.key)),m.note?C("div",{className:"local-groupdist-kit-menu-note",id:b,role:"presentation",children:m.note}):null]},g)})})},K=({sections:t,onClose:e,...n})=>C(Ee,{...n,sections:t.filter(o=>o.items.length>0).map(({label:o,choices:r,note:s,items:u})=>({label:o,kind:r?"menuitemradio":"menuitem",note:s,items:u})),onSelect:o=>{o.onSelect?.(),e()}}),Q=({groups:t,actions:e=[],...n})=>C(Ee,{...n,sections:[...t.map(o=>({...o,kind:"menuitemcheckbox"})),{kind:"menuitem",items:e}].filter(o=>o.items.length>0),onSelect:o=>o.onSelect?.()});import{useRef as Lt}from"react";import{useCallback as Et,useEffect as Ce,useRef as Ct}from"react";var St=(t,e,n)=>{let o=window.getComputedStyle(t.currentTarget).direction==="rtl";switch(t.key){case"Home":return 0;case"End":return n-1;case"ArrowDown":case(o?"ArrowLeft":"ArrowRight"):return(e+1)%n;case"ArrowUp":case(o?"ArrowRight":"ArrowLeft"):return(Math.max(e,0)-1+n)%n;default:return-1}},j=(t,e)=>{let n=Array.from(t.currentTarget.querySelectorAll('[role="radio"]')),o=n.length===0?-1:St(t,n.indexOf(document.activeElement),n.length);o<0||(t.preventDefault(),e(o),n[o].focus())},$=()=>{let t=Ct(null);return Ce(()=>{let e=document.activeElement;if(t.current&&(e===null||e===document.body)){let n=t.current();t.current=null,n?.focus()}}),Ce(()=>{let e=()=>{t.current=null};return document.addEventListener("pointerdown",e,!0),document.addEventListener("keydown",e,!0),()=>{document.removeEventListener("pointerdown",e,!0),document.removeEventListener("keydown",e,!0)}},[]),Et(e=>{t.current=e},[])};var P=(t,e)=>(t??"").split("{$a}").join(e),_=(t,e)=>(t??"").replace(/\{\$a->(\w+)\}/g,(n,o)=>Object.hasOwn(e,o)?e[o]:n);function E(t){try{return new Intl.NumberFormat(document.documentElement.lang||void 0).format(t)}catch{return String(t)}}var x=t=>t.normalize("NFD").replace(/\p{M}/gu,"").toLocaleLowerCase().trim();import{jsx as X,jsxs as Se}from"react/jsx-runtime";var Y=({assets:t,chips:e,onClearAll:n,aside:o,fallback:r})=>{let s=Lt(null),u=$(),l=a=>{let i=s.current?.querySelectorAll(".local-groupdist-kit-chip")??[];return i[Math.min(a,i.length-1)]??r?.()??null};return Se("div",{className:"local-groupdist-kit-chips","data-region":"local-groupdist-kit-chips",hidden:e.length===0&&!o,ref:s,children:[e.map((a,i)=>Se("button",{type:"button",className:"local-groupdist-kit-chip","aria-label":P(t.strings.removefilter,a.text),onClick:()=>{u(()=>l(i)),a.onRemove()},children:[X("span",{className:"local-groupdist-kit-chip-text",children:a.text}),X(S,{assets:t,name:"remove"})]},a.key)),e.length>1?X("button",{type:"button",className:"local-groupdist-kit-clearall",onClick:()=>{u(()=>l(0)),n()},children:t.strings.clearall}):null,o]})};import{jsx as Le}from"react/jsx-runtime";var T=({value:t,loud:e=!1})=>t===void 0?null:e?Le("span",{className:"local-groupdist-kit-badge","aria-hidden":"true",hidden:t===0,children:E(t)}):Le("small",{className:"local-groupdist-kit-counter",children:E(t)});import{useCallback as sn,useEffect as tt,useLayoutEffect as et,useRef as z,useState as nt}from"react";import{createPortal as ln}from"react-dom";var Z=(t,e)=>t.map((n,o)=>({key:`link-${o}`,label:n.label,icon:n.icon??e,href:n.href})),Pe=({strings:t},e)=>{let n=(o,r)=>({label:o,choices:!0,note:r?.choices.find(s=>s.unavailable)?.unavailable,items:(r?.choices??[]).map(s=>({key:`${o}-${s.value}`,label:s.label,icon:s.icon,checked:s.value===r?.value,disabled:!!s.unavailable,onSelect:()=>r?.onChange(s.value)}))});return[n(t.groupby,e.group),n(t.sortby,e.sort)]},ee=({strings:t},e)=>{let n={auto:t.viewauto,table:t.table,cards:t.cards,list:t.list};return[...e.automatic?[{value:"auto",hint:t.viewautohint}]:[],...e.choices].map(r=>({...r,label:r.label??n[r.value]??r.value,icon:r.icon??r.value}))},xe=(t,e)=>{let n=[],o=[];return ee(t,e).forEach(r=>(r.separated?o:n).push({key:`view-${r.value}`,label:r.label,icon:r.icon,hint:r.hint,checked:r.value===e.value,onSelect:()=>e.onChange(r.value)})),[{choices:!0,items:n},{choices:!0,items:o},{items:Z(e.links??[],"table")}]},Oe=({strings:t},e)=>{let{limit:n}=e,o=new Set(e.shown),r=e.catalogue.filter(i=>!i.fixed&&o.has(i.key)).length,s=n!==void 0&&r>=n.most,u=r<=(n?.least??0),l=i=>e.onChange(e.catalogue.filter(d=>d.fixed||(d.key===i?!o.has(i):o.has(d.key))).map(d=>d.key)),a=[...new Set(e.catalogue.map(i=>i.heading))];return[{label:t.columnsets,items:(e.sets??[]).map(i=>({key:`set-${i.name}`,label:i.label,checked:i.active,onSelect:()=>{i.active||e.onSet?.(i.name)}}))},...a.map(i=>({label:i,note:s?n.note:void 0,items:e.catalogue.filter(d=>d.heading===i).map(d=>({key:`column-${d.key}`,label:d.label,hint:d.hint??(d.fixed&&t.alwaysshown||d.isnew&&t.new||void 0),marked:d.isnew&&!d.hint&&!d.fixed,checked:d.fixed||o.has(d.key),disabled:d.fixed||(o.has(d.key)?u:s),onSelect:()=>l(d.key)}))}))]},Re=({strings:t},e)=>[{key:"default",label:t.defaultcolumns,icon:"columns",disabled:e.isDefault,onSelect:e.onDefault},...e.onResetWidths?[{key:"widths",label:t.resetwidths,icon:"reset",disabled:!e.hasWidths,onSelect:e.onResetWidths}]:[]];var M=(t,e)=>{if(!t)return{};let n=()=>t(e),o=()=>t(null);return{onPointerEnter:r=>{(r.pointerType==="mouse"||r.pointerType==="pen")&&n()},onPointerLeave:o,onFocus:n,onBlur:o}};import{jsx as te,jsxs as Pt}from"react/jsx-runtime";var A=({assets:t,icon:e,label:n,tip:o,chevron:r=!1,badge:s,pressed:u,popup:l,expanded:a,controls:i,held:d=!1,preview:c,onClick:p,onKeyDown:m,ref:f})=>Pt("button",{type:"button",className:"local-groupdist-kit-iconbtn","aria-label":n,"data-local-groupdist-kit-tip":o??n,"aria-pressed":u,"aria-haspopup":l,"aria-expanded":a,"aria-controls":i,"aria-disabled":d||void 0,ref:f,onClick:d?void 0:p,onKeyDown:d?void 0:m,...c?M(c.onPreview,c.criterion):{},children:[te(S,{assets:t,name:e}),r?te(S,{assets:t,name:"chevron",className:"local-groupdist-kit-chevron"}):null,te(T,{value:s,loud:!0})]});import{jsx as I,jsxs as Ne}from"react/jsx-runtime";var Me=({id:t,assets:e,favourites:n,organise:o,columns:r,view:s,downloads:u,downloadsHeld:l,inforce:a,filters:i,onPreview:d,layer:c,setLayer:p,closeLayer:m})=>{let{strings:f}=e,g=u.length>0||l;if(a===null&&!g&&![n,o,r,s].some(Boolean))return null;let b=(k,v,F)=>{let N=F!==void 0;return Ne("span",{className:"local-groupdist-kit-anchor",children:[I(A,{assets:e,...v,chevron:N,popup:N?"menu":"dialog",expanded:c===k&&!v.held,controls:`${t}-${k}`,onClick:()=>p(c===k?null:k),onKeyDown:B=>{N&&(B.key==="ArrowDown"||B.key==="ArrowUp")&&(B.preventDefault(),p(k))},ref:k==="filters"?i:void 0}),F]})},h=(k,v)=>({assets:e,id:`${t}-${k}`,label:v,open:c===k}),y=s?ee(e,s):[];return Ne("div",{className:"local-groupdist-kit-capsule",children:[n?I(A,{assets:e,icon:n.pressed?"staron":"star",label:n.count===void 0?f.favourites:P(f.favouritescount,E(n.count)),tip:f.favourites,pressed:n.pressed,preview:{criterion:{kind:"favourites"},onPreview:d},onClick:n.onToggle}):null,a===null?null:b("filters",{icon:"filter",label:a>0?P(f.filtersinforce,E(a)):f.filters,badge:a}),o?b("organise",{icon:"organise",label:f.organise},I(K,{...h("organise",f.organise),sections:Pe(e,o),onClose:m})):null,r?b("columns",{icon:"columns",label:f.columns},I(Q,{...h("columns",f.columns),groups:Oe(e,r),actions:Re(e,r)})):null,s?b("view",{icon:(y.find(k=>k.value===s.value)??y[0])?.icon??"list",label:f.view},I(K,{...h("view",f.view),sections:xe(e,s),onClose:m})):null,g?b("download",{icon:"download",label:f.download,held:l},I(K,{...h("download",f.download),open:c==="download"&&!l,sections:[{items:Z(u,"download")}],onClose:m})):null]})};import{useEffect as xt,useId as Ot,useRef as Fe,useState as Te}from"react";import{Fragment as Ft,jsx as w,jsxs as R}from"react/jsx-runtime";var Rt=8,ne=50,oe=(t,e,n)=>{let o={...t,[e]:n};return n.length===0&&delete o[e],o},Be=(t,e,n)=>e.includes(n)?e.filter(o=>o!==n):t.kind==="single"?[n]:[...e,n],Nt=({assets:t,facet:e,shown:n,chosen:o,headid:r,onChoose:s,onPreview:u})=>{let{strings:l}=t,[a,i]=Te(""),[d,c]=Te(""),p=Fe(null),m=$(),f=(e.groupings??[]).length>1?e.groupings??[]:[],g=f.find(v=>v.id===d)?.options??null,b=x(a),h=n.filter(v=>o.includes(v.value)),y=n.filter(v=>!o.includes(v.value)&&x(v.label).includes(b)&&(g===null||g.includes(v.value))),k=P(e.find?.label??l.searchoptions,E(e.total??e.options.length));return R(Ft,{children:[R("div",{className:"local-groupdist-kit-fpanel-find",children:[w("input",{ref:p,type:"search",className:"form-control form-control-sm",placeholder:k,"aria-label":k,autoComplete:"off",value:a,onChange:v=>i(v.target.value)}),f.length>0?R("select",{className:"form-select form-select-sm","aria-label":l.grouping,value:d,onChange:v=>c(v.target.value),children:[w("option",{value:"",children:l.allgroupings}),f.map(v=>w("option",{value:v.id,children:v.name},v.id))]}):null]}),R("div",{className:"local-groupdist-kit-fpanel-list",role:"group","aria-labelledby":r,children:[[...h,...y.slice(0,ne)].map(v=>R("button",{type:"button",className:"local-groupdist-kit-fpanel-row","aria-pressed":o.includes(v.value),onClick:()=>{m(()=>p.current),s(Be(e,o,v.value))},...M(u,{kind:"facet",facet:e.key,value:v.value}),children:[w("span",{className:"local-groupdist-kit-box","aria-hidden":"true",children:w(S,{assets:t,name:"tick"})}),w("span",{className:"local-groupdist-kit-fpanel-label",children:v.label})," ",w(T,{value:v.count})]},v.value)),y.length>ne?w("p",{className:"local-groupdist-kit-note",children:P(f.length>0?l.moregrouping:l.more,E(y.length-ne))}):null,h.length+y.length===0?w("p",{className:"local-groupdist-kit-note",children:e.find?.nomatch??l.nomatch}):null]})]})},Mt=({assets:t,facet:e,shown:n,chosen:o,headid:r,onChoose:s,onPreview:u})=>{let l=e.kind==="single",a=l?[{value:"",label:t.strings.any},...n]:n,i=o[0]??"",d=n.some(p=>p.value===i)?i:"",c=p=>{s(l?p===""?[]:[p]:Be(e,o,p))};return w("div",{className:"local-groupdist-kit-fpanel-opts",role:l?"radiogroup":"group","aria-labelledby":r,onKeyDown:l?p=>j(p,m=>c(a[m].value)):void 0,children:a.map(p=>R("button",{type:"button",className:"local-groupdist-kit-fpanel-opt",onClick:()=>c(p.value),...p.value===""?{}:M(u,{kind:"facet",facet:e.key,value:p.value}),...l?{role:"radio","aria-checked":p.value===i,tabIndex:p.value===d?0:-1}:{"aria-pressed":o.includes(p.value)},children:[w("span",{className:"local-groupdist-kit-fpanel-label",children:p.label})," ",w(T,{value:p.count})]},p.value))})},Tt=({assets:t,facet:e,chosen:n,onChoose:o,onPreview:r})=>{let s=Ot(),u=e.options.filter(a=>a.count!==0||n.includes(a.value)),l=e.options.length>Rt?Nt:Mt;return u.length===0?null:R("div",{className:"local-groupdist-kit-fpanel-group",children:[w("div",{className:"local-groupdist-kit-fpanel-head",id:s,children:e.label}),w(l,{assets:t,facet:e,shown:u,chosen:n,headid:s,onChoose:o,onPreview:r}),e.note?w("p",{className:"local-groupdist-kit-note",children:e.note}):null]})},re=({assets:t,id:e,open:n,sheet:o=!1,restored:r=!1,facets:s,values:u,total:l,note:a,onChange:i,onClear:d,onShow:c,onPreview:p})=>{let{strings:m}=t,f=Fe(null),g=$();W(f,n&&!o);let b=s.some(h=>h.options.some(y=>y.count!==void 0));return xt(()=>{n&&!r&&f.current?.focus()},[n,o]),R("div",{className:"local-groupdist-kit-fpanel"+(o?" local-groupdist-kit-fpanel--sheet":""),id:e,role:"dialog","aria-label":m.filters,tabIndex:-1,hidden:!n,ref:f,children:[R("div",{className:"local-groupdist-kit-fpanel-body",children:[s.map(h=>w(Tt,{assets:t,facet:h,chosen:u[h.key]??[],onChoose:y=>{g(()=>f.current),i(oe(u,h.key,y))},onPreview:p},h.key)),a?w("div",{className:"local-groupdist-kit-note",children:a}):null]}),R("div",{className:"local-groupdist-kit-fpanel-foot",children:[w("button",{type:"button",className:"btn btn-sm btn-outline-secondary",onClick:d,children:m.clearfilters}),w("button",{type:"button",className:"btn btn-sm btn-primary",onClick:c,children:l!==null&&b?P(m.showcount,E(l)):m.show})]})]})};import{useEffect as Gt,useRef as Vt}from"react";import{useEffect as U,useRef as $e}from"react";var Bt=5,Ht=8,At=5,He=(t,e)=>{let n=t.indexOf(e);if(n<0)return-1;for(;n>=0;){if(n===0||!/[\p{L}\p{N}]/u.test(t.charAt(n-1)))return 0;n=t.indexOf(e,n+1)}return 1},It=({label:t,group:e=""},n)=>{let o=[He(x(t),n),He(x(e),n)];return[o[0]===0,o[1]===0,o[0]===1,o[1]===1].indexOf(!0)},Ae=(t,e,n)=>t.map(o=>({suggestion:o,rank:It(o,e)})).filter(({rank:o})=>o>=0).sort((o,r)=>o.rank-r.rank||(r.suggestion.count??-1)-(o.suggestion.count??-1)).slice(0,n).map(({suggestion:o})=>o),Ie=({filters:t,items:e=[]},n,o)=>{let r=x(n),s=t.filter(({count:u})=>u!==0);return r.length<Math.max(o,1)?{filters:s.sort((u,l)=>(l.count??-1)-(u.count??-1)).slice(0,Bt),items:[]}:{filters:Ae(s,r,Ht),items:Ae(e,r,At)}},De=(t,e)=>{let n=x(e),o=Array.from(t).flatMap((a,i)=>(x(a)||(a.trim()===""?" ":"")).split("").map(d=>({folded:d,place:i}))),r=n===""?-1:o.map(({folded:a})=>a).join("").indexOf(n);if(r<0)return[t,"",""];let s=Array.from(t),u=o[r].place,l=o[r+n.length-1].place+1;return[s.slice(0,u).join(""),s.slice(u,l).join(""),s.slice(l).join("")]};import{Fragment as Ke,jsx as D,jsxs as G}from"react/jsx-runtime";var Dt=({id:t,suggestion:e,typed:n,active:o,onChoose:r,criterion:s,onPreview:u})=>{let{label:l,group:a,count:i}=e,[d,c,p]=De(l,n),m=$e(null);return U(()=>{o&&m.current?.scrollIntoView?.({block:"nearest"})},[o]),G("div",{className:"local-groupdist-kit-suggest-option",id:t,role:"option","aria-selected":o,ref:m,onClick:r,...M(u,s),children:[G("span",{className:"local-groupdist-kit-suggest-label",title:l,children:[d,c===""?null:D("mark",{className:"local-groupdist-kit-suggest-mark",children:c}),p]}),a?G(Ke,{children:[" ",D("span",{className:"local-groupdist-kit-suggest-group",children:a})]}):null,i===void 0?null:G(Ke,{children:[" ",D("span",{className:"local-groupdist-kit-suggest-count",children:E(i)})]})]})},Kt=(t,e)=>{let n=$e(e);U(()=>{n.current=e}),U(()=>n.current?.(t),[JSON.stringify(t)]),U(()=>()=>n.current?.(null),[])},Ge=({assets:t,id:e,label:n,offer:o,itemsLabel:r,typed:s,active:u,onChoose:l,onPreview:a})=>{let i=[{name:"filters",kind:"filter",head:s===""?t.strings.startfilter:t.strings.filters,from:0,list:o.filters},{name:"items",kind:"item",head:r,from:o.filters.length,list:o.items}].filter(({list:c})=>c.length>0),d=i.flatMap(({kind:c,list:p})=>p.map(({key:m})=>({kind:c,key:m})));return Kt(d[u]??null,a),D("div",{className:"local-groupdist-kit-suggest",id:e,role:"listbox","aria-label":n,onMouseDown:c=>c.preventDefault(),children:i.map(({name:c,head:p,from:m,list:f})=>G("div",{role:"group","aria-labelledby":`${e}-${c}`,children:[D("div",{className:"local-groupdist-kit-menu-head",id:`${e}-${c}`,role:"presentation",children:p}),f.map((g,b)=>D(Dt,{id:`${e}-${m+b}`,suggestion:g,typed:s,active:m+b===u,onChoose:()=>l(m+b),criterion:d[m+b],onPreview:a},g.key))]},c))})};import{useEffect as Ve,useState as We}from"react";var $t={filters:[],items:[]},je=({value:t,min:e,suggestions:n,onChange:o},r,s)=>{let[u,l]=We(!0),[a,i]=We(-1),d=n&&r?Ie(n,t,e):$t,c=d.filters.length+d.items.length,p=u&&c>0,m=p&&a<c?a:-1;Ve(()=>{l(!0),i(-1)},[r]),Ve(()=>i(-1),[t]);let f=g=>{let b=d.filters[g],h=d.items[g-d.filters.length];i(-1),b?(t!==""&&o(""),n?.onFilter(b.key)):h&&(s(),n?.onItem?.(h.key))};return{offer:d,listed:p,active:m,typed:x(t).length<Math.max(e,1)?"":t,show:()=>l(!0),hide:()=>{l(!1),i(-1)},choose:f,keys:g=>{c!==0&&(g.key==="ArrowDown"?(g.preventDefault(),l(!0),i(p?(m+1)%c:0)):g.key==="ArrowUp"&&p?(g.preventDefault(),i(Math.max(m-1,-1))):(g.key==="Enter"||g.key===" ")&&m>=0&&(g.preventDefault(),f(m)))}}};import{Fragment as Wt,jsx as H,jsxs as _e}from"react/jsx-runtime";var se=({assets:t,id:e,search:n,open:o,narrow:r=!1,onOpen:s,onEscape:u,onClose:l,onLeave:a,onReturn:i,onPreview:d,button:c,input:p})=>{let m=Vt(o),{offer:f,listed:g,active:b,typed:h,show:y,hide:k,choose:v,keys:F}=je(n,o,l);if(Gt(()=>{o&&!m.current&&p.current?.focus(),m.current=o},[o,p]),!o)return H(A,{assets:t,icon:"search",label:n.placeholder,onClick:s,ref:c});let N=n.suggestions?{role:"combobox ","aria-autocomplete":"list","aria-expanded":g,"aria-controls":e,"aria-activedescendant":b>=0?`${e}-${b}`:void 0}:{},B=_e("span",{className:"local-groupdist-kit-search-field",onFocus:i,onBlur:L=>{L.currentTarget.contains(L.relatedTarget)||(k(),a(L.relatedTarget))},children:[n.busy&&n.value.trim().length>=n.min?H("span",{className:"local-groupdist-kit-spin","aria-hidden":"true"}):H(S,{assets:t,name:"search"}),H("input",{ref:p,type:"search",className:"local-groupdist-kit-search-input","aria-label":n.placeholder,placeholder:r&&n.short?n.short:n.placeholder,autoComplete:"off",...N,value:n.value,onClick:y,onChange:L=>{y(),n.onChange(L.target.value)},onKeyDown:L=>{F(L),L.key==="Escape"&&(L.preventDefault(),u())}}),n.value!==""?H("button",{type:"button",className:"local-groupdist-kit-eraser","aria-label":t.strings.cleartext,"data-local-groupdist-kit-tip":t.strings.cleartext,onMouseDown:L=>L.preventDefault(),onClick:()=>{n.onChange(""),y(),p.current?.focus()},children:H(S,{assets:t,name:"eraser"})}):null]});return _e(Wt,{children:[B,g?H(Ge,{assets:t,id:e,label:n.placeholder,offer:f,itemsLabel:n.suggestions?.itemsLabel,typed:h,active:b,onChoose:v,onPreview:d}):null]})};import{useCallback as jt,useEffect as _t,useLayoutEffect as Ut,useRef as zt,useState as qt}from"react";import{jsx as ie,jsxs as Ue}from"react/jsx-runtime";var Jt=t=>{let e=t?.querySelector('[aria-checked="true"]');if(!t||!e||e.offsetWidth===0)return null;let n=window.getComputedStyle(t).direction==="rtl"?e.offsetLeft+e.offsetWidth-t.clientWidth:e.offsetLeft;return{width:e.offsetWidth,height:e.offsetHeight,transform:`translate(${n}px, ${e.offsetTop}px)`}},le=({label:t,value:e,cells:n,onChange:o,onPreview:r})=>{let s=zt(null),[u,l]=qt(null),a=n.filter(c=>c.count!==0||c.value===e),i=a.some(c=>c.value===e)?e:a[0]?.value,d=jt(()=>{let c=Jt(s.current);l(p=>JSON.stringify(p)===JSON.stringify(c)?p:c)},[]);return Ut(d),_t(()=>{if(!s.current||typeof ResizeObserver>"u")return;let c=new ResizeObserver(d);return c.observe(s.current),()=>c.disconnect()},[d]),Ue("div",{className:"local-groupdist-kit-root local-groupdist-kit-seg"+(u?" local-groupdist-kit-seg--thumb":""),role:"radiogroup","aria-label":t,ref:s,onKeyDown:c=>j(c,p=>o(a[p].value)),children:[u?ie("span",{className:"local-groupdist-kit-seg-thumb","aria-hidden":"true",style:u}):null,a.map(c=>Ue("button",{type:"button",className:"local-groupdist-kit-seg-cell",role:"radio","aria-checked":c.value===e,tabIndex:c.value===i?0:-1,onClick:()=>o(c.value),...M(r,{kind:"scope",value:c.value}),children:[ie("span",{children:c.label})," ",ie(T,{value:c.count})]},c.value))]})};import{useCallback as ue,useEffect as Yt,useState as Je}from"react";import{useCallback as qe,useEffect as Qt,useRef as ae}from"react";var ze=t=>{let e=window.M?.util;e?.js_pending(t);let n=!0;return()=>{n&&(n=!1,e?.js_complete(t))}};var Xt=400,V=t=>{let e=ae(!1),n=ae(null),o=ae(null),r=qe(()=>{n.current=null,o.current?.(),o.current=null},[]),s=qe(u=>{if(!e.current){u();return}n.current=u,o.current??=ze(t)},[t]);return Qt(()=>{let u=0,l=()=>{window.clearTimeout(u),e.current=!1,n.current?.(),r()},a=()=>{window.clearTimeout(u),e.current=!0},i=()=>{window.clearTimeout(u),u=window.setTimeout(l,Xt)},d=c=>{c.key==="Tab"&&l()};return document.addEventListener("pointerdown",a,!0),document.addEventListener("pointerup",i,!0),document.addEventListener("click",l,!0),document.addEventListener("contextmenu",l,!0),document.addEventListener("pointercancel",l,!0),document.addEventListener("keydown",d,!0),()=>{document.removeEventListener("pointerdown",a,!0),document.removeEventListener("pointerup",i,!0),document.removeEventListener("click",l,!0),document.removeEventListener("contextmenu",l,!0),document.removeEventListener("pointercancel",l,!0),document.removeEventListener("keydown",d,!0),window.clearTimeout(u),e.current=!1,r()}},[r]),{afterPress:s,forget:r}};var Qe=(t,e,n=null)=>{let[o,r]=Je(n),[s,u]=Je(n!==null),l=o===null?null:`${t}-${o}`,{afterPress:a}=V("local-groupdist-kit-layer"),i=ue(p=>{u(!1),r(p)},[]),d=ue(()=>l===null?null:e.current?.querySelector(`[aria-controls="${CSS.escape(l)}"]`)??null,[l,e]),c=ue(()=>{d()?.focus(),i(null)},[d,i]);return Yt(()=>{if(l===null)return;let p=f=>{let g=f.target;if(s&&f.type==="focusin"){u(!document.getElementById(l)?.contains(g));return}let b=document.getElementById(l),h=d();b?.contains(g)||h?.contains(g)||(i(null),f.type==="pointerdown"&&a(()=>{let y=document.activeElement;(y===null||y===document.body||b?.contains(y))&&h?.focus({preventScroll:!0})}))},m=f=>{f.key==="Escape"&&!f.defaultPrevented&&(f.preventDefault(),c())};return document.addEventListener("pointerdown",p,!0),document.addEventListener("focusin",p,!0),document.addEventListener("keydown",m),()=>{document.removeEventListener("pointerdown",p,!0),document.removeEventListener("focusin",p,!0),document.removeEventListener("keydown",m)}},[l,s,d,i,c,a]),{layer:o,setLayer:i,closeLayer:c,restored:s}};import{useCallback as Xe,useEffect as ce,useRef as de,useState as Zt}from"react";var en=t=>{let e=t?.getBoundingClientRect();return e!==void 0&&e.width>0&&e.bottom>0&&e.top<window.innerHeight},tn=()=>{let t=document.activeElement;return t instanceof HTMLElement&&(t.isContentEditable||t.matches("input, textarea, select"))},nn=t=>{let e=document.activeElement?.closest('[role="dialog"], [role="alertdialog"], dialog, .modal');return!!(e&&t&&!e.contains(t)&&!t.contains(e))},Ye=(t,e,n)=>{let o=de(null),r=de(null),s=de(!1),[u,l]=Zt(!1),{afterPress:a,forget:i}=V("local-groupdist-kit-fold"),d=e!==void 0,c=d&&u,p=Xe(()=>a(()=>l(!1)),[a]),m=Xe(()=>{i(),n(),l(!0),r.current?.focus()},[i,n]),f=()=>{i(),s.current=!0,l(!1)},g=()=>{i(),l(!1)};return ce(()=>{s.current&&(s.current=!1,o.current?.focus())},[u]),ce(()=>{if(!d)return;let y=k=>{k.key!=="/"||k.ctrlKey||k.metaKey||k.altKey||k.defaultPrevented||tn()||nn(t.current)||!en(t.current)||(k.preventDefault(),m())};return document.addEventListener("keydown",y),()=>document.removeEventListener("keydown",y)},[d,m,t]),ce(()=>{if(!c)return;let y=k=>{t.current?.contains(k.target)||p()};return document.addEventListener("pointerdown",y,!0),()=>document.removeEventListener("pointerdown",y,!0)},[c,p,t]),{searching:c,openSearch:m,closeSearch:f,dropSearch:g,leaveSearch:y=>{(e===""||y!==null&&!t.current?.contains(y))&&p()},keepSearch:i,escape:y=>{y.key==="Escape"&&!y.defaultPrevented&&c&&(y.preventDefault(),f())},button:o,input:r}};import{useEffect as on,useState as rn}from"react";var Ze=()=>{let[t,e]=rn(!1);return on(()=>{let n=o=>{(o.key==="Escape"||o.key==="Tab")&&e(o.key==="Escape")};return document.addEventListener("keydown",n,!0),()=>document.removeEventListener("keydown",n,!0)},[]),{off:t,pointed:({target:n,relatedTarget:o})=>{let r=n instanceof Element?n.closest("[data-local-groupdist-kit-tip]"):null;r&&!(o instanceof Node&&r.contains(o))&&e(!1)}}};import{Fragment as vn,jsx as O,jsxs as q}from"react/jsx-runtime";var pe=576,an=16,un=t=>{let e=Array.from(t.children).filter(n=>n.matches(".local-groupdist-kit-seg, .local-groupdist-kit-bar-controls"));return e.length<2?0:e.reduce((n,o)=>n+o.getBoundingClientRect().width,an)},cn=(t,e)=>{let[n,o]=nt(!1),r=z(pe);return et(()=>{let s=t.current;if(e===void 0&&s&&!n&&!s.matches(".local-groupdist-kit-bar--searching")){r.current=Math.max(r.current,un(s));let{width:u}=s.getBoundingClientRect();o(u>0&&u<r.current)}}),et(()=>{let s=t.current;if(e!==void 0||!s)return;let u=()=>{let a=s.getBoundingClientRect().width;a>0&&o(a<r.current)};if(u(),typeof ResizeObserver>"u")return;let l=new ResizeObserver(u);return l.observe(s),()=>l.disconnect()},[t,e]),e??n},dn=()=>{let[t,e]=nt(()=>window.innerWidth<pe);return tt(()=>{let n=()=>e(window.innerWidth<pe);return window.addEventListener("resize",n),()=>window.removeEventListener("resize",n)},[]),t},pn=({assets:t,count:e,words:n,narrow:o})=>{let{total:r,text:s,spoken:u,silent:l}=e,a=r===1&&n.thingsOne?n.thingsOne:n.things,i=s??(r===null?"":_(t.strings.count,{count:E(r),things:a})),d=o&&s===void 0&&r!==null?E(r):i,c=u??i;return O("span",{className:"local-groupdist-kit-bar-count","data-region":"local-groupdist-kit-total","aria-live":l?void 0:"polite",children:d===c?d:q(vn,{children:[O("span",{"aria-hidden":"true",children:d}),O("span",{className:"visually-hidden",children:c})]})})},mn=({assets:t,facets:e=[],values:n,onFacets:o,extraChips:r=[]})=>[...e.flatMap(s=>(n[s.key]??[]).map(u=>({key:JSON.stringify([s.key,u]),text:_(t.strings.facetchip,{facet:s.label,value:s.options.find(l=>l.value===u)?.label??u}),onRemove:()=>o(oe(n,s.key,n[s.key].filter(l=>l!==u)))}))),...r.map(s=>({...s,key:`extra-${s.key}`}))],fn=({assets:t,favourites:e})=>e?.pressed?[{key:"favourites",text:t.strings.favourites,onRemove:e.onToggle}]:[],gn=({assets:t,search:e})=>{let n=e?.value.trim()??"";return e&&n!==""&&n.length>=e.min?[{key:"search",text:P(t.strings.searchchip,n),onRemove:()=>e.onChange("")}]:[]},me=t=>{let{id:e,assets:n,count:o,onFacets:r,onPanel:s,onPreview:u,scope:l,favourites:a,facets:i=[],search:d}=t,c=z(null),p=z(null),m=cn(c,t.narrow),f=dn(),g=i.length>0||!!t.panelNote,{layer:b,setLayer:h,closeLayer:y,restored:k}=Qe(e,c,t.panelOpen&&g?"filters":null),v=b==="filters",F=Ze(),{searching:N,openSearch:B,closeSearch:L,dropSearch:st,leaveSearch:it,keepSearch:lt,escape:at,button:fe,input:ge}=Ye(c,d?.value,sn(()=>h(null),[h])),ve=z(v);tt(()=>{ve.current!==v&&(ve.current=v,s?.(v))},[v,s]);let he=mn(t),ut=[...fn(t),...he,...N?[]:gn(t)],ye=m&&f&&v,be=g?O(re,{assets:n,id:`${e}-filters`,open:v,sheet:ye,restored:k,facets:i,values:t.values,total:o.total,note:t.panelNote,onChange:r,onClear:()=>t.onClearFilters?t.onClearFilters():r({}),onShow:y,onPreview:u}):null;return q("div",{className:"local-groupdist-kit-bar"+(m?" local-groupdist-kit-bar--narrow":"")+(N?" local-groupdist-kit-bar--searching":"")+(F.off?" local-groupdist-kit-bar--quiet":""),id:e,"data-region":"local-groupdist-kit-bar",role:"group","aria-label":t.label,ref:c,onKeyDown:b===null?at:void 0,onPointerOver:F.pointed,children:[l?O(le,{...l,onPreview:u}):null,O("span",{className:"local-groupdist-kit-bar-spacer"}),q("div",{className:"local-groupdist-kit-bar-controls",children:[q("div",{className:"local-groupdist-kit-bar-cluster",children:[O(pn,{assets:n,count:o,words:t.words,narrow:m}),O(Me,{id:e,assets:n,favourites:a,organise:t.organise,columns:t.columns,view:t.view,downloads:t.downloads??[],downloadsHeld:t.downloadsHeld??!1,inforce:g?he.length:null,filters:p,onPreview:u,layer:b,setLayer:h,closeLayer:y})]}),d?O("div",{className:"local-groupdist-kit-capsule local-groupdist-kit-search",children:O(se,{assets:n,id:`${e}-suggestions`,search:d,open:N,narrow:m,onOpen:B,onEscape:L,onClose:st,onLeave:it,onReturn:lt,onPreview:u,button:fe,input:ge})}):null,ye?ln(be,c.current?.closest(".modal, dialog")??document.body):be]}),O(Y,{assets:n,chips:ut,onClearAll:t.onClearAll,aside:t.aside,fallback:()=>fe.current??ge.current??p.current})]})};import{createRoot as hn}from"react-dom/client";import{jsx as kn}from"react/jsx-runtime";var yn="data-local-groupdist-kit-props",bn=({scope:t,favourites:e,organise:n,columns:o,view:r,search:s,extraChips:u,...l},a)=>({...l,onFacets:a.onFacets,onClearAll:a.onClearAll,onClearFilters:a.onClearFilters,onPreview:a.onPreview,onPanel:a.onPanel,scope:t?{...t,onChange:i=>a.onScope?.(i)}:void 0,favourites:e?{...e,onToggle:()=>a.onFavourites?.()}:void 0,organise:n?{group:n.group&&{...n.group,onChange:i=>a.onGroup?.(i)},sort:n.sort&&{...n.sort,onChange:i=>a.onSort?.(i)}}:void 0,columns:o?{...o,onChange:i=>a.onColumns?.(i),onSet:a.onColumnSet,onDefault:()=>a.onDefaultColumns?.(),onResetWidths:a.onResetWidths}:void 0,view:r?{...r,onChange:i=>a.onView?.(i)}:void 0,search:s?{...s,onChange:i=>a.onSearch?.(i),suggestions:s.suggestions?{...s.suggestions,onFilter:i=>a.onSuggestedFilter?.(i),onItem:i=>a.onSuggestedItem?.(i)}:void 0}:void 0,extraChips:u?.map(i=>({...i,onRemove:()=>a.onRemoveChip?.(i.key)}))}),ot=(t,e)=>{let n=JSON.parse(t.getAttribute(yn)??""),o=hn(t),r=()=>o.render(kn(me,{...bn(n,e)}));return r(),{update:s=>{n={...n,...s},r()},unmount:()=>o.unmount()}};var wn=({members:t,seats:e})=>{let n=parseInt(e,10);return Number.isNaN(n)?[]:t===n?["full"]:[t>n?"over":"free"]},En=(t,e)=>{let n=t.cells.find(o=>o.key===e);return n?n.ischeckbox?[n.checked?"1":"0"]:[n.value||"0"]:[]},rt=(t,e,n)=>{let o=String(t.groupid);switch(e){case"seats":return[t.seats===""?"notset":"set"];case"capacity":return wn(t);case"members":return[t.members===0?"empty":"with"];case"visibility":return[String(t.visibility)];case"grouping":return t.groupingids.length===0?["none"]:t.groupingids.map(String);case"picture":return[t.pictureurl===""?"without":"with"];case"changes":return[...n.dirty.has(o)?["unsaved"]:[],...n.refused.has(o)?["refused"]:[]];default:return En(t,e)}},Cn=(t,e,n,o)=>Object.entries(e).every(([r,s])=>r===o||s.length===0||rt(t,r,n).some(u=>s.includes(u))),Nr=(t,e,n,o)=>t.map(r=>{let s=new Map;return e.filter(u=>Cn(u,n,o,r.key)).forEach(u=>{rt(u,r.key,o).forEach(l=>s.set(l,(s.get(l)??0)+1))}),{...r,options:r.options.map(u=>({...u,count:s.get(u.value)??0}))}});export{Nr as counted,Cn as keeps,ot as mount,rt as valuesOf};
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
 * arrows go through every item of every section and wrap; an item with nothing to do is reached and does nothing.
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
 * is left out unless it is chosen, and so is a facet with no option to draw.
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
 * The one open layer of a bar: which it is, and what closes it.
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
