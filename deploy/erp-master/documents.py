"""Install or transactionally verify the versioned ClubUnio document set."""
import hashlib, html, json, os, re, sys
from pathlib import Path
import frappe
from contract import authenticated_request, technical_site, POOL, request_hash
from provision import SECRET_ROOT, SITES, atomic_json, ensure_pool

ROOT=Path(__file__).resolve().parent
CAT=json.loads((ROOT/'documents.json').read_text())
LABELS=[{k:v[i] for k,v in {**CAT['formats'],**CAT['labels']}.items()} for i in (0,1)]
VERSION="ClubUnio v1 · "
TYPES={'Credit Note':'Sales Invoice','Debit Note':'Purchase Invoice','Audit':'Journal Entry'}
QR="""{% if not doc.get('is_return') and doc.docstatus==1 and doc.get('outstanding_amount') and doc.outstanding_amount>0 %}
{% set slips=clubunio_slips(doc) %}
{% for slip in slips %}<div style="page-break-before:always;position:relative;height:296mm;width:210mm"><img style="position:absolute;bottom:0;left:0;width:210mm;height:108mm;max-width:none" src="data:image/svg+xml;base64,{{ slip }}"></div>{% endfor %}
{% if not slips %}<p class="meta">{{ l.QR }}</p>{% endif %}{% endif %}"""


def create(dt,name,fields):
    if frappe.db.exists(dt,name):
        record=frappe.get_doc(dt,name)
        for key,val in fields.items():
            if isinstance(val,list):
                children=record.get(key)
                if len(children)!=len(val) or any(any(child.get(k)!=v for k,v in row.items()) for child,row in zip(children,val)):
                    raise ValueError("Existing child rows: "+dt)
            elif record.get(key)!=val:
                raise ValueError("Existing customization: "+dt+" "+key)
        return record
    record=frappe.get_doc({'doctype':dt,**fields})
    record.insert(ignore_permissions=True,set_name=name)
    if record.name!=name:
        raise ValueError('Unexpected document name '+dt)
    return record


def render(data,key):
    addr=data['address']
    def safe(value):
        return html.escape(value).replace('{','&#123;').replace('}','&#125;')
    color=frappe.conf.get('clubunio_accent') or '#1454A3'
    if not re.fullmatch('#[0-9a-fA-F]{6}',color):
        raise ValueError('accent')
    header=('<div style="color:'+color+'"><strong>'+safe(data['legal_name'])+'</strong><br>'+
            safe(addr['street']+' '+addr['house_number']+' · '+addr['postal_code']+' '+addr['city'])+'</div>')
    logo=frappe.db.get_value('Company',data['legal_name'],'company_logo')
    if logo and re.fullmatch('/files/[a-zA-Z0-9_.-]+[.](png|jpg|jpeg)',logo,re.I):
        header='<img class="logo" style="float:right" src="'+safe(logo)+'">'+header
    labels=[dict(v) for v in LABELS]
    if key=='Audit':
        for l in labels:
            l['Journal Entry']=l['Audit']
    extra=QR if key=='Sales Invoice' else ''
    body=(ROOT/'print.html').read_text().replace('@@color@@',color).replace('@@extra@@',extra)
    for idx,lang in enumerate(('de','en')):
        body=body.replace('@@'+lang+'@@',json.dumps(labels[idx],ensure_ascii=False))
    return header,body.replace('@@header@@',header)


def install(data):
    from frappe.custom.doctype.property_setter.property_setter import make_property_setter
    head=VERSION+'Letterhead'
    letter=create('Letter Head',head,dict(letter_head_name=head,content=render(data,'Sales Invoice')[0]))
    # Frappe switches new letterheads to Image in before_insert.
    if letter.source!='HTML':
        if letter.image:
            raise ValueError('custom letterhead')
        letter.source='HTML'
        letter.save()
    co=data['legal_name']
    current=frappe.db.get_value('Company',co,'default_letter_head')
    if not current:
        frappe.db.set_value('Company',co,'default_letter_head',head)
    for key in CAT['formats']:
        dt=TYPES.get(key,key)
        name=VERSION+key
        body=render(data,key)[1]
        if data['environment']=='stage' and frappe.db.exists('Print Format',name):
            prior=frappe.db.get_value('Print Format',name,'html')
            if prior!=body and prior==body.replace("{{ (doc.get('closing_text') or '')|striptags|e }}",""):
                frappe.db.set_value('Print Format',name,'html',body)
        create('Print Format',name,dict(doc_type=dt,standard='No',custom_format=1,print_format_type='Jinja',html=body,disabled=0))
        if key==dt:
            existing=frappe.db.get_value('Property Setter',{'doc_type':dt,'property':'default_print_format'},'value')
            if not existing or (existing==dt+' Classic' and not frappe.conf.get('clubunio_sealed')
                                and frappe.db.get_value('Print Format',existing,'standard')=='Yes'):
                make_property_setter(dt,None,'default_print_format',name,'Data',for_doctype=True)
            elif existing != name:
                raise ValueError('Existing print default '+dt)
        for i,lang in enumerate(('de','en')):
            l=LABELS[i]
            title=l[key]+' · {{ doc.name | e }}'
            msg=('<p>'+l['Greeting']+'</p><p>'+l['Message']+' <b>{{ doc.company | e }}</b></p><p>'+
                title+'</p><p>'+l['Regards']+'<br>{{ doc.company | e }}</p>')
            create('Email Template',name+' '+lang.upper(),dict(subject=title,use_html=1,response_html=msg,reference_doctype=dt))
    term=VERSION+'30'
    create('Payment Term',term,dict(payment_term_name=term,invoice_portion=100,credit_days=30,
                                  due_date_based_on='Day(s) after invoice date'))
    create('Payment Terms Template',term,dict(template_name=term,terms=[dict(payment_term=term,
        invoice_portion=100,credit_days=30,due_date_based_on='Day(s) after invoice date')]))
    if not frappe.db.get_value('Company',co,'payment_terms'):
        frappe.db.set_value('Company',co,'payment_terms',term)
    reminder=VERSION+'Reminder'
    create('Dunning Type',reminder+' - '+data['company_abbr'],dict(company=co,dunning_type=reminder,
        dunning_fee=0,rate_of_interest=0,dunning_letter_text=[
            dict(language=lang,is_default_language=int(data['language']==lang),
                 body_text='<p>'+text+'</p>',closing_text='<p>'+LABELS[idx]['Regards']+'</p>')
            for idx,(lang,text) in enumerate([
                ('de','Für die aufgeführten Rechnungen ist noch ein Betrag offen. Bitte prüfen Sie den Zahlungseingang. Falls Sie bereits bezahlt haben, danken wir Ihnen.'),
                ('en','The invoices listed below still have a balance due. Please check your payment. If you have already paid, thank you.')])]))


