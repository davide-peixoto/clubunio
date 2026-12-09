"""Deploy only the glass feedback stylesheet and two theme references per phase."""
import base64,hashlib,json,os,subprocess,sys,time,urllib.request
from pathlib import Path

def main():
 phase=sys.argv[1];assert phase in ['dev','stable']and os.geteuid()==0
 home=Path('/root/clubunio-releases/keycloak-feedback-20261202');payload=home/(phase+'-payload.json')
 assert hashlib.sha256(payload.read_bytes()).hexdigest()==sys.argv[2]
 data=json.loads(payload.read_text());root=Path('/opt/keycloak/themes').resolve()
 names={('clubunio-glass-dev'if phase=='dev'else'clubunio-glass')+'/login/theme.properties',('sv-sissach-glass-dev'if phase=='dev'else'sv-sissach-glass')+'/login/theme.properties',('clubunio-glass-dev'if phase=='dev'else'clubunio-glass')+'/login/resources/css/clubunio-feedback-v1.css'}
 assert set(data)==names
 os.umask(0o077);backup=home/(phase+'-before-'+str(time.time_ns()));backup.mkdir(mode=0o700);original={};metadata={}
 for name,item in data.items():
  path=root/name;assert path.resolve().is_relative_to(root)and not path.is_symlink()
  original[name]=path.read_bytes()if path.is_file()else None
  assert (hashlib.sha256(original[name]).hexdigest()if original[name]is not None else None)==item['before'],'Concurrent theme change'
  content=base64.b64decode(item['content']);assert hashlib.sha256(content).hexdigest()==item['after']
  st=(path if path.exists()else path.with_name('clubunio-glass-v10.css')).stat();metadata[name]=(st.st_uid,st.st_gid,st.st_mode&0o777)
  if original[name]is not None:
   old=backup/name;old.parent.mkdir(parents=True,exist_ok=True);old.write_bytes(original[name])
 (backup/'metadata.json').write_text(json.dumps({'files':{n:{'exists':original[n]is not None,'metadata':metadata[n]}for n in names}},indent=2))
 def restart():
  subprocess.run(['systemctl','restart','keycloak'],capture_output=True,timeout=45,check=True)
  for _ in range(24):
   try:
    with urllib.request.urlopen('http://127.0.0.1:8180/realms/clubunio/.well-known/openid-configuration',timeout=2)as response:
     discovery=json.load(response);assert discovery['issuer']=='https://auth.clubunio.com/realms/clubunio';return
   except Exception:time.sleep(2)
  raise RuntimeError('Keycloak readiness failed')
 try:
  for name,item in data.items():
   path=root/name;path.write_bytes(base64.b64decode(item['content']));os.chown(path,*metadata[name][:2]);path.chmod(metadata[name][2])
  restart()
  for name,item in data.items():assert hashlib.sha256((root/name).read_bytes()).hexdigest()==item['after']
 except BaseException:
  for name in names:
   path=root/name
   if original[name]is None:path.unlink(missing_ok=True)
   else:path.write_bytes(original[name])
  restart();raise
 result={'phase':phase,'files':3,'backup':str(backup),'keycloak_ready':True,'auth_configuration_changed':False,'javascript_changed':False}
 (home/(phase+'-installed.json')).write_text(json.dumps(result,indent=2));print(json.dumps(result))
if __name__=='__main__':main()
