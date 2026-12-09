"""Run exact expense DDL and its concurrency harness on a fresh private native copy."""
import base64,hashlib,json,os,re,shutil,subprocess,sys,tempfile,time,uuid
from pathlib import Path
from expense_share_contract import copy_ddl, validate_manifest, verify_files, verify_copy_proof, require

def main():
 require(os.geteuid()==0 and len(sys.argv)==3,'Root and pinned payload required')
 payload=Path(sys.argv[1]);require(not payload.is_symlink() and hashlib.sha256(payload.read_bytes()).hexdigest()==sys.argv[2],'Payload pin mismatch')
 m=json.loads(payload.read_text());environment=m['target'];files=validate_manifest(m);require(environment in ['stage','prod'],'VPS native copy target required')
 root=Path('/home/runcloud/webapps/ClubUnio'+environment.capitalize())
 verify_files(root,m)
 php='/RunCloud/Packages/php83rc/bin/php';target='clubunio_expense_qa_'+uuid.uuid4().hex[:8]
 require(re.fullmatch('clubunio_expense_qa_[a-f0-9]{8}',target),'Invalid copy identity')
 home=payload.parent/('copy-'+uuid.uuid4().hex);home.mkdir(mode=0o700)
 overlay=Path(tempfile.mkdtemp(prefix='clubunio-expense-copy-'));created=False
 def run(args,data=None,env=None):
  result=subprocess.run(args,input=data,capture_output=True,cwd=root,env=env)
  if result.returncode:
   (home/'private-error.log').write_bytes(result.stdout+result.stderr)
   raise RuntimeError('Native expense copy stopped; private diagnostic retained')
  return result.stdout
 try:
  dump=home/'before.dump'
  with dump.open('xb') as out:
   r=subprocess.run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_'+environment],stdout=out,stderr=subprocess.PIPE)
  require(r.returncode==0,'Fresh backup failed')
  run(['runuser','-u','postgres','--','createdb','-O','userunio',target]);created=True
  run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d',target],('REVOKE ALL ON DATABASE '+target+' FROM PUBLIC; GRANT CONNECT ON DATABASE '+target+' TO clubunio_'+environment+'_app;').encode())
  with dump.open('rb') as src:
   result=subprocess.run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=userunio','--no-owner','-d',target],stdin=src,capture_output=True)
  if result.returncode:
   (home/'private-error.log').write_bytes(result.stdout+result.stderr);raise RuntimeError('Copy restore failed')
  def sql(query):
   return run(['runuser','-u','postgres','--','psql','-X','-A','-t','-q','-v','ON_ERROR_STOP=1','-d',target,'-c',query]).decode().strip()
  preserved={};columns={}
  for table in ['expenses','expense_lines','mobile_expense_receipts','sfv_schedule']:
   columns[table]=json.loads(sql("SELECT json_agg(column_name ORDER BY ordinal_position) FROM information_schema.columns WHERE table_schema='clubunio' AND table_name='"+table+"'"))
   require(columns[table] and all(re.fullmatch('[a-z_][a-z0-9_]*',name) for name in columns[table]),'Baseline columns missing')
  def snapshot(table):
   projection=','.join('"'+name+'"' for name in columns[table])
   order='tenant_id,id' if 'id' in columns[table] else 'tenant_id,match_id'
   return json.loads(sql("SELECT json_build_object('count',count(*),'sha256',encode(sha256(convert_to(COALESCE(string_agg(encode(sha256(convert_to(row_to_json(x)::text,'UTF8')),'hex'),'' ORDER BY "+order+"),''),'UTF8')),'hex')) FROM (SELECT "+projection+" FROM clubunio."+table+")x"))
  for table in columns:preserved[table]={'before':snapshot(table)}
  run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d',target],copy_ddl(m,target).encode())
  for table in columns:
   preserved[table]['after']=snapshot(table);require(preserved[table]['before']==preserved[table]['after'],'Business values changed: '+table)
  for name,value in files.items():
   path=overlay/name;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(value);path.chmod(0o600)
  config=overlay/'config.php'
  builder="require 'vendor/autoload.php';$c=require $argv[1];$o=Dotenv\\Dotenv::parse(file_get_contents('/root/clubunio-svs-production/code/.env.postgresql.local'));if($o['PGUSER']!=='userunio')exit(2);$d=$c['clubunio']['connection'];$old=$d['database'];$d['database']=$argv[3];$d['username']=$o['PGUSER'];$d['password']=$o['PGPASSWORD'];$c['clubunio']['connection']=$d;foreach($c['database']['connections']as &$v){if(($v['database']??null)===$old)$v=$d;}unset($v);file_put_contents($argv[2],'<?php return '.var_export($c,true).';');"
  run([php,'-r',builder,str(root/'bootstrap/cache/config.php'),str(config),target]);config.chmod(0o600)
  env=os.environ.copy();env['APP_CONFIG_CACHE']=str(config);env['CLUBUNIO_EXPENSE_COPY_QA']=target;env['CLUBUNIO_EXPENSE_COPY_ROLE']='1'
  qa=json.loads(run([php,str(overlay/'tools/expense-share-native-qa.php'),str(root),environment,str(overlay)],env=env))
  run(['runuser','-u','postgres','--','dropdb',target]);created=False
  proof={'source_commit':m['source_commit'],'target':environment,'files':{n:hashlib.sha256(v).hexdigest() for n,v in files.items()},'ddl_sha256':m['ddl_sha256'],'qa':qa,'copy_removed':True,'completed_epoch':time.time(),'preserved_tables':preserved}
  verify_copy_proof(proof,m,files)
  (payload.parent/('copy-proof-'+environment+'.json')).write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
 finally:
  if created:run(['runuser','-u','postgres','--','dropdb',target])
  require(str(overlay).startswith('/tmp/clubunio-expense-copy-'),'Unexpected overlay cleanup target');shutil.rmtree(overlay)

if __name__=='__main__':main()
