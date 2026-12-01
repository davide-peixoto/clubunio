"""Prepare the current reviewed platform UI delta against pinned native DEV sources."""
import base64
import argparse
import hashlib
import io
import json
from pathlib import Path
import shlex
import subprocess
import tarfile

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'storage/framework/testing/platform-redesign-release'
SSH=['ssh','-o','BatchMode=yes','-o','ConnectTimeout=10','admin@svs-pi-server']

def git(*args): return subprocess.check_output(['git','-C',str(ROOT),*args])
def normalized(data): return data.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
def sha(data): return hashlib.sha256(data).hexdigest()

def main():
    global OUT
    parser=argparse.ArgumentParser()
    parser.add_argument('--refinement', action='store_true')
    args=parser.parse_args()
    previous=OUT
    if args.refinement: OUT=OUT/'refinement-1'
    assert not (OUT/'baseline.json').exists() and not (OUT/'candidate').exists(), 'Existing snapshot; do not silently replace the deployment baseline'
    OUT.mkdir(parents=True,exist_ok=True)
    names=set(git('diff','--name-only','HEAD').decode().splitlines())
    names.update(git('ls-files','--others','--exclude-standard').decode().splitlines())
    names=sorted(n for n in names if n.startswith(('resources/views/clubunio/platform/','resources/views/clubunio/support/owner-launch','resources/js/platform-','public/css/clubunio-owner','public/js/clubunio-owner','lang/')) or n=='app/ClubUnio/Http/PlatformAdministrationController.php')
    previous_manifest=json.loads((previous/'manifest.json').read_text()) if args.refinement else {}
    if args.refinement:
        names=[n for n in names if n in previous_manifest and normalized((ROOT/n).read_bytes()) != (previous/'candidate'/n).read_bytes()]
    remote=r'''
import base64,hashlib,json,pathlib,re,sys
paths=json.load(sys.stdin)
root=pathlib.Path('/var/www/svs-laravel/current').resolve()
assert re.fullmatch('/var/www/svs-laravel/releases/[a-zA-Z0-9-]+',str(root))
result={'release':str(root),'files':{},'protected':{}}
def digest(p): return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
for name in paths:
 p=root/name; assert not p.is_symlink()
 result['files'][name]={'sha256':digest(p),'data':base64.b64encode(p.read_bytes()).decode() if p.is_file() else None}
for name in ['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php','config/clubunio-security.php','app/ClubUnio/Services/OwnerSupport.php','app/ClubUnio/Http/Middleware/RequirePlatformAdministrator.php']:
 result['protected'][name]=digest(root/name)
print(json.dumps(result))
'''
    snapshot=json.loads(subprocess.check_output(SSH+['sudo -n python3 -c '+shlex.quote(remote)],input=json.dumps(names).encode()))
    baseline={'release':snapshot['release'],'files':{},'protected':snapshot['protected'],'source_base':git('rev-parse','HEAD').decode().strip()}
    manifest={}; conflicts=[]
    for name in names:
        before=snapshot['files'][name]
        baseline['files'][name]=before['sha256']
        data=normalized((ROOT/name).read_bytes())
        target=OUT/'candidate'/name
        target.parent.mkdir(parents=True,exist_ok=True)
        target.write_bytes(data)
        if args.refinement:
            assert before['sha256']==previous_manifest[name], 'Installed source changed since original rollout: '+name
            manifest[name]=sha(data)
            continue
        if before['data'] is not None:
            live=normalized(base64.b64decode(before['data']))
            base=subprocess.run(['git','-C',str(ROOT),'show','HEAD:'+name],capture_output=True)
            assert base.returncode==0, 'Unexpected existing native-only source: '+name
            base=normalized(base.stdout)
            if live!=base:
                (OUT/'native').write_bytes(live); (OUT/'base').write_bytes(base)
                merge=subprocess.run(['git','merge-file','-p',str(target),str(OUT/'base'),str(OUT/'native')],capture_output=True)
                if merge.returncode: conflicts.append(name)
                else: target.write_bytes(merge.stdout)
        manifest[name]=sha(target.read_bytes())
    (OUT/'baseline.json').write_text(json.dumps(baseline,indent=2))
    if conflicts: raise RuntimeError('Review native merge conflicts: '+', '.join(conflicts))
    (OUT/'manifest.json').write_text(json.dumps(manifest,indent=2))
    with tarfile.open(OUT/'redesign.tar.gz','w:gz') as archive:
        for name in manifest:
            data=(OUT/'candidate'/name).read_bytes()
            member=tarfile.TarInfo(name); member.size=len(data); member.mode=0o640
            archive.addfile(member,io.BytesIO(data))
    print(json.dumps({'prepared':True,'files':len(names),'native_variants_preserved':True,'bundle_sha256':sha((OUT/'redesign.tar.gz').read_bytes())}))

if __name__=='__main__': main()
