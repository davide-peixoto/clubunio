"""Direct Windows transport for the scoped registration UI release. No business import."""
import base64
import hashlib
import json
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
WORK = ROOT / 'storage/app/private/registration-list-ui-20261210'
COMMON = runpy.run_path(str(ROOT / 'tools/main-runtime-promotion.py'))
remote, upload, SSH = COMMON['remote'], COMMON['upload'], COMMON['SSH']
NAMES = ['app/ClubUnio/Resources/RegistrationResource.php', 'lang/de/registration_ui.php', 'lang/en/registration_ui.php']
BASE = 'ec96820c'
FIRST_UI = '880e6cf1'


def sha(content):
    return hashlib.sha256(content).hexdigest()


def main():
    env, mode = sys.argv[1:]
    assert env in ['dev', 'stage', 'prod'] and mode in ['inventory', 'prepare', 'qa', 'install', 'make', 'inspect', 'seal', 'check', 'apply']
    WORK.mkdir(parents=True, exist_ok=True)
    home = '/root/clubunio-releases/registration-list-ui-' + env + '-20261210'
    host = 'admin@svs-pi-server' if env == 'dev' else 'root@vps.clubunio.com'
    root = '/var/www/svs-laravel/current' if env == 'dev' else '/home/runcloud/webapps/ClubUnio' + env.capitalize()
    if mode == 'inventory':
        code = """from pathlib import Path
import base64,hashlib,json,subprocess
r=Path(ROOT).resolve();names=NAMES
protected={n:hashlib.sha256((r/n).read_bytes()).hexdigest()if(r/n).is_file()else None for n in ['.env','.env.postgresql.local','bootstrap/cache/config.php','composer.lock']}
print(json.dumps({'root':str(r),'files':{n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in names},'protected':protected}))
""".replace('ROOT', repr(root)).replace('NAMES', repr(NAMES))
        data = remote(host, code, sudo=env == 'dev')
        (WORK / (env + '-inventory.json')).write_text(json.dumps(data))
        print(json.dumps({'target': env, 'inventoried': True, 'files': {n: sha(base64.b64decode(b)) if b else None for n, b in data['files'].items()}}))
        return
    if mode == 'prepare':
        inventory = json.loads((WORK / (env + '-inventory.json')).read_text())
        commit = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT, text=True).strip()
        base = subprocess.check_output(['git', 'rev-parse', BASE + '^{commit}'], cwd=ROOT, text=True).strip()
        files, before = {}, {}
        for name in NAMES:
            content = subprocess.check_output(['git', 'show', commit + ':' + name], cwd=ROOT).replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')
            native = base64.b64decode(inventory['files'][name]) if inventory['files'][name] else None
            before[name] = sha(native) if native is not None else None
            if name.endswith('RegistrationResource.php') and native is not None:
                previous = subprocess.check_output(['git', 'show', base + ':' + name], cwd=ROOT).replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')
                initial_ui = subprocess.check_output(['git', 'show', FIRST_UI + ':' + name], cwd=ROOT).replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')
                if native.replace(b'\r\n', b'\n') == initial_ui:
                    previous = initial_ui
                if native.replace(b'\r\n', b'\n') == content:
                    previous = content
                with tempfile.TemporaryDirectory(dir=WORK) as folder:
                    paths = [Path(folder) / n for n in ['native', 'base', 'candidate']]
                    for path, data in zip(paths, [native.replace(b'\r\n', b'\n'), previous, content]):
                        path.write_bytes(data)
                    result = subprocess.run(['git', 'merge-file', '-p', *map(str, paths)], capture_output=True, cwd=ROOT)
                    assert result.returncode == 0, 'Native registration differences require explicit review'
                    content = result.stdout
                assert b'private static function organizeRecordActions' in content, 'Missing registration UI delta'
            elif native is not None:
                assert native.replace(b'\r\n', b'\n') == content, 'Existing UI translations require review'
            files[name] = content
        manifest = {'target': env, 'source_commit': commit, 'base_commit': base, 'tenant_id': {'dev': 4, 'stage': 3, 'prod': 12}[env],
                    'files': {n: base64.b64encode(b).decode() for n, b in files.items()},
                    'hashes': {n: sha(b) for n, b in files.items()}, 'before': before, 'protected': inventory['protected']}
        payload = json.dumps(manifest, indent=2).encode()
        (WORK / (env + '-payload.json')).write_bytes(payload)
        parts = {'payload.json': payload, 'owner.py': (ROOT / 'deploy/registration-list-ui/owner.py').read_bytes(),
                 'qa.php': (ROOT / 'deploy/registration-list-ui/qa.php').read_bytes()}
        upload(host, home, parts, sudo=env == 'dev')
        if env == 'dev':
            upload('root@vps.clubunio.com', home, parts)
            code = """from pathlib import Path
import io,tarfile,sys
r=Path('/var/www/svs-laravel/current').resolve();b=io.BytesIO()
with tarfile.open(fileobj=b,mode='w:gz')as t:
 for n in ['app','config','routes','resources','lang','database','bootstrap/app.php','bootstrap/providers.php','bootstrap/cache/config.php','composer.json','composer.lock']:
  t.add(r/n,arcname=n)
sys.stdout.buffer.write(b.getvalue())
"""
            archive = subprocess.run(SSH + [host, 'sudo -n python3 -'], input=code.encode(), capture_output=True, check=True, timeout=180).stdout
            upload('root@vps.clubunio.com', home, {'native.tar.gz': archive})
            remote('root@vps.clubunio.com', "from pathlib import Path;import tarfile,json,uuid;p=Path(" + repr(home) + ");d=p/'native';assert not d.is_symlink();\nif d.exists():\n assert d.is_dir() and (d/'bootstrap/app.php').is_file();d.rename(p/('native-before-'+uuid.uuid4().hex))\nd.mkdir(mode=0o700);t=tarfile.open(p/'native.tar.gz');assert all(not Path(x.name).is_absolute() and '..' not in Path(x.name).parts and (x.isfile()or x.isdir())for x in t);t.extractall(d,filter='data');print(json.dumps(True))")
        print(json.dumps({'target': env, 'prepared': True, 'source_commit': commit, 'files': len(files), 'payload_sha256': sha(payload)}))
        return
    if mode in ['qa', 'install']:
        assert not (env == 'prod' and mode == 'install'), 'PROD must use the gate'
        pin = sha((WORK / (env + '-payload.json')).read_bytes())
        destination = 'root@vps.clubunio.com' if mode == 'qa' else host
        if mode == 'qa':
            helpers = {'owner.py': (ROOT / 'deploy/registration-list-ui/owner.py').read_bytes(),
                       'qa.php': (ROOT / 'deploy/registration-list-ui/qa.php').read_bytes()}
            upload(destination, home, helpers)
            if env == 'dev':
                upload(host, home, helpers, sudo=True)
        code = """from pathlib import Path
import subprocess,json
h=Path(HOME);r=subprocess.run(['/usr/bin/python3',str(h/'owner.py'),MODE,ENV,str(h/'payload.json'),PIN],capture_output=True);(h/(MODE+'-private.log')).write_bytes(r.stdout+r.stderr)
assert r.returncode==0,'UI release stopped; inspect private diagnostic'
d=json.loads(r.stdout);print(json.dumps(d))
""".replace('HOME', repr(home)).replace('MODE', repr(mode)).replace('ENV', repr(env)).replace('PIN', repr(pin))
        result = remote(destination, code, sudo=env == 'dev' and mode == 'install', timeout=1800)
        if env == 'dev' and mode == 'qa':
            upload(host, home, {'qa-proof.json': json.dumps(result).encode()}, sudo=True)
    else:
        assert env == 'prod'
        if mode == 'make':
            code = """from pathlib import Path
import hashlib,json,datetime,uuid
h=Path(HOME);r=Path('/root/clubunio-svs-production');a=Path('/home/runcloud/webapps/ClubUnioProd');s=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
m=json.loads((h/'payload.json').read_text());q=json.loads((h/'qa-proof.json').read_text());assert q['payload_sha256']==s(h/'payload.json')and q['visibility_preserved']and q['checks']>=30
runtime=json.loads((r/'runtime-files.json').read_text());assert all(s(a/n)==v for n,v in runtime.items()),'Unreviewed import-runtime drift'
snapshots=sorted((r/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)
snapshot=next(p for p in snapshots if 0<=(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
artifacts=[h/n for n in ['payload.json','qa-proof.json','owner.py','qa.php']]
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':s(r/'release-gate/prod-release-svs-gate.py'),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':None,'migration_live_sql':None,'expected_runtime':{n:m['hashes'].get(n,v)for n,v in runtime.items()},'artifacts':{str(p):s(p)for p in artifacts},'commands':[['/usr/bin/python3',str(h/'owner.py'),'install','prod',str(h/'payload.json'),s(h/'payload.json')]]}
(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id'],'snapshot_utc':json.loads(snapshot.read_text())['completed_utc']}))
"""
        elif mode == 'seal':
            code = """from pathlib import Path
import json
h=Path(HOME);d=json.loads((h/'gate-inspect.json').read_text());p=Path(d['private_proof']).parent
assert json.loads((p/'schema-before.json').read_text())==json.loads((p/'schema-candidate.json').read_text()),'Unexpected schema change'
plan=h/'plan.json';m=json.loads(plan.read_text());m['expected_schema_sha256']=d['schema_sha256'];plan.write_text(json.dumps(m,indent=2));print(json.dumps({'sealed':True,'schema_unchanged':True,'schema_sha256':d['schema_sha256']}))
"""
        else:
            code = """from pathlib import Path
import subprocess,json
h=Path(HOME);r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',MODE,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+MODE+'-private.log')).write_bytes(r.stdout+r.stderr)
assert r.returncode==0,'PROD gate stopped; private diagnostic retained'
d=json.loads(r.stdout);(h/('gate-'+MODE+'.json')).write_text(json.dumps(d,indent=2));print(json.dumps(d))
""".replace('MODE', repr(mode))
        result = remote('root@vps.clubunio.com', code.replace('HOME', repr(home)), timeout=1800)
    public = {k: v for k, v in result.items() if k not in ['private_proof', 'snapshot_dir', 'command', 'ticket', 'permit']}
    out = ROOT / 'deploy/evidence/registration-list-ui-20261210'
    out.mkdir(parents=True, exist_ok=True)
    (out / (env + '-' + mode + '.json')).write_text(json.dumps(public, indent=2) + '\n')
    print(json.dumps(public, indent=2))


if __name__ == '__main__':
    main()
