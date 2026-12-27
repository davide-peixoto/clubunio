"""Daily supplemental ERP/CRM snapshot. No remote deletion or key upload."""
import datetime as dt
import fcntl
import gzip
import hashlib
import io
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import tarfile
import tempfile
import uuid

from cryptography.hazmat.primitives.ciphers.aead import AESGCM

BASE = Path('/root/clubunio-backups')
CONFIG = Path('/root/.config/rclone/clubunio-backup.conf')
REMOTE = 'clubunio-gdrive:ClubUnio-Backups/vps.clubunio.com/erp-crm/'
MAIN = 'erp.clubunio.com'
UTC = dt.timezone.utc
STAMP = '%Y%m%dT%H%M%SZ'
AAD = b'clubunio-erp-site-v1:'
CRM = b'clubunio-website-crm-backup-v1'


def check(value, reason):
    if not value:
        raise ValueError(reason)


def run(*args):
    proc = subprocess.run(args, capture_output=True, timeout=3600)
    if proc.returncode:
        raise RuntimeError('Command failed: ' + args[0])
    return proc.stdout


def drive(*args):
    return run('/usr/bin/rclone', '--config', str(CONFIG), '--retries', '3',
               '--contimeout', '30s', '--timeout', '5m', *args)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def atomic(path, data):
    new = path.with_suffix('.pending')
    new.write_text(json.dumps(data, sort_keys=True))
    new.replace(path)


def today(timestamp, now):
    moment = dt.datetime.strptime(timestamp, STAMP).replace(tzinfo=UTC)
    check(moment.date() == now.date() and moment <= now, 'Stale or future snapshot')
    return moment


def inventory():
    rows = run('docker','ps','-a','--format','{{.Names}} {{.State}}').decode().splitlines()
    found = {}
    for row in rows:
        name, state = row.split()
        if not re.fullmatch(r'clubunio-(?:erp|erpnext)-[a-z0-9-]*prod[a-z0-9-]*-(?:backend|web)-[0-9]+',name):
            continue
        check(state == 'running' and 'stage' not in name, 'Unexpected backend state')
        sites = run('docker','exec',name,'env/bin/python','-c',
                    'import pathlib,json;print(json.dumps([p.parent.name for p in pathlib.Path("sites").glob("*/site_config.json")]))')
        names = json.loads(sites)
        check(names, 'Empty ERP backend')
        for site in names:
            check(re.fullmatch(r'[a-z0-9][a-z0-9.-]{0,251}[a-z0-9]',site)
                  and '..' not in site and site not in found,'Invalid or duplicate site')
            found[site] = name
    check(found.get(MAIN) == 'clubunio-erp-prod-backend-1','Missing main site')
    return found


# Temporary directory is created inside the selected backend and removed on exit.
COLLECT = """
import os,sys,subprocess,tempfile,tarfile
from pathlib import Path
os.umask(0o077)
site=sys.argv[1]
with tempfile.TemporaryDirectory(prefix='cu-offsite-') as d:
    subprocess.run(['bench','--site',site,'backup','--with-files','--backup-path',d],
                   check=True,stdout=subprocess.DEVNULL)
    with tarfile.open(fileobj=sys.stdout.buffer,mode='w|gz') as t:
        for f in Path(d).iterdir():
            if f.is_file() and not f.is_symlink():
                t.add(f,arcname='backup/'+f.name)
        t.add('sites/'+site+'/site_config.json',arcname='site_config.json')
        for f in ['apps.txt','apps.json','common_site_config.json']:
            if Path('sites',f).is_file():
                t.add('sites/'+f,arcname=f)
"""


def inspect_site(data):
    with tarfile.open(fileobj=io.BytesIO(data),mode='r:gz') as t:
        files = [m for m in t if m.isfile() and m.size and m.name.startswith('backup/')]
        check(json.load(t.extractfile('site_config.json')).get('db_name'), 'Missing database identity')
        db = [m for m in files if m.name.endswith('.sql.gz')]
        check(len(db)==1,'Missing or ambiguous database')
        with gzip.open(t.extractfile(db[0])) as sql:
            check(any(b'CREATE TABLE' in line for line in sql),'No schema')
            while sql.read(1048576):
                pass
        for kind in ('-files.tar','-private-files.tar'):
            parts = [m for m in files if m.name.endswith((kind,kind+'.gz'))
                     and (kind!='-files.tar' or '-private-files.tar' not in m.name)]
            check(len(parts)==1,'Missing file archive')
            with tarfile.open(fileobj=t.extractfile(parts[0]),mode='r:*') as part:
                part.getmembers()


