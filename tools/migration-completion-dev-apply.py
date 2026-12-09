"""Apply exact Pi source and data after a fresh VPS-hosted DEV database copy rehearsal."""
import base64, hashlib, json, os
from pathlib import Path
import pwd, shutil, subprocess, sys

def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None

assert os.geteuid()==0 and len(sys.argv)==2
home=Path('/root/clubunio-releases/migration-completion-20261208/dev');pin=sys.argv[1]
assert sha(home/'payload.json')==pin and not(home/'applied.json').exists()
data=json.loads((home/'payload.json').read_text());proof=json.loads((home/'copy-proof.json').read_text())
assert proof['passed'] and proof['target']=='dev' and proof['payload_sha256']==pin and proof['owner_sha256']==sha(home/'owner.py')
root=Path(data['root']);assert root==Path('/var/www/svs-laravel/current').resolve()
def run(args,content=None):
 p=subprocess.run(args,input=content,capture_output=True,cwd=root)
 if p.returncode:
  (home/'apply-private.log').write_bytes(p.stdout+p.stderr);raise RuntimeError('Pi reconciliation failed; see private apply log')
 return p.stdout
assert all(sha(root/n)==v for n,v in {**data['before'],**data['protected']}.items())
for n,encoded in data['files'].items():
 dest=root/n;assert not dest.is_symlink() and dest.resolve().is_relative_to(root) and dest.parent.is_dir()
 temp=dest.with_name('.'+dest.name+'.completion-next');assert not temp.exists()
 if dest.exists():
  old=home/'source-before'/n;old.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,old);shutil.copy2(dest,temp);os.chown(temp,dest.stat().st_uid,dest.stat().st_gid)
 else:temp.touch(mode=0o640);os.chown(temp,0,pwd.getpwnam('www-data').pw_gid)
 temp.write_bytes(base64.b64decode(encoded));os.replace(temp,dest)
expected={str(p['tenant_id']):p['plan_hash']for p in proof['qa']['plans']}
result=json.loads(run(['runuser','-u','www-data','--','/usr/bin/php','tools/migration-completion-native.php',str(root),data['database'],'apply'],json.dumps(expected).encode()))
assert result['passed'] and not result['rollback'] and all(sha(root/n)==v for n,v in data['protected'].items())
run(['systemctl','reload','php8.3-fpm']);(home/'applied.json').write_text(json.dumps(result,indent=2))
print(json.dumps({'target':'dev','passed':True,'result':result}))
