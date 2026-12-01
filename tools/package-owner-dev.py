"""Snapshot native DEV and three-way merge only the reviewed Owner commit."""
import argparse
import base64
import difflib
import hashlib
import io
import json
from pathlib import Path
import re
import shlex
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'storage/framework/testing/owner-dev-release'
REVISION = '1d0f310bb7ec977f2fcb39103522943e5d54dbc0'
SSH = ['ssh','-o','BatchMode=yes','-o','ConnectTimeout=10','admin@svs-pi-server']

def git(*args):
    return subprocess.check_output(['git','-C',str(ROOT),*args])

def normalized(value):
    return value.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.').replace(b'search_path=pg_catalog,clubora',b'search_path=pg_catalog,clubunio')

def digest(value):
    return hashlib.sha256(value).hexdigest()

def snapshot():
    if (OUT/'baseline.json').exists():
        raise RuntimeError('Existing snapshot; inspect it instead of replacing the baseline')
    OUT.mkdir(parents=True,exist_ok=True)
    paths = git('diff-tree','--no-commit-id','--name-only','-r',REVISION).decode().splitlines()
    paths = [p for p in paths if p.startswith(('app/','bootstrap/','lang/','routes/','resources/','public/','database/clubunio/'))]
    remote = r'''
import base64,hashlib,json,pathlib,re,sys
paths=json.load(sys.stdin)
current=pathlib.Path('/var/www/svs-laravel/current').resolve()
assert re.fullmatch(r'/var/www/svs-laravel/releases/[a-zA-Z0-9-]+',str(current))
result={'previous':str(current),'files':{},'protected':{}}
for name in paths:
 p=current/name
 assert not p.is_symlink(),name
 if p.is_file():
  data=p.read_bytes(); result['files'][name]={'sha256':hashlib.sha256(data).hexdigest(),'data':base64.b64encode(data).decode()}
 else:
  assert not p.exists(); result['files'][name]={'sha256':None,'data':None}
for name in ['.env','bootstrap/cache/config.php','config/clubunio-security.php','app/ClubUnio/Services/KeycloakLogoutState.php','app/ClubUnio/Services/TenantAiGateway.php','app/ClubUnio/Services/PermissionCatalog.php','app/ClubUnio/Services/UseClubWorkspace.php']:
 p=current/name
 result['protected'][name]=hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
print(json.dumps(result))
'''
    actual = json.loads(subprocess.check_output(SSH+['python3 -c '+shlex.quote(remote)],input=json.dumps(paths).encode()))
    conflicts=[]
    baseline={k:v for k,v in actual.items() if k!='files'}
    baseline['revision']=REVISION
    baseline['files']={}
    for name in paths:
        new = normalized(git('show',REVISION+':'+name))
        before=actual['files'][name]
        baseline['files'][name]=before['sha256']
        target=OUT/'candidate'/name
        target.parent.mkdir(parents=True,exist_ok=True)
        if before['data'] is None:
            target.write_bytes(new)
            continue
        old=base64.b64decode(before['data'])
        original=OUT/'before'/name
        original.parent.mkdir(parents=True,exist_ok=True)
        original.write_bytes(old)
        try:
            base=normalized(git('show',REVISION+'^:'+name))
        except subprocess.CalledProcessError:
            if normalized(old)!=new: raise RuntimeError('Unexpected existing new file: '+name)
            target.write_bytes(old)
            continue
        temp=OUT/'merge'
        temp.mkdir(exist_ok=True)
        for key,value in [('native',old.replace(b'\r\n',b'\n')),('base',base),('owner',new)]:
            (temp/key).write_bytes(value)
        merged=subprocess.run(['git','merge-file','--diff3','-p',str(temp/'native'),str(temp/'base'),str(temp/'owner')],capture_output=True)
        if merged.returncode<0 or merged.returncode>127: raise RuntimeError('Merge failed: '+name)
        target.write_bytes(merged.stdout)
        if merged.returncode: conflicts.append(name)
    (OUT/'baseline.json').write_text(json.dumps(baseline,indent=2))
    (OUT/'conflicts.json').write_text(json.dumps(conflicts,indent=2))
    print(json.dumps({'previous':actual['previous'],'files':len(paths),'conflicts':conflicts},indent=2))

def package():
    baseline=json.loads((OUT/'baseline.json').read_text())
    for name in baseline['files']:
        data=(OUT/'candidate'/name).read_bytes()
        if any(marker in data for marker in [b'<<<<<<< ',b'||||||| ',b'>>>>>>> ']):
            raise RuntimeError('Unresolved conflict: '+name)
    manifest={name:digest((OUT/'candidate'/name).read_bytes()) for name in baseline['files']}
    for name in ['tools/owner-platform-dev-qa.php','tools/owner-support-dev-qa.php','tools/owner-platform-render-dev-qa.php','deploy/emit-owner-platform-dev.php']:
        source=ROOT/name
        if not source.is_file(): raise RuntimeError('Missing reviewed deployment helper: '+name)
        data=normalized(source.read_bytes())
        target=OUT/'candidate'/name
        target.parent.mkdir(parents=True,exist_ok=True)
        target.write_bytes(data)
        manifest[name]=digest(data)
    (OUT/'manifest.json').write_text(json.dumps(manifest,indent=2))
    with tarfile.open(OUT/'owner-dev.tar.gz','w:gz') as archive:
        for name in manifest:
            data=(OUT/'candidate'/name).read_bytes()
            info=tarfile.TarInfo(name); info.mode=0o644; info.size=len(data)
            archive.addfile(info,io.BytesIO(data))
    print(json.dumps({'files':len(manifest),'archive_sha256':digest((OUT/'owner-dev.tar.gz').read_bytes())}))