def encrypted_site(container, site, key):
    plain = run('docker','exec',container,'env/bin/python','-c',COLLECT,site)
    inspect_site(plain)
    nonce = os.urandom(12)
    aad = AAD + site.encode()
    cipher = AESGCM(key)
    result = nonce + cipher.encrypt(nonce,plain,aad)
    check(cipher.decrypt(nonce,result[12:],aad)==plain,'ERP decryption failed')
    return result


def read_crm(key,now):
    folder = BASE/'website-crm'
    proof = json.loads((folder/'latest.json').read_text())
    name = proof['file']
    check(re.fullmatch(r'[0-9]{8}T[0-9]{6}Z\.aesgcm',name),'Invalid CRM file')
    moment = today(name.split('.')[0],now)
    check((now-moment).total_seconds()<5400,'CRM backup overdue')
    data = (folder/name).read_bytes()
    check(digest(data)==proof['sha256'] and len(data)==proof['bytes'],'CRM hash mismatch')
    plain = AESGCM(key).decrypt(data[:12],data[12:],CRM)
    with tarfile.open(fileobj=io.BytesIO(plain),mode='r:gz') as tar:
        check({'runtime','outbox'} <= set(tar.getnames()),'Incomplete CRM')
    return data


def publish(folder, destination, name, data):
    path = folder/name
    path.write_bytes(data)
    drive('copyto',str(path),destination+name,'--immutable')
    readback = drive('cat',destination+name)
    check(len(data)==len(readback) and digest(data)==digest(readback),'Drive readback failed')
    return {'bytes':len(data),'sha256':digest(data)}


def snapshot(now):
    key = (BASE/'erpnext-prod/backup.key').read_bytes()
    check(len(key)==32,'Missing recovery key')
    state = BASE/'erp-crm-drive.json'
    prior = json.loads(state.read_text()) if state.exists() else {'sites':[]}
    sites = inventory()
    missing = set(prior['sites'])-set(sites)
    folder_id = now.strftime(STAMP)+'-'+uuid.uuid4().hex
    destination = REMOTE+folder_id+'/'
    entries = {}
    errors = []
    with tempfile.TemporaryDirectory(dir=BASE) as tmp:
        for site,container in sorted(sites.items()):
            try:
                name = digest(site.encode())+'.aesgcm'
                entries[name] = publish(Path(tmp),destination,name,encrypted_site(container,site,key))
            except Exception:
                errors.append(digest(site.encode())[:12])
        try:
            entries['crm.aesgcm'] = publish(Path(tmp),destination,'crm.aesgcm',read_crm(key,dt.datetime.now(UTC)))
        except Exception:
            errors.append('crm')
        check(not errors and not missing and inventory()==sites,'Incomplete set '+str(errors)+' missing='+str(len(missing)))
        # Recover the mapping even if the VPS and its local state have been lost.
        nonce = os.urandom(12)
        mapping = json.dumps(sites,sort_keys=True).encode()
        index = nonce + AESGCM(key).encrypt(nonce,mapping,b'clubunio-erp-index-v1')
        entries['index.aesgcm'] = publish(Path(tmp),destination,'index.aesgcm',index)
        manifest = {'snapshot':folder_id,'files':entries,'sites':len(sites)}
        publish(Path(tmp),destination,'manifest.json',json.dumps(manifest,sort_keys=True).encode())
    atomic(state,dict(manifest,sites=sorted(sites),verified=True))
    print(json.dumps({'verified':True,'sites':len(sites),'files':len(entries)}))


def main():
    check(os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com','Wrong host')
    os.umask(0o077)
    for path in [CONFIG,BASE/'erpnext-prod/backup.key']:
        check(path.is_file() and not path.is_symlink() and path.stat().st_uid==0
              and not path.stat().st_mode & 0o077,'Unsafe private configuration')
    with open('/run/lock/clubunio-gdrive-backup.lock','a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        snapshot(dt.datetime.now(UTC))


if __name__=='__main__':
    main()
