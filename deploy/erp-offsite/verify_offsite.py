"""Read back the last complete set and verify every encrypted component without extracting files."""
import json
import os
import fcntl
import re
import datetime as dt
import io
import tarfile
import erp_offsite as e


def verify(state, key, now):
    sid = state['snapshot']
    e.check(re.fullmatch(r'[0-9]{8}T[0-9]{6}Z-[0-9a-f]{32}',sid),'Unknown snapshot format')
    age = now-dt.datetime.strptime(sid[:16],e.STAMP).replace(tzinfo=e.UTC)
    e.check(0 <= age.total_seconds() < 26*3600,'Offsite snapshot overdue')
    root = e.REMOTE+sid+'/'
    manifest = json.loads(e.drive('cat',root+'manifest.json'))
    e.check(manifest['snapshot']==sid and state['files']==manifest['files'],'Wrong manifest')

    def fetch(name, aad):
        data = e.drive('cat',root+name)
        info = manifest['files'][name]
        e.check(e.digest(data)==info['sha256'] and len(data)==info['bytes'],'Readback mismatch')
        return e.AESGCM(key).decrypt(data[:12],data[12:],aad)

    sites = json.loads(fetch('index.aesgcm',b'clubunio-erp-index-v1'))
    e.check(sorted(sites)==state['sites'] and sites==e.inventory() and len(sites)==manifest['sites'],'Inventory changed')
    with tarfile.open(fileobj=io.BytesIO(fetch('crm.aesgcm',e.CRM)),mode='r:gz') as tar:
        e.check({'runtime','outbox'} <= set(tar.getnames()),'Incomplete CRM')
    for site in sites:
        e.inspect_site(fetch(e.digest(site.encode())+'.aesgcm',e.AAD+site.encode()))
    print(json.dumps({'sites_verified':len(sites),'crm_verified':True}))


if __name__=='__main__':
    e.check(os.geteuid()==0 and e.socket.getfqdn()=='vps.clubunio.com','Wrong host')
    with open('/run/lock/clubunio-gdrive-backup.lock','a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        verify(json.loads((e.BASE/'erp-crm-drive.json').read_text()),
               (e.BASE/'erpnext-prod/backup.key').read_bytes(),dt.datetime.now(e.UTC))
