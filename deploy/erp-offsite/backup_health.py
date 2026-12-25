"""ClubUnio backup health checks. Only aggregate statistics and fixed error codes leave the checks."""
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys

import erp_offsite as erp

ROOT = erp.BASE
PG = Path('/home/dbbackups/clubunio-postgresql')
UTC = dt.timezone.utc
NOW = dt.datetime.now(UTC)
JOBS = ('postgresql-backup','gdrive-backup','erpnext-backup','website-crm-backup','erp-offsite','backup-rehearsal')


def retention(stamps):
    # Keep every snapshot for 30 days, then the newest per week/month.
    keep = set()
    weeks, months = set(), set()
    for item in sorted(stamps,reverse=True):
        day = dt.datetime.strptime(item[:16],erp.STAMP).replace(tzinfo=UTC)
        week = day.isocalendar()[:2]
        month = (day.year,day.month)
        if (NOW-day < dt.timedelta(days=30)
                or (week not in weeks and len(weeks)<12)
                or (month not in months and len(months)<12)):
            keep.add(item)
        weeks.add(week)
        months.add(month)
    return keep


def read(path):
    return json.loads(path.read_bytes())


def fresh(stamp,hours):
    age = NOW-dt.datetime.strptime(stamp,erp.STAMP).replace(tzinfo=UTC)
    return 0 <= age.total_seconds() < hours*3600


def file_ok(path,meta):
    return (path.is_file() and not path.is_symlink() and path.stat().st_size==meta['bytes']
            and hashlib.sha256(path.read_bytes()).hexdigest()==meta['sha256'])


def local(folder,hours):
    data=read(folder/'latest.json')
    name=data['file']
    return (re.fullmatch(r'[0-9]{8}T[0-9]{6}Z\.aesgcm',name) and fresh(name[:16],hours)
            and data['decrypt_verified'] is True and file_ok(folder/name,data))


def pg_ok():
    meta=read(PG/'latest.json')
    folder=Path(meta['folder'])
    return (folder.parent==PG and fresh(folder.name,26) and len(meta['files'])>=10
            and all(Path(k).name==k and file_ok(folder/k,v) for k,v in meta['files'].items()))


def drive_ok():
    proof=read(ROOT/'gdrive-latest.json')
    current=Path(read(PG/'latest.json')['folder']).name
    return (fresh(proof['snapshot'],26) and proof['full_remote_sha256_verified'] is True
            and proof['encrypted_files']>=10
            and (current==proof['snapshot'] or fresh(current,1)))


def sites_ok():
    proof=read(ROOT/'erp-crm-drive.json')
    return (proof['verified'] is True and fresh(proof['snapshot'][:16],26)
            and proof['sites']==sorted(erp.inventory()) and len(proof['files'])==len(proof['sites'])+2)


def rehearsed():
    proof=read(ROOT/'drive-dr.json')
    return (fresh(proof['snapshot'],8*24) and len(proof['databases'])==4
            and min(proof['databases'].values())>0 and len(proof['archives'])==5)


def service(name):
    unit='clubunio-'+name
    return (erp.run('systemctl','is-active',unit+'.timer').strip()==b'active'
            and erp.run('systemctl','is-enabled',unit+'.timer').strip()==b'enabled'
            and erp.run('systemctl','show',unit+'.service','--value','-p','Result').strip()==b'success')


def borg_ok():
    log=Path('/var/log/backup-borg.log')
    with log.open('rb') as f:
        f.seek(max(0,log.stat().st_size-65536))
        last=f.read().decode(errors='replace').split('Snapshot:')[-1]
    return (0 <= NOW.timestamp()-log.stat().st_mtime<26*3600 and 'Permission denied' not in last
            and 'Connection closed' not in last and 'Backup conclu' in last)


def report():
    checks={job:(lambda job=job: service(job)) for job in JOBS}
    checks.update(pg_files=pg_ok,pg_drive=drive_ok,erp_sites=sites_ok,restore=rehearsed,
                  erp_restore=lambda:fresh(read(ROOT/'erp-dr.json')['snapshot'][:16],8*24),
                  local_erp=lambda:local(ROOT/'erpnext-prod',26),
                  local_crm=lambda:local(ROOT/'website-crm',1.6),
                  disk=lambda:min(shutil.disk_usage(p).free for p in (ROOT,PG))>5*1024**3)
    failed=[]
    for name,check in checks.items():
        try:
            if check():
                continue
        except Exception:
            pass
        failed.append(name)
    try:
        borg=borg_ok()
    except Exception:
        borg=False
    candidates={}
    for label,folder in [('pg',PG),('erp',ROOT/'erpnext-prod')]:
        names=[p.name for p in folder.iterdir() if re.fullmatch(r'[0-9]{8}T[0-9]{6}Z'+('' if label=='pg' else r'\.aesgcm'),p.name)]
        candidates[label]=len(set(names)-retention(names))
    try:
        review=read(ROOT/'drive-retention.json')
        if not fresh(review['timestamp'],8*24):
            failed.append('retention_age')
        candidates.update(review['review'])
    except Exception:
        failed.append('drive_retention')
    return dict(checked=NOW.isoformat(),failed=failed,legacy_borg_ok=borg,
                retention_review=candidates,automatic_deletion=False)


if __name__=='__main__':
    erp.check(os.geteuid()==0 and erp.socket.getfqdn()=='vps.clubunio.com','Wrong host')
    os.umask(0o077)
    result=report()
    erp.atomic(ROOT/'backup-health.json',result)
    print(json.dumps(result))
    if result['failed'] or not result['legacy_borg_ok']:
        print('<3>Backup alert '+','.join(result['failed']+([] if result['legacy_borg_ok'] else ['legacy_borg'])),file=sys.stderr)
    from backup_notify import notify
    notify(result)
    if result['failed']:
        raise SystemExit(1)
