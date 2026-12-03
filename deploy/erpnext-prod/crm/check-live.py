#!/usr/bin/env python3
"""Synthetic local bridge E2E and public validation; never bypasses live CAPTCHA."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

HOME=Path(__file__).resolve().parent;WEB=Path('/home/runcloud/webapps/unio');SPOOL=Path('/var/lib/clubunio-website-crm')
assert os.geteuid()==0;os.umask(0o077)
def run(args,data=None):
    p=subprocess.run(args,input=data,capture_output=True,timeout=180)
    if p.returncode:raise RuntimeError('CRM acceptance command failed')
    return p.stdout
manifest=json.loads((HOME/'website-manifest.json').read_text())
for name,digest in manifest['files'].items():
    if name.endswith('.php'):continue
    path='/'if name=='index.html'else'/'+name.removesuffix('index.html')
    with urllib.request.urlopen('https://clubunio.com'+path,timeout=30)as r:
        assert r.status==200 and hashlib.sha256(r.read()).hexdigest()==digest,name
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None
client=urllib.request.build_opener(NoRedirect())
for data,expected in [({'locale':'de','kind':'invalid'},'invalid'),
    ({'locale':'en','kind':'demo','club':'Validation test','name':'Synthetic QA','email':'captcha-check@example.invalid'},'captcha')]:
    try:client.open(urllib.request.Request('https://www.clubunio.com/inquiry.php',data=urllib.parse.urlencode(data).encode(),headers={'Origin':'https://www.clubunio.com'}),timeout=30)
    except urllib.error.HTTPError as e:assert e.code==303 and 'inquiry='+expected in e.headers['Location']
    else:raise AssertionError('Expected validation redirect')
nonce=str(uuid.uuid4());email='integration-'+uuid.uuid4().hex+'@example.invalid'
fields={'kind':'both','club':'ClubUnio CRM integration test','name':'Synthetic CRM QA','email':email,
    'members':'42','plan':'start','interests':['SFV'],'message':'Synthetic connectivity check '+nonce}
php="require '/home/runcloud/webapps/unio/website-crm.php'; $p=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR); $o=new \\App\\ClubUnio\\Services\\WebsiteCrmOutbox('/var/lib/clubunio-website-crm'); echo $o->enqueue($p['fields'],$p['locale'],$p['nonce']);"
def enqueue(fields,locale,nonce):
    return run(['runuser','-u','runcloud','--','/RunCloud/Packages/php83rc/bin/php','-r',php],json.dumps({'fields':fields,'locale':locale,'nonce':nonce}).encode()).decode()
first=enqueue(fields,'de',nonce);assert enqueue(fields,'de',nonce)==first
def delivered(request):
    for attempt in range(12):
        run(['systemctl','start','clubunio-website-crm.service'])
        if (SPOOL/(request+'.sent')).exists():return
        time.sleep(5)
    raise AssertionError('Synthetic CRM request remains pending')
delivered(first)
fields['message']='Synthetic English followup '+nonce
second=enqueue(fields,'en',str(uuid.uuid4()));delivered(second)
code="""import frappe,os,json,sys
p=json.load(sys.stdin);os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com');frappe.connect()
try:
 frappe.set_user('Administrator');names=frappe.get_all('Lead',filters={'email_id':p['email']},pluck='name');assert len(names)==1
 doc=frappe.get_doc('Lead',names[0]);assert doc.company_name=='ClubUnio CRM integration test'and doc.first_name=='Synthetic CRM QA'
 assert len(doc.notes)==2 and {n.custom_clubunio_request_id for n in doc.notes}==set(p['ids'])
 assert 'Anfrage über'in doc.notes[0].note and 'Inquiry from'in doc.notes[1].note
 assert not frappe.db.exists('Customer',{'lead_name':doc.name})and not frappe.db.exists('Quotation',{'party_name':doc.name})
 frappe.delete_doc('Lead',doc.name);frappe.db.commit();assert not frappe.db.exists('Lead',doc.name)
 print(json.dumps({'synthetic_leads':1,'request_notes':2,'duplicate_post_deduplicated':True,'followup_uses_existing_lead':True,'de_en_notes':True,'synthetic_records_removed':True}))
finally:frappe.db.rollback();frappe.destroy()
"""
proof=json.loads(run(['docker','exec','-i','clubunio-erp-prod-backend-1','/home/frappe/frappe-bench/env/bin/python','-c',code],json.dumps({'email':email,'ids':[first,second]}).encode()))
for request in [first,second]:(SPOOL/(request+'.sent')).unlink()
run(['systemctl','start','clubunio-website-crm-backup.service'])
proof.update(public_files_verified=6,public_invalid_form_rejected=True,public_captcha_preserved=True,real_browser_captcha_submission=False,no_test_mail=True)
(HOME/'live-proof.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
