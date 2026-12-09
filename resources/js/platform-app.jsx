import React, { createContext, useContext, useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { flushSync } from 'react-dom';
import { MonitoringWorkspace } from './platform-monitoring.jsx';
import { initializePaymentRoutingForms, handlePaymentRoutingChange } from '../../public/js/clubunio-payment-routing.js';

const Workspace = createContext(null);
const bools = new Set(['autofocus','checked','disabled','hidden','multiple','readonly','required','open','novalidate','formnovalidate','controls','loop','muted','autoplay','allowfullscreen','reversed']);
const names = {class:'className',for:'htmlFor',tabindex:'tabIndex',readonly:'readOnly',autofocus:'autoFocus',maxlength:'maxLength',minlength:'minLength',rowspan:'rowSpan',colspan:'colSpan',enctype:'encType',acceptcharset:'acceptCharset',autocomplete:'autoComplete',spellcheck:'spellCheck',crossorigin:'crossOrigin',referrerpolicy:'referrerPolicy',allowfullscreen:'allowFullScreen',viewbox:'viewBox',preserveaspectratio:'preserveAspectRatio',formaction:'formAction',formmethod:'formMethod',formenctype:'formEncType',formtarget:'formTarget',formnovalidate:'formNoValidate',novalidate:'noValidate','xlink:href':'xlinkHref'};
const voids = new Set(['area','br','col','hr','img','input','param','source','track','wbr']);
const svgNames = {lineargradient:'linearGradient',radialgradient:'radialGradient',clippath:'clipPath',textpath:'textPath',foreignobject:'foreignObject'};

function style(value) {
    return Object.fromEntries(value.split(';').map(pair => {
        const index = pair.indexOf(':');
        if (index < 0) return null;
        const key = pair.slice(0,index).trim();
        return [key.startsWith('--') ? key : key.replace(/-([a-z])/g,(_,c)=>c.toUpperCase()),pair.slice(index+1).trim()];
    }).filter(Boolean));
}
function properties(attrs = {}) {
    const props = {};
    for (const [name,value] of Object.entries(attrs)) {
        if (name.startsWith('on') || name === 'srcdoc' || name === 'selected') continue;
        const key = names[name] || (name.startsWith('aria-') || name.startsWith('data-') ? name : name.replace(/-([a-z])/g,(_,c)=>c.toUpperCase()));
        props[key] = name === 'style' ? style(value) : bools.has(name) ? true : value;
    }
    return props;
}
function text(node) { return typeof node === 'string' ? node : (node?.children || []).map(text).join(''); }
function options(nodes) { return nodes.flatMap(node => typeof node === 'string' ? [] : node.tag === 'option' ? [node] : options(node.children || [])); }
function firstPanel(tree) {
    for (const node of tree) {
        if (typeof node === 'string') continue;
        if (node.attrs?.['data-platform-panel'] && !('hidden' in node.attrs)) return node.attrs['data-platform-panel'];
        const found = firstPanel(node.children || []);
        if (found) return found;
    }
    return null;
}
function safeHref(value) {
    try {const url=new URL(value,location.href);return ['http:','https:','mailto:','tel:'].includes(url.protocol)?url.href:undefined;}catch{return undefined;}
}
const sectionAliases = {club:'general',brand:'general',domains:'infrastructure','document-storage':'infrastructure'};

function Dashboard({ cards, attention, labels }) {
    const [query,setQuery] = useState('');
    const rows = attention.filter(row=>row.name.toLocaleLowerCase().includes(query.toLocaleLowerCase()));
    return <><div className="owner-kpis">{cards.map(card=><article className="owner-card" key={card.key}><span>{card.label}</span><strong>{card.href ? <a href={safeHref(card.href)}>{card.value}</a> : card.value}</strong></article>)}</div>
        <section id="owner-attention" className="platform-section"><h2>{labels.attention}</h2><label className="owner-filter">{labels.search}<input type="search" value={query} onChange={event=>setQuery(event.target.value)}/></label><div className="owner-evidence" aria-live="polite">{rows.length ? rows.map(row=><article className="owner-card" key={row.id}><a href={row.href}>{row.name}</a><p>{row.total} {labels.events}</p></article>) : <p>{labels.empty}</p>}</div></section></>;
}

function NativeDialog({ node, path }) {
    const ref = useRef(null);
    const { registerDialog } = useContext(Workspace);
    useEffect(()=>registerDialog(node.attrs.id,ref.current),[node.attrs.id,registerDialog]);
    useEffect(()=>{
        if ('data-platform-dialog-auto-open' in node.attrs && !ref.current.open) ref.current.showModal();
    },[]);
    const props = properties(node.attrs);
    delete props.open;
    return <dialog {...props} ref={ref} onClick={event=>{
        const box = ref.current.getBoundingClientRect();
        if (event.target === ref.current && (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom)) ref.current.close();
    }}>{node.children.map((child,index)=><Node key={index} node={child} path={`${path}.${index}`}/>)}</dialog>;
}

function SupportGuide({ node, path }) {
    const [turns,setTurns] = useState([]);
    const [pending,setPending] = useState(false);
    const topic = useRef('');
    const ref = useRef(null);
    const abort = useRef(null);
    useEffect(()=>()=>abort.current?.abort(),[]);
    const attrs = node.attrs;
    async function submit(event) {
        event.preventDefault(); event.stopPropagation();
        if (pending) return;
        const form=ref.current, input=form.elements.namedItem('body');
        const question=input.value.trim();
        if (!question) return;
        const body=new FormData(form);
        if (topic.current) body.set('previous_topic',topic.current);
        setPending(true);
        setTurns(old=>[...old,{kind:'user',text:question}].slice(-8));
        abort.current=new AbortController();
        const timeout=setTimeout(()=>abort.current.abort(),60000);
        try {
            const response=await fetch(location.pathname,{method:'POST',body,credentials:'same-origin',headers:{Accept:'application/json'},signal:abort.current.signal});
            if (!response.ok) throw new Error('SUPPORT_REPLY_FAILED');
            const {data}=await response.json();
            topic.current=data.source || '';
            let source=null;
            if (data.article || data.source) {
                const target=new URL(attrs['data-knowledge'] || location.href,location.href);
                if (target.origin===location.origin) { target.hash=data.article ? `article-${data.article.id}` : `faq-${data.source}`; source={href:target.href,label:attrs['data-source'] || ''}; }
            }
            setTurns(old=>[...old,{kind:'assistant',text:data.text,source}].slice(-8)); input.value='';
        } catch (error) {
            if (error.name !== 'AbortError') setTurns(old=>[...old,{kind:'error',text:attrs['data-error']}].slice(-8));
        } finally {clearTimeout(timeout);setPending(false);input.focus();}
    }
    const render=(child,index)=>{
        if (typeof child!=='string' && child.tag==='output') return <output {...properties(child.attrs)} key={index} aria-live="polite">{child.children.map((n,i)=><Node key={i} node={n} path={`${path}.output.${i}`}/>)}{turns.map((turn,i)=><div className={`cs-chat-message cs-chat-${turn.kind}`} key={i}><strong>{turn.kind==='user' ? attrs['data-you'] : attrs['data-assistant']}</strong><p>{turn.text}</p>{turn.source && <a href={turn.source.href}>{turn.source.label}</a>}</div>)}{pending && <p role="status">{attrs['data-pending']}</p>}</output>;
        return <Node key={index} node={child} path={`${path}.${index}`}/>;
    };
    return <form {...properties(attrs)} ref={ref} onSubmit={submit} aria-busy={pending} onKeyDown={event=>{
        if (event.target.name==='body' && event.key==='Enter' && !event.shiftKey && !event.nativeEvent.isComposing) { event.preventDefault(); ref.current.requestSubmit(); }
    }}><fieldset disabled={pending} className="cu-platform-support-fields">{node.children.map(render)}</fieldset></form>;
}

function Node({ node, path }) {
    const app=useContext(Workspace);
    if (node === null || typeof node === 'string') return node;
    const attrs=node.attrs || {}, tag=svgNames[node.tag] || node.tag;
    if (['script','object','embed','noscript','frame','frameset','foreignObject'].includes(tag)) return null;
    if (tag==='iframe' && !/^https:\/\/(?:www\.)?youtube(?:-nocookie)?\.com\/embed\/[A-Za-z0-9_-]{11}(?:\?[^\s]*)?$/.test(attrs.src || '')) return null;
    if (tag==='platform-support-launcher') return <a className="cu-help-launcher" href={safeHref(attrs.url)} title={attrs.label} aria-label={attrs.label}><span aria-hidden="true">?</span><span>{attrs.label}</span></a>;
    if ('data-owner-dashboard' in attrs) return <Dashboard {...JSON.parse(attrs['data-props'])}/>;
    if ('data-owner-fallback' in attrs) return null;
    if ('data-platform-monitoring-fallback' in attrs) return null;
    if ('data-platform-monitoring' in attrs) return <MonitoringWorkspace {...JSON.parse(attrs['data-props'] || '{}')}/>;
    if (tag==='dialog') return <NativeDialog node={node} path={path}/>;
    if (tag==='form' && 'data-support-guide' in attrs) return <SupportGuide node={node} path={path}/>;
    const props=properties(attrs);
    if (attrs.id==='platform-navigation') props.inert=app.mobile && !app.menuOpen;
    if (attrs.class?.split(' ').includes('cu-platform-shell')) props.inert=app.mobile && app.menuOpen;
    if ('data-platform-menu' in attrs) props['aria-expanded']=String(app.menuOpen);
    if ('data-platform-menu-close' in attrs) props.hidden=!app.menuOpen;
    if ('data-platform-panel' in attrs) props.hidden=attrs['data-platform-panel']!==app.section;
    if ('data-platform-section' in attrs) props['aria-current']=attrs['data-platform-section']===app.section ? 'page' : undefined;
    if (tag==='input') {
        if ('value' in props) {props.defaultValue=props.value;delete props.value;}
        if ('checked' in props) {props.defaultChecked=props.checked;delete props.checked;}
        if (props.type==='password' || props.type==='file') delete props.defaultValue;
    }
    if (tag==='select') {
        const selected=options(node.children).filter(option=>'selected' in option.attrs).map(option=>option.attrs.value ?? text(option));
        if (selected.length) props.defaultValue=props.multiple ? selected : selected[0];
    }
    if (tag==='textarea') return <textarea {...props} defaultValue={text(node)}/>;
    if (voids.has(tag)) return React.createElement(tag,props);
    return React.createElement(tag,props,node.children.map((child,index)=><Node key={index} node={child} path={`${path}.${index}`}/>));
}

function Application({ initial }) {
    const [page,setPage]=useState(initial);
    const [busy,setBusy]=useState(false);
    const [error,setError]=useState(null);
    const [section,setSection]=useState(firstPanel(initial.tree));
    const [menuOpen,setMenuOpen]=useState(false);
    const [mobile,setMobile]=useState(matchMedia('(max-width:800px)').matches);
    const dialogRefs=useRef(new Map()), dialogFocus=useRef(new WeakMap());
    const request=useRef(null), serial=useRef(0), mounted=useRef(true);
    const labels=page.labels || {};
    const labelsRef=useRef(labels);
    labelsRef.current=labels;
    const registerDialog=useRef((id,dialog)=>{
        dialogRefs.current.set(id,dialog);
        const close=()=>dialogFocus.current.get(dialog)?.focus();
        dialog.addEventListener('close',close);
        return ()=>{dialog.removeEventListener('close',close);dialogRefs.current.delete(id);};
    }).current;
    const showDialog=(id,trigger)=>{
        const dialog=dialogRefs.current.get(id);
        if (dialog && !dialog.open) {dialogFocus.current.set(dialog,trigger || document.activeElement);dialog.showModal();}
    };
    async function navigate(target,{push=true,body=null,method='GET'}={}) {
        const url=new URL(target,location.href);
        if (url.origin!==location.origin || !/^\/platform(?:\/|$)/.test(url.pathname)) {location.assign(url.href);return;}
        const id=++serial.current;
        // Never cancel/retry a mutation: an interrupted reply could already be committed.
        if (method==='GET') request.current?.abort();
        const controller=new AbortController(); request.current=method==='GET' ? controller : null;
        setBusy(true);setError(null);
        try {
            const response=await fetch(url.href,{method,body,credentials:'same-origin',headers:{Accept:'text/html','X-ClubUnio-Platform':'1'},signal:controller.signal,cache:'no-store',redirect:'follow'});
            if (id!==serial.current || !mounted.current) return;
            const type=response.headers.get('content-type') || '';
            if (!type.includes('application/json')) {
                if (method==='GET') {location.assign(url.href);return;}
                throw new Error(labelsRef.current.request_failed);
            }
            const value=await response.json();
            if (id!==serial.current || !mounted.current) return;
            if (!response.ok) throw new Error(Object.values(value.errors || {}).flat().join(' ') || labelsRef.current.request_failed);
            if (value.redirect) {
                if (value.native || /\/platform\/(?:oidc|login|logout)(?:\/|$)/.test(new URL(value.redirect,location.href).pathname)) location.assign(value.redirect);
                else await navigate(value.redirect,{push});
                return;
            }
            if (value.schema_version!==1 || !Array.isArray(value.tree)) {
                if (method!=='GET') {await navigate(location.href,{push:false});return;}
                throw new Error(labelsRef.current.request_failed);
            }
            if (value.asset_version!==initial.asset_version) {location.assign(value.url);return;}
            if (id!==serial.current || !mounted.current) return;
            flushSync(()=>{setPage(value);setSection(firstPanel(value.tree));setMenuOpen(false);});
            if (push) history.pushState({},'',value.url);
            else history.replaceState({},'',value.url);
            const hash=new URL(value.url).hash.slice(1);
            if (hash) document.getElementById(hash)?.scrollIntoView();
            else scrollTo({top:0,behavior:'instant'});
            document.querySelector('#platform-content')?.focus({preventScroll:true});
        } catch (failure) {
            if (failure.name!=='AbortError' && mounted.current && id===serial.current) setError(failure.message || labelsRef.current.request_failed);
        } finally { if (mounted.current && id===serial.current) setBusy(false); }
    }
    useEffect(()=>{
        document.documentElement.classList.add('cu-platform-enhanced');
        const size=matchMedia('(max-width:800px)');
        const resize=()=>{setMobile(size.matches);setMenuOpen(false);};
        size.addEventListener('change',resize);
        const back=()=>navigate(location.href,{push:false});
        window.addEventListener('popstate',back);
        return ()=>{mounted.current=false;request.current?.abort();size.removeEventListener('change',resize);window.removeEventListener('popstate',back);};
    },[]);
    useEffect(()=>{
        initializePaymentRoutingForms(document);
        document.title=page.title;document.documentElement.lang=page.locale;document.body.className=page.body_class;
        for (const href of page.styles) {
            const url=new URL(href,location.href);
            if (url.origin!==location.origin) continue;
            if (![...document.querySelectorAll('link[rel="stylesheet"]')].some(link=>link.href===url.href)) {
                const link=document.createElement('link');link.rel='stylesheet';link.href=url.href;document.head.append(link);
            }
        }
        if (!document.querySelector('.errors[role="alert"]')) {
            const hash=location.hash.slice(1), target=sectionAliases[hash] || hash;
            if (['monitoring','general','infrastructure','accounts','history'].includes(target) && firstPanel(page.tree)) setSection(target);
            const item=document.getElementById(hash);
            if (item instanceof HTMLDialogElement) showDialog(hash);
            else for(let parent=item;parent;parent=parent.parentElement) if(parent instanceof HTMLDetailsElement) parent.open=true;
        }
    },[page]);
    useEffect(()=>{
        document.body.toggleAttribute('data-menu-open',menuOpen);
        if (menuOpen) document.querySelector('.cu-platform-sidebar nav a')?.focus();
    },[menuOpen]);
    function click(event) {
        if (event.defaultPrevented || event.button!==0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const target=event.target.closest('a,button');
        if (!target) return;
        if (target.hasAttribute('data-platform-menu')) {event.preventDefault();setMenuOpen(!menuOpen);return;}
        if (target.hasAttribute('data-platform-menu-close')) {setMenuOpen(false);document.querySelector('[data-platform-menu]')?.focus();return;}
        if (target.hasAttribute('data-platform-dialog-open')) {event.preventDefault();showDialog(target.dataset.platformDialogOpen,target);return;}
        if (target.hasAttribute('data-platform-dialog-close')) {event.preventDefault();target.closest('dialog')?.close();return;}
        if (target.hasAttribute('data-platform-section')) {
            event.preventDefault();const selected=target.dataset.platformSection;setSection(selected);history.pushState({},'',target.href);return;
        }
        if (target.tagName!=='A' || target.target || target.hasAttribute('download')) return;
        const url=new URL(target.href,location.href);
        if (url.origin!==location.origin) return;
        if (url.pathname===location.pathname && url.search===location.search && url.hash) {
            const hash=url.hash.slice(1), item=document.getElementById(hash);
            if (item instanceof HTMLDialogElement) {event.preventDefault();showDialog(hash,target);return;}
            if (item instanceof HTMLDetailsElement) item.open=true;
            return;
        }
        if (!/^\/platform(?:\/|$)/.test(url.pathname) || /\/(?:templates|errors|download|export|logo)(?:\/|$)/.test(url.pathname) || /\.(?:csv|xlsx|pdf|png|zip)$/.test(url.pathname)) return;
        if (busy) {event.preventDefault();return;}
        event.preventDefault();navigate(url.href);
    }
    function submit(event) {
        if (event.defaultPrevented) return;
        const form=event.target;
        if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-support-guide')) return;
        const submitter=event.nativeEvent.submitter;
        const url=new URL(submitter?.getAttribute('formaction') || form.action || location.href,location.href);
        if (url.origin!==location.origin || !/^\/platform(?:\/|$)/.test(url.pathname)) return;
        // Authentication/credential/support transitions keep their native request semantics.
        if (/\/platform\/(?:logout|profile|support\/stop)$/.test(url.pathname) || /\/tenants\/\d+\/support$/.test(url.pathname) || form.querySelector('input[type="password"]')) return;
        event.preventDefault();if(busy)return;
        const method=(submitter?.getAttribute('formmethod') || form.method || 'get').toUpperCase();
        const data=new FormData(form);
        if(submitter?.name)data.append(submitter.name,submitter.value);
        if (method==='GET') {url.search=new URLSearchParams([...data].filter(([,value])=>typeof value==='string')).toString();navigate(url.href);}
        else navigate(url.href,{method,body:data});
    }
    function keydown(event) {
        if (event.key==='Escape' && menuOpen) {setMenuOpen(false);requestAnimationFrame(()=>document.querySelector('[data-platform-menu]')?.focus());}
        if (event.key==='Tab' && mobile && menuOpen) {
            const links=[...document.querySelectorAll('.cu-platform-sidebar a[href],.cu-platform-sidebar button')];
            if(event.shiftKey && document.activeElement===links[0]){event.preventDefault();links.at(-1)?.focus();}
            else if(!event.shiftKey && document.activeElement===links.at(-1)){event.preventDefault();links[0]?.focus();}
        }
    }
    function filter(event) {
        const input=event.target;
        if(!input.hasAttribute('data-platform-table-filter'))return;
        const query=input.value.trim().toLocaleLowerCase();
        document.getElementById(input.dataset.platformTableFilter)?.querySelectorAll('tbody tr').forEach(row=>{row.hidden=!row.textContent.toLocaleLowerCase().includes(query);});
    }
    return <Workspace.Provider value={{section,menuOpen,mobile,registerDialog}}><div data-platform-react="application" onClick={click} onSubmit={submit} onKeyDown={keydown} onInput={filter} onChange={handlePaymentRoutingChange} aria-busy={busy}>
        {busy && <div className="cu-platform-progress" role="status">{labels.loading}</div>}
        {error && <div className="cu-platform-request-error" role="alert"><p>{error}</p><button type="button" onClick={()=>setError(null)}>{labels.close}</button></div>}
        <div key={page.url}>{page.tree.map((node,index)=><Node key={index} node={node} path={String(index)}/>)}</div>
    </div></Workspace.Provider>;
}

export function startPlatformApplication() {
    const boot=document.getElementById('cu-platform-boot'), mount=document.getElementById('cu-platform-app');
    if (!boot || !mount) return false;
    const page=JSON.parse(boot.textContent);
    if(page.schema_version!==1)return false;
    createRoot(mount).render(<Application initial={page}/>);
    return true;
}
