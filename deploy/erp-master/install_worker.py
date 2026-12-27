"""Install only the verified private ERP operator via the release wrapper."""
import hashlib, json, os, shutil, socket, subprocess, sys
from pathlib import Path
from worker import PINS

BASE=Path(__file__).resolve().parent
DEST=Path('/opt/clubunio-erp-master')
UNIT=Path('/etc/systemd/system')
GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
FILES=['ch-club-v1.json','compose.yaml','contract.py','dispatch.py','documents.json','documents.py',
       'finish.py','permissions.py','pool_init.py','print.html','provision.py','roles.py','worker.py']
SERVICES=['clubunio-erp-master.service','clubunio-erp-master.timer']


def run(*cmd,**kw):
    return subprocess.run(list(cmd),check=True,capture_output=True,**kw).stdout


def digest(file):
    return hashlib.sha256(file.read_bytes()).hexdigest()


def main():
    if socket.getfqdn()!='vps.clubunio.com' or os.geteuid()!=0:
        raise ValueError('host')
    preview=sys.argv[1:]==['--check-only']
    if not preview:
        run('/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
            '--command-json',json.dumps(['/usr/bin/python3']+sys.argv))
    os.umask(0o077)
    if DEST.exists() or DEST.is_symlink() or any((UNIT/n).exists() or (UNIT/n).is_symlink() for n in SERVICES):
        raise RuntimeError('conflict')
    for folder in ['assets','frappe-app']:
        FILES.extend(str(f.relative_to(BASE)) for f in (BASE/folder).rglob('*') if f.is_file())
    if any((BASE/f).resolve()!=BASE/f or not (BASE/f).is_file() for f in FILES+SERVICES):
        raise RuntimeError('artifact')
    for f in FILES:
        if f.endswith('.py'):
            compile((BASE/f).read_text(),f,'exec')
    run('systemd-analyze','verify',*[str(BASE/f) for f in SERVICES])
    host,erp,db=PINS['prod']
    for image in ['sha256:'+erp,'mariadb@sha256:'+db,'redis@sha256:91c71f9ea78fa3fe268ff832a985c48e592244f707993773f8b3e1b244ac1137']:
        run('docker','image','inspect',image)
    spec=json.loads(run('docker','compose','-f',str(BASE/'compose.yaml'),'config','--format','json',
        env=dict(os.environ,CLUBUNIO_ERP_POOL='cu-erp-prod-1',CLUBUNIO_DB_IMAGE='mariadb@sha256:'+db,
                 CLUBUNIO_ERP_IMAGE='sha256:'+erp,CLUBUNIO_SITE_UUID='check',CLUBUNIO_ERP_SECRETS='/nonexistent')))
    if not spec['networks']['default']['internal'] or any(s.get('ports') or s.get('privileged') for s in spec['services'].values()):
        raise RuntimeError('isolation')
    if preview:
        print('validated')
        return
    DEST.mkdir(mode=0o755)
    DEST.chmod(0o755)
    for f in FILES+SERVICES:
        target=(UNIT if f in SERVICES else DEST)/f
        target.parent.mkdir(parents=True,exist_ok=True)
        for parent in target.parents:
            if parent.is_relative_to(DEST):
                parent.chmod(0o755)
        with target.open('xb') as stream:
            stream.write((BASE/f).read_bytes())
        target.chmod(0o644)
        if digest(target)!=digest(BASE/f):
            raise RuntimeError('checksum')
    run('systemctl','daemon-reload')
    run('systemctl','start',SERVICES[0])
    run('systemctl','enable','--now',SERVICES[1])
    run('systemctl','is-active',SERVICES[1])


if __name__=='__main__':
    main()
