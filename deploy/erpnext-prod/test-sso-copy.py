#!/usr/bin/env python3
"""Provision only a new temporary site restored from encrypted ERP backup."""
import gzip
import io
import json
import os
from pathlib import Path
import subprocess
import tarfile
import uuid
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

def main():
    assert os.geteuid()==0;os.umask(0o077)
    root=Path('/opt/clubunio-erpnext-prod');home=Path(__file__).resolve().parent
    command=json.loads((root/'compose-command.json').read_text())
    b=Path('/root/clubunio-backups/erpnext-prod');meta=json.loads((b/'latest.json').read_text());cipher=(b/meta['file']).read_bytes()
    plain=AESGCM((b/'backup.key').read_bytes()).decrypt(cipher[:12],cipher[12:],b'clubunio-erpnext-prod-v1')
    with tarfile.open(fileobj=io.BytesIO(plain),mode='r:gz')as tar:
        dump=gzip.decompress(tar.extractfile(max((m for m in tar.getmembers()if m.name.endswith('.sql.gz')),key=lambda m:(m.mtime,m.name))).read())
        config=json.load(tar.extractfile('site/site_config.json'))
    name='erp_sso_probe_'+uuid.uuid4().hex[:12];site=name+'.local'
    def db(sql,database=None):
        p=subprocess.run(command+['exec','-T','db','sh','-c','MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mariadb -uroot --batch --skip-column-names'+(' '+database if database else '')],cwd=root,input=sql,capture_output=True,timeout=300)
        if p.returncode:raise RuntimeError('Copy database operation failed')
        return p.stdout
    db(('CREATE DATABASE `'+name+'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;').encode())
    try:
        db(dump,name)
        data=json.loads(subprocess.check_output(['docker','inspect','clubunio-erp-prod-db-1']))[0]
        secret=next(x.split('=',1)[1]for x in data['Config']['Env']if x.startswith('MYSQL_ROOT_PASSWORD='))
        config.update(db_name=name,db_user='root',db_password=secret,host_name='https://erp.clubunio.com')
        payload={'email':'info@clubunio.com','subject':'48d137f6-a22c-44f7-b682-2860e1230cdc','issuer':'https://auth.clubunio.com/realms/clubunio','client_id':'clubunio-erp-prod','client_secret':'synthetic-private-copy-secret'}
        code="""import json,sys,pathlib,shutil,frappe,os
p=json.load(sys.stdin);base=pathlib.Path('/home/frappe/frappe-bench/sites');site=base/p['site'];assert not site.exists();site.mkdir();(site/'logs').mkdir();(site/'private').mkdir();(site/'site_config.json').write_text(json.dumps(p['config']))
try:
 os.chdir(str(base));frappe.init(site=p['site'],sites_path=str(base));frappe.connect();exec(p['source'])
 first=configure(p['payload']);second=configure(p['payload']);assert first==second
 user=frappe.get_doc('User','info@clubunio.com');assert len([x for x in user.social_logins if x.provider=='keycloak'])==1
 assert frappe.get_doc('Social Login Key','keycloak').sign_ups=='Deny'
 from frappe.utils.oauth import get_oauth2_authorize_url
 from urllib.parse import urlparse,parse_qs
 url=get_oauth2_authorize_url('keycloak','/app');q=parse_qs(urlparse(url).query)
 assert q['client_id']==['clubunio-erp-prod'] and q['acr_values']==['clubunio-mobile-mfa']
 assert q['redirect_uri']==['https://erp.clubunio.com/api/method/frappe.integrations.oauth2_logins.login_via_keycloak']
 for field,value in [('email','other@example.test'),('subject','wrong-subject')]:
  bad=dict(p['payload']);bad[field]=value
  try:configure(bad);raise RuntimeError('Invalid identity accepted')
  except AssertionError:pass
 print(json.dumps({'copy_provisioning':'pass','idempotent':True,'subject_and_email_guards':True,'oauth_url':'pass',**second}))
finally:
 frappe.destroy();assert site.resolve().parent==base.resolve() and site.name.startswith('erp_sso_probe_');shutil.rmtree(site)
"""
        p=subprocess.run(['docker','exec','-i','clubunio-erp-prod-backend-1','/home/frappe/frappe-bench/env/bin/python','-c',code],input=json.dumps({'site':site,'config':config,'payload':payload,'source':(home/'configure-sso-site.py').read_text()}).encode(),capture_output=True,timeout=180)
        if p.returncode:
            (home/'copy-private.log').write_bytes(p.stdout+p.stderr);raise RuntimeError('Copy provisioning failed; private log retained')
        proof=json.loads(p.stdout);(home/'copy-proof.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
    finally:db(('DROP DATABASE `'+name+'`;').encode())
if __name__=='__main__':main()
