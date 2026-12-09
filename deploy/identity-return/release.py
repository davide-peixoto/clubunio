"""Pinned automatic identity and registration return deployment, with restored-copy QA."""
import base64,fcntl,hashlib,json,os,pwd,re,shutil,subprocess,sys,time,uuid
from pathlib import Path
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()if p.is_file()else None
def main():
 mode,env,payload,pin=sys.argv[1:];assert os.geteuid()==0 and env in ['dev','stage','prod']and mode in ['qa','deploy']
 payload=Path(payload);home=payload.parent;assert str(home)=='/root/clubunio-releases/identity-return-'+env+'-20261209'and sha(payload)==pin
 os.umask(0o077);lock=open('/var/lock/clubunio-identity-return-'+env+'.lock','w');fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
 m=json.loads(payload.read_text());assert m['target']==env and m['tenant_id']=={'dev':4,'stage':3,'prod':12}[env]
 native_dev=env=='dev'and mode=='deploy'
 root=Path('/var/www/svs-laravel/current').resolve()if native_dev else Path('/home/runcloud/webapps/ClubUnio'+('Stage'if env=='dev'else env.capitalize()))
 php='/usr/bin/php'if native_dev else'/RunCloud/Packages/php83rc/bin/php';user='www-data'if native_dev else'clubunio-'+env
 files={n:base64.b64decode(b)for n,b in m['files'].items()};assert set(files)==set(m['before'])and 12<=len(files)<=18
 assert all(not n.startswith('/')and'..'not in Path(n).parts for n in files)
 def run(args,data=None,runtime=False,variables=None):
  r=subprocess.run((['runuser','-u',user,'--']if runtime else[])+args,input=data,capture_output=True,cwd=root,env=variables,timeout=600)
  if r.returncode:
   (home/'private-error.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Identity release stopped; inspect private diagnostic')
  return r.stdout
 def sql(db,q):return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],q.encode()).decode().strip()
 for n,b in files.items():
  p=home/'files'/n;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(b)
  if n.endswith('.php'):run([php,'-l',str(p)])
 if mode=='qa':
  if env!='dev':assert all(sha(root/n)==h for n,h in m['before'].items()),'Source drift before copy QA'
  dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s','clubunio_'+env]);backup=home/('before-'+str(time.time_ns())+'.dump.enc')
  args=['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key']
  run(args+['-out',str(backup)],dump);plain=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-in',str(backup)])
  assert hashlib.sha256(plain).digest()==hashlib.sha256(dump).digest()
  db='clubunio_identity_qa_'+uuid.uuid4().hex[:12];role='clubunio_'+env+'_app';hba=Path(sql('postgres','SHOW hba_file'))
  rules=[f'host {db} {role} 0.0.0.0/0 scram-sha-256 # {db}\n',f'host {db} {role} ::/0 scram-sha-256 # {db}\n'];created=False;configured=False
  try:
   run(['runuser','-u','postgres','--','createdb','-T','template0',db]);created=True
   sql('postgres',f'REVOKE ALL ON DATABASE {db} FROM PUBLIC; GRANT CONNECT ON DATABASE {db} TO {role}')
   run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',db],plain)
   sql(db,f'GRANT USAGE ON SCHEMA clubunio TO {role};GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA clubunio TO {role};GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA clubunio TO {role}')
   hba.write_bytes(''.join(rules).encode()+hba.read_bytes());configured=True;sql('postgres','SELECT pg_reload_conf()')
   def fingerprints():return json.loads(sql(db,"""CREATE TEMP TABLE fp(n text,h text);DO $$ DECLARE t record;h text;BEGIN FOR t IN SELECT tablename FROM pg_tables WHERE schemaname='clubunio' ORDER BY tablename LOOP EXECUTE format('SELECT md5(coalesce(string_agg(to_jsonb(r)::text,%L ORDER BY to_jsonb(r)::text),%L)) FROM clubunio.%I r','','',t.tablename)INTO h;INSERT INTO fp VALUES(t.tablename,h);END LOOP;END $$;SELECT coalesce(json_object_agg(n,h),'{}')FROM fp;"""))
   before=fingerprints();variables=os.environ.copy()
   # Laravel may rebuild these manifests during root-run clone bootstrap.
   # Keep generated QA caches outside every live app directory.
   variables['APP_SERVICES_CACHE']=str(home/'services-qa.php');variables['APP_PACKAGES_CACHE']=str(home/'packages-qa.php')
   if env=='dev':variables['APP_CONFIG_CACHE']=str(home/'dev-config.php')
   result=json.loads(run([php,str(home/'qa.php'),str(root),str(home),db],variables=variables))
   assert result['native_checks']>=44 and result['rolled_back']and result['provider_requests']==0 and fingerprints()==before
   result.update(target=env,payload_sha256=pin,qa_sha256=sha(home/'qa.php'),runner_sha256=sha(Path(__file__)),preserved_tables=len(before),backup_decrypt_verified=True,restored_copy=True,completed_epoch=time.time())
   (home/'qa-proof.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
  finally:
   if configured:
    current=hba.read_bytes()
    for rule in rules:assert current.count(rule.encode())==1;current=current.replace(rule.encode(),b'')
    hba.write_bytes(current);sql('postgres','SELECT pg_reload_conf()')
   if created:run(['runuser','-u','postgres','--','dropdb',db])
  return
 if env=='prod':
  ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket,'Fresh PROD gate ticket required'
  run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve()),*sys.argv[1:]])])
 proof=json.loads((home/'qa-proof.json').read_text());assert proof['target']==env and proof['payload_sha256']==pin and proof['qa_sha256']==sha(home/'qa.php')and proof['runner_sha256']==sha(Path(__file__))and 0<=time.time()-proof['completed_epoch']<=10800 and proof['native_checks']>=44
 assert all(sha(root/n)==h for n,h in m['before'].items()),'Concurrent runtime change'
 names=list(files)+['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php'];before={n:sha(root/n)for n in names}
 backup=home/('apply-'+str(time.time_ns()));backup.mkdir(mode=0o700);metadata={}
 for n in names:
  p=root/n;assert not p.is_symlink()or(native_dev and n=='.env')
  if p.exists():metadata[n]=p.stat();dest=backup/'before'/n;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,dest)
 key='CLUBUNIO_AUTOMATIC_IDENTITY_TENANT_IDS';envfile=(root/'.env').read_text();old=re.findall('^'+key+'=(.*)$',envfile,re.M);assert old in [[],[str(m['tenant_id'])]],'Unexpected identity scope'
 values=dict(files);values['.env']=(envfile if old else envfile.rstrip()+'\n'+key+'='+str(m['tenant_id'])+'\n').encode()
 if env=='dev':
  flag='CLUBUNIO_MOBILE_IDENTITY_KEYCLOAK_REGISTRATION_ENABLED';text=values['.env'].decode();matches=re.findall('^'+flag+'=(.*)$',text,re.M);assert matches in [[],['false'],['0'],['true'],['1']]
  text=re.sub('^'+flag+'=.*$',flag+'=true',text,flags=re.M)if matches else text.rstrip()+'\n'+flag+'=true\n';values['.env']=text.encode()
 candidate=backup/'config.php'
 builder=r'''$c=require $argv[1];if(($c['database']['connections']['clubunio']['database']??null)!=='clubunio_'.$argv[3]||($c['clubunio-verein-oidc']['origin']??null)!==$argv[5])exit(2);$c['clubunio-verein-oidc']['automatic_identity_tenant_ids']=[(int)$argv[4]];$c['clubunio-registration-onboarding']['app_return_scheme']='com-my-clubunio-core-event';if($argv[3]==='dev')$c['clubunio-mobile']['public_identity']['keycloak_registration_enabled']=true;file_put_contents($argv[2],'<?php return '.var_export($c,true).';');'''
 run([php,'-r',builder,str(root/'bootstrap/cache/config.php'),str(candidate),env,str(m['tenant_id']),m['origin']]);values['bootstrap/cache/config.php']=candidate.read_bytes()
 compare=r'''$a=require $argv[1];$b=require $argv[2];foreach(['a','b']as$v){unset(${$v}['clubunio-verein-oidc']['automatic_identity_tenant_ids'],${$v}['clubunio-registration-onboarding']['app_return_scheme']);if($argv[3]==='dev')unset(${$v}['clubunio-mobile']['public_identity']['keycloak_registration_enabled']);}exit($a===$b?0:1);'''
 run([php,'-r',compare,str(root/'bootstrap/cache/config.php'),str(candidate),env])
 installed={}
 try:
  for n,b in values.items():
   p=root/n;assert sha(p)==before[n],'Concurrent file change';p.parent.mkdir(parents=True,exist_ok=True)
   dest=p.resolve()if p.is_symlink()else p;tmp=dest.with_name('.'+dest.name+'.identity-next');assert not tmp.exists()
   if p.exists():shutil.copy2(p,tmp)
   else:tmp.touch();tmp.chmod(0o640);os.chown(tmp,0,pwd.getpwnam(user).pw_gid)
   tmp.write_bytes(b)
   if n in metadata:os.chown(tmp,metadata[n].st_uid,metadata[n].st_gid)
   if not native_dev and n not in metadata:run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(tmp)])
   if p.exists()and'system.posix_acl_access'in os.listxattr(p):assert os.getxattr(p,'system.posix_acl_access')==os.getxattr(tmp,'system.posix_acl_access')
   tmp.replace(dest);installed[n]=sha(p);run(['test','-r',str(p)],runtime=True)
  run([php,'artisan','route:cache'],runtime=True);run([php,'artisan','view:clear'],runtime=True)
  probe=r'''require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(config('clubunio-verein-oidc.automatic_identity_tenant_ids')!==[(int)$argv[2]])exit(2);$d=Illuminate\Support\Facades\DB::connection('clubunio');if($d->selectOne('select current_database()as n')->n!=='clubunio_'.$argv[1])exit(3);$t=App\ClubUnio\Models\Tenant::findOrFail((int)$argv[2]);if(!in_array($t->slug,['sv-sissach','sv-sissach-refresh'],true))exit(4);$u=Illuminate\Support\Facades\URL::temporarySignedRoute('clubunio.registration.app-return',now()->addDay(),['club'=>$t->id,'locale'=>'en'],absolute:false);$r=Illuminate\Http\Request::create($argv[3].$u);$v=app(App\ClubUnio\Http\RegistrationAppReturnController::class)($r);if($v->getStatusCode()!==200||!str_contains($v->getContent(),'://registration?origin='))exit(5);echo json_encode(['boot'=>true,'signed_return'=>true,'identity_enabled'=>true,'writes'=>0]);'''
  readiness=json.loads(run([php,'-r',probe,env,str(m['tenant_id']),m['origin']],runtime=True))
  run(['systemctl','reload','php8.3-fpm'if native_dev else'php83rc-fpm'])
  run(['curl','--fail','--silent','--output','/dev/null',m['origin']+'/up'])
  result={'target':env,'runtime_files':len(files),'tenant_id':m['tenant_id'],'payload_sha256':pin,'qa':proof,'readiness':readiness,'health':200,'other_cached_config_preserved':True,'live_business_writes':0,'source_hashes':[{'path':n,'sha256':sha(root/n)}for n in files]}
  (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
 except BaseException:
  for n,h in reversed(list(installed.items())):
   p=root/n
   if sha(p)==h:
    saved=backup/'before'/n
    if saved.exists():shutil.copy2(saved,p)
    else:p.unlink()
  saved=backup/'before/bootstrap/cache/routes-v7.php'
  if saved.exists():shutil.copy2(saved,root/'bootstrap/cache/routes-v7.php')
  raise
if __name__=='__main__':main()
