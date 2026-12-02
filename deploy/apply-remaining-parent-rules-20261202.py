"""Fresh encrypted database backup, isolated restore and bound approved business-rule apply."""
import hashlib,json,os,socket,subprocess,sys,time
from pathlib import Path

def main():
 assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'and len(sys.argv)==2 and sys.argv[1]in['dev','stage','prod']
 env=sys.argv[1];database='clubunio_'+env;os.umask(0o077)
 home=Path('/root/clubunio-releases/remaining-parent-data-'+env+'-'+str(time.time_ns()));home.mkdir(mode=0o700)
 def run(args,data=None):
  r=subprocess.run(args,input=data,capture_output=True)
  if r.returncode:(home/'private-error.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Rule migration failed; private evidence retained')
  return r.stdout
 def sql(db,statement):return run(['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1','-d',db],statement.encode()).decode().strip()
 assert sql(database,'SELECT current_database()')==database
 key=Path('/root/clubunio-backups/master.key');assert key.is_file()and not key.is_symlink()
 dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',database]);cipher=home/'database.dump.enc'
 run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-out',str(cipher)],dump)
 restored=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-in',str(cipher)]);assert hashlib.sha256(dump).digest()==hashlib.sha256(restored).digest()
 restore='clubunio_billing_rules_'+env+'_20261202_test';assert sql('postgres',"SELECT count(*) FROM pg_database WHERE datname='"+restore+"'")=='0'
 run(['runuser','-u','postgres','--','createdb','-T','template0',restore])
 try:
  sql('postgres','REVOKE ALL ON DATABASE '+restore+' FROM PUBLIC')
  run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',restore],restored)
  assert sql(restore,'SELECT count(*) FROM clubunio.members')==sql(database,'SELECT count(*) FROM clubunio.members')
 finally:run(['runuser','-u','postgres','--','dropdb',restore])
 proof={'target':env,'backup':str(home),'encrypted':True,'decode_verified':True,'restore_verified':True,'cipher_sha256':hashlib.sha256(cipher.read_bytes()).hexdigest()};(home/'backup-verified.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof),flush=True)
 if env=='dev':return # DEV application is on the Pi; apply via its existing authorised local SSH channel.
 scopes={'dev':[(4,19)],'stage':[(1,20),(3,20)],'prod':[(12,106)]}[env]
 results=[]
 for tenant,actor in scopes:
  root='/var/www/svs-laravel/current'if env=='dev'else'/home/runcloud/webapps/ClubUnio'+env.capitalize();php='/usr/bin/php'if env=='dev'else'/RunCloud/Packages/php83rc/bin/php';user='www-data'if env=='dev'else'clubunio-'+env
  def cli(command,arguments):
   args=['runuser','-u',user,'--',php,root+'/artisan',command,str(tenant),str(actor),*arguments]
   if env=='dev':
    import shlex
    data=run(['ssh','-o','BatchMode=yes','admin@svs-pi-server','sudo -n '+shlex.join(args)])
   else:data=run(args)
   return json.loads(data.decode())
  tenantResults=[]
  for command in ['clubunio:apply-billing-review-rules','clubunio:migrate-member-parent-reviews','clubunio:migrate-registration-representatives']:
   preview=cli(command,[]);(home/(str(tenant)+'-'+command.split(':')[1]+'-preview.json')).write_text(json.dumps(preview,indent=2))
   applied=cli(command,['--apply','--plan-hash='+preview['plan_hash']]);(home/(str(tenant)+'-'+command.split(':')[1]+'-applied.json')).write_text(json.dumps(applied,indent=2))
   verify=cli(command,[])
   if command.endswith('apply-billing-review-rules'):assert sum(verify['counts'].get(key,0)for key in ['self_adult','self_company','self_supplier','self_sponsor'])==0
   elif command.endswith('migrate-member-parent-reviews'):assert verify['counts']['eligible']==0
   else:assert verify['counts']['converted']+verify['counts']['review']==0
   result={'tenant_id':tenant,'command':command,'counts':applied['counts'],'changed':applied.get('changed'),'contacts_created':applied.get('contacts_created'),'remaining':verify['counts'],'external_work_created':False};tenantResults.append(result);print(json.dumps(result),flush=True)
  results.extend(tenantResults)
 (home/'complete.json').write_text(json.dumps({'target':env,'results':results,'backup':proof},indent=2))
if __name__=='__main__':main()
