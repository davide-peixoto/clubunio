const $ = id => document.getElementById(id);
const {tasks,modules,chats,copy:c,states,url}=JSON.parse($('initial').textContent);
const data=new Map(tasks.map(t=>[t.id,t]));
const params=new URLSearchParams(location.search);
const lang=document.documentElement.lang;
const today=new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Zurich'}).format(new Date());
const day=86400000, fortnight=14*day, anchor=Date.parse('2026-12-28');
const cycle=anchor+Math.floor((Date.parse(today)-anchor)/fortnight)*fortnight;
const date=d=>new Date(d).toISOString().slice(0,10);
const sprint=n=>date(cycle+n*fortnight)+' – '+date(cycle+(n+1)*fortnight-day);
const open=t=>!['done','cancelled'].includes(t.status);
const overdue=t=>open(t)&&t.due&&t.due<today;
const conflict=t=>Object.keys(t.pending||{}).length>0;
const number=(list,k)=>Math.round(list.reduce((s,t)=>s+(+t[k]||0),0)*100)/100;
const unique=a=>[...new Set(a.filter(Boolean))].sort((a,b)=>a.localeCompare(b,lang,{numeric:true}));
const stages=['unknown','planned','working','test','accepted','live','blocked'];
const approvals=['unknown','submitted','accepted','rejected','exempt'];
const dueFilters={overdue,today:t=>t.due===today,week:t=>t.due>=today&&t.due<=date(Date.parse(today)+6*day),noDate:t=>!t.due};
const kinds=['task','feature','bug','operation','decision','epic'];
const priorities=['P0','P1','P2','P3'];
const envs=['dev','stage','prod'];
const status=Object.fromEntries(Object.entries(states).filter(([k])=>!['open','all'].includes(k)));
const options=a=>Object.fromEntries(a.map(k=>[k,c[k]||k]));
const lanes=[
 ['backlog',['review','proposal','decision']],['planned',['planned']],['working',['working']],
 ['deferred',['waiting','blocked']],['review',['accept']],['closed',['done','cancelled']]
];
const focuses={open,decision:t=>t.status==='decision',overdue,conflicts:conflict,done:t=>t.status==='done'};
const filters=Object.fromEntries([...params].filter(([k])=>['q','priority','owner','module','sprint','release','epic','env','status','kind','group','dueFilter','technical','business'].includes(k)));
let focus=params.get('focus')||'',view=params.get('view')||'board',busy=false,drag=null;
function el(tag,cls='',...children){
 const node=document.createElement(tag);
 if(cls)node.className=cls;
 node.append(...children.filter(x=>x!==null&&x!==undefined));
 return node;
}
function button(text,fn,cls=''){
 const node=el('button',cls,text);node.type='button';node.onclick=fn;return node;
}
function link(text,target){
 const a=el('a','link',text+' ↗');a.href=target;a.rel='noopener noreferrer';
 if(!target.startsWith('codex:'))a.target='_blank';return a;
}
function select(items,val,placeholder){
 const s=el('select');
 if(placeholder!==undefined)s.add(new Option(placeholder,''));
 for(const [k,label] of Object.entries(items))s.add(new Option(label,k));
 s.value=val||'';return s;
}
function syncURL(ticket=''){
 const p=new URLSearchParams();
 for(const [k,v] of Object.entries({...filters,focus,view,ticket}))if(v)p.set(k,v);
 history.replaceState(null,'',url+'?'+p);
}
async function send(payload){
 const res=await fetch(url,{method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',
  headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('[name=csrf-token]').content},
  body:JSON.stringify(payload)});
 const result=await res.json();
 if(!res.ok)throw Error(result.message||c.invalid);
 return result;
}
function notify(msg,bad=false){
 const dest=$('ticket').open?$('error'):$('message');
 dest.replaceChildren(msg);dest.className=bad?'warning':'';
 if(bad)dest.append(button(c.reload,()=>location.reload()));
}
async function save(payload){
 if(busy)return;
 busy=true;
 const node=$('ticket').open?$('ticket'):document.body;
 node.setAttribute('aria-busy','true');
 try{
  const result=await send(payload);
  syncURL();sessionStorage.setItem('cu-board-saved',result.id);location.reload();
 }catch(err){notify(err instanceof TypeError?c.offline:err.message,true);busy=false;node.removeAttribute('aria-busy')}
}
function renderFilters(){
 const input=el('input');input.type='search';input.value=filters.q||'';input.placeholder=c.search;
 input.setAttribute('aria-label',c.search);input.oninput=()=>{filters.q=input.value;render()};
 const root=$('filters'), more=el('details'), group=el('div','fields');
 more.append(el('summary','',c.filters),group);
 const filter=(key,choices,label)=>{
  const field=select(choices,filters[key],label);field.setAttribute('aria-label',label);
  field.onchange=()=>{filters[key]=field.value;render()};
  return field;
 };
 root.replaceChildren(input,filter('module',modules,c.ids),filter('priority',options(priorities),c.priority),more,
  button(c.clear,()=>{for(const k in filters)delete filters[k];focus='';renderFilters();render()},'clear'));
 for(const k of ['owner','group','sprint','release','epic','kind','env','status','dueFilter','technical','business']){
  const values=k==='dueFilter'?options(Object.keys(dueFilters)):['technical','business'].includes(k)?options(approvals):
   k==='kind'?options(kinds):k==='env'?options(envs):k==='status'?status:
   Object.fromEntries(unique(tasks.map(t=>t[k])).map(v=>[v,v]));
  group.append(filter(k,values,c[k]));
  if(filters[k])more.open=true;
 }
}
function matching(t){
 if(Object.hasOwn(focuses,focus)&&!focuses[focus](t))return false;
 for(const [key,value] of Object.entries(filters)){
  if(!value)continue;
  if(key==='q'){
   if(![t.id,t.title,t.fact,t.action,t.owner,t.epic,t.release,...t.ids.map(n=>modules[n])].join(' ').toLocaleLowerCase().includes(value.toLocaleLowerCase().trim()))return false;
  }else if(key==='module'){if(!t.ids.includes(value))return false}
  else if(key==='env'){if(!envs.includes(value)||t[value]==='unknown')return false}
  else if(key==='dueFilter'){if(!Object.hasOwn(dueFilters,value)||!dueFilters[value](t))return false}
  else if(t[key]!==value)return false;
 }
 return true;
}
function card(t){
 const node=button('',()=>edit(t),'card');
 const top=el('div','row',el('b','tag '+t.priority,t.priority),el('span','code',t.id),el('span','flag',states[t.status]));
 node.append(top,el('strong','',t.title));
 if(t.ids.length)node.append(el('small','',modules[t.ids[0]],t.ids.length>1?' +'+(t.ids.length-1):''));
 node.append(el('div','meta',el('span','',t.owner),el('time',overdue(t)?'late':'',t.due)));
 const tags=[t.sprint,t.release,t.epic,t.points?t.points+' '+c.points:'',conflict(t)?c.conflicts:''].filter(Boolean);
 if(tags.length)node.append(el('div','chips',...tags.map(x=>el('span','chip',x))));
 node.draggable=true;
 node.ondragstart=e=>{drag=t;e.dataTransfer.setData('text/plain',t.id);e.dataTransfer.effectAllowed='move'};
 node.ondragend=()=>{drag=null;document.querySelectorAll('.over').forEach(x=>x.classList.remove('over'))};
 return node;
}
function board(list){
 const cols=el('div','columns');
 for(const [label,keys] of lanes){
  const rows=list.filter(t=>keys.includes(t.status));
  const column=el('section','lane '+label,el('h2','',c[label],el('span','count',String(rows.length))));
  column.ondragover=e=>{if(drag){e.preventDefault();column.classList.add('over')}};
  column.ondragleave=e=>{if(!column.contains(e.relatedTarget))column.classList.remove('over')};
  column.ondrop=e=>{
   e.preventDefault();column.classList.remove('over');
   if(!drag||keys.includes(drag.status))return;
   const t=drag;drag=null;
   if(keys.length>1||keys[0]==='accept')edit(t,keys[0]);
   else save({op:'edit',id:t.id,rev:t.rev,values:{status:keys[0]}});
  };
  let end=0;
  const batch=()=>{const stop=Math.min(rows.length,end+12);for(;end<stop;end++)column.append(card(rows[end]));
   if(end<rows.length){const show=button(c.more+' · '+(rows.length-end),()=>{show.remove();batch()},'more');column.append(show)}};
  batch();cols.append(column);
 }
 return el('div','',el('p','hint',c.guide),cols);
}
function timeline(list){
 const wrap=el('div','timeline'),scheduled=list.filter(t=>t.start||t.due).sort((a,b)=>(a.start||a.due).localeCompare(b.start||b.due));
 const dates=scheduled.flatMap(t=>[t.start,t.due]).filter(Boolean).map(d=>Date.parse(d));
 const min=Math.min(...dates),max=Math.max(...dates),range=max-min+day;
 if(scheduled.length)wrap.append(el('div','bounds',date(min)+' → '+date(max)));
 for(const t of scheduled){
  const from=Date.parse(t.start||t.due),until=Date.parse(t.due||t.start);
  const bar=el('i',overdue(t)?'red':'');bar.style.left=(from-min)*100/range+'%';
  bar.style.width=Math.max(0,(until-from+day)*100/range)+'%';
  const row=button('',()=>edit(t),'schedule');
  row.append(el('span','',t.id+' · '+t.title),el('div','track',bar),el('time',overdue(t)?'late':'',[t.start,t.due].filter(Boolean).join(' → ')));
  wrap.append(row);
 }
 const rest=list.filter(t=>!t.start&&!t.due);
 if(rest.length)wrap.append(el('h2','',c.noDate+' · '+rest.length),el('div','grid',...rest.map(card)));
 return wrap;
}
function dashboard(list){
 const wrap=el('div','dashboard');
 const summary=el('section','panel',el('h2','',c.outstanding),el('strong','big',number(list.filter(open),'hours')+' h'),
  el('p','',number(list.filter(open),'points')+' '+c.points),el('p','',c.undated+' · '+list.filter(t=>open(t)&&!t.due).length));
 wrap.append(summary);
 for(const [key,label] of [['sprint','sprintGroup'],['release','releaseGroup'],['epic','initiative'],['owner','owner']]){
  const section=el('section','panel',el('h2','',c[label]));
  for(const v of unique(list.map(t=>t[key]||c.unplanned))){
   const rows=list.filter(t=>(t[key]||c.unplanned)===v),done=rows.filter(t=>t.status==='done').length;
   const meter=el('progress');meter.max=rows.length;meter.value=done;
   const row=el('div','meter',el('span','',v),el('b','',done+' / '+rows.length),meter);
   section.append(row);
  }
  wrap.append(section);
 }
 const due=el('section','panel',el('h2','',c.todo));
 for(const t of list.filter(t=>open(t)&&t.due).sort((a,b)=>a.due.localeCompare(b.due)).slice(0,10))due.append(card(t));
 wrap.append(due);return wrap;
}
function render(){
 syncURL();
 const metrics=$('metrics');metrics.replaceChildren();
 for(const [key,label] of [['open','open'],['decision','decisions'],['overdue','overdue'],['conflicts','conflicts'],['done','done']]){
  const amount=tasks.filter(focuses[key]).length;
  const b=button('',()=>{focus=focus===key?'':key;render()},'metric '+key);
  b.append(el('span','',c[label]),el('b','',String(amount)));b.setAttribute('aria-pressed',String(focus===key));metrics.append(b);
 }
 const list=tasks.filter(matching).sort((a,b)=>a.priority.localeCompare(b.priority)||(a.due||'9999').localeCompare(b.due||'9999')||a.id.localeCompare(b.id));
 $('views').replaceChildren(...['board','schedule','dashboard'].map(k=>button(c[k],()=>{view=k;render()},view===k?'active':'')),el('span','count',String(list.length)));
 $('content').replaceChildren(!list.length?el('p','panel',c.empty):view==='schedule'?timeline(list):view==='dashboard'?dashboard(list):board(list));
}
const labels={title:c.ticket,subject:c.ticket,exp_end_date:c.due,exp_start_date:c.start,cu_responsible:c.owner,cu_area:c.group,
 cu_modules:c.ids,cu_next:c.action,cu_phase:c.status,expected_time:c.hours};
