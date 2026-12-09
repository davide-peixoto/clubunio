"""Hash-pinned association dossier source release; schema/data are applied separately."""
import base64,hashlib,json,os,pwd,shutil,socket,subprocess,sys,time
from pathlib import Path

def main():
 assert os.geteuid()==0 and len(sys.argv)==4
 env,payload_name,pin=sys.argv[1:];assert env in ['dev','stage','prod']
 dev=env=='dev';root=Path('/var/www/svs-laravel/current').resolve()if dev else Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
 assert root.is_dir() and (socket.getfqdn()=='vps.clubunio.com' if not dev else str(root)=='/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1')
 user='www-data'if dev else'clubunio-'+env;php='/usr/bin/php'if dev else'/RunCloud/Packages/php83rc/bin/php'
 payload=Path(payload_name);assert hashlib.sha256(payload.read_bytes()).hexdigest()==pin;m=json.loads(payload.read_text());assert m['target']==env
 files={n:base64.b64decode(b)for n,b in m['files'].items()};assert len(files)==13 and set(files)==set(m['before'])
 os.umask(0o077);home=Path('/root/clubunio-releases/association-members-'+env+'-'+str(time.time_ns()));home.mkdir(parents=True,mode=0o700)
 def digest(p):return hashlib.sha256(p.read_bytes().replace(b'\r\n',b'\n')).hexdigest()if p.is_file()else None
 def run(args,actor=False):
  if actor:args=['runuser','-u',user,'--']+args
  r=subprocess.run(args,cwd=root,capture_output=True)
  if r.returncode:(home/'private-error.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Release check failed: '+Path(args[0]).name)
  return r.stdout
 protected={n:digest(root/n)for n in ['.env','.env.postgresql.local','bootstrap/cache/config.php','composer.lock']}
 before=home/'before';metadata={};installed=[]
 for name,content in files.items():
  assert not Path(name).is_absolute()and'..'not in Path(name).parts and name.startswith(('app/','lang/','resources/views/','tools/','routes/','database/clubunio/'))
  dest=root/name;assert not dest.is_symlink()and dest.resolve().is_relative_to(root)
  assert digest(dest)==m['before'][name], 'Concurrent source change: '+name
  if dest.exists():
   st=dest.stat();metadata[name]=[st.st_uid,st.st_gid,st.st_mode&0o7777];copy=before/name;copy.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,copy)
  else:metadata[name]=None
  candidate=home/('lint-'+str(len(metadata))+'.php');candidate.write_bytes(content)
  if name.endswith('.php'):run([php,'-l',str(candidate)])
 (home/'metadata.json').write_text(json.dumps(metadata));(home/'payload-pin.txt').write_text(pin)
 try:
  for name,content in files.items():
   dest=root/name;assert dest.parent.is_dir();temporary=dest.with_name('.'+dest.name+'.association-next');assert not temporary.exists()
   if dest.exists():shutil.copy2(dest,temporary);os.chown(temporary,*metadata[name][:2])
   temporary.write_bytes(content)
   if metadata[name]is None:
    temporary.chmod(0o640)
    if dev:os.chown(temporary,0,pwd.getpwnam(user).pw_gid)
    else:run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(temporary)])
   os.replace(temporary,dest);installed.append(name)
  run([php,'artisan','route:cache'],True);run([php,'artisan','view:cache'],True)
  qa=json.loads(run([php,'tools/association-native-qa.php',str(root),env],True));assert not qa['failed']and qa['rollback']
  assert all(digest(root/n)==sha for n,sha in protected.items()),'Protected runtime changed'
  routes=json.loads(run([php,'artisan','route:list','--path=sfv-photo','--json'],True));assert len(routes)==1
  run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm'])
  receipt={'target':env,'files':len(files),'backup':str(home),'protected_runtime_unchanged':True,'qa':qa,'url_path':routes[0]['uri'],'schema_changes':'prepared separately','business_data_backfill':False,'hashes':{n:digest(root/n)for n in files}}
  (home/'installed.json').write_text(json.dumps(receipt,indent=2));print(json.dumps(receipt))
 except BaseException:
  for name in reversed(installed):
   dest=root/name;assert digest(dest)==hashlib.sha256(files[name].replace(b'\r\n',b'\n')).hexdigest(),'Concurrent change during rollback'
   if metadata[name]is None:dest.unlink()
   else:shutil.copy2(before/name,dest);os.chown(dest,*metadata[name][:2]);os.chmod(dest,metadata[name][2])
  run([php,'artisan','route:cache'],True);run([php,'artisan','view:cache'],True)
  (home/'rolled-back.json').write_text(json.dumps({'target':env,'source_rollback':True}));raise
if __name__=='__main__':main()
