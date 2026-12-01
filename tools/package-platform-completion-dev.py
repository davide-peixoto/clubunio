"""Pin native DEV and prepare only the reviewed platform completion delta."""
import base64
import hashlib
import io
import json
from pathlib import Path
import shlex
import subprocess
import tarfile

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'storage/framework/testing/platform-completion-release'
SSH=['ssh','-o','BatchMode=yes','-o','ConnectTimeout=10','admin@svs-pi-server']

def git(*args):return subprocess.check_output(['git','-C',str(ROOT),*args])
def normal(data):return data.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.').replace(b'search_path=pg_catalog,clubora',b'search_path=pg_catalog,clubunio')
def sha(data):return hashlib.sha256(data).hexdigest()

def package():
    manifest={}
    baseline=json.loads((OUT/'baseline.json').read_text())
    for name in baseline['files']:
        data=(OUT/'candidate'/name).read_bytes()
        assert b'<<<<<<<' not in data, 'Unresolved native conflict: '+name
        manifest[name]=sha(data)
    (OUT/'manifest.json').write_text(json.dumps(manifest,indent=2))
    with tarfile.open(OUT/'completion.tar.gz','w:gz') as archive:
        for name in manifest:
            data=(OUT/'candidate'/name).read_bytes();member=tarfile.TarInfo(name);member.size=len(data);member.mode=0o640
            archive.addfile(member,io.BytesIO(data))
    print(json.dumps({'prepared':True,'files':len(manifest),'bundle_sha256':sha((OUT/'completion.tar.gz').read_bytes())}))

def snapshot():
    assert not (OUT/'baseline.json').exists(), 'Existing baseline: review rather than replacing it'
    OUT.mkdir(parents=True,exist_ok=True)
    paths=set(git('diff','--name-only','HEAD').decode().splitlines())
    paths.update(git('ls-files','--others','--exclude-standard').decode().splitlines())
    paths=sorted(n for n in paths if n.startswith(('app/','bootstrap/','config/','routes/','lang/','resources/','public/','database/clubunio/'))
        or n in ['tools/owner-platform-relational-dev-qa.php','tools/owner-platform-completion-dev-qa.php','tools/owner-platform-render-dev-qa.php'])
    remote=r'''
import base64,hashlib,json,pathlib,re,sys
paths=json.load(sys.stdin);root=pathlib.Path('/var/www/svs-laravel/current').resolve()
assert re.fullmatch('/var/www/svs-laravel/releases/[a-zA-Z0-9-]+',str(root))
result={'release':str(root),'files':{},'protected':{}}
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
for name in paths:
 p=root/name;assert not p.is_symlink()
 result['files'][name]={'sha256':digest(p),'data':base64.b64encode(p.read_bytes()).decode() if p.is_file() else None}
for name in ['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php','app/ClubUnio/Services/OwnerSupport.php','app/ClubUnio/Services/TenantAiGateway.php','app/ClubUnio/Services/PermissionCatalog.php','app/ClubUnio/Http/RequirePlatformAdministrator.php','app/ClubUnio/Http/RequireStrongWebSession.php','app/ClubUnio/Http/OwnerSupportMiddleware.php']:
 result['protected'][name]=digest(root/name)
print(json.dumps(result))
'''
    live=json.loads(subprocess.check_output(SSH+['sudo -n python3 -c '+shlex.quote(remote)],input=json.dumps(paths).encode()))
    baseline={'release':live['release'],'source_base':git('rev-parse','HEAD').decode().strip(),'files':{},'protected':live['protected']}
    conflicts=[]
    for name in paths:
        target=OUT/'candidate'/name;target.parent.mkdir(parents=True,exist_ok=True)
        data=normal((ROOT/name).read_bytes());target.write_bytes(data)
        before=live['files'][name];baseline['files'][name]=before['sha256']
        if before['data'] is None:continue
        native=normal(base64.b64decode(before['data']))
        (OUT/'before'/name).parent.mkdir(parents=True,exist_ok=True);(OUT/'before'/name).write_bytes(base64.b64decode(before['data']))
        base=subprocess.run(['git','-C',str(ROOT),'show','HEAD:'+name],capture_output=True)
        assert base.returncode==0,'Unexpected native-only file: '+name
        base=normal(base.stdout)
        if base==native:continue
        (OUT/'merge-base').write_bytes(base);(OUT/'merge-native').write_bytes(native)
        result=subprocess.run(['git','merge-file','-p',str(target),str(OUT/'merge-base'),str(OUT/'merge-native')],capture_output=True)
        target.write_bytes(result.stdout)
        if result.returncode:conflicts.append(name)
    (OUT/'baseline.json').write_text(json.dumps(baseline,indent=2))
    if conflicts:raise RuntimeError('Review native conflicts: '+', '.join(conflicts))
    package()

if __name__=='__main__':
    import sys
    package() if '--package-reviewed' in sys.argv else snapshot()
