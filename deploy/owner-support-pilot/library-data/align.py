"""Check 20261222 help artefacts on all sites. Optional one-time DEV repair only."""
import argparse
import base64
import hashlib
import json
from pathlib import Path
import shlex
import subprocess

ROOT = Path(__file__).resolve().parents[3]
TARGET = '78255e7c867bcd37249bf36a89400fb8df4bf8d95a04e2a86a3bcf19261f51b9'
OLD = '8ea5292f540fe58afc8e646fecbc7be8a633e3ff39f8c68a07300c4e8de07553'
REMOTE = r'''
import base64, hashlib, json, os, pathlib, shutil, sys
from pathlib import Path
site, paths, wanted, data = json.load(sys.stdin)
dev = Path('/var/www/svs-laravel/current')
root = dev if site == 'Dev' else Path('/home/runcloud/webapps/ClubUnio'+site)
os.chdir(root)
def digest(p):
    return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
def inventory():
    for p in paths:
        if Path(p).resolve() != Path.cwd()/p:
            raise RuntimeError(p)
    return {p:digest(Path(p)) for p in paths}
if set(str(p) for p in Path('public/support-media').rglob('*.png')) - set(paths):
    raise RuntimeError('Untracked media')
current = inventory()
if data:
    if site != 'Dev' or Path.cwd()!= Path('/var/www/svs-laravel/releases/20261216-clubunio-erpnext-dev-credits'):
        raise RuntimeError('Wrong target')
    if current != paths or set(data) != {p for p in paths if wanted[p] != current[p]}:
        raise RuntimeError('Drift')
    os.umask(0o077)
    backup = Path('/root/clubunio-releases/owner-library-data-20261226')
    backup.mkdir(parents=True,exist_ok=False)
    (backup/'before.json').write_text(json.dumps(current,sort_keys=True))
    (backup/'expected.json').write_text(json.dumps(wanted,sort_keys=True))
    protected = [Path('.env'),Path('bootstrap/cache/config.php'),Path('bootstrap/cache/routes-v7.php')]
    before = [digest(p) for p in protected]
    for name, content in data.items():
        p = Path(name)
        if current[name]:
            (backup/p).parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(p,backup/p)
            shutil.chown(backup/p,p.stat().st_uid,p.stat().st_gid)
            if digest(backup/p) != current[name]:
                raise RuntimeError(name)
        src = p if current[name] else p.with_name('chat.png')
        out = backup/'next'/p
        out.parent.mkdir(parents=True, exist_ok=True)
        out.write_bytes(base64.b64decode(content, validate=True))
        shutil.chown(out,src.stat().st_uid,src.stat().st_gid)
        shutil.copymode(src,out)
        if digest(out)!=wanted[name]:
            raise RuntimeError(name)
    done=[]
    try:
        for name in sorted(data,key=lambda n:n.endswith('.php')):
            p=Path(name)
            if digest(p)!=current[name]:
                raise RuntimeError(name)
            os.replace(backup/'next'/p,p)
            done.append(name)
        if inventory()!=wanted or before!=[digest(p) for p in protected] or dev.resolve()!=Path.cwd():
            raise RuntimeError('Post-check failed')
    except BaseException:
        for name in reversed(done):
            p=Path(name)
            if digest(p)==wanted[name]:
                if current[name]:
                    os.replace(backup/p,p)
                else:
                    p.unlink()
        raise
print(json.dumps(inventory(),sort_keys=True))
'''

def fingerprint(index):
    return hashlib.sha256(json.dumps(index,sort_keys=True).encode()).hexdigest()

def inspect(site, paths, wanted=None, data=None):
    ssh = ['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes']
    pi = site == 'Dev'
    cmd = ('sudo -n ' if pi else '')+'python3 -c '+shlex.quote(REMOTE)
    raw = subprocess.check_output(ssh+['admin@svs-pi-server' if pi else 'root@vps.clubunio.com',cmd],
                                  input=json.dumps([site,paths,wanted,data]).encode(),timeout=150)
    return json.loads(raw)

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--align-dev',action='store_true')
    args=parser.parse_args()
    files = {p.relative_to(ROOT).as_posix():p.read_bytes() for p in (ROOT/'public/support-media').rglob('*.png')}
    if len(files)!=264:
        raise RuntimeError('Media count')
    for locale in ['de','en']:
        for surface in ['web','app']:
            for part in ['guides','extra']:
                key = f'lang/{locale}/support-{surface}-{part}.php'
                files[key]=(ROOT/key).read_bytes().replace(b'\r\n',b'\n')
    wanted={p:hashlib.sha256(b).hexdigest() for p,b in files.items()}
    print('local',fingerprint(wanted))
    for site in ['Prod','Stage','Dev']:
        live=inspect(site,list(files))
        missing=[p for p in files if live[p] is None]
        changed=[p for p in files if live[p] and live[p]!=wanted[p]]
        print(site,fingerprint(live),'missing',len(missing),'different',len(changed))
        if live!=wanted and site!='Dev':
            raise RuntimeError(site+' differs from source: '+str((missing+changed)[:8]))
    if live!=wanted:
        if not args.align_dev:
            raise SystemExit(1)
        if fingerprint(wanted)!=TARGET or fingerprint(live)!=OLD:
            raise RuntimeError('Unreviewed manifest')
        data={p:base64.b64encode(files[p]).decode() for p in missing+changed}
        if inspect('Dev',live,wanted,data)!=wanted:
            raise RuntimeError('Repair verification failed')
        print('DEV aligned',TARGET)

if __name__=='__main__':
    main()
