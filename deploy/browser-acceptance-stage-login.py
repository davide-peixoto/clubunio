"""Repair only the already prepared synthetic Stage allowlist, retaining encrypted rollback."""
import hashlib,json,os,shutil,socket,subprocess,time
from pathlib import Path

HOME=Path('/root/clubunio-releases/browser-acceptance-20261204')
CONFIG=Path('/home/runcloud/webapps/ClubUnioStage/bootstrap/cache/config.php')
PHP='/RunCloud/Packages/php83rc/bin/php'
if os.geteuid()!=0 or socket.getfqdn()!='vps.clubunio.com':raise RuntimeError('Stage VPS root only')
os.umask(0o077)
fixture=json.loads((HOME/'fixture-stage-prepare.json').read_text())
if fixture['tenant_id']!=99412041:raise RuntimeError('Wrong tenant')
users=json.loads((HOME/'identities-stage.json').read_text())['users']
if len(users)!=5 or any(not u['username'].startswith('qa-browser-stage-') for u in users.values()):raise RuntimeError('Wrong identities')
before=CONFIG.read_bytes()
crypt=['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key']
backup=subprocess.run(crypt+['-salt'],input=before,check=True,capture_output=True).stdout
if subprocess.run(crypt+['-d'],input=backup,check=True,capture_output=True).stdout!=before:raise RuntimeError('Backup failed')
(HOME/('stage-login-config-'+str(time.time_ns())+'.enc')).write_bytes(backup)
code=r'''$c=require $argv[1];$before=$c;$users=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR)['users'];$f=json_decode(file_get_contents($argv[3]),true,512,JSON_THROW_ON_ERROR);foreach($users as $r=>$u){$id=$f['accounts'][$r];$old=$c['clubunio-verein-oidc']['subjects'][$u['subject']]??null;if($old!==null&&$old!==$id)throw new LogicException('Collision');$c['clubunio-verein-oidc']['subjects'][$u['subject']]=$id;}file_put_contents($argv[4],'<?php return '.var_export($c,true).';'.PHP_EOL);'''
temp=CONFIG.with_name('.config.qa-login.php')
if temp.exists():raise RuntimeError('Occupied target')
try:
    shutil.copy2(CONFIG,temp);st=CONFIG.stat();os.chown(temp,st.st_uid,st.st_gid)
    subprocess.run([PHP,'-r',code,str(CONFIG),str(HOME/'identities-stage.json'),str(HOME/'fixture-stage-prepare.json'),str(temp)],check=True,capture_output=True)
    if CONFIG.read_bytes()!=before:raise RuntimeError('Concurrent config change')
    os.replace(temp,CONFIG)
finally:
    temp.unlink(missing_ok=True)
proof={'stage_only':True,'qa_subjects':5,'before':hashlib.sha256(before).hexdigest(),'after':hashlib.sha256(CONFIG.read_bytes()).hexdigest()}
(HOME/'stage-login-repair.json').write_text(json.dumps(proof,indent=2))
print(json.dumps(proof))
