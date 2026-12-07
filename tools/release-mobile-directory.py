"""Prepare and promote only the reviewed member classification / My Teams deltas."""
import base64
import hashlib
import json
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
remote = runpy.run_path(str(ROOT/'tools/onboarding-runtime-inspect.py'))['remote']
HOST = 'root@vps.clubunio.com'
HOME = '/root/clubunio-releases/mobile-directory-20261207'
WORK = ROOT/'storage/app/private/mobile-directory-20261207'
TEAM = 'd6c9420bfafa424d7964d41d9b79ea5c15ccf2dc'
MEMBERS = '782059e91ba077e4c6c81f505bf7e1af8c58cded'
FILES = runpy.run_path(str(ROOT/'deploy/mobile-directory-source-20261207.py'))['FILES']


def digest(content):
    return hashlib.sha256(content).hexdigest()


def git(ref, name):
    result = subprocess.run(['git', 'show', ref+':'+name], cwd=ROOT, capture_output=True)
    return None if result.returncode else result.stdout.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')



def merge_source(name, old, base, new):
    if name in ['lang/de.json', 'lang/en.json']:
        current, original, changed = json.loads(old), json.loads(base), json.loads(new)
        for key, value in changed.items():
            if original.get(key) != value:
                assert key not in current or current[key] == value, 'Native translation conflict: '+key
                current[key] = value
        content = (json.dumps(current, ensure_ascii=False, indent=4)+'\n').encode()
    elif base is None:
        assert old is None or old.replace(b'\r\n', b'\n') == new, 'Unexpected existing new source: '+name
        content = new
    else:
        assert old is not None, 'Missing native base: '+name
        with tempfile.TemporaryDirectory() as folder:
            paths = [Path(folder)/item for item in ['native', 'base', 'feature']]
            for path, content in zip(paths, [old.replace(b'\r\n', b'\n'), base, new]):
                path.write_bytes(content)
            result = subprocess.run(['git', 'merge-file', '--stdout', *map(str, paths)], capture_output=True)
            if result.returncode:
                WORK.mkdir(parents=True, exist_ok=True)
                (WORK/(Path(name).name+'.conflict')).write_bytes(result.stdout)
                raise RuntimeError('Native three-way conflict requires review: '+name)
            content = result.stdout
    return content

def prepare(env):
    WORK.mkdir(parents=True, exist_ok=True)
    code = "from pathlib import Path;import json,base64;r=Path('/home/runcloud/webapps/ClubUnio"+env.capitalize()+"');print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in "+repr(sorted(FILES))+"}))"
    native = remote(HOST, code)
    files, before = {}, {}
    for name in sorted(FILES):
        old = base64.b64decode(native[name]) if native[name] is not None else None
        before[name] = digest(old) if old is not None else None
        feature = MEMBERS if Path(name).name in ['MobileMemberController.php', 'MobileMemberData.php', 'MobileMemberDirectoryData.php'] else TEAM
        base, new = git(feature+'^', name), git(feature, name)
        if name == 'tools/mobile-directory-native-qa.php':
            new = (ROOT/name).read_bytes().replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')
        assert new is not None
        content = merge_source(name, old, base, new)
        files[name] = base64.b64encode(content).decode()
    commit = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT).decode().strip()
    payload = WORK/(env+'-payload.json')
    payload.write_text(json.dumps(dict(target=env, source_commit=commit, files=files, before=before)), encoding='utf-8')
    remote(HOST, 'from pathlib import Path;import json;p=Path('+repr(HOME)+');p.mkdir(mode=0o700,parents=True,exist_ok=True);print("{}")')
    for source, dest in [(payload, env+'-payload.json'), (ROOT/'deploy/mobile-directory-source-20261207.py', 'owner.py')]:
        subprocess.run(['scp', '-q', str(source), HOST+':'+HOME+'/'+dest], check=True, capture_output=True)
    remote(HOST, 'from pathlib import Path;import json;p=Path('+repr(HOME)+');[(p/n).chmod(0o600)for n in ["owner.py",'+repr(env+'-payload.json')+']];print("{}")')
    print(json.dumps(dict(target=env, files=len(files), prepared=True, source_commit=commit)))


