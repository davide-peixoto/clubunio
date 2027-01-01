"""Fixed company and site. No generic document or SQL operations are exposed."""
import base64
import datetime
import json
import re
import uuid

COMPANY = 'Clubunio'
SITE = 'erp.clubunio.com'
PROJECT = 'ClubUnio · Produkt und Betrieb'
BOARD = 'ClubUnio Product'
PRIORITY = {'P0':'Urgent','P1':'High','P2':'Medium','P3':'Low'}
STATUS = {'review':'Open','decision':'Open','proposal':'Open','planned':'Open',
          'waiting':'Open','blocked':'Open','working':'Working','accept':'Pending Review',
          'done':'Completed','cancelled':'Cancelled'}
NATIVE = {'Open':'review','Working':'working','Pending Review':'accept','Completed':'done',
          'Cancelled':'cancelled','Overdue':'working'}
STEPS = ('unknown','planned','working','test','accepted','live','blocked')
APPROVALS = ('unknown','submitted','accepted','rejected','exempt')
FIELDS = {'title':'subject','owner':'cu_responsible','fact':'cu_fact','action':'cu_next',
          'group':'cu_area','ids':'cu_modules','epic':'cu_epic','sprint':'cu_sprint',
          'release':'cu_release','criteria':'cu_criteria','github':'cu_github','wiki':'cu_wiki',
          'dev':'cu_dev','stage':'cu_stage','prod':'cu_prod','kind':'cu_kind',
          'points':'cu_points','hours':'expected_time','license':'cu_license',
          'technical':'cu_technical','business':'cu_business'}
CORE = ('title','owner','fact','action','group','ids','status','priority')
EDIT = set(FIELDS) | {'status','priority','due','start','depends','comment'}
def require(ok, code='invalid'):
    if not ok:
        raise ValueError(code)

def merge(current, previous, incoming, conflicts):
    """Accept changed source fields only if the ERP value still matches the last import."""
    updates, pending = {}, dict(conflicts)
    for key, value in incoming.items():
        if current[key] == value:
            pending.pop(key, None)
        elif previous.get(key) != value:
            if current[key] == previous.get(key) and key not in pending:
                updates[key] = value
            else:
                pending[key] = value
    return updates, pending

def validate(values):
    require(isinstance(values,dict) and not set(values)-EDIT)
    for k,v in values.items():
        if k in ('ids','depends'):
            require(isinstance(v,list) and len(v)<=50 and all(isinstance(n,str) and re.fullmatch(
                r'(?:[1-9]|[12]\d)' if k=='ids' else r'[A-Z]{2,3}-[0-9]{1,18}',n) for n in v))
            require(len(v)==len(set(v)))
        elif k in ('hours','points'):
            require(type(v) in (float,int) and 0<=v<=10000 and (k!='points' or int(v)==v))
        else:
            require(isinstance(v,str) and '\0' not in v and len(v)<=(5000 if k in ('fact','action','comment','criteria') else 140))
            if k in ('owner','title','group'): require(v.strip())
            if k in ('start','due') and v: require(datetime.date.fromisoformat(v).isoformat()==v)
            if k=='priority': require(v in PRIORITY)
            if k=='status': require(v in STATUS)
            if k in ('dev','stage','prod'): require(v in STEPS)
            if k in ('technical','business'): require(v in APPROVALS)
            if k=='kind': require(v in ('task','feature','bug','decision','operation','epic'))
            if k=='github' and v:
                require(re.fullmatch(r'https://github\.com/davide-peixoto/clubunio(?:_mobile)?/(?:commit/[a-f0-9]{7,40}|(?:issues|pull|actions/runs)/[1-9]\d*)',v))
            if k=='wiki' and v:
                require(re.fullmatch(r'https://(?:[a-z0-9-]+\.)*clubunio\.(?:com|ch)/[a-zA-Z0-9/_?=&#%.:+-]+',v))

def pack(obj):
    return base64.b64encode(json.dumps(obj,ensure_ascii=False).encode()).decode()

def unpack(row):
    return json.loads(base64.b64decode(row.cu_sync)) if row.cu_sync else {'source':{},'pending':{},'checked':0}

