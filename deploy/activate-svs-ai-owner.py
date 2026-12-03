"""Pinned owner entrypoint. PROD writes require an exact release-gate ticket."""
import hashlib,json,os,pathlib,shutil,socket,subprocess,sys,uuid
def main():
 assert os.geteuid()==0
 env,mode,manifest,pin=sys.argv[1:];assert env in ['dev','stage','prod'] and mode in ['test','apply']
 path=pathlib.Path(manifest);raw=path.read_bytes();assert hashlib.sha256(raw).hexdigest()==pin
 m=json.loads(raw);assert m['target']==env
 home=path.parent;source=home/'activate.php';assert hashlib.sha256(source.read_bytes()).hexdigest()==m['php_sha256']
 root=pathlib.Path('/var/www/svs-laravel/current') if env=='dev' else pathlib.Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
 actor='www-data' if env=='dev' else 'clubunio-'+env;php='php' if env=='dev' else '/RunCloud/Packages/php83rc/bin/php'
 assert all(hashlib.sha256((root/n).read_bytes()).hexdigest()==h for n,h in m['protected'].items())
 if env=='prod' and mode=='apply':
  ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket
  subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(pathlib.Path(__file__).resolve()),*sys.argv[1:]])],capture_output=True,check=True)
 def run(args,**kw):
  r=subprocess.run(args,capture_output=True,**kw)
  if r.returncode:
   (home/'error-private.log').write_bytes(r.stdout+r.stderr)
   raise RuntimeError('Owner operation failed; no credential output emitted')
  return r.stdout
 code=source.read_text().removeprefix('<?php').replace('clubora.','clubunio.')
 rehearsal_connection=None
 def native(action,db='-',packet=None):
  wire=dict(packet or m['packet'])
  if db!='-':wire['rehearsal_connection']=rehearsal_connection
  return run(['runuser','-u',actor,'--',php,'-r',code,action,env,db],input=json.dumps(wire).encode(),cwd=root)
 clone=None
 try:
  if env=='prod' and mode=='test':
   load="require getcwd().'/vendor/autoload.php';$v=Dotenv\\Dotenv::parse(file_get_contents('/root/clubunio-svs-production/code/.env.postgresql.local'));echo json_encode(['username'=>$v['PGUSER'],'password'=>$v['PGPASSWORD']],JSON_THROW_ON_ERROR);"
   rehearsal_connection=json.loads(run([php,'-r',load],cwd=root));assert rehearsal_connection['username']=='userunio'
   clone='clubunio_ai_rehearsal_'+uuid.uuid4().hex[:8]
   dump=home/('before-prod-'+uuid.uuid4().hex+'.dump')
   with dump.open('xb') as f:subprocess.run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_prod'],stdout=f,stderr=subprocess.PIPE,check=True)
   run(['runuser','-u','postgres','--','createdb','-O','userunio',clone])
   run(['runuser','-u','postgres','--','psql','-X','-v','ON_ERROR_STOP=1','-d',clone,'-c','REVOKE ALL ON DATABASE '+clone+' FROM PUBLIC'])
   role=json.loads(native('role'))['role'];assert __import__('re').fullmatch('[a-z_][a-z0-9_]*',role)
   run(['runuser','-u','postgres','--','psql','-X','-v','ON_ERROR_STOP=1','-d',clone,'-c','GRANT CONNECT ON DATABASE '+clone+' TO '+role])
   native('probe',clone)
   with dump.open('rb') as f:run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=userunio','--no-owner','--no-privileges','-d',clone],stdin=f)
   role=json.loads(native('role'))['role'];assert __import__('re').fullmatch('[a-z_][a-z0-9_]*',role)
   sql='GRANT CONNECT ON DATABASE '+clone+' TO '+role+'; GRANT USAGE ON SCHEMA clubunio TO '+role+'; GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA clubunio TO '+role+'; GRANT USAGE,SELECT,UPDATE ON ALL SEQUENCES IN SCHEMA clubunio TO '+role+';'
   run(['runuser','-u','postgres','--','psql','-X','-v','ON_ERROR_STOP=1','-d',clone,'-c',sql])
  if mode=='apply':
   backup=native('backup');assert hashlib.sha256(backup).hexdigest()==m['packet']['before'];(home/('connection-before-'+env+'.json')).write_bytes(backup)
  result=json.loads(native(mode,clone or '-'));assert all(hashlib.sha256((root/n).read_bytes()).hexdigest()==h for n,h in m['protected'].items());(home/(mode+'-'+env+'.json')).write_text(json.dumps(result,indent=2));print(json.dumps(result))
 finally:
  if clone:run(['runuser','-u','postgres','--','dropdb',clone])
if __name__=='__main__':
 os.umask(0o077)
 try:main()
 except BaseException as e:
  print(json.dumps({'failed':True,'type':type(e).__name__}),file=sys.stderr);sys.exit(1)
