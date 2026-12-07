"""Prepare reviewed native accounting framework packages; never deploy by git pull."""
import argparse,base64,hashlib,importlib.util,io,json,shlex,subprocess,tarfile,tempfile
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('payment_stage_package',ROOT/'tools/release-payment-sandbox-stage.py')
base=importlib.util.module_from_spec(spec);spec.loader.exec_module(base)
EXTRA=['config/clubunio-accounting-framework.php','tools/accounting-integration-native-qa.php']
SHARED_SERVICES=['app/ClubUnio/Services/BexioInvoiceTransferService.php','app/ClubUnio/Services/ErpNextInvoiceTransferService.php',
 'app/ClubUnio/Resources/InvoiceResource/Pages/ViewInvoice.php','app/ClubUnio/Resources/ErpNextDocumentActions.php']

def sha(data):return hashlib.sha256(data).hexdigest()
def write_sql(path,sql):
 data=sql.encode('utf-8');path.write_bytes(data)
 assert path.read_bytes()==data,'SQL bytes changed while writing'
 return sha(path.read_bytes())
def remote(code,data=None):
 return subprocess.check_output(['ssh','-o','BatchMode=yes','root@vps.clubunio.com','python3 -c '+shlex.quote(code)],input=data)
def names():
 return sorted(set(base.OWNED+EXTRA+SHARED_SERVICES+['lang/'+lang+'/accounting_integrations.php' for lang in ['de','en']]+[str(p.relative_to(ROOT)).replace('\\','/') for p in (ROOT/'app/Console/Commands').glob('*Accounting*.php')]))

def production_sql(payload):
 import re
 assert payload['migrations']==base.MIGRATIONS and len(payload['sql'])==44
 statements=[]
 for statement in payload['sql']:
  statement=statement.replace('clubora','clubunio').strip()
  assert re.match(r'\A(?:create table|alter table|create(?: unique)? index) ',statement)
  assert not re.search(r'\b(?:drop|delete|truncate|update|insert|grant|revoke|execute|do|copy)\b',statement,re.I)
  statements.append(statement.rstrip(';')+';')
 tables=['integration_connections','integration_payment_attempts','integration_payment_accounts','integration_payment_transactions','integration_payment_events','integration_payment_policies','integration_payment_attempt_routes','integration_sandbox_checkouts']
 grants=[]
 # Resolve the existing runtime role, never a different database. The release gate
 # substitutes the database name in the same SQL for its isolated copy rehearsal.
 for table in tables:
  privileges='SELECT,INSERT' if table in ['integration_payment_attempts','integration_payment_attempt_routes'] else 'SELECT,INSERT,UPDATE'
  grants += ['ALTER TABLE clubunio.'+table+' OWNER TO userunio;',
   'REVOKE ALL ON clubunio.'+table+' FROM PUBLIC;',
   'REVOKE ALL ON SEQUENCE clubunio.'+table+'_id_seq FROM PUBLIC;',
   "DO $$ DECLARE r text := 'clubunio_' || 'prod_app'; BEGIN "+
   "EXECUTE format('REVOKE ALL ON clubunio."+table+" FROM %I',r); "+
   "EXECUTE format('GRANT "+privileges+" ON clubunio."+table+" TO %I',r); "+
   "EXECUTE format('REVOKE ALL ON SEQUENCE clubunio."+table+"_id_seq FROM %I',r); "+
   "EXECUTE format('GRANT USAGE,SELECT ON SEQUENCE clubunio."+table+"_id_seq TO %I',r); END $$;"]
 marks=["INSERT INTO clubunio.migrations(migration,batch) SELECT '"+n+"',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;" for n in base.MIGRATIONS]
 return "BEGIN;\nSET LOCAL lock_timeout='10s';\nSET LOCAL statement_timeout='90s';\nDO $$ BEGIN IF current_database()<>'clubunio_prod' THEN RAISE EXCEPTION 'WRONG_ACCOUNTING_RELEASE_DATABASE'; END IF; END $$;\n"+'\n'.join(statements+grants)+"\nLOCK TABLE clubunio.migrations IN SHARE ROW EXCLUSIVE MODE;\n"+'\n'.join(marks)+'\nCOMMIT;\n'
def snapshot(target,out):
 entries=names()+base.SHARED
 code='''import json,base64,hashlib,subprocess
from pathlib import Path
root=Path(ROOT_PATH); assert str(root.resolve())==ROOT_PATH
files={}
for name in NAMES:
 p=root/name;assert not p.is_symlink() and p.resolve().is_relative_to(root)
 if not p.exists():files[name]=None;continue
 b=p.read_bytes();s=p.stat();assert len(b)<2000000
 files[name]={'body':base64.b64encode(b).decode(),'sha256':hashlib.sha256(b).hexdigest(),'uid':s.st_uid,'gid':s.st_gid,'mode':s.st_mode&511,'acl':subprocess.check_output(['getfacl','--absolute-names','--omit-header',str(p)],stderr=subprocess.DEVNULL).decode()}
print(json.dumps({'target':TARGET,'root':str(root),'files':files}))
'''.replace('ROOT_PATH',repr('/home/runcloud/webapps/ClubUnio'+target.capitalize())).replace('NAMES',repr(entries)).replace('TARGET',repr(target))
 assert not (out/'snapshot.json').exists()
 out.mkdir(parents=True,exist_ok=True);(out/'snapshot.json').write_bytes(remote(code))
 print(json.dumps({'read_only_snapshot':True,'target':target,'files':len(entries)}))