def scope(frappe, test=False):
    require(frappe.local.site==SITE if not test else bool(re.fullmatch('erp_projects_probe_[0-9a-f]{12}.local',frappe.local.site)))
    require(frappe.db.count('Company')==1 and frappe.db.exists('Company',COMPANY),'scope')
    project=frappe.db.get_value('Project',{'project_name':PROJECT,'company':COMPANY},'name')
    require(project,'scope')
    return project

def task_id(row):
    return row.cu_ticket or 'ERP-'+re.sub('[^0-9]','',row.name)

def extract(row):
    data={k:row.get(field) or '' for k,field in FIELDS.items()}
    data['ids']=[s.strip() for s in data['ids'].split(',') if s.strip()]
    data['points']=int(data['points'] or 0)
    data['hours']=float(data['hours'] or 0)
    data['kind']=data['kind'] or 'task'
    for k in ('dev','stage','prod','technical','business'):data[k]=data[k] or 'unknown'
    phase=row.cu_phase
    state=phase if phase in STATUS and STATUS[phase]==row.status else NATIVE[row.status]
    return dict(data,id=task_id(row),name=row.name,rev=str(row.modified),status=state,
        priority={v:k for k,v in PRIORITY.items()}[row.priority or 'Medium'],
        start=str(row.exp_start_date or '')[:10],due=str(row.exp_end_date or '')[:10],
        pending=unpack(row)['pending'],owner=data['owner'] or 'ClubUnio',group=data['group'] or 'ClubUnio')

def write(frappe,project,key,doc,values,actor,meta=None,names=None):
    validate(values)
    fresh=doc is None
    if fresh:
        doc=frappe.new_doc('Task')
        doc.project,doc.company,doc.cu_ticket=project,COMPANY,key
    require(doc.project==project and doc.company==COMPANY and task_id(doc)==key,'scope')
    for k,field in FIELDS.items():
        if k in values:
            doc.set(field,','.join(values[k]) if k=='ids' else values[k])
    if 'status' in values:
        doc.cu_phase=values['status']
        doc.status=STATUS[doc.cu_phase]
    if 'priority' in values:doc.priority=PRIORITY[values['priority']]
    if 'due' in values:doc.exp_end_date=(values['due']+' 23:59:59') if values['due'] else None
    if 'start' in values:doc.exp_start_date=(values['start']+' 00:00:00') if values['start'] else None
    if 'depends' in values:
        require(key not in values['depends'] and all(d in names for d in values['depends']))
        doc.set('depends_on',[])
        for d in values['depends']:doc.append('depends_on',dict(task=names[d]))
    if meta is not None:doc.cu_sync=pack(meta)
    doc.cu_actor=actor
    if fresh:doc.insert()
    else:doc.save()
    if values.get('comment'):
        import html
        doc.add_comment('Comment',html.escape(actor+' · '+values['comment']))
    return doc