def resolve_native():
    name='app/ClubUnio/Services/CampaignMailQueue.php'
    old=(OUT/'before'/name).read_text()
    needle="                $sent = Mail::mailer('clubunio_test')->send("
    assert old.count(needle)==1
    new=old.replace(needle,"                $mailSettings = app(TenantMailSettings::class);\n                $fromAddress = $mailSettings->fromAddress($tenant->id);\n                $sent = $mailSettings->mailer($tenant->id)->send(")
    assert new.count('function ($message) use ($copy, $html) {')==1
    new=new.replace('function ($message) use ($copy, $html) {','function ($message) use ($copy, $html, $fromAddress) {')
    assert new.count("$message->from(config('clubunio-integrations.from'))")==1
    new=new.replace("$message->from(config('clubunio-integrations.from'))","$message->from($fromAddress)")
    (OUT/'candidate'/name).write_text(new,encoding='utf-8',newline='\n')
    patch=''.join(difflib.unified_diff(old.splitlines(True),new.splitlines(True),fromfile='a/'+name,tofile='b/'+name))
    (ROOT/'deploy/owner-dev-campaign-runtime.patch').write_text(patch,encoding='utf-8',newline='\n')
    # The snapshot preceded this normalization improvement; update only the
    # newly introduced function search_path, not existing native files.
    migration=OUT/'candidate/database/clubunio/2026_12_01_030011_owner_support.php'
    migration.write_bytes(normalized(migration.read_bytes()))
    (OUT/'conflicts.json').write_text('[]\n')
    print('Reviewed native campaign behavior retained; SMTP delta applied; trigger search_path adapted.')

def refresh_reviewed():
    overlay=['app/ClubUnio/Services/OwnerSupport.php','lang/de/owner_support.php','lang/en/owner_support.php',
        'app/ClubUnio/Services/ClubhouseMenuImports.php','app/ClubUnio/Services/ClubhouseReservationAccess.php',
        'app/Livewire/ClubUnio/ClubhouseWorkspace.php','resources/views/clubunio/clubhouse/requests.blade.php',
        'resources/views/clubunio/clubhouse/workspace.blade.php']
    baseline=json.loads((OUT/'baseline.json').read_text())
    extra=[p for p in overlay if p not in baseline['files']]
    remote=r'''
import base64,hashlib,json,pathlib,sys
data=json.load(sys.stdin); app=pathlib.Path('/var/www/svs-laravel/current').resolve()
assert str(app)==data['previous']
out={}
for name in data['paths']:
 p=app/name; assert p.is_file() and not p.is_symlink()
 value=p.read_bytes(); out[name]={'data':base64.b64encode(value).decode(),'sha256':hashlib.sha256(value).hexdigest()}
print(json.dumps(out))
'''
    actual=json.loads(subprocess.check_output(SSH+['python3 -c '+shlex.quote(remote)],input=json.dumps({'previous':baseline['previous'],'paths':extra}).encode())) if extra else {}
    conflicts=[]
    for name in overlay:
        target=OUT/'candidate'/name; target.parent.mkdir(parents=True,exist_ok=True)
        new=normalized((ROOT/name).read_bytes())
        if baseline['files'].get(name) is None and name not in extra:
            target.write_bytes(new)
            continue
        if name in extra:
            old=base64.b64decode(actual[name]['data'])
            baseline['files'][name]=actual[name]['sha256']
            original=OUT/'before'/name; original.parent.mkdir(parents=True,exist_ok=True); original.write_bytes(old)
        else:
            old=(OUT/'before'/name).read_bytes()
        base=normalized(git('show','HEAD:'+name))
        temp=OUT/'merge'
        for key,value in [('native',old.replace(b'\r\n',b'\n')),('base',base),('owner',new)]: (temp/key).write_bytes(value)
        merged=subprocess.run(['git','merge-file','--diff3','-p',str(temp/'native'),str(temp/'base'),str(temp/'owner')],capture_output=True)
        if merged.returncode<0 or merged.returncode>127: raise RuntimeError('Failed extra native merge: '+name)
        target.write_bytes(merged.stdout)
        if merged.returncode: conflicts.append(name)
    baseline['reviewed_overlay']=overlay
    (OUT/'baseline.json').write_text(json.dumps(baseline,indent=2))
    (OUT/'conflicts.json').write_text(json.dumps(conflicts,indent=2))
    print(json.dumps({'overlay_files':len(overlay),'extra_native_files':len(extra),'conflicts':conflicts}))

if __name__=='__main__':
    parser=argparse.ArgumentParser(); parser.add_argument('operation',choices=['snapshot','resolve-native','refresh-reviewed','package'])
    args=parser.parse_args()
    {'snapshot':snapshot,'resolve-native':resolve_native,'refresh-reviewed':refresh_reviewed,'package':package}[args.operation]()
