#!/usr/bin/env python3
"""HTTPS asset/settings acceptance and explicit denial of an empty payment call."""
import http.cookiejar
import json
import os
from pathlib import Path
import urllib.error
import urllib.parse
import urllib.request

assert os.geteuid()==0;os.umask(0o077)
origin='https://erp.clubunio.com';home=Path(__file__).resolve().parent
jar=http.cookiejar.CookieJar();client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
private=json.loads(Path('/opt/clubunio-erpnext-prod/credentials.json').read_text())
with client.open(urllib.request.Request(origin+'/api/method/login',data=urllib.parse.urlencode({'usr':private['user'],'pwd':private['password']}).encode()),timeout=30)as r:
    assert json.load(r)['message']=='Logged In'
for path in ['/assets/swiss_accounting_software/js/sales_invoice.js','/assets/swiss_accounting_software/js/bank_statement_import.js']:
    with client.open(origin+path,timeout=30)as r:assert r.status==200 and len(r.read())>50
query=urllib.parse.urlencode({'fields':json.dumps(['name','si_qr_on_submit']),'limit_page_length':10000})
with client.open(origin+'/api/resource/Swiss%20QR%20Bill%20Settings?'+query,timeout=30)as r:
    settings=json.load(r)['data'];assert all(not s.get('si_qr_on_submit')for s in settings)
url=origin+'/api/method/swiss_accounting_software.camt_erpnext.bank_transaction_auto_match.bank_transaction_auto_match?'+urllib.parse.urlencode({'doc':'{}'})
try:
    client.open(url,timeout=30);raise AssertionError('Payment endpoint unexpectedly accepted')
except urllib.error.HTTPError as e:
    body=json.load(e);assert e.code==403 and body.get('exc_type')=='PermissionError'
    text=json.dumps(body,ensure_ascii=False)
    assert 'Automatic payment processing is disabled for ClubUnio.'in text or 'Zahlungsverarbeitung'in text
installed=json.loads((home/'installed.json').read_text())
for doctype,key in [('Company','company_count'),('Sales Invoice','sales_invoices'),('Payment Entry','payment_entries'),('Bank Transaction','bank_transactions')]:
    expected=installed[key]
    with client.open(origin+'/api/resource/'+urllib.parse.quote(doctype)+'?limit_page_length='+str(expected+1),timeout=30)as r:
        assert len(json.load(r)['data'])==expected
proof={'https':True,'static_assets':2,'settings_accessible':True,'automatic_invoice_attachment':False,'payment_endpoint_status':403,'payment_permission_guard':True,'business_records_created':0}
(home/'http-proof.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
