"""Install a reviewed DEV bundle. Opt-in is cache-only and intentionally disables on config rebuild."""
import hashlib
import json
import os
from pathlib import Path
import pwd
import grp
import re
import socket
import subprocess
import tarfile

HOME=Path('/root/clubunio-integration-platform-20261206-retry1')
CURRENT=Path('/var/www/svs-laravel/current')

def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

def run(args):
 result=subprocess.run(args,capture_output=True,cwd=CURRENT.resolve())
 if result.returncode:
  with (HOME/'private-errors.log').open('ab') as log:log.write(result.stdout+result.stderr+b'\n')
  raise RuntimeError('DEV integration command failed: '+Path(args[0]).name)
 return result.stdout

def artisan(command):return run(['runuser','-u','www-data','--','php',str(CURRENT.resolve()/'artisan'),command])

def replace(path,data,info):
 missing=[];directory=path.parent
 while not directory.exists():missing.append(directory);directory=directory.parent
 for directory in reversed(missing):
  directory.mkdir(mode=0o755);os.chown(directory,pwd.getpwnam('admin').pw_uid,grp.getgrnam('www-data').gr_gid);os.chmod(directory,0o755)
 tmp=path.with_name(path.name+'.integration-next');assert not tmp.exists()
 tmp.write_bytes(data);os.chown(tmp,info['uid'],info['gid']);os.chmod(tmp,info['mode']);os.replace(tmp,path)

def main():
 assert os.geteuid()==0 and socket.gethostname()=='svs-pi-server'
 os.umask(0o077);HOME.mkdir(parents=True,exist_ok=True,mode=0o700)
 assert not (HOME/'before.json').exists(),'Inspect existing installation before retry'
 baseline=json.loads((HOME/'baseline.json').read_text());manifest=json.loads((HOME/'manifest.json').read_text())
 proof=json.loads((HOME/'ddl-applied.json').read_text());assert proof['database']=='clubunio_dev' and proof['backup_verified']
 root=CURRENT.resolve();assert str(root)==baseline['release']
 assert re.fullmatch('/var/www/svs-laravel/releases/[a-zA-Z0-9-]+',str(root))
 assert not (root/'storage/framework/down').exists()
 for name,digest in {**baseline['files'],**baseline['protected']}.items():assert sha(root/name)==digest,'Native changed: '+name
 files={}
 with tarfile.open(HOME/'integration.tar.gz') as archive:
  assert {m.name for m in archive.getmembers()}==set(manifest)
  for member in archive.getmembers():
   assert member.isfile() and not member.name.startswith('/') and '..' not in Path(member.name).parts
   assert member.name.startswith(('app/ClubUnio/','app/Console/Commands/','config/','database/clubunio/','lang/','resources/views/clubunio/','routes/','tools/','public/js/'))
   data=archive.extractfile(member).read();assert hashlib.sha256(data).hexdigest()==manifest[member.name]
   files[member.name]=data
 entries={}
 for name in [*files,'bootstrap/cache/config.php','bootstrap/cache/routes-v7.php']:
  path=root/name;assert not path.is_symlink()
  info={'sha256':sha(path),'uid':pwd.getpwnam('admin').pw_uid,'gid':grp.getgrnam('www-data').gr_gid,'mode':0o640}
  if path.is_file():
   st=path.stat();info.update(uid=st.st_uid,gid=st.st_gid,mode=st.st_mode&0o777)
   backup=HOME/'before'/name;backup.parent.mkdir(parents=True,exist_ok=True);backup.write_bytes(path.read_bytes())
  entries[name]=info
 assert entries['bootstrap/cache/config.php']['sha256'] is not None
 (HOME/'before.json').write_text(json.dumps(entries,indent=2))
 try:
  artisan('down')
  for name,data in files.items():
   replace(root/name,data,entries[name])
   if name.endswith('.php'):run(['php','-l',str(root/name)])
  patch=HOME/'patch-config.php'
  patch.write_text("<?php $p='/var/www/svs-laravel/current/bootstrap/cache/config.php';$c=require $p;$c['clubunio-integration-platform']=['enabled'=>true,'development'=>true];file_put_contents($p,'<?php return '.var_export($c,true).';');echo 'CONFIG_DELTA_OK';")
  run(['php',str(patch)])
  artisan('route:cache');artisan('view:cache')
  raw_qa=run(['runuser','-u','www-data','--','php',str(root/'tools/integration-platform-dev-qa.php'),str(root)])
  (HOME/'private-qa-output.log').write_bytes(raw_qa)
  qa=json.loads(raw_qa)
  assert qa['ok'] and qa['rollback']
  for name,digest in baseline['protected'].items():
   if name not in ['bootstrap/cache/config.php','bootstrap/cache/routes-v7.php']:assert sha(root/name)==digest
  run(['systemctl','reload','php8.3-fpm']);artisan('up')
  result={'ok':True,'target':'dev','files':len(files),'qa':qa,'manifest':manifest,'config_cache_only':True}
  (HOME/'installed.json').write_text(json.dumps(result,indent=2));print(json.dumps({'ok':True,'target':'dev','files':len(files),'checks':qa['count']}))
 except Exception:
  for name,info in entries.items():
   if info['sha256'] is None:(root/name).unlink(missing_ok=True)
   else:replace(root/name,(HOME/'before'/name).read_bytes(),info)
  try:
   artisan('view:clear');run(['systemctl','reload','php8.3-fpm'])
  finally:artisan('up')
  raise

if __name__=='__main__':main()