def verify(data):
    counts={}
    for dt,expected in [('Print Format',15),('Email Template',30),('Letter Head',1),('Payment Terms Template',1)]:
        counts[dt]=frappe.db.count(dt,{'name':['like',VERSION+'%']})
        if counts[dt]!=expected:
            raise RuntimeError(dt)
    for key in CAT['formats']:
        dt=TYPES.get(key,key)
        fmt=frappe.get_doc('Print Format',VERSION+key)
        for idx,lang in enumerate(('de','en')):
            d=frappe._dict(doctype=dt,name='CU-TEST-1',company=data['legal_name'],language=lang,
                customer_name='A & B <test>',docstatus=1,posting_date='2026-12-01',currency='CHF',
                is_return=key in ('Credit Note','Debit Note'),grand_total=125.5,net_total=125.5,
                outstanding_amount=125.5,paid_amount=125.5,accounts=[],total_debit=0,total_credit=0,
                overdue_payments=[frappe._dict(sales_invoice='CU-TEST-2',due_date='2026-12-10',outstanding=125.5)])
            if dt not in ('Dunning','Payment Entry','Journal Entry'):
                d['items']=[frappe._dict(qty=2,rate=62.75,uom='Stk',item_name='Item <test>',amount=125.5)]
            rendered=frappe.render_template(fmt.html,dict(doc=d,no_letterhead=True,letter_head=''))
            if LABELS[idx][key] not in rendered or '<test>' in rendered or 'data:image/svg' in rendered:
                raise RuntimeError(key+' render '+lang)
            if data['environment']=='stage' and sys.argv[1]=='probe':
                import subprocess
                src='<html><head><meta charset="utf-8"></head><body>'+rendered+'</body></html>'
                output=subprocess.run(['wkhtmltopdf','--disable-javascript','--disable-local-file-access',
                    '--page-size','A4','-','-'],input=src.encode(),capture_output=True,timeout=30,check=True)
                if not output.stdout.startswith(b'%PDF-') or len(output.stdout)<5000:
                    raise RuntimeError('PDF '+key)
            email=frappe.get_doc('Email Template',VERSION+key+' '+lang.upper())
            if d.name not in frappe.render_template(email.response_html,dict(doc=d)):
                raise RuntimeError(key+' email')
    return counts


def main():
    os.umask(0o077)
    ensure_pool()
    data=authenticated_request(sys.stdin.buffer.read(8193),(SECRET_ROOT/'request-key').read_bytes())
    os.chdir(SITES)
    site=technical_site(data)
    record=json.loads((SECRET_ROOT/'sites'/(site+'.json')).read_text())
    if record['request_hash']!=request_hash(data) or not record.get('result'):
        raise RuntimeError('binding')
    frappe.init(site)
    frappe.connect()
    try:
        if (frappe.conf.clubunio_finance_pool!=POOL or not frappe.conf.mute_emails or not frappe.conf.pause_scheduler
            or frappe.get_all('Company',pluck='name')!=[data['legal_name']] or frappe.db.count('GL Entry')):
            raise RuntimeError('unsafe site')
        frappe.set_user('Administrator')
        if sys.argv[1]!='probe':
            install(data)
        counts=verify(data)
        from finish import finish
        finish(data,sys.argv[1]!='probe')
        if data['environment']=='stage':
            from auth_probe import verify_identity
            verify_identity()
        frappe.db.commit()
        print(json.dumps(counts))
    finally:
        frappe.db.rollback()
        frappe.destroy()


if __name__=='__main__':
    main()