def merge_native(name,current,baseline,candidate,out):
 if current==baseline or current==candidate:return candidate
 folder=out/'merge'/name;folder.mkdir(parents=True,exist_ok=True)
 for n,b in [('current',current),('base',baseline),('candidate',candidate)]: (folder/n).write_bytes(b)
 r=subprocess.run(['git','merge-file','-p',str(folder/'current'),str(folder/'base'),str(folder/'candidate')],capture_output=True)
 assert r.returncode==0,'Native merge requires explicit review: '+name
 return r.stdout
def prepare(target,out,base_commit,actor):
 assert actor and actor>0,'Explicit reviewed platform actor required'
 snapshot_data=json.loads((out/'snapshot.json').read_text());assert snapshot_data['target']==target
 commit=subprocess.check_output(['git','rev-parse','HEAD'],cwd=ROOT,text=True).strip()
 files={};diffs=[]
 for name,entry in snapshot_data['files'].items():
  old=base64.b64decode(entry['body']) if entry else None
  if name in base.SHARED:
   if old is None:
    assert name=='resources/js/platform-app.jsx','Missing shared native source: '+name
    continue
   candidate=base.patch_shared(name,old)
  else:
   candidate=base.native((ROOT/name).read_bytes())
   committed=subprocess.run(['git','show',commit+':'+name],cwd=ROOT,capture_output=True)
   assert committed.returncode==0 and base.native(committed.stdout)==candidate,'Commit source before preparing: '+name
   if old is not None and old!=candidate:
    previous=subprocess.run(['git','show',base_commit+':'+name],cwd=ROOT,capture_output=True)
    assert previous.returncode==0,'Existing native file without reviewed merge base: '+name
    candidate=merge_native(name,old,base.native(previous.stdout),candidate,out)
  files[name]=candidate
  if old!=candidate:
   import difflib
   diffs.extend(difflib.unified_diff((old or b'').decode().splitlines(True),candidate.decode().splitlines(True),fromfile='native/'+name,tofile='proposed/'+name))
 builder=(ROOT/'deploy/accounting-platform-config.php').read_bytes()
 (out/'configure.php').write_bytes(builder)
 (out/'install.py').write_bytes((ROOT/'deploy/install-accounting-platform.py').read_bytes())
 manifest={'version':1,'target':target,'root':snapshot_data['root'],'source_commit':commit,'base_commit':base_commit,'actor_id':actor,'configuration_builder_sha256':sha(builder),'files':{n:sha(b) for n,b in files.items()},'before':{n:snapshot_data['files'][n] for n in files},'payment_activation':False,'canonical_credentials_copied':False}
 # Source snapshots contain public code only. Private ENV/cache are backed up remotely.
 (out/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
 (out/'review.patch').write_text(''.join(diffs),encoding='utf-8')
 with tarfile.open(out/'payload.tar.gz','w:gz') as tar:
  for name,data in files.items():
   m=tarfile.TarInfo(name);m.size=len(data);m.mode=0o640;tar.addfile(m,io.BytesIO(data))
 manifest['payload_sha256']=sha((out/'payload.tar.gz').read_bytes())
 manifest['source_manifest_sha256']=sha(json.dumps(manifest['files'],sort_keys=True,separators=(',',':')).encode())
 if target=='prod':
  payload=json.loads(subprocess.check_output(['php',str(ROOT/'tools/payment-sandbox-stage-migration-sql.php')],cwd=ROOT).decode('utf-8-sig'))
  sql=production_sql(payload)
  live_hash=write_sql(out/'migration-live.sql',sql)
  write_sql(out/'migration-copy.sql',sql.replace('clubunio_prod','__CLUBUNIO_REHEARSAL_DATABASE__'))
  manifest['migration_live_sql']='migration-live.sql'
  manifest['migration_live_sha256']=live_hash
 (out/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
 print(json.dumps({'prepared':True,'target':target,'commit':commit,'files':len(files),'payload_sha256':sha((out/'payload.tar.gz').read_bytes())}))
def main():
 p=argparse.ArgumentParser(description=__doc__);p.add_argument('operation',choices=['snapshot','prepare']);p.add_argument('target',choices=['stage','prod']);p.add_argument('--output',type=Path,required=True);p.add_argument('--base-commit',default='b98794f1');p.add_argument('--actor',type=int);a=p.parse_args()
 if a.operation=='snapshot':snapshot(a.target,a.output)
 else:prepare(a.target,a.output,a.base_commit,a.actor)
if __name__=='__main__':main()
