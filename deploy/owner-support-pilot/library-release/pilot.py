"""Native pilot rollout. Separate targets and explicit migration/activation phases."""
import argparse
import base64
import json
import runpy
import shlex
import subprocess

from build import HERE, NEW, PILOT, local, migration, native, preimages, probe

SSH = ['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes']
VPS = 'root@vps.clubunio.com'


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('env',choices=('dev','stage'))
    parser.add_argument('mode',choices=('check','rehearse','install','apply','verify','rollback-check'))
    args = parser.parse_args()
    env, mode = args.env,args.mode
    if mode in ('rehearse','install'):
        db = 'clubunio_'+env
        subprocess.run([*SSH,VPS,
                        f'test "$(hostname -f)" = vps.clubunio.com && runuser -u postgres -- psql -X -v ON_ERROR_STOP=1 -d {db}'],
                       input=migration(env,local,mode=='rehearse'),check=True,timeout=90)
        return
    before = preimages(env)
    # A check needs only the predecessor. Never send local work in progress in that mode.
    files = {name:'' if mode=='check' else base64.b64encode(native(env,name,local(name))).decode()
             for name in before}
    payload = dict(env=env,mode=mode,before=before,files=files,templates=NEW,
                   smoke='' if mode=='check' else probe(local).decode('utf8'))
    if mode=='rollback-check':
        payload.update(mode='verify',smoke=local(HERE+'rollback.php').decode('utf8'))
    remote = runpy.run_path(PILOT+'app-release.py')['REMOTE']
    remote = remote.replace('owner-support-access-20261226','owner-library-20261226')
    if mode=='rollback-check':
        remote = remote.replace('checks.json','rollbacks.json')
    remote = remote.replace("(p['style'] if name.endswith('.css') else p['controller'])","p['templates'][name]")
    remote = remote.replace('print(json.dumps(proof))',"check(proof.get('status')=='ok','Probe failed')\n    print(json.dumps(proof))")
    if "p['templates'][name]" not in remote or 'owner-library-20261226' not in remote:
        raise RuntimeError('Unexpected deployment runner')
    host = 'admin@svs-pi-server' if env=='dev' else VPS
    cmd = ('sudo -n ' if env=='dev' else '')+'python3 -c '+shlex.quote(remote)
    subprocess.run([*SSH,host,cmd],input=json.dumps(payload).encode(),check=True,timeout=180)


if __name__=='__main__':
    main()
