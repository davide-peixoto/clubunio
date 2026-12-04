"""Create and operate the mandatory sealed PROD gate; never adopt unreviewed live runtime."""
import json,pathlib,runpy,sys
helper=runpy.run_path(str(pathlib.Path(__file__).with_name('registration-onboarding-release.py')))
remote=helper['remote'];home=helper['HOME']
mode=sys.argv[1];assert mode in ['make','inspect','seal','check','apply']
if mode=='make':
 code=r'''
import pathlib,json,hashlib,uuid,datetime
home=pathlib.Path(HOME);root=pathlib.Path('/root/clubunio-svs-production');app=pathlib.Path('/home/runcloud/webapps/ClubUnioProd')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
payload=home/'prod-payload.json';data=json.loads(payload.read_text());ddl=home/'prod-migration.sql'
assert sha(ddl)==data['ddl_sha256']
copy=home/'prod-copy-migration.sql';copy.write_text(ddl.read_text().replace('clubunio_prod','__CLUBUNIO_REHEARSAL_DATABASE__'))
runtime=json.loads((root/'runtime-files.json').read_text());assert all(sha(app/n)==h for n,h in runtime.items()),'Unreviewed live runtime drift'
sources=sorted((root/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)
snapshot=next(p for p in sources if (datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
owner=home/'owner.py';gate=root/'release-gate/prod-release-svs-gate.py'
files=[owner,payload,ddl,copy]
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':data['source_commit'],'gate_sha256':sha(gate),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':str(copy),'migration_live_sql':str(ddl),'artifacts':{str(p):sha(p)for p in files},'expected_runtime':runtime,'commands':[['/usr/bin/python3',str(owner),'prod','apply',str(payload),sha(payload)]]}
(home/'prod-plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id'],'source_commit':data['source_commit'],'snapshot_utc':json.loads(snapshot.read_text())['completed_utc']}))
'''.replace('HOME',repr(home))
 print(json.dumps(remote('root@vps.clubunio.com',code)));sys.exit(0)
code=r'''
import pathlib,json,subprocess
home=pathlib.Path(HOME)
mode=MODE
if mode=='seal':
 plan=json.loads((home/'prod-plan.json').read_text());result=json.loads((home/'gate-inspect.json').read_text());proof=pathlib.Path(result['private_proof']);shape=json.loads((proof.parent/'schema-candidate.json').read_text())
 before=json.loads((proof.parent/'schema-before.json').read_text());assert len(shape['migrations'])==len(before['migrations'])+2
 old={(r['table_name'],r['column_name'])for r in before['columns']};new={(r['table_name'],r['column_name'])for r in shape['columns']};added=new-old
 assert {t for t,c in added}=={'registration_applicant_invitations','registration_processes'}
 assert {(t,c)for t,c in added if t=='registration_processes'}=={('registration_processes','completed_at'),('registration_processes','completion_source')}
 plan['expected_schema_sha256']=result['schema_sha256'];(home/'prod-plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'sealed':True,'schema_sha256':result['schema_sha256'],'migrations':len(shape['migrations'])}));raise SystemExit(0)
result=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',mode,'--plan',str(home/'prod-plan.json')],capture_output=True)
(home/('gate-'+mode+'-private.log')).write_bytes(result.stdout+result.stderr)
if result.returncode:raise RuntimeError('Release gate stopped; private diagnostic retained')
data=json.loads(result.stdout);(home/('gate-'+mode+'.json')).write_text(json.dumps(data,indent=2));print(json.dumps(data))
'''.replace('HOME',repr(home)).replace('MODE',repr(mode))
print(json.dumps(remote('root@vps.clubunio.com',code,timeout=1800)))