def execute(frappe,p,test=False):
    project=scope(frappe,test)
    op=p.get('op')
    require(op in ('list','sync','edit','create','history'))
    if op in ('sync','edit','create'):
        frappe.db.sql('select name from tabProject where name=%s for update',(project,))
        frappe.db.sql('select name from tabTask where project=%s for update',(project,))
    rows=frappe.get_all('Task',filters={'project':project,'is_template':0},fields=['*'],order_by='name')
    byid={task_id(row):row for row in rows}
    require(len(rows)==len(byid) and all(r.company==COMPANY for r in rows),'scope')
    names={k:r.name for k,r in byid.items()}
    if op=='list':
        result={key:extract(row) for key,row in byid.items()}
        links={}
        if names:
            reverse={v:k for k,v in names.items()}
            for dep in frappe.get_all('Task Depends On',filters={'parent':['in',list(reverse)],'parenttype':'Task'},fields=['parent','task']):
                if dep.task in reverse:links.setdefault(reverse[dep.parent],[]).append(reverse[dep.task])
        for k,item in result.items(): item['depends']=links.get(k,[])
        return dict(tasks=result,project=project)
    if op=='sync':
        checked=p['checked']
        tasks=p['tasks']
        require(type(checked) is int and 0<checked<=int(datetime.datetime.now().timestamp())+300)
        require(isinstance(tasks,dict) and 0<len(tasks)<=5000)
        changed=conflicts=0
        for key,row in byid.items():
            meta=unpack(row)
            if meta['source']:require(key in tasks and checked>=meta['checked'],'stale')
        for key,src in tasks.items():
            require(re.fullmatch('[A-Z]{2}-[0-9]{2,10}',key) and isinstance(src,dict) and set(src)==set(CORE))
            validate(src)
            row=byid.get(key)
            if row:
                meta=unpack(row)
                require(meta['source'],'collision')
                if meta['source']==src:
                    conflicts+=bool(meta['pending'])
                    continue
                updates,pending=merge(extract(row),meta['source'],src,meta['pending'])
            else:
                updates,pending=dict(src),{}
                if src['status']=='decision':updates['kind']='decision'
                elif key.startswith('BE-'):updates['kind']='operation'
                # Confirmed calendar days from the initial planning snapshot. Exact times stay in the evidence.
                dates={'VT-01':'2027-01-10','VT-18':'2027-03-31','GR-02':'2027-01-31','ZU-09':'2027-01-02'}
                if key in dates:updates['due']=dates[key]
                if key in ('SU-07','AP-08','AP-09','VT-21') and src['status']=='done':
                    updates['prod']='live'
                    if key=='AP-08':updates.update(dev='accepted',stage='accepted')
            write(frappe,project,key,frappe.get_doc('Task',row.name) if row else None,updates,
                  'Chat',dict(source=src,pending=pending,checked=checked))
            conflicts+=bool(pending)
            changed+=1
        return dict(count=len(tasks),changed=changed,conflicts=conflicts)
    key=p.get('id','')
    if op=='history':
        require(key in byid)
        import html
        from frappe.utils import strip_html
        events=[]
        for dt,field in [('Comment','content'),('Version','data')]:
            conditions={'reference_doctype':'Task','reference_name':names[key],'comment_type':'Comment'} if dt=='Comment' else {'ref_doctype':'Task','docname':names[key]}
            for x in frappe.get_all(dt,filters=conditions,fields=['creation',field],order_by='creation desc'):
                if dt=='Comment':
                    events.append(dict(at=str(x.creation)[:19],text=html.unescape(strip_html(x.content or ''))))
                else:
                    changes=json.loads(x.data or '{}')
                    delta=[(c[0],str(c[1] if c[1] is not None else ''),str(c[2] if c[2] is not None else '')) for c in changes.get('changed',[]) if c[0] in set(FIELDS.values())|{'status','priority','exp_start_date','exp_end_date','cu_phase','cu_actor'}]
                    for change in ('added','removed'):
                        for table,dep in changes.get(change,[]):
                            if table=='depends_on':
                                ref=next((k for k,v in names.items() if v==dep.get('task')),None)
                                if ref:delta.append(('depends','',ref) if change=='added' else ('depends',ref,''))
                    if delta:events.append(dict(at=str(x.creation)[:19],delta=delta))
        return dict(events=sorted(events,key=lambda x:x['at'],reverse=True))
    actor=p['actor']
    require(re.fullmatch('Portal #[1-9][0-9]{0,17}',actor))
    values=p['values']
    validate(values)
    if op=='create':
        require(not key and set(CORE)<=set(values))
        key='CU-'+str(uuid.uuid4().int%10**12).zfill(12)
        doc=None
        meta=None
    else:
        require(key in byid and str(byid[key].modified)==p.get('rev'),'stale')
        doc=frappe.get_doc('Task',names[key])
        meta=unpack(doc)
        for field,choice in p.get('resolve',{}).items():
            require(field in meta['pending'] and choice in ('erp','chat'))
            value=meta['pending'].pop(field)
            if choice=='chat':values[field]=value
    doc=write(frappe,project,key,doc,values,actor,meta,names)
    return dict(id=key,rev=str(doc.modified))
