#!/usr/bin/env python3
"""Sealed root release command. No human password or MFA credential is read."""
import importlib.util
import json
import os
from pathlib import Path
import secrets
import shlex
import subprocess
import time
import urllib.request
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
ROOT=Path('/opt/clubunio-erpnext-prod')
CLIENT='clubunio-erp-prod'
CALLBACK='https://erp.clubunio.com/api/method/frappe.integrations.oauth2_logins.login_via_keycloak'

def main():
    assert os.geteuid()==0
    os.umask(0o077)
    home=Path(__file__).resolve().parent
    copy_proof=json.loads((home/'copy-proof.json').read_text())
    assert copy_proof['copy_provisioning']=='pass' and copy_proof['idempotent'] and copy_proof['system_manager']
    command=['/usr/bin/python3',str(Path(__file__).resolve())]
    subprocess.run(['/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],'--command-json',json.dumps(command)],check=True,capture_output=True)
    log=(home/'sso-private.log').open('ab')
    def run(args,data=None,env=None):
        p=subprocess.run(args,input=data,capture_output=True,env=env,timeout=600)
        if p.returncode:
            log.write(p.stdout+p.stderr);log.flush();raise RuntimeError('Private SSO command failed: '+Path(args[0]).name)
        return p.stdout
    # Back up both systems before identity configuration.
    run(['/usr/bin/python3',str(ROOT/'backup.py')])
    dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','keycloak'])
    run(['pg_restore','--list'],dump)
    key=Path('/root/clubunio-backups/erpnext-prod/backup.key').read_bytes();nonce=os.urandom(12)
    cipher=AESGCM(key).encrypt(nonce,dump,b'erpnext-sso-keycloak-before-v1')
    assert AESGCM(key).decrypt(nonce,cipher,b'erpnext-sso-keycloak-before-v1')==dump
    (home/'keycloak-before.dump.aesgcm').write_bytes(nonce+cipher)
    admin={'client_id':'clubunio-security-review-erp-'+secrets.token_hex(8),'client_secret':secrets.token_urlsafe(48)}
    (home/'temporary-admin.json').write_text(json.dumps(admin))
    env=os.environ.copy()
    for line in Path('/etc/keycloak/keycloak.env').read_text().splitlines():
        if not line.strip() or line.lstrip().startswith('#'):continue
        k,sep,v=line.partition('=');assert sep and k.replace('_','').isalnum()
        val=shlex.split(v);assert len(val)==1;env[k]=val[0]
    env['KC_ERP_REVIEW_SECRET']=admin['client_secret']
    run(['systemctl','stop','keycloak'])
    try:
        run(['runuser','-u','keycloak','--','/opt/keycloak/bin/kc.sh','bootstrap-admin','service','--optimized',
             '--client-id',admin['client_id'],'--client-secret:env=KC_ERP_REVIEW_SECRET','--no-prompt'],env=env)
    finally:
        env.pop('KC_ERP_REVIEW_SECRET',None);run(['systemctl','start','keycloak'])
    for i in range(60):
        try:
            with urllib.request.urlopen('https://auth.clubunio.com/realms/clubunio/.well-known/openid-configuration',timeout=3)as r:
                if r.status==200:break
        except Exception:pass
        time.sleep(1)
    else:raise RuntimeError('Keycloak did not become ready')
    spec=importlib.util.spec_from_file_location('review',home/'security-keycloak-admin.py');module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    client=module.Client(admin)
    created=None
    try:
        users,_,_=client.api('users?'+module.urlencode({'email':'info@clubunio.com','exact':'true'}))
        assert len(users)==1 and users[0]['enabled'] and users[0]['emailVerified']
        user,_,_=client.api('users/'+users[0]['id'])
        assert user['id']=='48d137f6-a22c-44f7-b682-2860e1230cdc'
        reference=client.find_client('clubunio-platform-prod')
        existing,_,_=client.api('clients?'+module.urlencode({'clientId':CLIENT}));assert not existing
        data={'clientId':CLIENT,'name':'ClubUnio ERPNext','enabled':True,'protocol':'openid-connect','publicClient':False,
              'clientAuthenticatorType':'client-secret','standardFlowEnabled':True,'implicitFlowEnabled':False,
              'directAccessGrantsEnabled':False,'serviceAccountsEnabled':False,'rootUrl':'https://erp.clubunio.com',
              'baseUrl':'https://erp.clubunio.com/login','redirectUris':[CALLBACK],'webOrigins':['https://erp.clubunio.com'],
              'defaultClientScopes':['profile','email','roles','acr','basic'],'attributes':{},
              'authenticationFlowBindingOverrides':reference.get('authenticationFlowBindingOverrides',{})}
        for k in ['acr.loa.map','default.acr.values']:
            if k in (reference.get('attributes')or{}):data['attributes'][k]=reference['attributes'][k]
        client.api('clients','POST',data)
        created=client.find_client(CLIENT)
        secret,_,_=client.api('clients/'+created['id']+'/client-secret')
        payload={'email':'info@clubunio.com','subject':user['id'],'first_name':user.get('firstName'),
                 'last_name':user.get('lastName'),'issuer':'https://auth.clubunio.com/realms/clubunio',
                 'client_id':CLIENT,'client_secret':secret['value']}
        (home/'client-private.json').write_text(json.dumps(payload))
        source=(home/'configure-sso-site.py').read_text()
        bootstrap="import frappe,json,sys,os\np=json.load(sys.stdin)\nos.chdir('/home/frappe/frappe-bench/sites')\nfrappe.init(site='erp.clubunio.com',sites_path='/home/frappe/frappe-bench/sites')\nfrappe.connect()\ntry:\n exec(p['source'])\n print(json.dumps(configure(p['payload'])))\nfinally:\n frappe.destroy()\n"
        result=json.loads(run(['docker','exec','-i','clubunio-erp-prod-backend-1','/home/frappe/frappe-bench/env/bin/python','-c',bootstrap],json.dumps({'source':source,'payload':payload}).encode()))
        check=client.find_client(CLIENT)
        assert check['redirectUris']==[CALLBACK] and not check['directAccessGrantsEnabled'] and not check['serviceAccountsEnabled']
        current,_,_=client.api('users/'+user['id'])
        for field in ['id','username','email','enabled','emailVerified','attributes','requiredActions','federationLink']:
            assert current.get(field)==user.get(field),field
        (home/'configured.json').write_text(json.dumps({**result,'client':CLIENT,'keycloak_user_unchanged':True,'exact_callback':True,'mfa_acr':'clubunio-mobile-mfa'},indent=2))
    finally:
        temporary=client.find_client(admin['client_id'],realm='master')
        client.api('clients/'+temporary['id'],'DELETE',realm='master')
        (home/'temporary-admin-removed.json').write_text(json.dumps({'removed':True}))
        (home/'temporary-admin.json').unlink()
    run(['/usr/bin/python3',str(ROOT/'backup.py')])
    dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','keycloak']);nonce=os.urandom(12)
    cipher=AESGCM(key).encrypt(nonce,dump,b'erpnext-sso-keycloak-after-v1')
    assert AESGCM(key).decrypt(nonce,cipher,b'erpnext-sso-keycloak-after-v1')==dump
    (home/'keycloak-after.dump.aesgcm').write_bytes(nonce+cipher)
    print(json.dumps(result))

if __name__=='__main__':main()
