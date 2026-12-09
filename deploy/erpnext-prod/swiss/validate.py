"""Native checks run inside the initialized ERP copy; no business fixtures saved."""
import csv
import io
import json
from decimal import Decimal
from pathlib import Path
from unittest.mock import patch

def validate(render_pdf=False):
    import frappe
    import swiss_accounting_software.hooks as hooks
    import swiss_accounting_software.camt_erpnext.bank_transaction_auto_match as bank
    assert hooks.doc_events=={} and hooks.scheduler_events=={}
    message='Automatic payment processing is disabled for ClubUnio.'
    assert frappe._(message,lang='de')=='Die automatische Zahlungsverarbeitung ist für ClubUnio deaktiviert.'
    assert frappe._(message,lang='en')==message
    def deny(*args,**kwargs):raise frappe.PermissionError()
    with patch.object(frappe,'throw',side_effect=deny),patch.object(frappe.db,'sql',side_effect=AssertionError('Unexpected database access')):
        for fn,args in [(bank.bank_transaction_auto_match,(None,)),(bank._try_match_sales_invoice,(None,)),(bank._create_and_link_payment,(None,None,None))]:
            try:fn(*args);raise AssertionError('Payment path was not blocked')
            except frappe.PermissionError:pass
    for doctype in ['Swiss QR Bill Settings','Steuerziffer CH']:
        assert frappe.db.exists('DocType',doctype),doctype
    meta=frappe.get_meta('Swiss QR Bill Settings')
    for name in ['si_qr_on_submit','threshold_payment_difference','assign_unreconciled_transactions_to']:
        f=meta.get_field(name);assert f.hidden and f.read_only,name
    assert meta.get_field('si_qr_on_submit').default=='0'
    counts={name:frappe.db.count(name)for name in ['Company','Payment Entry','Bank Transaction','Sales Invoice']}
    assert frappe.db.get_single_value('Website Settings','disable_signup')==1
    user=frappe.get_doc('User','info@clubunio.com')
    assert user.enabled and user.user_type=='System User' and 'System Manager' in frappe.get_roles(user.name)
    assert user.get_social_login_userid('keycloak')=='48d137f6-a22c-44f7-b682-2860e1230cdc'
    key=frappe.get_doc('Social Login Key','keycloak');assert key.enable_social_login and key.sign_ups=='Deny'
    assert frappe.conf.mute_emails and frappe.conf.pause_scheduler
    app=Path('/home/frappe/frappe-bench/apps/swiss_accounting_software/swiss_accounting_software')
    catalogs={lang:dict(csv.reader((app/'translations'/f'{lang}.csv').open(encoding='utf-8')))for lang in ['de','en']}
    assert len(catalogs['de'])==109 and catalogs['de'].keys()==catalogs['en'].keys()
    for source in catalogs['de']:
        for lang in ['de','en']:
            target=catalogs[lang][source]
            assert target and all(source.count('{'+str(n)+'}')==target.count('{'+str(n)+'}')for n in range(5))
    pdfs={}
    if render_pdf:
        from chqr import QRBill,Creditor,UltimateDebtor
        from swiss_accounting_software.qr_bill import render_qr_bill_svg,svg_to_pdf
        from pypdf import PdfReader
        bill=QRBill(account='CH4431999123000889012',creditor=Creditor(name='Synthetic Swiss QA',postal_code='3000',city='Bern',country='CH',street='Teststrasse',building_number='1'),debtor=UltimateDebtor(name='Synthetic Customer',postal_code='8000',city='Zürich',country='CH',street='Testweg',building_number='2'),currency='CHF',amount=Decimal('100.00'),reference_type='QRR',reference='210000000003139471430009017',billing_information='//S1/10/CH-QA-20261203/11/261203')
        for lang in ['de','en']:
            frappe.local.lang=lang
            svg=render_qr_bill_svg(bill,lang);pdf=svg_to_pdf(svg)
            reader=PdfReader(io.BytesIO(pdf));assert len(reader.pages)==1
            page=reader.pages[0];assert abs(float(page.mediabox.width)-595.276)<3 and abs(float(page.mediabox.height)-841.89)<3
            text=page.extract_text();assert 'CHF' in text and 'CH-QA-20261203' in text
            assert ('Zahlteil' if lang=='de' else 'Payment part') in text
            pdfs[lang]={'bytes':len(pdf),'pages':1,'a4':True,'local_renderer':True}
    return {'app':'swiss_accounting_software','payment_paths_blocked':3,'document_event_hooks':0,'scheduled_hooks':0,'catalog_keys':109,'languages':['de','en'],'company_count':counts['Company'],'payment_entries':counts['Payment Entry'],'bank_transactions':counts['Bank Transaction'],'sales_invoices':counts['Sales Invoice'],'identity_preserved':True,'qr_pdfs':pdfs}