def execute(env, mode):
    if mode == 'make':
        assert env == 'prod'
        code = '''from pathlib import Path
import json,hashlib,base64,uuid,datetime
h=Path(HOME);r=Path('/root/clubunio-svs-production');app=Path('/home/runcloud/webapps/ClubUnioProd')
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
payload=h/'prod-payload.json';m=json.loads(payload.read_text());runtime=json.loads((r/'runtime-files.json').read_text())
assert all(sha(app/n)==v for n,v in runtime.items()),'Unreviewed runtime drift'
assert all((sha(app/n)if(app/n).is_file()else None)==v for n,v in m['before'].items()),'Concurrent source update'
snapshot=next(p for p in sorted((r/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)if 0<=(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
owner=h/'owner.py';expected={n:hashlib.sha256(base64.b64decode(m['files'][n])).hexdigest()if n in m['files']else v for n,v in runtime.items()}
proof=h/'prod/rehearse.json'
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':sha(r/'release-gate/prod-release-svs-gate.py'),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':None,'migration_live_sql':None,'artifacts':{str(p):sha(p)for p in [payload,owner,proof]},'expected_runtime':expected,'commands':[['/usr/bin/python3',str(owner),'prod','apply',str(payload),sha(payload)]]}
(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id']}))
'''
    elif mode == 'seal':
        code = '''from pathlib import Path
import json
h=Path(HOME);inspection=json.loads((h/'gate-inspect.json').read_text());proof=Path(inspection['private_proof'])
before=json.loads((proof.parent/'schema-before.json').read_text());after=json.loads((proof.parent/'schema-candidate.json').read_text())
assert before==after,'Unexpected code-only schema difference'
plan=json.loads((h/'plan.json').read_text());plan['expected_schema_sha256']=inspection['schema_sha256'];(h/'plan.json').write_text(json.dumps(plan,indent=2))
print(json.dumps({'sealed':True,'schema_sha256':inspection['schema_sha256'],'migrations':len(after['migrations'])}))
'''
    else:
        code = '''from pathlib import Path
import json,subprocess,hashlib
h=Path(HOME);env=ENV;mode=MODE
if mode in ['inspect','check'] or (mode=='apply' and env=='prod'):
 command=['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',mode,'--plan',str(h/'plan.json')];label='gate-'+mode
else:
 payload=h/(env+'-payload.json');pin=hashlib.sha256(payload.read_bytes()).hexdigest();command=['/usr/bin/python3',str(h/'owner.py'),env,mode,str(payload),pin];label=env+'-'+mode
result=subprocess.run(command,capture_output=True);(h/(label+'-private.log')).write_bytes(result.stdout+result.stderr)
assert result.returncode==0,'Native release stopped; private diagnostics retained'
receipt=json.loads(result.stdout);(h/(label+'.json')).write_text(json.dumps(receipt,indent=2));print(json.dumps(receipt))
'''
    result = remote(HOST, code.replace('HOME', repr(HOME)).replace('ENV', repr(env)).replace('MODE', repr(mode)), timeout=2400)
    (WORK/(env+'-'+mode+'.json')).write_text(json.dumps(result, indent=2), encoding='utf-8')
    # Only sanitized counts, hashes and proof paths; never print source/member/config contents.
    print(json.dumps(result))


if __name__ == '__main__':
    environment, action = sys.argv[1:]
    assert environment in ['stage', 'prod'] and action in ['prepare', 'rehearse', 'apply', 'make', 'inspect', 'check', 'seal']
    assert environment == 'prod' or action in ['prepare', 'rehearse', 'apply']
    prepare(environment) if action == 'prepare' else execute(environment, action)
