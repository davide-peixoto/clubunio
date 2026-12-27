"""Deploy only the support UI on the two known native application variants. Run from the repo root."""
import base64
import hashlib
import json
from pathlib import Path
import shlex
import subprocess
import sys

BASE = "6e7d232579a96fd5bef3c202933e3ff164dc956f"
NEW = [
    "config/clubunio-support-metrics.php",
    *["app/ClubUnio/Services/"+s+".php" for s in ("SupportBusinessHours","PlatformSupportMetrics","PlatformWikiReader","PlatformWiki")],
    *[f"lang/{lang}/{group}.php" for lang in ("de","en") for group in ("platform_wiki","support_metrics")],
    "public/css/clubunio-support-metrics.css",
    "resources/views/clubunio/support/platform-dashboard.blade.php",
    "resources/views/clubunio/support/platform-wiki.blade.php",
]
OLD = ["app/ClubUnio/Http/SupportCenterController.php","resources/views/clubunio/support/platform-center.blade.php"]

REMOTE = r"""
import base64,hashlib,json,os,shutil,socket,subprocess,sys,time
from pathlib import Path

def check(ok,reason):
    if not ok: raise RuntimeError(reason)

def sha(f):
    return hashlib.sha256(f.read_bytes()).hexdigest() if f.exists() else None

os.umask(0o077)
p=json.load(sys.stdin)
env=p['env']
dev=env=='dev'
root=(Path('/var/www/svs-laravel/current') if dev else Path('/home/runcloud/webapps/ClubUnioStage')).resolve()
check(os.geteuid()==0 and ((dev and socket.gethostname()=='svs-pi-server' and str(root).startswith('/var/www/svs-laravel/releases/'))
    or (env=='stage' and socket.getfqdn()=='vps.clubunio.com' and str(root)=='/home/runcloud/webapps/ClubUnioStage')), 'Target rejected')
user='www-data' if dev else 'clubunio-stage'
php='/usr/bin/php' if dev else '/RunCloud/Packages/php83rc/bin/php'
home=Path('/root/clubunio-releases/owner-support-access-20261226')/('app-'+env)
home.mkdir(mode=0o700,parents=True,exist_ok=True)
before=p['before']
after={name:hashlib.sha256(base64.b64decode(raw)).hexdigest() for name,raw in p['files'].items()}
protected={f:sha(root/f) for f in ['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php','composer.lock']}
def probe():
    r=subprocess.run(['runuser','-u',user,'--',php,'--',env],input=p['smoke'].encode(),cwd=root,capture_output=True,timeout=90)
    if r.returncode:
        (home/'private-check.log').write_bytes(r.stdout+r.stderr)
        raise RuntimeError('Native check failed')
    proof=json.loads(r.stdout)
    check(all(sha(root/f)==v for f,v in protected.items()),'Protected file drift')
    print(json.dumps(proof))
    (home/'checks.json').write_text(json.dumps(proof))
for name in after:
    target=root/name
    check(target.resolve()==target and target.parent.is_dir(), 'Unexpected path')
    check(sha(target)==(after if p['mode']=='verify' else before)[name], 'Unexpected preimage '+name)
if p['mode']=='verify':
    probe()
    sys.exit(0)
if p['mode']=='check':
    print('Native preimages OK',env,len(before))
    sys.exit(0)
check(p['mode']=='apply','Unsupported mode')
backup=home/('before-'+str(time.time_ns()))
backup.mkdir(mode=0o700)
updated=[]
try:
    for name,raw in p['files'].items():
        target=root/name
        original=backup/name
        original.parent.mkdir(parents=True,exist_ok=True)
        if before[name]:
            subprocess.run(['cp','-a',target,original],check=True)
        template=target if before[name] else root/(p['style'] if name.endswith('.css') else p['controller'])
        candidate=backup/('candidate-'+str(len(updated)))
        subprocess.run(['cp','-a',template,candidate],check=True)
        candidate.write_bytes(base64.b64decode(raw))
        if name.endswith('.php') and not name.endswith('.blade.php'):
            subprocess.run([php,'-l',candidate],check=True,stdout=subprocess.DEVNULL)
        check(sha(candidate)==after[name] and sha(target)==before[name],'Concurrent modification')
        os.replace(candidate,target)
        updated.append(name)
    probe()
    (backup/'manifest.json').write_text(json.dumps(dict(before=before,after=after)))
except Exception:
    for name in reversed(updated):
        check(sha(root/name)==after[name],'Rollback stopped on concurrent change')
        if before[name]:
            os.replace(backup/name,root/name)
        else:
            (root/name).unlink()
    raise
"""


def native(data):
    return data.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.').replace(b'clubora_',b'clubunio_')


def main(base=BASE, new=NEW, old=OLD, smoke="app-check.php"):
    env,mode=sys.argv[1:]
    if env not in ('dev','stage') or mode not in ('check','apply','verify'):
        raise ValueError('DEV and Stage only')
    files={n:base64.b64encode(native(Path(n).read_bytes())).decode() for n in new+old}
    before={n:None for n in new}
    for n in old:
        before[n]=hashlib.sha256(native(subprocess.check_output(['git','show',base+':'+n]))).hexdigest()
    payload=dict(env=env,mode=mode,before=before,files=files,controller=old[0],
                 style='public/css/clubunio-support-workspace.css',
                 smoke=Path(__file__).with_name(smoke).read_text(encoding='utf-8'))
    host='admin@svs-pi-server' if env=='dev' else 'root@vps.clubunio.com'
    cmd=('sudo -n ' if env=='dev' else '')+'python3 -c '+shlex.quote(REMOTE)
    result=subprocess.run(['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes',host,cmd],
                          input=json.dumps(payload).encode(),timeout=160)
    sys.exit(result.returncode)


if __name__=='__main__':
    main()
