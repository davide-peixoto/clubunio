"""Publish only site fingerprints and the verified snapshot time for PROD."""
from pathlib import Path
import os, json, datetime, hashlib, grp, tempfile, re

def report(state):
    if state['verified'] is not True or not re.fullmatch('[0-9]{8}T[0-9]{6}Z-[0-9a-f]{32}',state['snapshot']):
        raise ValueError('Invalid verification')
    stamp=datetime.datetime.strptime(state['snapshot'][:16],'%Y%m%dT%H%M%SZ').replace(tzinfo=datetime.timezone.utc)
    return {hashlib.sha256(site.encode()).hexdigest():int(stamp.timestamp()) for site in state['sites']}

if __name__=='__main__':
    os.umask(0o077)
    data=report(json.loads(Path('/root/clubunio-backups/erp-crm-drive.json').read_bytes()))
    folder=Path('/var/lib/clubunio-erp-status')
    folder.mkdir(exist_ok=True)
    if folder.resolve()!=folder or folder.stat().st_uid or folder.stat().st_mode & 0o022:
        raise ValueError('Permissions')
    group=grp.getgrnam('clubunio-prod').gr_gid
    os.chown(folder,0,group)
    folder.chmod(0o750)
    with tempfile.NamedTemporaryFile(dir=folder,delete=False) as f:
        f.write(json.dumps(data).encode())
        os.fchown(f.fileno(),0,group)
        os.fchmod(f.fileno(),0o640)
    os.replace(f.name,folder/'sites.json')
