"""Install only from the sealed ClubUnio release gate. Refuse unmanaged overwrites."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys

home = Path(__file__).resolve().parent
gate = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
service = 'clubunio-erp-offsite'
pg = Path('/usr/local/sbin/clubunio-gdrive-backup.py')
files = {'erp_offsite.py':pg.with_name('erp_offsite.py'),
         'verify_offsite.py':pg.with_name('verify_offsite.py'),
         'security-gdrive-backup.py':pg}
for suffix in ('.service','.timer'):
    files[service+suffix] = Path('/etc/systemd/system')/(service+suffix)


def run(*cmd):
    subprocess.run(cmd,check=True)


def main():
    if os.geteuid()!=0 or socket.getfqdn()!='vps.clubunio.com':
        raise RuntimeError('Wrong host')
    run('/usr/bin/python3',gate,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(['/usr/bin/python3']+sys.argv))
    if pg.is_symlink() or hashlib.sha256(pg.read_bytes()).hexdigest()!='7f2504a5d932fff30f25200568c0b4398dcd26133eaa6302b02a9193d85c99c0':
        raise RuntimeError('Review changed backup baseline')
    for dst in files.values():
        if dst!=pg and (dst.exists() or dst.is_symlink()):
            raise RuntimeError('Already installed or occupied')
    before = home/'before'
    before.mkdir(mode=0o700)
    shutil.copy2(pg,before/pg.name)
    installed = []
    try:
        for name,dst in files.items():
            pending = dst.with_suffix(dst.suffix+'.pending')
            with pending.open('xb') as f:
                f.write((home/name).read_bytes())
            pending.chmod(0o700 if name.endswith('.py') else 0o644)
            pending.replace(dst)
            installed.append(dst)
        run('systemd-analyze','verify',service+'.service',service+'.timer')
        run('systemctl','daemon-reload')
        run('systemctl','enable','--now',service+'.timer')
    except Exception:
        subprocess.run(['systemctl','disable','--now',service+'.timer'])
        for dst in reversed(installed):
            if dst==pg:
                shutil.copy2(before/pg.name,pg)
            else:
                dst.unlink()
        run('systemctl','daemon-reload')
        raise


if __name__=='__main__':
    main()
