#!/usr/bin/env python3
"""Encrypted durable outbox -> local ERPNext CRM, without web-facing ERP credentials."""
import fcntl
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import time
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

HOME=Path(__file__).resolve().parent
SPOOL=Path('/var/lib/clubunio-website-crm')
BOOT="""import frappe,os,sys,json
p=json.load(sys.stdin);os.chdir('/home/frappe/frappe-bench/sites');frappe.init(site='erp.clubunio.com');frappe.connect()
try:
 exec(p['source']);print('CRM_RESULT='+json.dumps(ingest(p['data'],p['copy'])))
finally:frappe.db.rollback();frappe.destroy()
"""

def deliver(data):
    payload={'data':data,'source':(HOME/'intake.py').read_text(),'copy':json.loads((HOME/'copy.json').read_text())}
    p=subprocess.run(['docker','exec','-i','clubunio-erp-prod-backend-1','/home/frappe/frappe-bench/env/bin/python','-c',BOOT],
        input=json.dumps(payload).encode(),capture_output=True,timeout=45)
    if p.returncode:raise RuntimeError('ERP delivery failed')
    return json.loads(next(x.split('=',1)[1]for x in p.stdout.decode().splitlines()if x.startswith('CRM_RESULT=')))

def main():
    assert os.geteuid()==0;os.umask(0o077)
    lock=(HOME/'.worker-lock').open('a')
    try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    except BlockingIOError:return
    if not (SPOOL/'enabled').exists():return
    key=(SPOOL/'key').read_bytes();delivered=failed=0
    for file in sorted(SPOOL.glob('*.pending'))[:50]:
        if not re.fullmatch(r'[a-f0-9]{64}\.pending',file.name)or file.is_symlink():continue
        meta=HOME/('retry-'+file.stem+'.json');state=json.loads(meta.read_text())if meta.exists()else{}
        if state.get('next',0)>time.time():continue
        try:
            fd=os.open(file,os.O_RDONLY|os.O_NOFOLLOW)
            with os.fdopen(fd,'rb')as stream:
                info=os.fstat(stream.fileno());assert stat.S_ISREG(info.st_mode)and info.st_size<=30000
                raw=stream.read(30001)
            data=json.loads(AESGCM(key).decrypt(raw[:12],raw[12:],b'clubunio-website-crm-v1'))
            assert data['request_id']==file.stem
            result=deliver(data)
            # Receipt first: a crash before unlink remains safe via CRM Note's unique request ID.
            receipt=file.with_suffix('.sent');temporary=SPOOL/(os.urandom(16).hex()+'.receipt-tmp')
            with temporary.open('x')as f:f.write(json.dumps({'lead':result['lead'],'delivered_at':int(time.time())}))
            temporary.replace(receipt)
            file.unlink();meta.unlink(missing_ok=True);delivered+=1
        except Exception:
            attempt=state.get('attempt',0)+1
            meta.write_text(json.dumps({'attempt':attempt,'next':int(time.time())+min(3600,60*2**min(attempt-1,6))}))
            failed+=1
    for file in SPOOL.glob('*.sent'):
        if not file.is_symlink()and file.stat().st_mtime<time.time()-30*86400:file.unlink()
    pending=list(SPOOL.glob('*.pending'))
    health={'delivered':delivered,'failed':failed,'pending':len(pending),
        'oldest_pending_seconds':int(time.time()-min(f.stat().st_mtime for f in pending))if pending else 0}
    (HOME/'health.json').write_text(json.dumps(health));print(json.dumps(health))

if __name__=='__main__':main()
