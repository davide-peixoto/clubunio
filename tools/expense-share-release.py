"""Execute pinned expense releases. PROD always uses the SVS import contract gate."""
import hashlib,json,runpy,sys
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
WORK=ROOT/'storage/framework/testing/expense-share-release-20261207'
remote=runpy.run_path(str(ROOT/'tools/onboarding-runtime-inspect.py'))['remote']

def public_evidence(result):
 value=json.loads(json.dumps(result))
 for key in ['private_proof','snapshot_dir','command','ticket','permit']:
  value.pop(key,None)
 if 'preserved_tables' in value:
  value['preserved_tables']={name:{'before_count':row['before']['count'],
      'after_count':row['after']['count'],'unchanged':row['before']==row['after']}
      for name,row in value['preserved_tables'].items()}
 return value

def main():
 environment,mode=sys.argv[1:];assert environment in ['dev','stage','prod']
 assert mode in ['dev-ddl','deploy','copy','make','inspect','seal','check','apply','collect']
 home='/tmp/clubunio-expense-share-release-20261207' if environment=='dev' else '/root/clubunio-releases/expense-share-release-20261207'
 host='admin@svs-pi-server' if environment=='dev' else 'root@vps.clubunio.com'
 if mode=='dev-ddl':
  assert environment=='dev'
  # Owner transport from the workstation; no new SSH key or DB credential on the Pi.
  payload=json.loads((WORK/'payload-dev.json').read_text())
  result=remote('root@vps.clubunio.com', '''
from pathlib import Path
import json,subprocess,hashlib,time,os
m=MANIFEST;assert m['target']=='dev' and hashlib.sha256(m['ddl'].encode()).hexdigest()==m['ddl_sha256']
h=Path('/root/clubunio-releases/expense-share-dev-db-'+str(time.time_ns()));h.mkdir(mode=0o700);os.umask(0o077)
with (h/'before.dump').open('xb') as out:
 r=subprocess.run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_dev'],stdout=out,stderr=subprocess.PIPE)
assert r.returncode==0,'DEV backup stopped'
r=subprocess.run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','clubunio_dev'],input=m['ddl'].encode(),capture_output=True)
(h/'private-ddl.log').write_bytes(r.stdout+r.stderr);assert r.returncode==0,'DEV DDL stopped; private diagnostic retained'
print(json.dumps({'target':'dev','ddl_sha256':m['ddl_sha256'],'backup':True,'migration_applied':True}))
'''.replace('MANIFEST',repr({k:payload[k] for k in ['target','ddl','ddl_sha256']})),timeout=180)
 elif mode in ['deploy','copy']:
  assert (mode=='deploy' and environment in ['dev','stage']) or (mode=='copy' and environment in ['stage','prod'])
  command=json.loads((WORK/('command-'+environment+'.json')).read_text())
  if mode=='copy':command=['/usr/bin/python3',home+'/copy.py',home+'/payload-'+environment+'.json',hashlib.sha256((WORK/('payload-'+environment+'.json')).read_bytes()).hexdigest()]
  result=remote(host, '''
from pathlib import Path
import json,subprocess
h=Path(HOME);r=subprocess.run(COMMAND,capture_output=True);(h/LOG).write_bytes(r.stdout+r.stderr)
assert r.returncode==0,'Expense native operation stopped; private diagnostic retained'
print(r.stdout.decode())
'''.replace('HOME',repr(home)).replace('COMMAND',repr(command)).replace('LOG',repr(mode+'-'+environment+'-private.log')),sudo=environment=='dev',timeout=300)
  if mode=='copy' and environment=='stage':
   prepared=remote(host, '''
from pathlib import Path
import json,hashlib
h=Path(HOME);p=h/'payload-stage.json';proof=h/'copy-proof-stage.json';m=json.loads(p.read_text());q=json.loads(proof.read_text());assert q['target']=='stage' and not q['qa']['failed']
m['copy_proof']={'path':str(proof),'sha256':hashlib.sha256(proof.read_bytes()).hexdigest()};p.write_bytes(json.dumps(m).encode())
command=['/usr/bin/python3',str(h/'install.py'),'stage',str(p),hashlib.sha256(p.read_bytes()).hexdigest()];print(json.dumps({'command':command}))
'''.replace('HOME',repr(home)))
   (WORK/'command-stage.json').write_text(json.dumps(prepared['command']))
 elif mode=='make':
  assert environment=='prod'
  snapshot=json.loads((WORK/'snapshot.json').read_text())['snapshot_dir']
  result=remote(host, '''
from pathlib import Path
import json,hashlib,base64,time,uuid,datetime,os
os.umask(0o077);h=Path(HOME);r=Path('/root/clubunio-svs-production');app=Path('/home/runcloud/webapps/ClubUnioProd')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
p=h/'payload-prod.json';m=json.loads(p.read_text());proof=h/'copy-proof-prod.json';q=json.loads(proof.read_text())
assert q['target']=='prod' and q['source_commit']==m['source_commit'] and q['copy_removed'] and not q['qa']['failed']
assert q['ddl_sha256']==m['ddl_sha256'] and q['files']=={n:hashlib.sha256(base64.b64decode(v)).hexdigest()for n,v in m['files'].items()} and 0<=time.time()-q['completed_epoch']<=10800
runtime=json.loads((r/'runtime-files.json').read_text());assert all(sha(app/n)==v for n,v in runtime.items()),'Unreviewed importer runtime drift'
assert all((sha(app/n)if(app/n).is_file()else None)==v for n,v in m['before'].items()),'Native source drift'
snapshot=Path(SNAPSHOT);s=json.loads((snapshot/'manifest.json').read_text());assert 0<=(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(s['completed_utc'])).total_seconds()<=10800
m['copy_proof']={'path':str(proof),'sha256':sha(proof)};p.write_bytes(json.dumps(m).encode());p.chmod(0o600)
live=h/'migration-live.sql';live.write_bytes(m['ddl'].encode());assert sha(live)==m['ddl_sha256']
marker="current_database()<>'clubunio_prod'";assert m['ddl'].count(marker)==1
copy=h/'migration-copy.sql';copy.write_bytes(m['ddl'].replace(marker,"current_database()<>'__CLUBUNIO_REHEARSAL_DATABASE__'").encode())
artifacts=[p,proof,live,copy,h/'install.py',h/'copy.py',h/'expense_share_contract.py']
expected={n:hashlib.sha256(base64.b64decode(m['files'][n])).hexdigest()if n in m['files']else v for n,v in runtime.items()}
gate=r/'release-gate/prod-release-svs-gate.py';command=['/usr/bin/python3',str(h/'install.py'),'prod',str(p),sha(p)]
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':sha(gate),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot),'migration_sql':str(copy),'migration_live_sql':str(live),'artifacts':{str(a):sha(a)for a in artifacts},'expected_runtime':expected,'commands':[command]}
(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id'],'source_commit':m['source_commit'],'command':command,'runtime_files':len(runtime)}))
'''.replace('HOME',repr(home)).replace('SNAPSHOT',repr(snapshot)))
  (WORK/'command-prod.json').write_text(json.dumps(result['command']))
 elif mode=='seal':
  assert environment=='prod'
  result=remote(host, '''
from pathlib import Path
import json
h=Path(HOME);result=json.loads((h/'gate-inspect.json').read_text());proof=Path(result['private_proof']);before=json.loads((proof.parent/'schema-before.json').read_text());after=json.loads((proof.parent/'schema-candidate.json').read_text())
assert set(before)==set(after)=={'columns','constraints','indexes','triggers','functions','migrations'}
added={}
for key in before:
 assert all(item in after[key] for item in before[key]),'Existing schema changed: '+key
 added[key]=[item for item in after[key]if item not in before[key]]
expected={('expense_types','match_category'),('mobile_expense_receipts','source_kind'),('mobile_expense_receipts','source_sha256'),('expense_lines','sfv_match_id'),('expense_lines','match_category'),('expense_lines','match_exception_kind'),('expense_lines','match_exception_label'),('expense_lines','match_exception_reason'),('expense_match_claims','tenant_id'),('expense_match_claims','sfv_match_id'),('expense_match_claims','category'),('expense_match_claims','expense_line_id')}
assert {(x['table_name'],x['column_name'])for x in added['columns']}==expected
assert added['migrations']==['2026_12_07_210000_expense_match_integrity']
assert all(x['tab']in {'expense_types','expense_lines','expense_match_claims','mobile_expense_receipts'}for x in added['constraints'])
assert all(x['tablename']=='expense_match_claims'for x in added['indexes'])
assert all(x['tab']in {'expense_lines','expenses','expense_statuses'}for x in added['triggers'])
assert len(added['triggers'])==3 and len(added['functions'])==2 and all(not x['prosecdef']for x in added['functions'])
plan=json.loads((h/'plan.json').read_text());plan['expected_schema_sha256']=result['schema_sha256'];(h/'plan.json').write_text(json.dumps(plan,indent=2))
print(json.dumps({'sealed':True,'schema_sha256':result['schema_sha256'],'migrations':len(after['migrations']),'added':{k:len(v)for k,v in added.items()},'old_schema_preserved':True}))
'''.replace('HOME',repr(home)))
 elif mode=='collect':
  result=remote(host,'''from pathlib import Path
import json
h=Path(HOME);p=h/NAME;print(p.read_text())
'''.replace('HOME',repr(home)).replace('NAME',repr('installed-'+environment+'.json')),sudo=environment=='dev')
 else:
  assert environment=='prod'
  result=remote(host, '''
from pathlib import Path
import json,subprocess
h=Path(HOME);mode=MODE
r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',mode,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+mode+'-private.log')).write_bytes(r.stdout+r.stderr)
assert r.returncode==0,'PROD gate stopped; private diagnostic retained'
value=json.loads(r.stdout);(h/('gate-'+mode+'.json')).write_text(json.dumps(value,indent=2));print(json.dumps(value))
'''.replace('HOME',repr(home)).replace('MODE',repr(mode)),timeout=900)
 evidence=ROOT/'deploy/evidence/expense-share-20261207';evidence.mkdir(parents=True,exist_ok=True)
 (evidence/(environment+'-'+mode+'.json')).write_text(json.dumps(public_evidence(result),indent=2)+'\n',encoding='utf-8')
 print(json.dumps(result))

if __name__=='__main__':main()
