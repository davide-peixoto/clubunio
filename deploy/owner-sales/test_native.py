"""Native acceptance on a freshly restored, network-isolated ERP copy only."""
def acceptance(package):
    import datetime as dt
    import hashlib
    import json
    import re
    import base64
    import sys
    import types
    import frappe
    policy = types.ModuleType('policy'); exec(package['policy'], policy.__dict__); sys.modules['policy'] = policy
    configuration = {}; exec(package['configure'], configuration)
    engine = {}; exec(package['engine'], engine)
    CASE, MAIL, COMPANY, OWNER, WORKER = policy.CASE, policy.MAIL, policy.COMPANY, policy.OWNER, policy.WORKER
    assert package['isolated_test'] and frappe.local.site.startswith('erp_sales_probe_')
    assert frappe.conf.mute_emails and frappe.conf.pause_scheduler
    assert not frappe.db.count('Email Queue')

    protected = ['Lead', 'CRM Note', 'Company', 'Account', 'Customer', 'Supplier', 'Opportunity',
                 'Quotation', 'Sales Order', 'Sales Invoice', 'Payment Entry', 'Bank Transaction',
                 'Communication', 'Email Queue']
    def digest(table, names):
        values = frappe.get_all(table, filters={'name': ['in', names]}, fields=['*'], order_by='name') if names else []
        return hashlib.sha256(json.dumps(values,default=str,sort_keys=True).encode()).hexdigest()
    original = {t:frappe.get_all(t,pluck='name') for t in protected}
    eligible={r.name for r in frappe.get_all('Lead',fields=['name','company','disabled','status','email_id'])
        if r.company==COMPANY and not r.disabled and r.status!='Do Not Contact' and r.email_id and not r.email_id.endswith('.invalid')}
    before = {t:digest(t,names) for t,names in original.items()}
    permission_types=['read','write','create','submit','cancel','delete','email','print']
    owner_permissions={t:{p:frappe.has_permission(t,p,user=OWNER) for p in permission_types}
        for t in ['Lead','Opportunity','Quotation','Sales Order','Customer','ToDo','Event','Communication','Email Template','Email Account']}
    first = configuration['setup'](package)
    repeat = configuration['setup'](package)
    assert repeat['created'] == 0
    assert owner_permissions=={t:{p:frappe.has_permission(t,p,user=OWNER) for p in permission_types} for t in owner_permissions}
    stats = engine['sync']()
    counts = {t:frappe.db.count(t) for t in [CASE, MAIL, 'ToDo']}
    repeat = engine['sync']()
    assert {t:frappe.db.count(t) for t in counts} == counts
    assert repeat == dict(cases_created=0,drafts_created=0,tasks_created=0,demos_created=0)
    assert not frappe.db.count('Email Queue') and not frappe.db.count('Communication')
    assert frappe.db.count(MAIL, {'status': 'Approved'}) == 0
    assert {r.lead for r in frappe.get_all(CASE,fields=['lead'])} == eligible
    assert counts[CASE] == len(eligible) and counts[MAIL] == len(eligible)
    assert all(digest(t,names) == before[t] for t,names in original.items())
    frappe.set_user(WORKER)
    for doctype in ['Customer', 'Sales Invoice', 'Sales Order', 'Quotation', 'Payment Entry', 'Bank Transaction']:
        assert not frappe.has_permission(doctype,'create'), doctype

    # Everything below uses synthetic fixtures and a recording SMTP adapter.
    frappe.set_user('Administrator')
    foreign = frappe.get_doc(dict(doctype='Company',company_name='Sales Isolation Fixture',
        abbr='QASI',default_currency='CHF',country='Switzerland'))
    # Isolation needs a foreign company identity, not a second chart of accounts.
    # Company.insert() rebuilds the global Account nested-set coordinates and
    # would itself alter original account rows unrelated to this sales package.
    foreign.name=foreign.company_name;foreign.db_insert()
    lead = frappe.get_doc(dict(doctype='Lead',first_name='Sales QA',company_name='Sales QA Club',
        email_id='owner-sales-qa@example.invalid',company=COMPANY,lead_owner=OWNER,language='de'))
    lead.insert();frappe.db.commit()
    other = frappe.get_doc(dict(doctype='Lead',first_name='Other company QA',company=foreign.name,
        email_id='other-sales-qa@example.invalid',lead_owner=OWNER))
    other.insert();frappe.db.commit()
    case = frappe.get_doc(dict(doctype=CASE,company=COMPANY,lead=lead.name,stage='New enquiry',
        language='de',account_manager=OWNER))
    case.insert();frappe.db.commit()
    def reject(fn):
        try:
            fn()
        except (frappe.ValidationError,frappe.PermissionError):
            frappe.db.rollback()
        else:
            raise AssertionError('A protected operation was allowed')
    reject(lambda:frappe.get_doc(dict(doctype=CASE,company=foreign.name,lead=other.name,
        stage='New enquiry',language='de',account_manager=OWNER)).insert())
    assert not frappe.db.exists(CASE,{'lead':other.name})

    def api(action,kind=None):
        frappe.set_user(OWNER)
        frappe.local.form_dict = frappe._dict(sales_case=case.name,action=action,kind=kind)
        frappe.local.response = frappe._dict(docs=[])
        frappe.get_doc('Server Script','ClubUnio Sales Actions').execute_method()
        frappe.db.commit()
        return frappe.response.get('message')
    def approve(name):
        frappe.set_user(OWNER)
        mail=frappe.get_doc(MAIL,name);mail.status='Approved';mail.save();frappe.db.commit()
        return mail
    deliveries=[]
    class SMTP:
        @property
        def session(self):return self
        def sendmail(self,sender,recipients,raw):
            assert sender=='noreply@clubunio.com'
            assert recipients==['owner-sales-qa@example.invalid']
            assert b'Reply-To: info@clubunio.com' in raw
            deliveries.append(raw);return {}
    smtp=lambda account:SMTP()
    r=api('draft','invitation');mail=approve(r['name'])
    assert engine['deliver_one'](mail.name,smtp)=='sent'
    assert engine['deliver_one'](mail.name,smtp)=='ignored' and len(deliveries)==1
    case.reload();assert case.stage=='Contact planned'
    assert frappe.db.get_value(MAIL,mail.name,'communication')
    assert not frappe.db.count('Email Queue')

    # Changed case data invalidates approval; no second SMTP attempt.
    r=api('draft','invitation');stale=approve(r['name'])
    frappe.set_user(OWNER);case.proposed_times='Synthetic time proposal';case.save();frappe.db.commit()
    assert engine['deliver_one'](stale.name,smtp)=='review' and len(deliveries)==1
    case.reload();frappe.set_user(OWNER)
    case.demo_starts='2027-01-18 18:00:00';case.demo_ends='2027-01-18 18:30:00'
    case.meeting_url='https://teams.microsoft.com/l/meetup-join/qa-fixture'
    case.stage='Demo scheduled';case.save();frappe.db.commit()
    engine['sync'](today='2027-01-17');case.reload()
    assert case.demo_event
    assert frappe.db.get_value('Event',case.demo_event,'send_reminder')==0
    assert frappe.db.count(MAIL,{'sales_case':case.name,'kind':'demo_confirmation'})==1
    assert frappe.db.count(MAIL,{'sales_case':case.name,'kind':'demo_reminder'})==1
    frappe.set_user(OWNER);case.stage='Demo completed';case.demo_notes='Synthetic demo result and agreed next steps'
    case.save();frappe.db.commit()
    engine['sync']();case.reload()
    after=frappe.get_doc(MAIL,{'sales_case':case.name,'kind':'after_demo'})
    assert case.demo_notes in after.body
    # Test escaping before the native Text Editor's separate HTML sanitisation.
    unsafe_context=case.as_dict();unsafe_context['demo_notes']='<script>unsafe()</script>'
    escaped=frappe.render_template(frappe.get_doc('Email Template','ClubUnio Sales after_demo DE').response_html,{'doc':unsafe_context})
    assert '&lt;script&gt;' in escaped and '<script>' not in escaped
    case.package='50';case.save();frappe.db.commit()
    opportunity=api('opportunity');case.reload();assert case.opportunity==opportunity['name']
    quotation=api('quotation');case.reload()
    quote=frappe.get_doc('Quotation',quotation['name'])
    assert quote.docstatus==0 and quote.grand_total==348 and quote.company==COMPANY
    assert case.stage=='Offer preparation'
    # English template is distinct and escapes all user-controlled fields.
    for kind in policy.KINDS:
        for lang in ['de','en']:
            template=frappe.get_doc('Email Template','ClubUnio Sales '+kind+' '+lang.upper())
            rendered=frappe.render_template(template.response_html,{'doc':case})
            assert 'ClubUnio Teixeira Peixoto' in rendered and 'www.clubunio.com' in rendered
            assert '@@' not in rendered and '<script>' not in rendered
    frappe.set_user(OWNER)
    quote.submit();frappe.db.commit();case.reload()
    case.commercial_review=1;case.terms_reference='Synthetic accepted contract reference; fixture only'
    case.save();frappe.db.commit()
    offer=api('draft','offer');approved=approve(offer['name'])
    # Use the actual native PDF generator with the same logo embedded for isolation.
    from frappe.utils.pdf import get_pdf
    html=frappe.render_template(frappe.get_doc('Print Format','ClubUnio Sales Offer').html,{'doc':quote})
    html='<p style="color:#164B8A;font-weight:bold">BEISPIEL / SAMPLE — keine verbindliche Offerte</p>'+html
    pdf=get_pdf(re.sub(r'https://erp\.clubunio\.com/files/clubunio-sales-logo-v1[^"\s]*\.png',
        'data:image/png;base64,'+package['logo'], html))
    assert pdf.startswith(b'%PDF') and len(pdf)>5000
    # Delivery reuses the actual native renderer, avoiding external image fetching.
    original_print=frappe.get_print
    frappe.get_print=lambda *a,**kw:pdf if kw.get('as_pdf') else original_print(*a,**kw)
    try:assert engine['deliver_one'](approved.name,smtp)=='sent'
    finally:frappe.get_print=original_print
    case.reload();assert case.stage=='Offer sent'
    engine['sync'](today=str(case.next_follow_up));case.reload()
    follow=frappe.get_doc(MAIL,{'sales_case':case.name,'kind':'followup_1'})
    approve(follow.name)
    assert engine['deliver_one'](follow.name,smtp)=='sent'
    case.reload();assert case.followup_count==1
    engine['sync'](today=str(case.next_follow_up));case.reload()
    follow=frappe.get_doc(MAIL,{'sales_case':case.name,'kind':'followup_2'})
    approve(follow.name)
    assert engine['deliver_one'](follow.name,smtp)=='sent'
    case.reload();assert case.followup_count==2 and not case.next_follow_up
    total=len(deliveries);engine['sync'](today='2027-06-01')
    assert len(deliveries)==total
    assert frappe.db.count(MAIL,{'sales_case':case.name,'kind':['in',['followup_1','followup_2']]})==2
    # An explicit reply suppresses further follow-up approval.
    api('reply');case.reload()
    pending=api('draft','followup_2')
    reject(lambda:approve(pending['name']))
    case.reload();frappe.set_user(OWNER)
    case.stage='Accepted';case.accepted_on=frappe.utils.today();case.acceptance_evidence='Synthetic explicit acceptance'
    case.save();frappe.db.commit()
    case.stage='Won';reject(lambda:case.save())
    case.reload()
    # A timeout after SMTP acceptance is ambiguous and must never be retried.
    case.stage='Offer preparation';case.save();frappe.db.commit()
    uncertain=api('draft','offer');approve(uncertain['name'])
    calls=[]
    class TimeoutSMTP(SMTP):
        def sendmail(self,*args):calls.append(1);raise TimeoutError('synthetic ambiguity')
    frappe.get_print=lambda *a,**kw:pdf if kw.get('as_pdf') else original_print(*a,**kw)
    try:assert engine['deliver_one'](uncertain['name'],lambda a:TimeoutSMTP())=='review'
    finally:frappe.get_print=original_print
    assert engine['deliver_one'](uncertain['name'],smtp)=='ignored' and len(calls)==1
    case.reload();frappe.set_user(OWNER);case.stage='Offer sent';case.save();frappe.db.commit()
    case.stage='Accepted';case.save();frappe.db.commit()
    from erpnext.crm.doctype.lead.lead import make_customer
    customer=make_customer(lead.name)
    customer.customer_group=frappe.db.get_value('Customer Group',{'is_group':0},'name')
    customer.territory=frappe.db.get_value('Territory',{'is_group':0},'name')
    customer.insert();frappe.db.commit()
    case.customer=customer.name;case.save();frappe.db.commit()
    from erpnext.selling.doctype.quotation.quotation import make_sales_order
    order=make_sales_order(quote.name)
    order.custom_clubunio_sales_case=case.name;order.delivery_date=frappe.utils.today()
    for item in order.items:item.delivery_date=frappe.utils.today()
    order.insert();order.submit();frappe.db.commit()
    case.reload();case.stage='Won';case.save();frappe.db.commit()
    confirmation=api('draft','order_confirmation');approve(confirmation['name'])
    assert engine['deliver_one'](confirmation['name'],smtp)=='sent'
    engine['sync']();case.reload();assert case.stage=='Won'
    frappe.set_user('Administrator');lead.reload();lead.status='Do Not Contact';lead.save();frappe.db.commit()
    engine['sync']();case.reload();assert case.stage=='Do Not Contact'
    assert not frappe.db.count(MAIL,{'sales_case':case.name,'status':['in',['Draft','Approved']]})
    assert all(digest(t,names)==before[t] for t,names in original.items()), [
        t for t,names in original.items() if digest(t,names)!=before[t]]
    assert not frappe.db.count('Email Queue')
    assert frappe.conf.mute_emails and frappe.conf.pause_scheduler
    return dict(native_erp=True,setup_idempotent=True,company_isolation=True,existing_data_preserved=True,
        original_leads_preserved=len(original['Lead']),original_notes_preserved=len(original['CRM Note']),
        draft_only_initialisation=True,explicit_approval=True,immutable_approval=True,real_smtp_calls=0,
        native_pdf=True,de_en_templates=True,no_native_mail_queue=True,two_followups_only=True,
        replied_and_dnc_suppression=True,ambiguous_delivery_not_retried=True,unproven_booking_rejected=True,
        positive_customer_order_confirmation=True,existing_mail_and_scheduler_flags_preserved=True,
        preview_pdf=base64.b64encode(pdf).decode(),
        preview_de=frappe.render_template(frappe.get_doc('Email Template','ClubUnio Sales invitation DE').response_html,{'doc':case}),
        preview_en=frappe.render_template(frappe.get_doc('Email Template','ClubUnio Sales invitation EN').response_html,{'doc':case}))
