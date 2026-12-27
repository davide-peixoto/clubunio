"""Install the existing ClubUnio favicon through the sealed PROD wrapper."""
import os,sys,json,hashlib,base64,subprocess,shutil,time
from pathlib import Path
assert os.geteuid()==0
payload=Path(sys.argv[1]);assert hashlib.sha256(payload.read_bytes()).hexdigest()==sys.argv[2]
ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket
subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
m=json.loads(payload.read_text());content=base64.b64decode(m['content']);assert hashlib.sha256(content).hexdigest()==m['sha256']
root=Path('/opt/keycloak/themes').resolve();dest=root/'clubunio/login/resources/img/favicon.ico';assert dest.resolve().is_relative_to(root)and not dest.is_symlink()
old=dest.read_bytes()if dest.exists()else None;assert (hashlib.sha256(old).hexdigest()if old else None)==m['before']
os.umask(0o077);backup=payload.parent/('before-'+str(time.time_ns()));backup.mkdir();(backup/'state.json').write_text(json.dumps({'existed':old is not None,'target':str(dest)}))
if old is not None:(backup/'favicon.ico').write_bytes(old)
reference=dest.with_name('clubunio-logo-horizontal.svg').stat();temp=dest.with_name('.favicon.ico-next');assert not temp.exists()
try:
 temp.write_bytes(content);os.chown(temp,reference.st_uid,reference.st_gid);temp.chmod(reference.st_mode&0o777);os.replace(temp,dest)
 assert hashlib.sha256(dest.read_bytes()).hexdigest()==m['sha256']
 result={'status':'installed','target':str(dest),'sha256':m['sha256'],'backup':str(backup),'realm_settings_changed':False,'service_restarted':False}
 (payload.parent/'installed.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
except BaseException:
 if old is None:dest.unlink(missing_ok=True)
 else:dest.write_bytes(old)
 temp.unlink(missing_ok=True);raise
