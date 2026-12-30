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

def current_credentials():
    # Keep the deployed values on the owner host. Never pass them as CLI arguments.
    env = Path('/home/runcloud/webapps/ClubUnioProd/.env')
    values = {}
    for line in env.read_text().splitlines():
        key, sep, val = line.partition('=')
        if sep and key in ('CLUBUNIO_OWNER_ERPNEXT_API_KEY', 'CLUBUNIO_OWNER_ERPNEXT_API_SECRET'):
            field = key.removeprefix('CLUBUNIO_OWNER_ERPNEXT_').lower()
            if field in values:
                raise ValueError("Duplicate owner credential")
            val = val.strip()
            if len(val) >= 2 and val[0] in ("'", '"') and val[-1] == val[0]:
                val = val[1:-1]
            values[field] = val
    return values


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
    suffix=uuid.uuid4().hex[:12];name='erp_owner_probe_'+suffix;site=name+'.local';network='clubunio-owner-qa-'+suffix;volume=network+'-sites';redis=network+'-redis';container=network+'-app';password=secrets.token_hex(32)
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
        code="""import json,sys,pathlib,frappe,os
p=json.load(sys.stdin);base=pathlib.Path('/home/frappe/frappe-bench/sites');site=base/p['site'];site.mkdir(mode=0o700)
for name in ['logs','public','private']:(site/name).mkdir()
(site/'site_config.json').write_text(json.dumps(p['config']));(site/'site_config.json').chmod(0o600)
(base/'common_site_config.json').write_text(json.dumps({'db_host':'qa-db','redis_cache':'redis://qa-redis:6379','redis_queue':'redis://qa-redis:6379'}))
(base/'apps.txt').write_text('frappe'+chr(10)+'erpnext'+chr(10)+'swiss_accounting_software'+chr(10))
os.chdir(str(base));frappe.init(site=p['site'],sites_path=str(base));frappe.connect()
exec(p['test']);proof=acceptance(p);frappe.destroy();print('CLUBUNIO_QA_RESULT='+json.dumps(proof))
"""
        payload=json.dumps({'site':site,'config':config,'configure':(home/'configure.py').read_text(),'copy':json.loads((home/'translations.json').read_text()),'supplied':current_credentials(),'test':(home/'test-native.py').read_text()}).encode()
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
