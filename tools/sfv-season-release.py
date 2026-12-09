"""Execute only the prepared SFV delta; PROD is always behind the existing release gate."""
import hashlib
import json
from pathlib import Path
import runpy
import sys

ROOT = Path(__file__).resolve().parents[1]
WORK = ROOT / 'storage/framework/testing/sfv-season-release-20261207'
EVIDENCE = ROOT / 'deploy/evidence/sfv-season-release-20261207'
remote = runpy.run_path(str(ROOT / 'tools/onboarding-runtime-inspect.py'))['remote']


def main():
    env, mode = sys.argv[1:]
    assert env in ['dev', 'stage', 'prod']
    assert mode in ['deploy', 'copy', 'make', 'inspect', 'seal', 'check', 'apply', 'deny-direct']
    dev = env == 'dev'; host = 'admin@svs-pi-server' if dev else 'root@vps.clubunio.com'
    home = '/tmp/clubunio-sfv-season-release-20261207' if dev else '/root/clubunio-releases/sfv-season-release-20261207'
    if mode in ['deploy', 'deny-direct']:
        assert (mode == 'deploy' and env in ['dev', 'stage']) or (mode == 'deny-direct' and env == 'prod')
        command = json.loads((WORK / ('command-'+env+'.json')).read_text())
        code = r'''
from pathlib import Path
import subprocess,json,os
h=Path(HOME);cmd=COMMAND;denied=DENIED
env=os.environ.copy();env.pop('CLUBUNIO_SVS_RELEASE_TICKET',None)
r=subprocess.run(cmd,capture_output=True,env=env);(h/('deny-direct-private.log'if denied else 'deploy-'+TARGET+'-private.log')).write_bytes(r.stdout+r.stderr)
if denied:
 assert r.returncode!=0 and b'wrapper ticket required' in r.stderr
 print(json.dumps({'target':'prod','direct_without_ticket':'denied','live_changed':False}))
else:
 assert r.returncode==0,'Native owner validation stopped; private diagnostic retained'
 print(r.stdout.decode())
'''.replace('HOME', repr(home)).replace('COMMAND', repr(command)).replace('DENIED', repr(mode == 'deny-direct')).replace('TARGET', repr(env))
        result = remote(host, code, sudo=dev, timeout=180)
    elif mode == 'copy':
        assert env == 'prod'
        pin = hashlib.sha256((WORK / 'payload-prod.json').read_bytes()).hexdigest()
        result = remote(host, r'''
from pathlib import Path
import subprocess,json
h=Path(HOME);r=subprocess.run(['/usr/bin/python3',str(h/'copy.py'),str(h/'payload-prod.json'),PIN],capture_output=True);(h/'native-copy-private.log').write_bytes(r.stdout+r.stderr)
assert r.returncode==0,'Native copy stopped; private diagnostic retained'
print(r.stdout.decode())
'''.replace('HOME', repr(home)).replace('PIN', repr(pin)), timeout=180)
    elif mode == 'make':
        assert env == 'prod'
        snapshot = json.loads((WORK / 'snapshot.json').read_text())['snapshot_dir']
        result = remote(host, r'''
from pathlib import Path
import json,hashlib,uuid,time,base64,datetime,os
os.umask(0o077);h=Path(HOME);r=Path('/root/clubunio-svs-production');app=Path('/home/runcloud/webapps/ClubUnioProd')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
p=h/'payload-prod.json';m=json.loads(p.read_text());proof=h/'copy-proof.json';q=json.loads(proof.read_text())
assert q['source_commit']==m['source_commit'] and q['copy_removed'] and not q['qa']['failed'] and q['qa']['rollback']
assert q['files']=={n:hashlib.sha256(base64.b64decode(b)).hexdigest()for n,b in m['files'].items()}
assert 0<=time.time()-q['completed_epoch']<=10800
runtime=json.loads((r/'runtime-files.json').read_text());assert all(sha(app/n)==v for n,v in runtime.items()),'Unreviewed importer runtime drift'
assert all((sha(app/n)if(app/n).is_file()else None)==v for n,v in m['before'].items()),'Concurrent feature source change'
snapshot=Path(SNAPSHOT);s=json.loads((snapshot/'manifest.json').read_text());assert 0<=(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(s['completed_utc'])).total_seconds()<=10800
m['copy_proof']={'path':str(proof),'sha256':sha(proof)};p.write_text(json.dumps(m));p.chmod(0o600)
owner=h/'source.py';gate=r/'release-gate/prod-release-svs-gate.py'
command=['/usr/bin/python3',str(owner),'prod',str(p),sha(p)]
artifacts=[owner,p,proof,h/'copy.py']
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':sha(gate),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot),'migration_sql':None,'migration_live_sql':None,'artifacts':{str(a):sha(a)for a in artifacts},'expected_runtime':runtime,'commands':[command]}
(h/'plan.json').write_text(json.dumps(plan,indent=2))
print(json.dumps({'prepared':True,'release_id':plan['release_id'],'source_commit':m['source_commit'],'command':command,'snapshot_utc':s['completed_utc'],'runtime_files':len(runtime)}))
'''.replace('HOME', repr(home)).replace('SNAPSHOT', repr(snapshot)))
        (WORK / 'command-prod.json').write_text(json.dumps(result['command']))
    else:
        assert env == 'prod'
        result = remote(host, r'''
from pathlib import Path
import json,subprocess
h=Path(HOME);mode=MODE
if mode=='seal':
 result=json.loads((h/'gate-inspect.json').read_text());p=Path(result['private_proof']);before=json.loads((p.parent/'schema-before.json').read_text());after=json.loads((p.parent/'schema-candidate.json').read_text());assert before==after,'Unexpected code-only schema change'
 plan=json.loads((h/'plan.json').read_text());plan['expected_schema_sha256']=result['schema_sha256'];(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'sealed':True,'schema_sha256':result['schema_sha256'],'migrations':len(after['migrations'])}));raise SystemExit(0)
r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',mode,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+mode+'-private.log')).write_bytes(r.stdout+r.stderr);assert r.returncode==0,'PROD gate stopped; private diagnostic retained'
result=json.loads(r.stdout);(h/('gate-'+mode+'.json')).write_text(json.dumps(result,indent=2));print(json.dumps(result))
'''.replace('HOME', repr(home)).replace('MODE', repr(mode)), timeout=900)
    EVIDENCE.mkdir(parents=True, exist_ok=True)
    (EVIDENCE / (env+'-'+mode+'.json')).write_text(json.dumps(result, indent=2)+'\n', encoding='utf-8')
    print(json.dumps(result))


if __name__ == '__main__':
    main()
