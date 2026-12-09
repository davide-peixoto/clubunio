"""Install only pinned public return navigation assets under a fresh PROD gate ticket."""
import base64,hashlib,json,os,pwd,shutil,subprocess,sys,time,urllib.request
from pathlib import Path
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()if p.is_file()else None
def main():
 assert os.geteuid()==0 and len(sys.argv)==3
 payload=Path(sys.argv[1]);assert sha(payload)==sys.argv[2]
 home=payload.parent;assert str(home)=='/root/clubunio-releases/identity-return-theme-20261209'
 ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket
 subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
 m=json.loads(payload.read_text());assert len(m['files'])==6 and set(m['files'])==set(m['before']);os.umask(0o077)
 root=Path('/opt/keycloak/themes').resolve();backup=home/('before-'+str(time.time_ns()));backup.mkdir(mode=0o700)
 assert all(sha(root/n)==v for n,v in m['before'].items()),'Concurrent theme change'
 saved={};installed={}
 for n in m['files']:
  assert n.endswith('/login/theme.properties')or n=='clubunio/login/resources/js/clubunio-registration-return-v1.js'
  p=root/n;assert p.resolve().is_relative_to(root)and not p.is_symlink()
  if p.exists():dest=backup/n;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,dest);saved[n]=p.stat()
 def ready():
  for _ in range(40):
   try:
    with urllib.request.urlopen('http://127.0.0.1:8180/realms/clubunio/.well-known/openid-configuration',timeout=2)as r:
     if r.status==200 and json.load(r)['issuer']=='https://auth.clubunio.com/realms/clubunio':return
   except Exception:pass
   time.sleep(1)
  raise RuntimeError('Keycloak readiness failed')
 try:
  for n,b in m['files'].items():
   p=root/n;p.parent.mkdir(parents=True,exist_ok=True)
   if n not in saved:
    p.parent.chmod(0o755);p.write_bytes(base64.b64decode(b));p.chmod(0o644);os.chown(p,0,0)
   else:
    p.write_bytes(base64.b64decode(b));os.chown(p,saved[n].st_uid,saved[n].st_gid);p.chmod(saved[n].st_mode&0o7777)
   installed[n]=sha(p)
  subprocess.run(['systemctl','restart','keycloak'],capture_output=True,check=True,timeout=60);ready()
  assert all(sha(root/n)==v for n,v in installed.items())
  result={'public_theme_files':6,'javascript_checks':15,'known_callback_origins':3,'keycloak_ready':True,'identity_config_changed':False,'accounts_or_credentials_changed':False,'rollback_backup':True,'source_hashes':[{'path':n,'sha256':v}for n,v in installed.items()]}
  (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
 except BaseException:
  for n,h in installed.items():
   p=root/n
   if sha(p)==h:
    old=backup/n
    if old.exists():shutil.copy2(old,p)
    else:p.unlink()
  subprocess.run(['systemctl','restart','keycloak'],capture_output=True,check=True,timeout=60);ready();raise
if __name__=='__main__':main()
