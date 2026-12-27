"""Weekly isolated restore of each verified ERP site on the backup host."""
import erp_offsite as e
import verify_offsite
import backup_health
import re
import json,io,tarfile,gzip,os,subprocess,time,uuid,fcntl
import datetime as dt


def probe(site, state):
    name=e.digest(site.encode())+'.aesgcm'
    data=e.drive('cat',e.REMOTE+state['snapshot']+'/'+name)
    assert e.digest(data)==state['files'][name]['sha256']
    plain=e.AESGCM((e.BASE/'erpnext-prod/backup.key').read_bytes()).decrypt(data[:12],data[12:],e.AAD+site.encode())
    e.inspect_site(plain)
    with tarfile.open(fileobj=io.BytesIO(plain),mode='r:gz') as t:
     sql,=[m for m in t if m.name.endswith('.sql.gz')]
     dump=gzip.decompress(t.extractfile(sql).read())
     for f in t:
      if f.name.startswith('backup/') and f.name.endswith(('.tar','.tar.gz')):
       with tarfile.open(fileobj=t.extractfile(f),mode='r:*') as archive:
        files=[x for x in archive if x.isfile()]
        for x in files:assert len(archive.extractfile(x).read())==x.size
        print('file archive verified',len(files))
    image=e.run('docker','inspect','--format','{{.Image}}','clubunio-erp-prod-db-1').decode().strip()
    assert image=='sha256:f9c8e1499321d4fef75cd16828bfa6e64a108710ab50c27a27e27812f22afc24'
    name='cu-erp-restore-'+uuid.uuid4().hex
    env=dict(os.environ,MARIADB_ROOT_PASSWORD=os.urandom(32).hex())
    cid=subprocess.check_output(['docker','run','--name',name,'-d','--network','none','--memory=1g','--memory-swap=1g','--cpus=1','--tmpfs','/var/lib/mysql:size=600m','-e','MARIADB_ROOT_PASSWORD','-e','MARIADB_DATABASE=qa',image,'--bind-address=127.0.0.1','--event-scheduler=OFF'],env=env).decode().strip()
    def query(content,tool='mariadb -N'):
     return subprocess.run(['docker','exec','-i',cid,'sh','-c','MYSQL_PWD="$MARIADB_ROOT_PASSWORD" '+tool+' -h127.0.0.1 qa'],input=content,capture_output=True,timeout=120)
    try:
     for _ in range(60):
      if not query(b'SELECT 1;').returncode:break
      time.sleep(1)
     else:raise RuntimeError('Database startup failed')
     assert query(dump).returncode==0,'Import failed'
     r=query(b"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='qa';SELECT count(*) FROM `tabCompany`;SELECT count(*) FROM `tabGL Entry`;")
     assert not r.returncode and int(r.stdout.splitlines()[0])>500
     count=int(r.stdout.splitlines()[0])
     r=query(b'','mariadb-check')
     assert not r.returncode
     assert r.stdout.count(b'OK')>500
     return count
    finally:
     e.run('docker','rm','-fv',cid)
     print('isolated instance removed')


if __name__=='__main__':
    e.check(__debug__ and os.geteuid()==0 and e.socket.getfqdn()=='vps.clubunio.com','Wrong host')
    os.umask(0o077)
    with open('/run/lock/clubunio-gdrive-backup.lock','a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX)
        state=json.loads((e.BASE/'erp-crm-drive.json').read_bytes())
        verify_offsite.verify(state,(e.BASE/'erpnext-prod/backup.key').read_bytes(),dt.datetime.now(e.UTC))
        counts=[probe(site,state) for site in state['sites']]
        result=dict(snapshot=state['snapshot'],objects=counts,verified_utc=dt.datetime.now(e.UTC).isoformat())
        e.atomic(e.BASE/'erp-dr.json',result)
        review={}
        for label,folder,pattern in [('drive_erp',e.REMOTE,r'[0-9]{8}T[0-9]{6}Z-[a-f0-9]{32}'),
                                     ('drive_pg',e.REMOTE.rsplit('erp-crm/',1)[0],r'[0-9]{8}T[0-9]{6}Z')]:
            names=[p.rstrip('/') for p in e.drive('lsf',folder,'--dirs-only').decode().splitlines()]
            stamps=[n for n in names if re.fullmatch(pattern,n)]
            e.check(bool(stamps),'Empty Drive listing')
            review[label]=len(set(stamps)-backup_health.retention(stamps))
        e.atomic(e.BASE/'drive-retention.json',dict(timestamp=dt.datetime.now(e.UTC).strftime(e.STAMP),review=review))
        print(json.dumps(result))
