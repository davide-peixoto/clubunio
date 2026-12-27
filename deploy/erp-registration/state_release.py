"""Fix only the private receipt location. Keep the registrar key read-only."""
from pathlib import Path
import hashlib, json, os, socket, subprocess, sys

home=Path(__file__).resolve().parent
target=Path('/opt/clubunio-erp-master/onboard.py')
old='20dea2fea3bf00dbbfc2da19379a2b177b2dfbd0825d0b8a743c2213e99de793'
gate='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
check="""from pathlib import Path
import os,tempfile
from onboard import PROFILE,STATE
if os.access(PROFILE,os.W_OK) or not os.access(PROFILE,os.R_OK):
    raise RuntimeError('key protection')
if STATE!=Path('/var/lib/clubunio-erp-registration'):
    raise RuntimeError('state path')
STATE.mkdir(mode=0o700,exist_ok=True)
if STATE.resolve()!=STATE or STATE.stat().st_uid!=0 or STATE.stat().st_mode&0o077:
    raise RuntimeError('unsafe permissions')
with tempfile.TemporaryDirectory(dir=STATE) as path:
    test=Path(path)/'probe'
    test.write_bytes(b'probe')
    if test.stat().st_mode&0o077 or test.read_bytes()!=b'probe':
        raise RuntimeError('receipt write')
"""


def main():
    if os.getuid()!=0 or socket.getfqdn()!='vps.clubunio.com':
        raise RuntimeError('host')
    os.umask(0o077)
    subprocess.run(['/usr/bin/python3',gate,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(['/usr/bin/python3']+sys.argv)],check=True)
    original=target.read_bytes()
    if hashlib.sha256(original).hexdigest()!=old:
        raise RuntimeError('unexpected dispatcher version')
    (home/'onboard.before').write_bytes(original)
    def replace(data):
        tmp=target.with_suffix('.registration-new')
        with tmp.open('xb') as f:
            f.write(data)
        tmp.chmod(0o644)
        tmp.replace(target)
    replace((home/'onboard.py').read_bytes())
    try:
        subprocess.run(['systemd-run','--wait','--collect','--quiet','--property=ProtectSystem=full',
            '--property=PrivateTmp=true','--property=ProtectHome=true','--property=UMask=0077',
            '--working-directory='+str(target.parent),'/usr/bin/python3','-B','-c',check],check=True,timeout=45)
    except BaseException:
        replace(original)
        raise
    (home/'receipt.json').write_text(json.dumps(dict(key_read_only=True,state_write=True)))


if __name__=='__main__':
    main()
