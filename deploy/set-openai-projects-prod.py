"""One-time sealed project assignment; separate tenant and platform support scopes."""
import os,json,re,hashlib,subprocess,shutil
from pathlib import Path
H=Path('/root/clubunio-releases/openai-projects-20261202');A=Path('/home/runcloud/webapps/ClubUnioProd');PHP='/RunCloud/Packages/php83rc/bin/php'
def run(args,data=None):
 p=subprocess.run(args,input=data,capture_output=True)
 if p.returncode:raise RuntimeError('Project configuration command failed; private values suppressed')
 return p.stdout
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def replace(dest,data):
 tmp=dest.with_name(dest.name+'.projects-next');tmp.write_bytes(data);shutil.copystat(dest,tmp);s=dest.stat();os.chown(tmp,s.st_uid,s.st_gid);tmp.replace(dest)
def main():
 assert os.geteuid()==0;os.umask(0o077);p=json.loads((H/'projects.json').read_text());mode=os.sys.argv[1];cache=A/'bootstrap/cache/config.php';env=A/'.env'
 if mode=='prepare':
  code=b'<?php $c=require $argv[1];$old=$c;$p=json_decode(file_get_contents($argv[2]),true);$c["clubunio-support"]["openai_project"]=$p["support"];$test=$c;$test["clubunio-support"]["openai_project"]=$old["clubunio-support"]["openai_project"];if($test!==$old)exit(1);echo "<?php return ".var_export($c,true).";";'
  # PHP script file stays non-secret; captured stdout contains private config.
  (H/'transform.php').write_bytes(code);new=run([PHP,str(H/'transform.php'),str(cache),str(H/'projects.json')]);(H/'config.next.php').write_bytes(new);run([PHP,'-l',str(H/'config.next.php')])
  text=env.read_text();matches=re.findall(r'^CLUBUNIO_SUPPORT_OPENAI_PROJECT=(.*)$',text,re.M);assert len(matches)<=1 and all(x.strip().strip('\"\'') in ['',p['support']] for x in matches)
  text=re.sub(r'^CLUBUNIO_SUPPORT_OPENAI_PROJECT=.*$', 'CLUBUNIO_SUPPORT_OPENAI_PROJECT='+p['support'],text,flags=re.M) if matches else text.rstrip()+'\nCLUBUNIO_SUPPORT_OPENAI_PROJECT='+p['support']+'\n'
  (H/'env.next').write_text(text);(H/'files-before.json').write_text(json.dumps({'cache':sha(cache),'env':sha(env)}));print('Support config copy verified; other config fields unchanged.');return
 ticket=os.environ['CLUBUNIO_SVS_RELEASE_TICKET'];run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',*os.sys.argv])])
 before=json.loads((H/'files-before.json').read_text());assert sha(cache)==before['cache'] and sha(env)==before['env']
 for dest,label in [(cache,'cache'),(env,'env')]:
  backup=H/(label+'.before.enc');run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-out',str(backup)],dest.read_bytes());assert run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-in',str(backup)])==dest.read_bytes()
 run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','clubunio_prod'],(H/'live.sql').read_bytes())
 replace(env,(H/'env.next').read_bytes());replace(cache,(H/'config.next.php').read_bytes());run(['systemctl','reload','php83rc-fpm']);print('Project IDs assigned; keys, budgets and activation flags unchanged.')
if __name__=='__main__':main()
