"""One-time gated installation of monitoring and recovery checks only."""
import json
import os
from pathlib import Path
import socket
import subprocess
import sys

gate='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
home=Path(__file__).resolve().parent
units=['clubunio-backup-rehearsal','clubunio-backup-health']
scripts=['backup_notify.py','backup_health.py','backup_postgres_probe.py','backup_erp_probe.py']


def run(*args):
    subprocess.run(args,check=True)


def main():
    if os.geteuid()!=0 or socket.getfqdn()!='vps.clubunio.com':
        raise RuntimeError('Wrong host')
    run('/usr/bin/python3',gate,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(['/usr/bin/python3']+sys.argv))
    files=[Path('/usr/local/sbin')/n for n in scripts]
    files.extend(Path('/etc/systemd/system')/(unit+ext) for unit in units for ext in ('.service','.timer'))
    if any(f.exists() or f.is_symlink() for f in files):
        raise RuntimeError('Already installed or occupied')
    installed=[]
    enabled=[]
    try:
        for dst in files:
            with dst.open('xb') as out:
                installed.append(dst)
                out.write((home/dst.name).read_bytes())
            dst.chmod(0o700 if dst.suffix=='.py' else 0o644)
        run('systemd-analyze','verify',*[str(f) for f in files if f.suffix!='.py'])
        run('systemctl','daemon-reload')
        for unit in units:
            enabled.append(unit)
            run('systemctl','enable','--now',unit+'.timer')
        run('systemctl','start',units[1]+'.service')
    except Exception:
        for unit in enabled:
            subprocess.run(['systemctl','disable','--now',unit+'.timer'])
        for dst in reversed(installed):
            dst.unlink()
        run('systemctl','daemon-reload')
        raise


if __name__=='__main__':
    main()
