"""Pinned, four-way environment-preserving web SSO deployment. No DDL or accounts."""
import base64,fcntl,hashlib,json,os,pwd,re,socket,subprocess,sys,time
from pathlib import Path

def sha(b):return hashlib.sha256(b).hexdigest()
def main():
 env=sys.argv[1]; home=Path(sys.argv[2]); manifest=json.loads((home/'payload.json').read_text());assert manifest['environment']==env
 root=Path(manifest['root']);assert root.resolve()==root and root.is_dir()
 assert str(root)==('/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1'if env=='dev'else'/home/runcloud/webapps/ClubUnio'+env.capitalize())
 assert sha((home/'payload.json').read_bytes())==sys.argv[3],'Payload pin mismatch'
 assert env in ['dev','stage','prod'] and os.geteuid()==0
 assert (env=='dev' and socket.gethostname()=='svs-pi-server')or(env!='dev'and socket.getfqdn()=='vps.clubunio.com')
 php='php'if env=='dev'else'/RunCloud/Packages/php83rc/bin/php';user='www-data'if env=='dev'else'clubunio-'+env
 os.umask(0o077);lock=(home/'deployment.lock').open('w');fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
 backup=home/('before-'+str(time.time_ns()));backup.mkdir(mode=0o700);original={};meta={};changed=[];down=False
 def run(args,application=False):
  if application:args=['runuser','-u',user,'--']+args
  r=subprocess.run(args,cwd=root,capture_output=True)
  if r.returncode:
   with(backup/'private-errors.log').open('ab')as f:f.write(r.stdout+r.stderr)
   raise RuntimeError('Command failed: '+args[-1][:70])
  return r.stdout
 names=list(manifest['files']);assert 4<=len(names)<=20
 for name,item in manifest['files'].items():
  path=root/name;assert not path.is_symlink()and path.resolve().is_relative_to(root)
  original[name]=path.read_bytes()if path.is_file()else None
  assert (sha(original[name])if original[name]is not None else None)==item['before'],'Concurrent source change: '+name
  candidate=base64.b64decode(item['content']);assert sha(candidate)==item['after']
  if name.endswith('.php'):
   tmp=backup/('lint-'+str(len(original))+'.php');tmp.write_bytes(candidate);run([php,'-l',str(tmp)])
  if path.exists():
   st=path.stat();meta[name]=(st.st_uid,st.st_gid,st.st_mode&0o777)
  else:meta[name]=None
 protected=['.env','bootstrap/cache/config.php','composer.lock']
 for name in protected:
  p=root/name;assert sha(p.read_bytes())==manifest['protected'][name],'Concurrent protected change'
  original[name]=p.read_bytes()
  if name!='composer.lock':
   st=p.stat();meta[name]=(st.st_uid,st.st_gid,st.st_mode&0o777)
 key=backup/'rollback.key';key.write_bytes(os.urandom(32).hex().encode());key.chmod(0o600)
 crypt=['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key)]
 for name in ['.env','bootstrap/cache/config.php']:
  encrypted=subprocess.check_output(crypt+['-salt'],input=original[name]);assert subprocess.check_output(crypt+['-d'],input=encrypted)==original[name]
  (backup/(name.replace('/','_')+'.enc')).write_bytes(encrypted)
 for name in names:
  if original[name]is not None:
   p=backup/'sources'/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(original[name])
 def put(name,data):
  p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(data)
  attrs=meta.get(name)
  if attrs:os.chown(p,attrs[0],attrs[1]);p.chmod(attrs[2])
  else:
   u=pwd.getpwnam(user);os.chown(p,u.pw_uid,u.pw_gid);p.chmod(0o644)
 try:
  run([php,'artisan','down'],True);down=True
  for name,item in manifest['files'].items():changed.append(name);put(name,base64.b64decode(item['content']))
  envbytes=original['.env'];flag=b'CLUBUNIO_WEB_SSO_ENABLED';lines=envbytes.splitlines(keepends=True);found=False;out=[]
  for line in lines:
   if re.match(rb'\s*'+flag+rb'\s*=',line):
    assert not found,'Duplicate SSO flag';out.append(flag+b'=true\n');found=True
   else:out.append(line)
  if not found:
   if out and not out[-1].endswith(b'\n'):out[-1]+=b'\n'
   out.append(flag+b'=true\n')
  put('.env',b''.join(out))
  builder=backup/'config-builder.php';builder.write_text('''<?php
$c=(static fn($p)=>require $p)($argv[1]);
if(($c['session']['driver']??null)==='cookie')throw new RuntimeException('Server-side session required');
$before=$c; $c['clubunio-web-sso']=['enabled'=>true];$c['session']['lifetime']=60;
$check=$c;unset($before['clubunio-web-sso'],$check['clubunio-web-sso']);$before['session']['lifetime']=60;
if($before!==$check)throw new RuntimeException('Unexpected config delta');
file_put_contents($argv[1],'<?php return '.var_export($c,true).';'.PHP_EOL,LOCK_EX);
''')
  run([php,str(builder),str(root/'bootstrap/cache/config.php')])
  run([php,'artisan','route:cache'],True);run([php,'artisan','view:cache'],True)
  assert sha((root/'composer.lock').read_bytes())==manifest['protected']['composer.lock']
  for name,item in manifest['files'].items():assert sha((root/name).read_bytes())==item['after']
  service='php8.3-fpm'if env=='dev'else'php83rc-fpm';run(['systemctl','reload',service])
  run([php,'artisan','up'],True);down=False
  report={'environment':env,'files':len(names),'enabled':True,'idle_minutes':60,'encrypted_backup_roundtrip':True,'other_cached_config_preserved':True,'composer_lock_preserved':True,'backup':str(backup),'ddl':0}
  (home/'installed.json').write_text(json.dumps(report,indent=2));print(json.dumps(report))
 except BaseException:
  for name in changed:
   if original[name]is None:(root/name).unlink(missing_ok=True)
   else:put(name,original[name])
  put('.env',original['.env']);put('bootstrap/cache/config.php',original['bootstrap/cache/config.php'])
  subprocess.run(['systemctl','reload','php8.3-fpm'if env=='dev'else'php83rc-fpm'],capture_output=True)
  if down:
   subprocess.run(['runuser','-u',user,'--',php,'artisan','route:cache'],cwd=root,capture_output=True)
   subprocess.run(['runuser','-u',user,'--',php,'artisan','view:cache'],cwd=root,capture_output=True)
   subprocess.run(['runuser','-u',user,'--',php,'artisan','up'],cwd=root,capture_output=True)
  raise
if __name__=='__main__':main()
