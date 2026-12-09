"""Transport reviewed main packages; never refresh business data or reuse a PROD permit."""
import base64,hashlib,json,runpy,subprocess,sys
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];WORK=ROOT/'storage/framework/testing/main-promotion'
SSH=runpy.run_path(str(ROOT/'tools/onboarding-runtime-inspect.py'))['SSH']
def sha(b):return hashlib.sha256(b).hexdigest()
def remote(host,code,sudo=False,timeout=90):
 r=subprocess.run(SSH+[host,('sudo -n ' if sudo else '')+'python3 -'],input=code.encode(),capture_output=True,timeout=timeout)
 if r.returncode:raise RuntimeError('Remote release operation stopped; private diagnostic retained')
 return json.loads(r.stdout)
def upload(host,home,files,sudo=False):
 for name,content in files.items():
  assert '/' not in name
  code='from pathlib import Path;import sys,os;os.umask(0o077);p=Path('+repr(home)+');p.mkdir(parents=True,exist_ok=True,mode=0o700);f=p/'+repr(name)+';f.write_bytes(sys.stdin.buffer.read());f.chmod(0o600)'
  import shlex
  subprocess.run(SSH+[host,('sudo -n ' if sudo else '')+'python3 -c '+shlex.quote(code)],input=content,capture_output=True,check=True)
