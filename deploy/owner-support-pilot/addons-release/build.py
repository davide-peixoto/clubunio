"""Package only the reviewed support files. --stage never activates a release."""
import argparse
import base64
import json
from pathlib import Path
import re
import runpy
import shlex
import subprocess
import uuid

BASE = 'ef293c7986d4bfc0c3520dcee3e87203b0b55fe1'
PILOT = 'deploy/owner-support-pilot/'
HERE = PILOT+'addons-release/'
PREVIOUS = PILOT+'kb-prod/build.py'
SSH = ['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes']
VPS = 'root@vps.clubunio.com'


def local(name):
    return Path(name).read_bytes().replace(b'\r\n',b'\n')


def pinned(name):
    if local(name)!=subprocess.check_output(['git','show',BASE+':'+name]):
        raise RuntimeError('Unexpected release helper '+name)
    return runpy.run_path(name)


kb = pinned(PREVIOUS)
git, require, sha = kb['git'], kb['require'], kb['sha']
CONTROLLER, VIEW, PLATFORM = kb['CONTROLLER'], kb['VIEW'], kb['PLATFORM']
from packages import HASHES, packages

NEW = {
    'app/ClubUnio/Services/WebsiteAddonKnowledge.php': CONTROLLER,
    'lang/de/website_addons.php':'lang/de/support.php',
    'lang/en/website_addons.php':'lang/en/support.php',
    VIEW+'website-addons.blade.php':PLATFORM,
    **{'resources/'+key:CONTROLLER for key in HASHES},
}
OLD = [CONTROLLER, VIEW+'center.blade.php', PLATFORM]


def native(env, name, value):
    if env=='prod':
        return kb['native'](name,value)
    require(env in ('dev','stage'),'Unknown target')
    return value.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.').replace(b'clubora_',b'clubunio_')


def preimages(env):
    before = dict.fromkeys(NEW)
    for name in OLD:
        before[name] = sha(native(env,name,git(BASE,name)))
    return before


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('commit')
    parser.add_argument('--stage',action='store_true')
    args = parser.parse_args()
    require(re.fullmatch('[0-9a-f]{40}',args.commit),'Full Git commit required')
    subprocess.run(['git','merge-base','--is-ancestor',BASE,args.commit],check=True)
    read = lambda name: git(args.commit,name)
    files,manifest = {},{}
    archives = packages()
    for name,before in preimages('prod').items():
        if name in archives:
            content = archives[name]
        else:
            content = native('prod',name,read(name))
            require(content==native('prod',name,local(name)), 'Local mismatch '+name)
        blob = 'candidate-'+str(len(files))
        files[blob] = content
        manifest[name] = dict(file=blob,before=before,after=sha(content),template=NEW.get(name,name))
    for name in [PREVIOUS, HERE+'packages.py', HERE+'build.py', HERE+'owner.py', HERE+'probe.php']:
        require(read(name)==local(name), 'Uncommitted release tool '+name)
    files['owner.py'] = read(HERE+'owner.py')
    files['probe.php'] = read(HERE+'probe.php')
    files['manifest.json'] = json.dumps(manifest,indent=2).encode()
    print('files',len(manifest),'manifest',sha(files['manifest.json']),flush=True)
    if args.stage:
        payload = dict(files={k:base64.b64encode(v).decode() for k,v in files.items()},commit=args.commit,
                       release_id=uuid.uuid4().hex,gate=kb['GATE'],gate_sha256=kb['GATE_SHA'])
        stage = kb['STAGE'].replace("'kb-'","'addons-'")
        stage = stage.replace("migration_sql=str(home/'copy.sql'),migration_live_sql=str(home/'live.sql')",
                              "migration_sql=None,migration_live_sql=None")
        require('migration_sql=None,migration_live_sql=None' in stage and '.sql' not in stage,
                'Expected code-only plan')
        subprocess.run([*SSH,VPS,'python3 -c '+shlex.quote(stage)],
                       input=json.dumps(payload).encode(),check=True,timeout=180)


if __name__=='__main__':
    main()
