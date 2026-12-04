"""Root-only, sealed, no-delivery onboarding release. PROD requires the release gate ticket."""
import base64, hashlib, json, os, pathlib, pwd, shutil, socket, subprocess, sys, time

HOME=pathlib.Path('/root/clubunio-releases/registration-onboarding-20261204')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None

def main():
 assert os.geteuid()==0 and len(sys.argv)==5
 env,mode,payload_name,pin=sys.argv[1:];assert env in ['dev','stage','prod'] and mode in ['backup','rehearse','apply','apply-db','apply-code','pause','finish']
 assert mode!='apply-db' or env=='dev','DB-only phase is DEV-only; PROD requires gated apply'
 payload=pathlib.Path(payload_name);assert sha(payload)==pin
 data=json.loads(payload.read_text());assert data['target']==env
 vps=socket.getfqdn()=='vps.clubunio.com';dev=env=='dev'
 if env=='prod' and mode=='apply':
  ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket,'PROD release gate required'
  subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(pathlib.Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
 if mode in ['backup','rehearse','apply-db']:assert vps
 if mode=='apply':assert vps and not dev
 if mode in ['apply-code','pause','finish']:assert dev and not vps
 os.umask(0o077);home=HOME/env if vps else pathlib.Path('/root/clubunio-onboarding-20261204');home.mkdir(mode=0o700,parents=True,exist_ok=True)
 def run(args,stdin=None,cwd=None):
  r=subprocess.run(args,input=stdin,capture_output=True,cwd=cwd)
  if r.returncode:
   (home/'private-error.log').write_bytes(r.stdout+r.stderr)
   raise RuntimeError('Owner command failed; private evidence retained: '+pathlib.Path(args[0]).name)
  return r.stdout
 def sql(db,q):return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],q.encode()).decode().strip()
 def fingerprints(db):
  tables=json.loads(sql(db,"SELECT json_agg(table_name order by table_name) FROM information_schema.tables WHERE table_schema='clubunio' AND table_type='BASE TABLE'"))
  return {t:sql(db,'SELECT md5(coalesce(string_agg(to_jsonb(t)::text,\'\' ORDER BY to_jsonb(t)::text),\'\')) FROM clubunio."'+t+'" t')for t in tables}
 def verify(db):
  ids=','.join(map(str,data['tenant_ids']))
  q="SELECT json_build_object('registrations',(SELECT count(*)FROM clubunio.registrations WHERE tenant_id IN ("+ids+")),'processes',(SELECT count(*)FROM clubunio.registration_processes WHERE tenant_id IN ("+ids+")),'accepted',(SELECT count(*)FROM clubunio.registrations r JOIN clubunio.registration_statuses s ON s.tenant_id=r.tenant_id AND s.id=r.status_id WHERE r.tenant_id IN ("+ids+") AND (r.accepted_at IS NOT NULL OR s.workflow_key='accepted')),'completed',(SELECT count(*)FROM clubunio.registration_processes WHERE tenant_id IN ("+ids+") AND completion_source='historical_accepted' AND completed_at IS NOT NULL AND stage='accepted'),'invitations',(SELECT count(*)FROM clubunio.registration_applicant_invitations),'r',(SELECT md5(coalesce(string_agg(to_jsonb(r)::text,'' order by id),''))FROM clubunio.registrations r WHERE tenant_id IN ("+ids+")))"
  result=json.loads(sql(db,q));assert result['registrations']==result['processes'] and result['accepted']==result['completed'] and result['invitations']==0 and result['r']==data['registration_fingerprint']
  return result
 database='clubunio_'+env
 if mode in ['backup','rehearse']:
  if mode=='backup':assert not(home/'backup.json').exists(),'Backup already sealed'
  else:shutil.copy2(home/'backup.json',home/('backup-before-rehearsal-'+str(time.time_ns())+'.json'))
  ddl=(HOME/(env+'-migration.sql')).read_text();assert hashlib.sha256(ddl.encode()).hexdigest()==data['ddl_sha256']
  key='/root/clubunio-backups/master.key';assert pathlib.Path(key).is_file()
  cipher=home/'database.dump.enc'
  if cipher.exists():dump=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+key,'-in',str(cipher)])
  else:
   dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',database])
   run(['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-salt','-pass','file:'+key,'-out',str(cipher)],dump)
  restored=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+key,'-in',str(cipher)]);assert restored==dump
  copy='clubunio_stage_onboarding_'+env+'_'+str(time.time_ns())
  run(['runuser','-u','postgres','--','createdb','-T','template0',copy])
  try:
   sql(copy,'REVOKE ALL ON DATABASE '+copy+' FROM PUBLIC')
   run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',copy],dump)
   before=fingerprints(copy);sql(copy,ddl.replace("current_database()<>'"+database+"'","current_database()<>'"+copy+"'"));after=fingerprints(copy)
   allowed={'migrations','registration_processes','registration_process_policies','registration_process_options'}
   assert all(after.get(t)==h for t,h in before.items() if t not in allowed),'Unexpected business data mutation'
   qa=verify(copy)
   sql(copy,ddl.replace("current_database()<>'"+database+"'","current_database()<>'"+copy+"'"));assert fingerprints(copy)==after,'Migration replay changed data'
  finally:run(['runuser','-u','postgres','--','dropdb',copy])
  result={'target':env,'backup_cipher_sha256':sha(cipher),'ddl_sha256':data['ddl_sha256'],'restore_verified':True,'preserved_tables':len(before)-len(allowed),'copy_qa':qa,'repeat_writes':0}
  (home/'before-fingerprints.json').write_text(json.dumps(before));(home/'backup.json').write_text(json.dumps(result,indent=2));print(json.dumps(result));return
 def applydb():
  assert json.loads((home/'backup.json').read_text())['ddl_sha256']==data['ddl_sha256']
  assert not(home/'db-applied.json').exists()
  ddl=(HOME/(env+'-migration.sql')).read_text();assert hashlib.sha256(ddl.encode()).hexdigest()==data['ddl_sha256']
  # The exact sealed DDL checks all unrelated native tables inside its own repeatable-read transaction.
  assert 'onboarding_preservation' in ddl
  sql(database,ddl)
  result=verify(database);(home/'db-applied.json').write_text(json.dumps(result,indent=2));return result
 if mode=='apply-db':print(json.dumps(applydb()));return
 root=pathlib.Path(data['root']);assert root.is_dir()
 assert str(root).startswith('/var/www/svs-laravel/releases/')if dev else root==pathlib.Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
 user='www-data'if dev else'clubunio-'+env;php='/usr/bin/php'if dev else'/RunCloud/Packages/php83rc/bin/php'
 def actor(args):return run(['runuser','-u',user,'--',*args],cwd=root)
 if mode=='finish':
  assert(root/'storage/framework/down').exists()
  for n,b64 in data['files'].items():
   dest=root/n;assert sha(dest)==hashlib.sha256(base64.b64decode(b64)).hexdigest()
   if data['before'][n] is None:dest.chmod(0o640);os.chown(dest,0,pwd.getpwnam(user).pw_gid)
  old=json.loads((home/'needs-review.json').read_text());backup=pathlib.Path(old['backup'])
  check_config='$c=require $argv[1];unset($c["clubunio-registration-onboarding"]);echo hash("sha256",serialize($c));'
  assert run([php,'-r',check_config,str(backup/'protected/bootstrap/cache/config.php')])==run([php,'-r',check_config,str(root/'bootstrap/cache/config.php')])
  qa=json.loads(actor([php,'tools/registration-onboarding-native-qa.php',str(root),env]));assert not qa['failed']and qa['outbound']==0
  actor([php,'artisan','up']);run(['systemctl','reload','php8.3-fpm'])
  result={'target':env,'files':len(data['files']),'backup':str(backup),'qa':qa,'emails_sent':0,'source_commit':data['source_commit']}
  (home/'applied.json').write_text(json.dumps(result,indent=2));print(json.dumps(result));return
 for n,h in data['protected'].items():assert sha(root/n)==h,'Concurrent private configuration change'
 files={n:base64.b64decode(b)for n,b in data['files'].items()}
 for n,b in files.items():
  dest=root/n;assert not dest.is_symlink() and dest.resolve().is_relative_to(root) and sha(dest)==data['before'][n],'Concurrent native source change: '+n
  if n.endswith('.php'):
   p=home/'lint.php';p.write_bytes(b);run([php,'-l',str(p)])
 backup=home/('code-'+str(time.time_ns()));backup.mkdir(mode=0o700)
 for n in files:
  if(root/n).is_file():p=backup/'source'/n;p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/n,p)
 for n in ['.env','bootstrap/cache/config.php']:
  p=backup/'protected'/n;p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/n,p)
 marker=home/'maintenance-owner.json'
 if mode=='pause':
  assert not(root/'storage/framework/down').exists(),'Site already in maintenance'
  actor([php,'artisan','down','--retry=10']);marker.write_text(json.dumps({'payload':pin}));print(json.dumps({'target':env,'paused':True}));return
 if mode=='apply-code':assert marker.exists()and json.loads(marker.read_text())['payload']==pin and(root/'storage/framework/down').exists()
 else:
  assert not(root/'storage/framework/down').exists(),'Site already in maintenance'
  actor([php,'artisan','down','--retry=10'])
 try:
  if mode=='apply':applydb()
  for n,b in files.items():
   dest=root/n;parents=[];p=dest.parent
   while not p.exists():parents.append(p);p=p.parent
   for p in reversed(parents):
    p.mkdir(mode=0o750)
    if dev:os.chown(p,0,pwd.getpwnam(user).pw_gid)
    else:run(['setfacl','-m','u:'+user+':r-x,g:users-rc:---',str(p)])
   temp=dest.with_name('.'+dest.name+'.onboarding-next');assert not temp.exists()
   if dest.exists():shutil.copy2(dest,temp);os.chown(temp,dest.stat().st_uid,dest.stat().st_gid)
   else:
    temp.touch(mode=0o640);temp.chmod(0o640)
    if dev:os.chown(temp,0,pwd.getpwnam(user).pw_gid)
    else:run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(temp)])
   temp.write_bytes(b);os.replace(temp,dest)
  config_path=root/'bootstrap/cache/config.php'
  other_code='$c=require $argv[1];unset($c["clubunio-registration-onboarding"]);echo hash("sha256",serialize($c));'
  other_before=run([php,'-r',other_code,str(config_path)])
  flags={'CLUBUNIO_REGISTRATION_ONBOARDING_ENABLED':'true','CLUBUNIO_REGISTRATION_ONBOARDING_SEND_ENABLED':'false','CLUBUNIO_REGISTRATION_ONBOARDING_TEST_ONLY':'true','CLUBUNIO_REGISTRATION_MESSAGES_ENABLED':'false','CLUBUNIO_REGISTRATION_ONBOARDING_TENANT_IDS':','.join(map(str,data['tenant_ids'])),'CLUBUNIO_REGISTRATION_ONBOARDING_TEST_RECIPIENTS':'admin@svsissach.ch'}
  env_path=root/'.env';lines=env_path.read_text().splitlines();lines=[line for line in lines if line.split('=',1)[0]not in flags];env_path.write_text('\n'.join(lines)+'\n'+'\n'.join(k+'='+v for k,v in flags.items())+'\n')
  code='$p=$argv[1];$c=require $p;$c["clubunio-registration-onboarding"]=["enabled"=>true,"send_enabled"=>false,"messages_enabled"=>false,"test_only"=>true,"tenant_ids"=>json_decode($argv[2],true),"origin"=>$c["clubunio-verein-oidc"]["origin"],"client"=>$c["clubunio-verein-oidc"]["client"],"test_recipients"=>["admin@svsissach.ch"]];file_put_contents($p,"<?php return ".var_export($c,true).";");'
  run([php,'-r',code,str(config_path),json.dumps(data['tenant_ids'])])
  assert run([php,'-r',other_code,str(config_path)])==other_before,'Unrelated configuration changed'
  actor([php,'artisan','route:cache']);actor([php,'artisan','view:clear'])
  qa=json.loads(actor([php,'tools/registration-onboarding-native-qa.php',str(root),env]));assert qa['outbound']==0 and not qa['failed']
  assert all(sha(root/n)==hashlib.sha256(b).hexdigest()for n,b in files.items())
  for n in ['composer.lock','.env.postgresql.local']:assert sha(root/n)==data['protected'][n]
  actor([php,'artisan','up']);marker.unlink(missing_ok=True);run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm'])
  result={'target':env,'files':len(files),'backup':str(backup),'qa':qa,'emails_sent':0,'source_commit':data['source_commit']}
  (home/'applied.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
 except BaseException:
  (home/'needs-review.json').write_text(json.dumps({'maintenance_retained':True,'backup':str(backup)}));raise

if __name__=='__main__':main()