def main():
 env,mode=sys.argv[1:];assert env in ['dev','stage','prod'] and mode in ['prepare','qa','install','make','inspect','seal','check','apply']
 home='/root/clubunio-releases/main-'+env+'-20261209';host='admin@svs-pi-server' if env=='dev' else 'root@vps.clubunio.com'
 if mode=='prepare':
  inv=json.loads((WORK/(env+'-inventory.json')).read_text());files={};before={};retained={}
  for n in inv['different']+inv['missing']:
   if n in ['composer.json','composer.lock','app/ClubUnio/Services/SvsDeltaImporter.php','public/.htaccess','public/index.php'] or (n.startswith('database/') and n not in inv['missing']):
    retained[n]='private importer / installed dependency / historical migration / server adapter';continue
   native=WORK/env/'before'/n
   candidate=WORK/env/'candidate'/n
   if candidate.is_file():b=candidate.read_bytes()
   else:
    b=(ROOT/n).read_bytes()
    if Path(n).suffix in ['.php','.json','.css','.js','.svg','.html','.txt']:b=b.replace(b'\r\n',b'\n').replace(b'clubora',b'clubunio')
   assert b'<<<<<<<' not in b,n
   if native.is_file() and native.read_bytes()==b:continue
   if inv['files'][n] is not None and not native.is_file():raise RuntimeError('Missing reviewed before image: '+n)
   before[n]=sha(native.read_bytes()) if native.is_file() else None;files[n]=b
  commit=subprocess.check_output(['git','rev-parse','HEAD'],cwd=ROOT,text=True).strip()
  m={'target':env,'source_commit':commit,'tenant_id':{'dev':4,'stage':3,'prod':12}[env],'origin':{'dev':'https://dev.clubunio.ch','stage':'https://stage.clubunio.com','prod':'https://app.clubunio.com'}[env],
     'files':{n:base64.b64encode(b).decode() for n,b in files.items()},'hashes':{n:sha(b) for n,b in files.items()},'before':before,'runtime_before':inv['files'],'protected':inv['protected'],'retained_adapters':retained,'schema_action':'none: all main migrations already recorded'}
  payload=json.dumps(m,indent=2).encode();(WORK/(env+'-payload.json')).write_bytes(payload)
  parts={'payload.json':payload,'owner.py':(ROOT/'deploy/main-promotion/owner.py').read_bytes(),'qa.php':(ROOT/'deploy/main-promotion/qa.php').read_bytes()}
  upload(host,home,parts,sudo=env=='dev')
  if env=='dev':
   upload('root@vps.clubunio.com',home,parts)
   # Existing DEV source and cached configuration travel privately through SSH stdin.
   archive_code="""from pathlib import Path
import io,tarfile,sys
r=Path('/var/www/svs-laravel/current').resolve();buf=io.BytesIO()
with tarfile.open(fileobj=buf,mode='w:gz')as t:
 for n in ['app','config','routes','resources','lang','database','bootstrap/app.php','bootstrap/providers.php','composer.json','composer.lock']:
  if (r/n).exists():t.add(r/n,arcname=n)
 for n in PUBLIC_FILES:
  if (r/n).is_file():t.add(r/n,arcname=n)
sys.stdout.buffer.write(buf.getvalue())
""".replace('PUBLIC_FILES',repr([n for n in inv['files'] if n.startswith('public/')]))
   arc=subprocess.run(SSH+[host,'sudo -n python3 -'],input=archive_code.encode(),capture_output=True,check=True).stdout
   config=subprocess.run(SSH+[host,'sudo -n cat /var/www/svs-laravel/current/bootstrap/cache/config.php'],capture_output=True,check=True).stdout
   upload('root@vps.clubunio.com',home,{'native.tar.gz':arc,'dev-config.php':config})
   remote('root@vps.clubunio.com',"from pathlib import Path;import tarfile,json,uuid;p=Path("+repr(home)+");d=p/'native';assert not d.is_symlink();\nif d.exists():\n assert (d/'bootstrap/app.php').is_file();d.rename(p/('native-before-'+uuid.uuid4().hex))\nd.mkdir(mode=0o700);t=tarfile.open(p/'native.tar.gz');assert all(not Path(x.name).is_absolute() and '..'not in Path(x.name).parts and (x.isfile()or x.isdir()) for x in t);t.extractall(d,filter='data');print(json.dumps(True))")
  print(json.dumps({'target':env,'prepared':True,'files':len(files),'payload_sha256':sha(payload),'source_commit':commit,'schema_changes':False}));return
 if mode in ['qa','install']:
  assert not (env=='prod' and mode=='install'),'PROD installation is only through apply'
  pin=sha((WORK/(env+'-payload.json')).read_bytes());dest='root@vps.clubunio.com' if mode=='qa' else host
  if mode=='qa':
   helpers={'owner.py':(ROOT/'deploy/main-promotion/owner.py').read_bytes(),'qa.php':(ROOT/'deploy/main-promotion/qa.php').read_bytes()}
   upload(dest,home,helpers)
   if env=='dev':upload(host,home,helpers,sudo=True)
  code="""from pathlib import Path
import subprocess,json
h=Path(HOME);r=subprocess.run(['/usr/bin/python3',str(h/'owner.py'),MODE,ENV,str(h/'payload.json'),PIN],capture_output=True);(h/(MODE+'-private.log')).write_bytes(r.stdout+r.stderr)
assert r.returncode==0,'Main release stopped; inspect private log'
d=json.loads(r.stdout);print(json.dumps(d))
""".replace('HOME',repr(home)).replace('MODE',repr(mode)).replace('ENV',repr(env)).replace('PIN',repr(pin))
  d=remote(dest,code,sudo=env=='dev' and mode=='install',timeout=1800)
  if env=='dev' and mode=='qa':upload(host,home,{'qa-proof.json':json.dumps(d).encode()},sudo=True)
 else:
  assert env=='prod'
  if mode=='make':
   code="""from pathlib import Path
import hashlib,json,datetime,uuid
h=Path(HOME);r=Path('/root/clubunio-svs-production');a=Path('/home/runcloud/webapps/ClubUnioProd');s=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
m=json.loads((h/'payload.json').read_text());q=json.loads((h/'qa-proof.json').read_text());assert q['payload_sha256']==s(h/'payload.json') and q['native_checks']>=75 and q['rolled_back']
runtime=json.loads((r/'runtime-files.json').read_text());assert all(s(a/n)==v for n,v in runtime.items()),'Unreviewed importer runtime drift'
snaps=sorted((r/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)
snapshot=next(p for p in snaps if 0<=(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
expected={n:m['hashes'].get(n,v) for n,v in runtime.items()}
artifacts=[h/n for n in ['payload.json','qa-proof.json','owner.py','qa.php']]
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':s(r/'release-gate/prod-release-svs-gate.py'),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':None,'migration_live_sql':None,'expected_runtime':expected,'artifacts':{str(p):s(p)for p in artifacts},'commands':[['/usr/bin/python3',str(h/'owner.py'),'install','prod',str(h/'payload.json'),s(h/'payload.json')]]}
(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id'],'snapshot_utc':json.loads(snapshot.read_text())['completed_utc']}))
"""
  elif mode=='seal':
   code="""from pathlib import Path
import json
h=Path(HOME);d=json.loads((h/'gate-inspect.json').read_text());p=Path(d['private_proof']).parent
assert json.loads((p/'schema-before.json').read_text())==json.loads((p/'schema-candidate.json').read_text()),'Unexpected code-only schema delta'
plan=h/'plan.json';m=json.loads(plan.read_text());m['expected_schema_sha256']=d['schema_sha256'];plan.write_text(json.dumps(m,indent=2));print(json.dumps({'sealed':True,'schema_unchanged':True,'schema_sha256':d['schema_sha256']}))
"""
  else:
   code="""from pathlib import Path
import subprocess,json
h=Path(HOME);r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',MODE,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+MODE+'-private.log')).write_bytes(r.stdout+r.stderr)
assert r.returncode==0,'PROD release gate stopped; private diagnostic retained'
d=json.loads(r.stdout);(h/('gate-'+MODE+'.json')).write_text(json.dumps(d,indent=2));print(json.dumps(d))
""".replace('MODE',repr(mode))
  d=remote('root@vps.clubunio.com',code.replace('HOME',repr(home)),timeout=1800)
 public={k:v for k,v in d.items() if k not in ['private_proof','snapshot_dir','command','ticket','permit']}
 out=ROOT/'deploy/evidence/main-promotion-20261209';out.mkdir(parents=True,exist_ok=True);(out/(env+'-'+mode+'.json')).write_text(json.dumps(public,indent=2)+'\n')
 print(json.dumps({k:v for k,v in public.items() if k!='hashes'},indent=2))
if __name__=='__main__':main()
