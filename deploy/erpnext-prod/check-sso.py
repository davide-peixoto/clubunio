#!/usr/bin/env python3
"""Read-only ERP authorization checks using the protected technical fallback."""
import http.cookiejar
import json
import os
from pathlib import Path
import urllib.parse
import urllib.request
import html.parser

class Links(html.parser.HTMLParser):
    def __init__(self):super().__init__();self.links=[]
    def handle_starttag(self,tag,attrs):
        if tag=='a':self.links.append(dict(attrs).get('href',''))

def main():
    assert os.geteuid()==0;os.umask(0o077)
    root=Path('/opt/clubunio-erpnext-prod');origin='https://erp.clubunio.com'
    with urllib.request.urlopen(origin+'/login',timeout=30)as r:html=r.read().decode()
    parser=Links();parser.feed(html)
    candidates=[x for x in parser.links if x.startswith('https://auth.clubunio.com/realms/clubunio/protocol/openid-connect/auth?')]
    assert candidates
    q=urllib.parse.parse_qs(urllib.parse.urlparse(candidates[0]).query)
    assert q['client_id']==['clubunio-erp-prod'] and q['acr_values']==['clubunio-mobile-mfa']
    assert q['redirect_uri']==['https://erp.clubunio.com/api/method/frappe.integrations.oauth2_logins.login_via_keycloak']
    private=json.loads((root/'credentials.json').read_text());jar=http.cookiejar.CookieJar();opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
    with opener.open(urllib.request.Request(origin+'/api/method/login',data=urllib.parse.urlencode({'usr':private['user'],'pwd':private['password']}).encode()),timeout=30)as r:assert json.load(r)['message']=='Logged In'
    with opener.open(origin+'/api/resource/User/info%40clubunio.com',timeout=30)as r:user=json.load(r)['data']
    roles={x['role']for x in user['roles']}
    assert user['enabled']==1 and user['user_type']=='System User' and 'System Manager' in roles and 'Sales Manager' in roles
    assert any(x['provider']=='keycloak' and x['userid']=='48d137f6-a22c-44f7-b682-2860e1230cdc'for x in user['social_logins'])
    with opener.open(origin+'/api/resource/Social%20Login%20Key/keycloak',timeout=30)as r:provider=json.load(r)['data']
    assert provider['enable_social_login']==1 and provider['sign_ups']=='Deny' and provider['user_id_property']=='sub'
    with opener.open(origin+'/api/resource/Company?limit_page_length=1',timeout=30)as r:company_present=bool(json.load(r)['data'])
    proof={'login_button':'pass','oauth_client_and_callback':'pass','mfa_acr':'clubunio-mobile-mfa','named_user':'info@clubunio.com','system_manager':True,'sales_manager':True,'stored_roles':len(roles),'subject_linked':True,'social_signup_denied':True,'technical_recovery_login':'pass','company_present':company_present,'human_sso_browser':'pending'}
    (root/'sso-check.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
if __name__=='__main__':main()
