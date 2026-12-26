"""Compare native files without changes. Activate/verify on DEV and Stage only."""
import argparse
import base64
import json
import shlex
import subprocess

from build import HERE, NEW, PILOT, SSH, VPS, local, native, pinned, preimages, require


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('env', choices=('dev','stage','prod'))
    parser.add_argument('mode', choices=('check','apply','verify'))
    args = parser.parse_args()
    env,mode = args.env,args.mode
    require(mode=='check' or env!='prod','PROD requires the release gate')
    before = preimages(env)
    host = 'admin@svs-pi-server' if env=='dev' else VPS
    if mode=='check':
        remote = """
import hashlib,json,socket,sys
from pathlib import Path
env,before=json.load(sys.stdin)
root=Path({'dev':'/var/www/svs-laravel/current','stage':'/home/runcloud/webapps/ClubUnioStage',
           'prod':'/home/runcloud/webapps/ClubUnioProd'}[env]).resolve()
if env=='dev':
    valid=socket.gethostname()=='svs-pi-server' and str(root).startswith('/var/www/svs-laravel/releases/')
else:
    valid=socket.getfqdn()=='vps.clubunio.com' and str(root)=='/home/runcloud/webapps/ClubUnio'+env.title()
if not valid:
    raise RuntimeError('Wrong host')
for name,expected in before.items():
    p=root/name
    if p.resolve()!=p or not p.parent.is_dir() or (hashlib.sha256(p.read_bytes()).hexdigest() if p.exists() else None)!=expected:
        raise RuntimeError('Unexpected native file '+name)
print('Verified',env,len(before))
"""
        payload = [env,before]
    else:
        files = {name:base64.b64encode(native(env,name,local(name))).decode() for name in before}
        payload = dict(env=env,mode=mode,before=before,files=files,templates=NEW,
                       smoke=local(HERE+'probe.php').decode('utf8'))
        remote = pinned(PILOT+'app-release.py')['REMOTE']
        # The Pi reads its catalogue from a remote DB for each of the 512 lookups.
        remote = remote.replace('timeout=90','timeout=150')
        remote = remote.replace('owner-support-access-20261226','owner-suggestions-20261226')
        remote = remote.replace("(p['style'] if name.endswith('.css') else p['controller'])","p['templates'][name]")
        remote = remote.replace('print(json.dumps(proof))',"check(proof.get('status')=='ok','Probe failed')\n    print(json.dumps(proof))")
        require("p['templates'][name]" in remote and 'owner-suggestions-20261226' in remote,
                'Unexpected deployment runner')
    cmd = ('sudo -n ' if env=='dev' else '')+'python3 -c '+shlex.quote(remote)
    subprocess.run([*SSH,host,cmd],input=json.dumps(payload).encode(),check=True,timeout=220)


if __name__=='__main__':
    main()
