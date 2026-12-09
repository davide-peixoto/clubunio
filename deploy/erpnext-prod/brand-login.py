#!/usr/bin/env python3
"""Change the visible provider label while preserving the keycloak identity."""
import json
import os
from pathlib import Path
import subprocess
import sys
import urllib.parse
import urllib.request
from html.parser import HTMLParser

GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'

def native(apply=False):
    code="""import frappe,os,json,sys
os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com');frappe.connect()
try:
 before=frappe.db.get_value('Social Login Key','keycloak','*',as_dict=True)
 assert before and before.social_login_provider=='Keycloak' and before.provider_name in ['Keycloak','ClubUnio']
 assert before.enable_social_login and before.sign_ups=='Deny' and before.user_id_property=='sub'
 assert before.client_id=='clubunio-erp-prod' and before.redirect_url.endswith('login_via_keycloak')
 auth=frappe.db.sql('SELECT * FROM `__Auth` WHERE doctype=%s AND name=%s',('Social Login Key','keycloak'),as_dict=True)
 labels={lang:frappe._('Login with {0}',lang=lang).format('ClubUnio')for lang in ['de','en']}
 assert labels=={'de':'Anmelden mit ClubUnio','en':'Login with ClubUnio'},labels
 if sys.argv[1]=='apply':
  frappe.db.set_value('Social Login Key','keycloak','provider_name','ClubUnio',update_modified=False)
  after=frappe.db.get_value('Social Login Key','keycloak','*',as_dict=True)
  assert after.provider_name=='ClubUnio'
  assert {k:v for k,v in before.items()if k!='provider_name'}=={k:v for k,v in after.items()if k!='provider_name'}
  assert auth==frappe.db.sql('SELECT * FROM `__Auth` WHERE doctype=%s AND name=%s',('Social Login Key','keycloak'),as_dict=True)
  frappe.db.commit();frappe.clear_document_cache('Social Login Key','keycloak');frappe.clear_cache()
 print(json.dumps({'provider_id':'keycloak','labels':labels,'security_fields_and_credentials_unchanged':True,'applied':sys.argv[1]=='apply'}))
finally:frappe.db.rollback();frappe.destroy()
"""
    p=subprocess.run(['docker','exec','clubunio-erp-prod-backend-1','/home/frappe/frappe-bench/env/bin/python','-c',code,
        'apply'if apply else'check'],capture_output=True,timeout=60)
    if p.returncode:raise RuntimeError('Native login label validation failed')
    return json.loads(p.stdout)

class Links(HTMLParser):
    def __init__(self):super().__init__();self.active=None;self.links=[]
    def handle_starttag(self,tag,attrs):
        if tag=='a':self.active=[dict(attrs).get('href',''),'']
    def handle_data(self,data):
        if self.active is not None:self.active[1]+=data
    def handle_endtag(self,tag):
        if tag=='a'and self.active is not None:self.links.append(self.active);self.active=None

def check_http():
    result={}
    for lang,expected in [('de','Anmelden mit ClubUnio'),('en','Login with ClubUnio')]:
        with urllib.request.urlopen('https://erp.clubunio.com/login?_lang='+lang,timeout=30)as r:
            assert r.status==200;parser=Links();parser.feed(r.read().decode())
        links=[(url,' '.join(label.split()))for url,label in parser.links if url.startswith('https://auth.clubunio.com/realms/clubunio/protocol/openid-connect/auth?')]
        assert links and all(label==expected for url,label in links),lang
        for url,label in links:
            q=urllib.parse.parse_qs(urllib.parse.urlparse(url).query)
            assert q['client_id']==['clubunio-erp-prod'] and q['acr_values']==['clubunio-mobile-mfa']
            assert q['redirect_uri']==['https://erp.clubunio.com/api/method/frappe.integrations.oauth2_logins.login_via_keycloak']
        result[lang]=expected
    return result

def main():
    assert os.geteuid()==0;os.umask(0o077);home=Path(__file__).resolve().parent
    if sys.argv[1:]==['--check']:print(json.dumps(native()));return
    assert not sys.argv[1:]
    subprocess.run(['/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve())])],check=True,capture_output=True)
    result=native(apply=True);result['https_labels']=check_http()
    (home/'label-proof.json').write_text(json.dumps(result,ensure_ascii=False,indent=2));print(json.dumps(result))

if __name__=='__main__':main()
