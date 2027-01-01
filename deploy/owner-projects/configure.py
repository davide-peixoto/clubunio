"""One-time migration for the isolated ClubUnio owner site. No global permissions are added."""
import hashlib
import json

def protected(frappe):
    tables=['Company','Lead','CRM Note','Customer','Account','Supplier','Opportunity','Quotation',
            'Sales Order','Sales Invoice','Payment Entry','Bank Transaction','Communication',
            'Email Queue','Email Account','ToDo','ClubUnio Sales Case','User Permission','Has Role']
    def fingerprint(dt):
        rows=frappe.get_all(dt,fields=['*'],order_by='name')
        return hashlib.sha256(json.dumps(rows,sort_keys=True,default=str).encode()).hexdigest()
    return {dt:fingerprint(dt) for dt in tables}

def setup(frappe,test=False):
    from frappe.custom.doctype.custom_field.custom_field import create_custom_fields
    from frappe.custom.doctype.property_setter.property_setter import make_property_setter
    require(frappe.local.site==SITE if not test else frappe.local.site.startswith('erp_projects_probe_'))
    require(frappe.db.count('Company')==1 and frappe.db.exists('Company',COMPANY))
    require(frappe.db.count('Project')==0 and frappe.db.count('Task')==0 and frappe.conf.server_script_enabled)
    require(not frappe.db.exists('Kanban Board',BOARD))
    require(not frappe.db.exists('Property Setter',{'doc_type':'Task','property':'track_changes'}))
    require(not frappe.db.count('Custom Field',{'dt':'Task'}))
    fields=[]
    translations={}
    def field(key,en,de,kind='Data',**kw):
        fields.append(dict(fieldname='cu_'+key,label=en,fieldtype=kind,
                           insert_after=fields[-1]['fieldname'] if fields else 'subject',**kw))
        translations[en]=de
    field('section','ClubUnio planning','ClubUnio-Planung','Section Break',collapsible=1)
    field('ticket','Planning ID','Planungs-ID',read_only=1,unique=1,search_index=1,in_standard_filter=1)
    field('responsible','Responsible role','Zuständige Rolle')
    field('area','Planning area','Planungsbereich')
    field('modules','Module IDs','Modulnummern')
    field('kind','Ticket type','Tickettyp','Select',options='\ntask\nfeature\nbug\ndecision\noperation\nepic')
    field('epic','Parent epic','Übergeordnetes Epic')
    field('sprint','Sprint','Sprint',in_standard_filter=1)
    field('points','Story points','Story-Punkte','Int')
    field('release','Target release','Zielrelease',in_standard_filter=1)
    field('license','Licence package','Lizenzpaket')
    field('fact','Current evidence','Aktueller Nachweis','Small Text')
    field('next','Next action','Nächster Schritt','Small Text')
    field('criteria','Acceptance criteria','Abnahmekriterien','Small Text')
    for key,en,de in [('technical','Technical acceptance','Technische Abnahme'),('business','Business acceptance','Fachliche Abnahme')]:
        field(key,en,de,'Select',options='\n'+'\n'.join(APPROVALS),in_standard_filter=1)
    for key in ['dev','stage','prod']:
        field(key,key.upper()+' verification',key.upper()+'-Prüfung','Select',options='\n'+'\n'.join(STEPS))
    field('github','GitHub reference','GitHub-Verweis')
    field('wiki','Wiki reference','Wiki-Verweis')
    field('actor','Last portal or import source','Letzte Portal- oder Importquelle',read_only=1)
    field('phase','Planning state','Planungsstatus',read_only=1)
    field('sync','Import baseline','Importstand','Long Text',hidden=1,read_only=1,no_copy=1,print_hide=1)
    for f in fields:
        f['no_copy']=1
    create_custom_fields({'Task':fields},update=False)
    make_property_setter('Task',None,'track_changes',1,'Check',for_doctype=True)
    frappe.clear_cache(doctype='Task')
    translations.update(task='Aufgabe',feature='Funktion',bug='Fehler',decision='Entscheid',operation='Betrieb',
        epic='Epic',unknown='Unbestätigt',planned='Geplant',working='In Arbeit',test='Test',accepted='Abgenommen',
        live='Produktiv',blocked='Gesperrt',submitted='Vorgelegt',rejected='Abgelehnt',exempt='Entfällt')
    translations['This task belongs to the ClubUnio planning project.']='Diese Aufgabe gehört zur ClubUnio-Planung.'
    for source,translated in translations.items():
        if source!=translated and frappe._(source,lang='de')==source and not frappe.db.exists('Translation',{'language':'de','source_text':source}):
            frappe.get_doc(dict(doctype='Translation',language='de',source_text=source,translated_text=translated)).insert()
    project=frappe.get_doc(dict(doctype='Project',project_name=PROJECT,company=COMPANY,
        project_type='Internal',status='Open',percent_complete_method='Task Completion',collect_progress=0)).insert()
    guard="""old = doc.get_doc_before_save()
if doc.cu_ticket or (old and old.cu_ticket):
    if doc.project != %r or doc.company != 'Clubunio' or (old and old.cu_ticket != doc.cu_ticket):
        frappe.throw(_('This task belongs to the ClubUnio planning project.'))
""" % project.name
    for event,code in [('Before Validate',guard),('Before Delete',"""if doc.cu_ticket:
    frappe.throw(_('This task belongs to the ClubUnio planning project.'))
""")]:
        frappe.get_doc(dict(doctype='Server Script',name='ClubUnio Planning '+event,
            script_type='DocType Event',reference_doctype='Task',doctype_event=event,disabled=0,script=code)).insert()
    frappe.get_doc(dict(doctype='Kanban Board',kanban_board_name=BOARD,reference_doctype='Task',
        field_name='status',private=0,is_standard='No',module='Projects',use_kanban_v2=1,
        filters=json.dumps([['Task','project','=',project.name],['Task','company','=',COMPANY]]),
        fields=json.dumps(['cu_ticket','priority','cu_responsible','exp_end_date']),
        columns=[dict(column_name=key,status='Archived' if key in ('Cancelled','Template') else 'Active',
          indicator=color) for key,color in [('Open','Blue'),('Working','Orange'),('Pending Review','Purple'),
          ('Overdue','Red'),('Completed','Green'),('Cancelled','Gray'),('Template','Gray')]])).insert()
    require(frappe.get_meta('Task').track_changes)
    require(frappe.db.exists('Kanban Board',BOARD))
    return project.name

def verify(frappe,source,before,test=False):
    result=execute(frappe,{'op':'list'},test)
    rows=result['tasks']
    require(len(rows)==len(source['tasks']))
    for k,src in source['tasks'].items():
        for field in CORE:
            if rows[k][field]!=src[field]:raise RuntimeError('Mismatch '+k+' '+field)
    require(protected(frappe)==before,'preservation')
    require(frappe.conf.mute_emails and frappe.conf.pause_scheduler)
    for user in frappe.get_all('User',filters={'user_type':'Website User','enabled':1},pluck='name'):
        require(not frappe.has_permission('Task','read',user=user))
        require(not frappe.has_permission('Project','read',user=user))
    return dict(count=len(rows),done=sum(r['status']=='done' for r in rows.values()),
                project=result['project'],preserved=True,site_only=True,website_users_denied=True)
