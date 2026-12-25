"""Restore the four Drive dumps into a throwaway PostgreSQL cluster, never a live database."""
import datetime as dt
import fcntl
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import tarfile
import tempfile

BIN = Path('/usr/lib/postgresql/16/bin')
BASE = Path('/root/clubunio-backups')
DBS = ('clubunio_dev','clubunio_stage','clubunio_prod','keycloak')


def require(ok):
    if not ok:
        raise ValueError('Recovery verification failed')


def run(args, data=None):
    r = subprocess.run(args, input=data, capture_output=True, timeout=1200)
    if r.returncode:
        raise RuntimeError('Restore failed in '+Path(args[0]).name)
    return r.stdout


def main():
    require(os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com')
    os.umask(0o077)
    spec=importlib.util.spec_from_file_location('gdrive','/usr/local/sbin/clubunio-gdrive-backup.py')
    drive=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(drive)
    proof=json.loads(drive.STATE.read_bytes())
    stamp=proof['snapshot']
    require(proof['full_remote_sha256_verified'] is True and re.fullmatch(r'[0-9]{8}T[0-9]{6}Z',stamp))
    age=dt.datetime.now(dt.timezone.utc)-dt.datetime.strptime(stamp,'%Y%m%dT%H%M%SZ').replace(tzinfo=dt.timezone.utc)
    require(0 <= age.total_seconds() < 26*3600)
    remote=drive.REMOTE+'/'+stamp+'/'
    manifest=json.loads(drive.rclone('cat',remote+'manifest.json'))
    require(manifest['files']==json.loads((drive.BASE/stamp/'manifest.json').read_bytes())['files'])
    expected={db+'.dump.enc' for db in DBS}|{'postgres-globals.sql.enc','identity-and-private-material.enc'}
    expected.update('ClubUnio'+t+s for t in ('Stage','Prod') for s in ('.recovery.enc','.private-storage.enc'))
    require(set(manifest['files'])==expected)
    counts={}
    archives={}
    with tempfile.TemporaryDirectory(prefix='cu-dr-',dir='/var/lib/postgresql') as tmp:
        shutil.chown(tmp,user='postgres',group='postgres')
        pg=['runuser','-u','postgres','--']
        data=tmp+'/data'
        run(pg+[str(BIN/'initdb'),'-D',data,'--no-sync','--auth-local=peer','--auth-host=reject','--encoding=UTF8','--locale=C.UTF-8'])
        ctl=pg+[str(BIN/'pg_ctl'),'-D',data,'-w']
        run(ctl+['-l',tmp+'/server.log','-o',f"-h '' -p 55439 -k {tmp} -c shared_buffers=32MB -c max_connections=12",'start'])
        try:
            local=['-h',tmp,'-p','55439']
            for name,info in manifest['files'].items():
                encrypted=drive.rclone('cat',remote+name)
                require(len(encrypted)==info['bytes'] and hashlib.sha256(encrypted).hexdigest()==info['sha256'])
                plain=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(BASE/'master.key')],encrypted)
                if name.endswith('.dump.enc'):
                    db=name.split('.')[0]
                    require(plain.startswith(b'PGDMP') and db in DBS)
                    run(pg+[str(BIN/'createdb'),*local,'--template=template0','probe'])
                    run(pg+[str(BIN/'pg_restore'),*local,'--no-owner','--no-acl','--exit-on-error','-d','probe'],plain)
                    counts[db]=int(run(pg+[str(BIN/'psql'),*local,'-XAt','-d','probe','-c',"SELECT count(*) FROM information_schema.tables WHERE table_schema NOT IN ('pg_catalog','information_schema')"]))
                    require(counts[db]>0)
                    run(pg+[str(BIN/'dropdb'),*local,'probe'])
                elif name=='postgres-globals.sql.enc':
                    require(b'CREATE ROLE' in plain)
                else:
                    with tarfile.open(fileobj=io.BytesIO(plain),mode='r:gz') as f:
                        files=[m for m in f if m.isfile()]
                        for m in files:
                            require(len(f.extractfile(m).read())==m.size)
                        archives[name]=len(files)
        finally:
            run(ctl+['-m','fast','stop'])
    require(len(counts)==4 and len(archives)==5)
    result=dict(snapshot=stamp,databases=counts,archives=archives,verified_utc=dt.datetime.now(dt.timezone.utc).isoformat())
    pending=BASE/'drive-dr.pending'
    pending.write_text(json.dumps(result))
    pending.replace(BASE/'drive-dr.json')
    print(json.dumps(result))


if __name__=='__main__':
    with open('/run/lock/clubunio-gdrive-backup.lock','a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        main()
