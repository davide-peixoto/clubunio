"""Pinned delivery interlock rollout; PROD exclusively through its mandatory import gate."""
import hashlib,json,pathlib,runpy,shlex,subprocess,sys
ROOT=pathlib.Path(__file__).resolve().parents[1]
remote=runpy.run_path(str(ROOT/'tools/onboarding-runtime-inspect.py'))['remote']
env,mode=sys.argv[1:];assert env in ['dev','stage','prod']
assert mode in ['prepare','deploy','make','inspect','seal','apply']
dev=env=='dev';host='admin@svs-pi-server'if dev else'root@vps.clubunio.com'
home='/tmp/clubunio-message-delivery-direct-20261204'if dev else'/root/clubunio-releases/message-delivery-direct-'+env+'-20261204'
work=ROOT/'storage/framework/testing/message-delivery-direct-20261204';payload=work/('release-'+env+'.json')
if mode=='prepare':
 subprocess.run([sys.executable,str(ROOT/'tools/message-delivery-direct-release.py'),env],check=True)
 remote(host,'import pathlib,json;p=pathlib.Path('+repr(home)+');p.mkdir(parents=True,exist_ok=True,mode=0o700);print(json.dumps(True))',dev)
 for local,name in [(payload,'payload.json'),(ROOT/'deploy/message-delivery-direct-owner-20261204.py','owner.py')]:
  subprocess.run(['scp','-q',str(local),host+':'+('/tmp/message-delivery-direct-'+name if dev else home+'/'+name)],capture_output=True,check=True)
  if dev:remote(host,'import pathlib,shutil,json;p=pathlib.Path('+repr('/tmp/message-delivery-direct-'+name)+');shutil.move(str(p),'+repr(home+'/'+name)+');print(json.dumps(True))',True)
 print(json.dumps({'target':env,'uploaded':True}));sys.exit(0)
if mode=='deploy':
 assert env!='prod','PROD requires gate apply'
 code="import subprocess,json,pathlib;r=subprocess.run(['/usr/bin/python3',"+repr(home+'/owner.py')+","+repr(env)+","+repr(home+'/payload.json')+","+repr(hashlib.sha256(payload.read_bytes()).hexdigest())+"],capture_output=True);pathlib.Path("+repr(home+'/private-deploy.log')+").write_bytes(r.stdout+r.stderr);assert r.returncode==0,'Owner stopped; private diagnostics retained';print(r.stdout.decode())"
 result=remote(host,code,dev,timeout=300)
elif mode=='make':
 assert env=='prod'
 code=r'''
import json,pathlib,hashlib,datetime,uuid
h=pathlib.Path(HOME);r=pathlib.Path('/root/clubunio-svs-production');app=pathlib.Path('/home/runcloud/webapps/ClubUnioProd')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
payload=h/'payload.json';m=json.loads(payload.read_text());runtime=json.loads((r/'runtime-files.json').read_text());assert all(sha(app/n)==v for n,v in runtime.items()),'Unreviewed runtime drift'
assert all((sha(app/n)if(app/n).exists()else None)==v for n,v in m['before'].items()),'Concurrent source change'
import base64
expected={n:hashlib.sha256(base64.b64decode(m['files'][n])).hexdigest()if n in m['files']else v for n,v in runtime.items()}
snapshots=sorted((r/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)
snapshot=next(p for p in snapshots if(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
owner=h/'owner.py';gate=r/'release-gate/prod-release-svs-gate.py'
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':sha(gate),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':None,'migration_live_sql':None,'artifacts':{str(p):sha(p)for p in [owner,payload]},'expected_runtime':expected,'commands':[['/usr/bin/python3',str(owner),'prod',str(payload),sha(payload)]]}
(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id'],'snapshot_utc':json.loads(snapshot.read_text())['completed_utc']}))
'''.replace('HOME',repr(home))
 result=remote(host,code)
else:
 assert env=='prod'
 code=r'''
import pathlib,json,subprocess
h=pathlib.Path(HOME);mode=MODE
if mode=='seal':
 result=json.loads((h/'gate-inspect.json').read_text());p=pathlib.Path(result['private_proof']);before=json.loads((p.parent/'schema-before.json').read_text());after=json.loads((p.parent/'schema-candidate.json').read_text());assert before==after,'Unexpected code-only schema change'
 plan=json.loads((h/'plan.json').read_text());plan['expected_schema_sha256']=result['schema_sha256'];(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'sealed':True,'schema_sha256':result['schema_sha256'],'migrations':len(after['migrations'])}));raise SystemExit(0)
r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',mode,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+mode+'-private.log')).write_bytes(r.stdout+r.stderr);assert r.returncode==0,'Release gate stopped; private diagnostics retained'
result=json.loads(r.stdout);(h/('gate-'+mode+'.json')).write_text(json.dumps(result,indent=2));print(json.dumps(result))
'''.replace('HOME',repr(home)).replace('MODE',repr(mode))
 result=remote(host,code,timeout=1800)
out=ROOT/'deploy/evidence/message-delivery-direct-20261204';out.mkdir(parents=True,exist_ok=True)
(out/(env+'-'+mode+'.json')).write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
