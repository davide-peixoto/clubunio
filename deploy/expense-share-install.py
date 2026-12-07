"""Pinned expense source and additive DDL release; PROD requires a fresh gate ticket."""
import base64,hashlib,json,os,pwd,shutil,socket,subprocess,sys,time
from pathlib import Path
from expense_share_contract import validate_manifest, verify_files, verify_path, verify_copy_proof, require_prod_ticket, require

def digest(path):return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

def main():
 require(os.geteuid()==0 and len(sys.argv)==4,'Root and pinned payload required')
 environment,payload_name,pin=sys.argv[1:];require(environment in ['dev','stage','prod'],'Unknown target')
 dev=environment=='dev';root=Path('/var/www/svs-laravel/current').resolve() if dev else Path('/home/runcloud/webapps/ClubUnio'+environment.capitalize())
 require(root.is_dir() and (str(root).startswith('/var/www/svs-laravel/releases/') if dev else socket.getfqdn()=='vps.clubunio.com'),'Runtime root/host mismatch')
 require_prod_ticket(environment,os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET'))
 if environment=='prod':
  ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
  subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
 payload=Path(payload_name);require(not payload.is_symlink() and digest(payload)==pin,'Payload pin mismatch')
 m=json.loads(payload.read_text());files=validate_manifest(m,environment)
 verify_files(root,m)
 if environment in ['stage','prod']:
  proof=Path(m['copy_proof']['path']);require(not proof.is_symlink() and digest(proof)==m['copy_proof']['sha256'],'Copy proof pin mismatch')
  verify_copy_proof(json.loads(proof.read_text()),m,files)
 user='www-data' if dev else 'clubunio-'+environment;owner=pwd.getpwnam(user)
 php='/usr/bin/php' if dev else '/RunCloud/Packages/php83rc/bin/php'
 os.umask(0o077);home=Path('/root/clubunio-releases/expense-share-'+environment+'-'+str(time.time_ns()));home.mkdir(mode=0o700)
 def run(args,data=None,runtime=False):
  result=subprocess.run((['runuser','-u',user,'--'] if runtime else [])+args,cwd=root,input=data,capture_output=True)
  if result.returncode:
   (home/'private-error.log').write_bytes(result.stdout+result.stderr);raise RuntimeError('Expense release stopped; private diagnostic retained')
  return result.stdout
 metadata={};backup=home/'before';installed=[];schema_applied=False
 for name,data in files.items():
  dest=root/name
  if dest.exists():
   stat=dest.stat();metadata[name]=(stat.st_uid,stat.st_gid,stat.st_mode&0o7777)
   before=backup/name;before.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,before)
  else:metadata[name]=None
  if name.endswith('.php'):
   lint=home/('lint-'+str(len(metadata))+'.php');lint.write_bytes(data);run([php,'-l',str(lint)])
 require(not(root/'storage/framework/down').exists(),'Existing maintenance retained')
 try:
  run([php,'artisan','down'],runtime=True)
  ddl=home/'migration.sql';ddl.write_bytes(m['ddl'].encode());require(digest(ddl)==m['ddl_sha256'],'Pinned DDL drift')
  if dev:
   # The local operator applies this pinned DDL via the existing VPS root
   # transport first. Never copy database/SSH secrets to the Pi runtime.
   check="require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$d=Illuminate\\Support\\Facades\\DB::connection('clubunio');if($d->selectOne('select current_database() as n')->n!=='clubunio_dev'||!$d->table('clubunio.migrations')->where('migration','2026_12_07_210000_expense_match_integrity')->exists())exit(2);"
   run([php,'-r',check],runtime=True)
  else:run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','clubunio_'+environment],ddl.read_bytes())
  schema_applied=True
  for name,data in files.items():
   verify_path(root,name,m['before'][name])
   dest=root/name;dest.parent.mkdir(parents=True,exist_ok=True)
   temp=dest.with_name('.'+dest.name+'.expense-next');require(not temp.exists(),'Pending native file retained')
   if dest.exists():shutil.copy2(dest,temp);os.chown(temp,*metadata[name][:2])
   else:
    temp.touch();temp.chmod(0o640)
    if dev:os.chown(temp,0,owner.pw_gid)
    else:run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(temp)])
   temp.write_bytes(data)
   if dest.exists() and 'system.posix_acl_access' in os.listxattr(dest):require(os.getxattr(dest,'system.posix_acl_access')==os.getxattr(temp,'system.posix_acl_access'),'ACL drift')
   os.replace(temp,dest);installed.append(name);run(['test','-r',str(dest)],runtime=True)
  # Fresh runtime boot as the actual app role; no provider request or business writes.
  probe="require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$db=Illuminate\\Support\\Facades\\DB::connection('clubunio');if($db->selectOne('select current_database() as name')->name!==$argv[1])exit(2);if(!$db->getSchemaBuilder()->hasColumn('clubunio.expense_lines','sfv_match_id')||!$db->getSchemaBuilder()->hasColumn('clubunio.mobile_expense_receipts','source_sha256'))exit(3);foreach(['App\\ClubUnio\\Services\\ExpenseMatchIntegrity','App\\ClubUnio\\Mobile\\MobileExpenseSharedReceipts']as$c)if(!class_exists($c))exit(4);echo json_encode(['boot'=>true,'database'=>$argv[1]]);"
  qa=json.loads(run([php,'-r',probe,'clubunio_'+environment],runtime=True))
  run([php,'artisan','route:cache'],runtime=True);run([php,'artisan','view:clear'],runtime=True)
  require(all(digest(root/n)==h for n,h in m['protected_before'].items()),'Protected configuration changed')
  require(all(digest(root/n)==hashlib.sha256(b).hexdigest() for n,b in files.items()),'Installed source mismatch')
  run([php,'artisan','up'],runtime=True)
  run(['systemctl','reload','php8.3-fpm' if dev else 'php83rc-fpm'])
  url={'dev':'https://dev.clubunio.ch','stage':'https://stage.clubunio.com','prod':'https://app.clubunio.com'}[environment]
  run(['curl','--fail','--silent','--max-time','30','--output','/dev/null',url+'/up'])
  result={'target':environment,'source_commit':m['source_commit'],'files':{n:digest(root/n) for n in files},'ddl_sha256':m['ddl_sha256'],'health':200,'runtime_qa':qa,'protected_configuration_preserved':True,'provider_calls':0,'outbound_delivery':0}
  (payload.parent/('installed-'+environment+'.json')).write_text(json.dumps(result,indent=2));print(json.dumps(result))
 except BaseException:
  for name in reversed(installed):
   dest=root/name;require(digest(dest)==hashlib.sha256(files[name]).hexdigest(),'Concurrent rollback source change')
   if metadata[name] is None:dest.unlink()
   else:shutil.copy2(backup/name,dest);os.chown(dest,*metadata[name][:2]);os.chmod(dest,metadata[name][2])
  run([php,'artisan','route:cache'],runtime=True);run([php,'artisan','view:clear'],runtime=True);run([php,'artisan','up'],runtime=True)
  run(['systemctl','reload','php8.3-fpm' if dev else 'php83rc-fpm'])
  (home/'rollback.json').write_text(json.dumps({'source_restored':True,'additive_schema_retained':schema_applied}))
  raise

if __name__=='__main__':main()