const label=k=>labels[k]||c[k.replace(/^cu_/,'')]||k;
function readable(key,v){
 if(Array.isArray(v))return v.join(', ');
 if(key==='status'||key==='cu_phase')return states[v]||v;
 if(envs.includes(key)||/^cu_(dev|stage|prod|kind|technical|business)$/.test(key))return c[v]||v;
 return String(v??'');
}
async function historyPanel(id,section){
 try{
  const {events}=await send({op:'history',id});
  section.replaceChildren(el('h3','',c.notes));
  if(!events.length)section.append(el('p','hint',c.nohistory));
  for(const event of events){
   const row=el('article','event',el('time','',event.at));
   if(event.text)row.append(el('p','',event.text));
   for(const [field,a,b] of event.delta||[])row.append(el('p','',el('strong','',label(field)+' '),readable(field,a)+' → '+readable(field,b)));
   section.append(row);
  }
 }catch{section.replaceChildren(c.offline)}
}
function edit(t,move){
 const dialog=$('ticket'),create=!t;
 t=t||{title:'',owner:'',group:'ClubUnio',status:'review',priority:'P2',kind:'task',ids:filters.module?[filters.module]:[],
  dev:'unknown',stage:'unknown',prod:'unknown',technical:'unknown',business:'unknown',hours:0,points:0,sprint:filters.sprint||'',release:filters.release||'',epic:filters.epic||''};
 const form=el('form'), fields={}, resolve={}, values=el('div','ticket-body');
 const heading=el('h2','',create?c.create:t.id+' · '+c.edit);heading.id='dialog-title';
 const error=el('div');error.id='error';error.setAttribute('role','alert');
 const cancel=()=>{if(!busy)dialog.close()};
 const head=el('div','dialog-head',heading,button('×',cancel,'close'));
 head.lastChild.setAttribute('aria-label',c.close);
 const submit=el('button','primary',c.save);submit.type='submit';
 form.append(head,values,el('div','foot',error,button(c.cancel,cancel),submit));dialog.replaceChildren(form);
 const area=(title)=>{const g=el('section','form-grid');if(title)values.append(el('h3','',title));values.append(g);return g};
 function field(section,k,type='text',full=false){
  const v=(k==='status'&&move)||t[k]||'';
  const node=typeof type==='object'?select(type,v):el(type==='textarea'?'textarea':'input');
  if(typeof type==='string'){
   if(type!=='textarea')node.type=type;
   node.value=Array.isArray(v)?v.join(', '):String(v);
   if(type==='text'||type==='url'||type==='textarea')node.maxLength=type==='textarea'?5000:140;
   if(type==='number'){node.min=0;node.max=10000;node.step=k==='hours'?'0.25':'1'}
  }
  node.name=k;node.required=['title','group','owner','status','priority','kind'].includes(k);
  fields[k]=node;section.append(el('label',full?'full':'',label(k),node));return node;
 }
 if(conflict(t)){
  const box=el('section','proposal',el('h3','',c.differences),el('p','',c.conflictHint));
  for(const [k,v] of Object.entries(t.pending)){
   resolve[k]=select({erp:c.keep,chat:c.accept},'',c.later);
   box.append(el('label','',label(k),el('span','',readable(k,v)),resolve[k]));
  }
  values.append(box);
 }
 const basic=area();
 field(basic,'title','text',true);field(basic,'status',status);field(basic,'priority',options(priorities));
 field(basic,'owner');field(basic,'kind',options(kinds));field(basic,'group');field(basic,'license');
 field(basic,'fact','textarea',true);field(basic,'action','textarea',true);
 const mods=el('details','modules full'),summary=el('summary');mods.append(summary);basic.append(mods);
 const headingModules=()=>{summary.textContent=c.ids+' · '+([...mods.querySelectorAll('input:checked')].map(n=>n.value).join(', ')||'—')};
 for(const [id,title] of Object.entries(modules)){
  const box=el('input');box.type='checkbox';box.checked=t.ids.includes(id);box.value=id;box.onchange=headingModules;
  mods.append(el('label','',box,id+' · '+title));
 }
 headingModules();
 const plan=area(c.dates);plan.append(el('p','hint full',c.planHint));
 field(plan,'start','date');field(plan,'due','date');
 for(const k of ['sprint','release','epic']){
  const input=field(plan,k);const list=el('datalist');list.id='options-'+k;input.setAttribute('list',list.id);
  for(const value of unique([...tasks.map(t=>t[k]),...(k==='epic'?tasks.filter(t=>t.kind==='epic').map(t=>t.id):[]),...(k==='sprint'?[sprint(0),sprint(1)]:[])]))list.append(new Option(value,value));
  input.after(list);
  if(k==='sprint')plan.append(el('div','quick',...['current','next'].map((k,i)=>button(c[k],()=>{input.value=sprint(i)}))));
 }
 field(plan,'points','number');field(plan,'hours','number');
 field(plan,'depends','text',true).placeholder=c.mention;
 const proof=area(c.evidence);
 for(const k of envs)field(proof,k,options(stages));
 for(const k of ['technical','business'])field(proof,k,options(approvals));
 field(proof,'criteria','textarea',true);
 const refs=area(c.links);refs.append(el('p','hint full',c.linksHint));field(refs,'github','url',true);field(refs,'wiki','url',true);
 const links=el('div','links full');refs.append(links);
 if(!create){
  links.append(link(c.erp,'https://erp.clubunio.com/desk/task/'+encodeURIComponent(t.name)));
  for(const ref of t.refs)if(chats[ref])links.append(link(c.chat+' · '+chats[ref].label,chats[ref].url));
  const github='https://github.com/davide-peixoto/clubunio';
  if(/^https:\/\/github\.com\/davide-peixoto\/clubunio(?:_mobile)?\//.test(t.github))links.append(link(c.github,t.github));
  if(/^https:\/\/(?:[a-z0-9-]+\.)*clubunio\.(com|ch)\//.test(t.wiki))links.append(link(c.knowledge,t.wiki));
  for(const sha of unique((t.fact+' '+t.action).match(/\b[a-f0-9]{7,40}\b/g)||[]).filter(s=>/[a-f]/.test(s)&&/\d/.test(s)))links.append(link(sha,github+'/commit/'+sha));
  links.append(link(c.findCode,github+'/issues?q='+encodeURIComponent(t.id)));
 }
 field(refs,'comment','textarea',true);
 if(!create){
  const log=el('section','history',el('p','hint',c.loading));values.append(log);
  historyPanel(t.id,log);syncURL(t.id);
 }
 form.onsubmit=e=>{
  e.preventDefault();const changes={};
  for(const [k,node] of Object.entries(fields)){
   let v=node.value.trim();
   if(k==='depends')v=unique(v.toUpperCase().split(/[,\s]+/));
   if(k==='points'||k==='hours')v=Number(v);
   if((create||JSON.stringify(t[k]??'')!==JSON.stringify(v))&&(k!=='comment'||v))changes[k]=v;
  }
  const ids=[...mods.querySelectorAll('input:checked')].map(x=>x.value);
  if(create||ids.length!==t.ids.length||ids.some(id=>!t.ids.includes(id)))changes.ids=ids;
  const choices=Object.fromEntries(Object.entries(resolve).filter(([,n])=>n.value).map(([k,n])=>[k,n.value]));
  if(!Object.keys(changes).length&&!Object.keys(choices).length)return cancel();
  save({op:create?'create':'edit',id:t.id,rev:t.rev,values:changes,resolve:choices});
 };
 if(!dialog.open)dialog.showModal();
 values.scrollTop=0;
}
$('ticket').onclose=()=>syncURL();
$('add').onclick=()=>edit();
renderFilters();render();
const saved=sessionStorage.getItem('cu-board-saved');
if(saved){sessionStorage.removeItem('cu-board-saved');notify(saved+' · '+c.saved)}
if(params.has('ticket')){const ticket=data.get(params.get('ticket'));if(ticket)edit(ticket);else notify(c.missing)}
