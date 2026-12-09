#!/usr/bin/env python3
"""Test Pi owner support on an isolated network/volume and restored database."""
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
import time
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

ROOT=Path(__file__).resolve().parent
IMAGE='clubunio-erp-dev:v16'

def main():
    assert os.geteuid()==0;os.umask(0o077)
    home=Path(__file__).resolve().parent;log=(home/'qa-private.log').open('ab')
    def run(args,data=None,timeout=600):
        p=subprocess.run(args,input=data,capture_output=True,timeout=timeout)
        if p.returncode:log.write(p.stdout+p.stderr);log.flush();raise RuntimeError('Swiss copy command failed: '+args[0])
        return p.stdout
    b=home/'backup';m=json.loads((b/'latest.json').read_text());cipher=(b/m['file']).read_bytes()
    plain=AESGCM((b/'backup.key').read_bytes()).decrypt(cipher[:12],cipher[12:],b'clubunio-erpnext-pi-v1')
    with tarfile.open(fileobj=io.BytesIO(plain),mode='r:gz')as t:
        sql=gzip.decompress(t.extractfile(max((x for x in t.getmembers()if x.name.endswith('.sql.gz')),key=lambda x:(x.mtime,x.name))).read())
        config=json.load(t.extractfile('site/site_config.json'))
    suffix=uuid.uuid4().hex[:12];name='erp_owner_probe_'+suffix;site=name+'.local';network='clubunio-owner-qa-'+suffix;volume=network+'-sites';redis=network+'-redis';container=network+'-app';password=secrets.token_hex(32)
    disposable_db=network+'-db'
    secrets_file=home/(network+'.env')
    secrets_file.write_text('MARIADB_DATABASE='+name+'\nMARIADB_USER='+name+'\nMARIADB_PASSWORD='+password+'\nMARIADB_ROOT_PASSWORD='+secrets.token_hex(32)+'\n');secrets_file.chmod(0o600)
    def db(query,database=None):
        return run(['docker','exec','-i',disposable_db,'sh','-c','MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot --batch --skip-column-names'+(' '+database if database else '')],query,timeout=1800)
    try:
        run(['docker','network','create','--internal',network])
        run(['docker','run','-d','--rm','--name',disposable_db,'--network',network,'--network-alias','qa-db','--env-file',str(secrets_file),'--tmpfs','/var/lib/mysql:rw,size=1073741824','--memory=1536m','mariadb:11.8','--innodb-buffer-pool-size=128M','--skip-log-bin','--innodb-flush-log-at-trx-commit=2'])
        for attempt in range(90):
            ready=subprocess.run(['docker','exec',disposable_db,'sh','-c','MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot --batch --skip-column-names -e "SELECT 1"'],capture_output=True)
            if ready.returncode==0:break
            time.sleep(1)
        else:raise RuntimeError('Disposable database startup failed')
        db(sql,name)
        run(['docker','volume','create',volume])
        redis_image='redis:8.6-alpine'
        run(['docker','run','-d','--rm','--name',redis,'--network',network,'--network-alias','qa-redis','--memory=128m',redis_image,'redis-server','--save','','--appendonly','no'])
        config.update(db_name=name,db_user=name,db_password=password,db_host='qa-db',host_name='https://erp-dev.clubunio.com',mute_emails=True,pause_scheduler=True)
        code="""import json,sys,pathlib,frappe,os
p=json.load(sys.stdin);base=pathlib.Path('/home/frappe/frappe-bench/sites');site=base/p['site'];site.mkdir(mode=0o700)
for name in ['logs','public','private']:(site/name).mkdir()
(site/'site_config.json').write_text(json.dumps(p['config']));(site/'site_config.json').chmod(0o600)
(base/'common_site_config.json').write_text(json.dumps({'db_host':'qa-db','redis_cache':'redis://qa-redis:6379','redis_queue':'redis://qa-redis:6379'}))
(base/'apps.txt').write_text('frappe'+chr(10)+'erpnext'+chr(10)+'erpnextswiss'+chr(10))
os.chdir(str(base));frappe.init(site=p['site'],sites_path=str(base));frappe.connect()
exec(p['test']);proof=acceptance(p);frappe.destroy();print('CLUBUNIO_QA_RESULT='+json.dumps(proof))
"""
        payload=json.dumps({'site':site,'config':config,'configure':(home/'configure.py').read_text(),'copy':json.loads((home/'translations.json').read_text()),'test':(home/'test-native.py').read_text().replace("return {'native_rest_customer_issue_comment':True","return {'baseline_columns':columns,'baseline_hashes':before,'native_rest_customer_issue_comment':True")}).encode()
        output=run(['docker','run','--rm','-i','--name',container,'--network',network,'--memory=1500m','--cpus=1.5','--mount','type=volume,source='+volume+',target=/home/frappe/frappe-bench/sites',IMAGE,'/home/frappe/frappe-bench/env/bin/python','-c',code],payload,1200)
        log.write(output);log.flush()
        proof=json.loads(next(x[len('CLUBUNIO_QA_RESULT='):]for x in output.decode().splitlines()if x.startswith('CLUBUNIO_QA_RESULT=')))
        proof.update(image_id=run(['docker','image','inspect',IMAGE,'--format','{{.Id}}']).decode().strip(),isolated_network=True,least_scope_database=True,disposable_database=True,live_database_not_used=True)
        (home/'copy-proof.json').write_text(json.dumps(proof,indent=2));print(json.dumps({k:v for k,v in proof.items()if not k.startswith('baseline_')}))
    finally:
        for c in [container,redis,disposable_db]:subprocess.run(['docker','rm','-f',c],capture_output=True)
        subprocess.run(['docker','network','rm',network],capture_output=True)
        subprocess.run(['docker','volume','rm',volume],capture_output=True)
        secrets_file.unlink(missing_ok=True)
if __name__=='__main__':main()
