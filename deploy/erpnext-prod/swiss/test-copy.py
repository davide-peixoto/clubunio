#!/usr/bin/env python3
"""Install Swiss app on an isolated network/volume and a least-scope restored DB."""
import gzip
import hashlib
import io
import json
import os
from pathlib import Path
import secrets
import subprocess
import tarfile
import uuid
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

ROOT=Path('/opt/clubunio-erpnext-prod')
IMAGE='clubunio-local/frappe-swiss:16.69.1-301226'

def main():
    assert os.geteuid()==0;os.umask(0o077)
    home=Path(__file__).resolve().parent;log=(home/'qa-private.log').open('ab')
    def run(args,data=None,timeout=600):
        p=subprocess.run(args,input=data,capture_output=True,timeout=timeout)
        if p.returncode:log.write(p.stdout+p.stderr);log.flush();raise RuntimeError('Swiss copy command failed: '+args[0])
        return p.stdout
    b=Path('/root/clubunio-backups/erpnext-prod');m=json.loads((b/'latest.json').read_text());cipher=(b/m['file']).read_bytes()
    plain=AESGCM((b/'backup.key').read_bytes()).decrypt(cipher[:12],cipher[12:],b'clubunio-erpnext-prod-v1')
    with tarfile.open(fileobj=io.BytesIO(plain),mode='r:gz')as t:
        sql=gzip.decompress(t.extractfile(max((x for x in t.getmembers()if x.name.endswith('.sql.gz')),key=lambda x:(x.mtime,x.name))).read())
        config=json.load(t.extractfile('site/site_config.json'))
    suffix=uuid.uuid4().hex[:12];name='erp_ch_probe_'+suffix;site=name+'.local';network='clubunio-ch-qa-'+suffix;volume=network+'-sites';redis=network+'-redis';container=network+'-app';password=secrets.token_hex(32)
    compose=json.loads((ROOT/'compose-command.json').read_text())
    def db(query,database=None):
        return run(compose+['exec','-T','db','sh','-c','MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mariadb -uroot --batch --skip-column-names'+(' '+database if database else '')],query)
    db(('CREATE DATABASE `'+name+'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER \''+name+'\'@\'%\' IDENTIFIED BY \''+password+'\'; GRANT ALL ON `'+name+'`.* TO \''+name+'\'@\'%\';').encode())
    try:
        db(sql,name)
        run(['docker','network','create','--internal',network]);run(['docker','network','connect','--alias','qa-db',network,'clubunio-erp-prod-db-1'])
        run(['docker','volume','create',volume])
        redis_image=json.loads((ROOT/'images.lock.json').read_text())['services']['redis-cache']['image']
        run(['docker','run','-d','--rm','--name',redis,'--network',network,'--network-alias','qa-redis','--memory=128m',redis_image,'redis-server','--save','','--appendonly','no'])
        config.update(db_name=name,db_user=name,db_password=password,db_host='qa-db',host_name='https://erp.clubunio.com',mute_emails=True,pause_scheduler=True)
        code="""import json,sys,pathlib,subprocess,frappe,os,hashlib
p=json.load(sys.stdin);base=pathlib.Path('/home/frappe/frappe-bench/sites');site=base/p['site'];site.mkdir(mode=0o700)
for name in ['logs','public','private']:(site/name).mkdir()
(site/'site_config.json').write_text(json.dumps(p['config']));(site/'site_config.json').chmod(0o600)
(base/'common_site_config.json').write_text(json.dumps({'db_host':'qa-db','redis_cache':'redis://qa-redis:6379','redis_queue':'redis://qa-redis:6379','redis_socketio':'redis://qa-redis:6379'}))
(base/'apps.txt').write_text('frappe\\nerpnext\\nswiss_accounting_software\\n')
os.chdir(str(base));frappe.init(site=p['site'],sites_path=str(base));frappe.connect()
def facts():
 out={}
 for table in ['User','Has Role','User Social Login','Social Login Key','__Auth','Company','Account','Cost Center','Fiscal Year','Address','Contact','Dynamic Link','Bank','Bank Account','Customer','Supplier','Lead','Opportunity','Quotation','Sales Invoice','Sales Invoice Item','Payment Entry','Payment Entry Reference','Bank Transaction','GL Entry','Journal Entry','Journal Entry Account']:
  sql_table=table if table=='__Auth'else'tab'+table
  data=frappe.db.sql('SELECT * FROM `'+sql_table+'`',as_dict=True)
  if table=='Has Role':
   for row in data:
    for field in ['name','creation','modified']:row.pop(field,None)
  rows=sorted([json.dumps(dict(r),sort_keys=True,default=str)for r in data])
  out[table]=rows
 return out
before=facts();frappe.destroy();os.chdir('/home/frappe/frappe-bench')
installed=subprocess.run(['bench','--site',p['site'],'install-app','swiss_accounting_software'],capture_output=True)
if installed.returncode:sys.stderr.buffer.write(installed.stdout+installed.stderr);raise RuntimeError('Swiss installation failed')
migrated=subprocess.run(['bench','--site',p['site'],'migrate'],capture_output=True)
if migrated.returncode:sys.stderr.buffer.write(migrated.stdout+migrated.stderr);raise RuntimeError('Repeat migration failed')
os.chdir(str(base));frappe.init(site=p['site'],sites_path=str(base));frappe.connect();frappe.set_user('Administrator')
after=facts()
if after!=before:
 for table in before:
  if before[table]!=after[table]:
   def key(x):return x.get('name')or str((x.get('parent'),x.get('parenttype'),x.get('parentfield'),x.get('role')))
   old={key(json.loads(x)):json.loads(x)for x in before[table]};new={key(json.loads(x)):json.loads(x)for x in after[table]}
   print('CHANGED_TABLE',table,'ADDED',len(new.keys()-old.keys()),'REMOVED',len(old.keys()-new.keys()),'FIELDS',sorted({k for n in old.keys()&new.keys()for k in old[n]if old[n][k]!=new[n].get(k)}),flush=True)
 raise AssertionError('Existing identity or business records changed')
exec(p['validation']);proof=validate(render_pdf=True)
frappe.destroy();os.chdir('/home/frappe/frappe-bench')
import tempfile,shutil
testdir=pathlib.Path(tempfile.mkdtemp());shutil.copytree('apps/swiss_accounting_software/tests',testdir/'tests')
(testdir/'swiss_accounting_software').symlink_to('/home/frappe/frappe-bench/apps/swiss_accounting_software/swiss_accounting_software',target_is_directory=True)
testfile=testdir/'tests/test_bank_statement_import_security.py';testsource=testfile.read_text();assert testsource.count('frappe.PermissionError = StubPermissionError')==1
testfile.write_text(testsource.replace('frappe.PermissionError = StubPermissionError','frappe.PermissionError = StubPermissionError'+chr(10)+'        frappe._ = lambda text: text'))
tests=subprocess.run(['/home/frappe/frappe-bench/env/bin/python','-m','unittest','discover','-s',str(testdir/'tests'),'-v'],capture_output=True)
if tests.returncode:sys.stderr.buffer.write(tests.stdout+tests.stderr);raise RuntimeError('Upstream regression tests failed')
print('CLUBUNIO_QA_RESULT='+json.dumps({'native_install':'pass','repeat_migration':'pass','test_mock_translation_support':True,'identities_and_business_rows_unchanged':True,'upstream_tests':tests.stderr.decode().splitlines()[-3:],**proof}))
"""
        payload=json.dumps({'site':site,'config':config,'validation':(home/'validate.py').read_text()}).encode()
        output=run(['docker','run','--rm','-i','--name',container,'--network',network,'--memory=1500m','--cpus=1.5','--mount','type=volume,source='+volume+',target=/home/frappe/frappe-bench/sites',IMAGE,'/home/frappe/frappe-bench/env/bin/python','-c',code],payload,1200)
        log.write(output);log.flush()
        proof=json.loads(next(x[len('CLUBUNIO_QA_RESULT='):]for x in output.decode().splitlines()if x.startswith('CLUBUNIO_QA_RESULT=')))
        proof.update(image_id=run(['docker','image','inspect',IMAGE,'--format','{{.Id}}']).decode().strip(),isolated_network=True,least_scope_database=True)
        (home/'copy-proof.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
    finally:
        for c in [container,redis]:subprocess.run(['docker','rm','-f',c],capture_output=True)
        subprocess.run(['docker','network','disconnect',network,'clubunio-erp-prod-db-1'],capture_output=True)
        subprocess.run(['docker','network','rm',network],capture_output=True)
        subprocess.run(['docker','volume','rm',volume],capture_output=True)
        db(('DROP DATABASE `'+name+'`; DROP USER \''+name+'\'@\'%\';').encode())
if __name__=='__main__':main()
