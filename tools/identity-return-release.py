"""Prepare exact native identity updates; PROD delivery uses the SVS release gate."""
import base64, hashlib, json, re, runpy, shlex, subprocess, sys, tempfile
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
remote=runpy.run_path(str(ROOT/'tools/onboarding-runtime-inspect.py'))['remote']
WORK=ROOT/'storage/framework/testing/identity-return-20261209';WORK.mkdir(parents=True,exist_ok=True)
BASE=['app/ClubUnio/Services/AutomaticClubIdentity.php','app/ClubUnio/Services/KeycloakSportRole.php','app/ClubUnio/Mobile/MobileKeycloakRegistration.php','app/ClubUnio/Http/PlatformOidcController.php','config/clubunio-verein-oidc.php','lang/de/identity_registration.php','lang/en/identity_registration.php']
RETURN=['app/ClubUnio/Services/KeycloakMigrationGateway.php','app/ClubUnio/Http/RegistrationAppReturnController.php','resources/views/clubunio/registration-app-return.blade.php','routes/clubunio-platform.php','config/clubunio-registration-onboarding.php']
DEV_PREREQUISITES=['app/ClubUnio/Mobile/MobilePublicIdentityPolicy.php','app/ClubUnio/Mobile/MobilePublicIdentityController.php','app/ClubUnio/Mobile/MobileIdentityChallenges.php','config/clubunio-public-identity.php']
NATIVE=runpy.run_path(str(ROOT/'tools/automatic-identity-stage-release.py'))['NATIVE']
def sha(b):return hashlib.sha256(b).hexdigest()
def git(ref,n):
 r=subprocess.run(['git','show',ref+':'+n],cwd=ROOT,capture_output=True)
 return None if r.returncode else r.stdout.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
def main():
 env,mode=sys.argv[1:];assert env in ['dev','stage','prod'];assert mode in ['inventory','prepare','qa','deploy','make','inspect','seal','check','apply']
 host='admin@svs-pi-server'if env=='dev'else'root@vps.clubunio.com'
 root='/var/www/svs-laravel/current'if env=='dev'else'/home/runcloud/webapps/ClubUnio'+env.capitalize()
 home='/root/clubunio-releases/identity-return-'+env+'-20261209'
 if mode=='inventory':
  result=remote('root@vps.clubunio.com',r'''import subprocess,json
out={}
for env in ['dev','stage','prod']:
 p=subprocess.run(['runuser','-u','postgres','--','psql','-X','-qAt','-d','clubunio_'+env,'-c',"select json_agg(x) from(select id,slug from clubunio.tenants where slug like 'sv-sissach%')x"],capture_output=True,check=True);out[env]=json.loads(p.stdout)
print(json.dumps(out))''');print(json.dumps(result));return
 if mode=='prepare':
  names=BASE+RETURN+(DEV_PREREQUISITES if env=='dev'else [])
  native=remote(host,'from pathlib import Path;import base64,json;r=Path('+repr(root)+');print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in '+repr(names+list(NATIVE))+'}))',sudo=env=='dev')
  m={'target':env,'source_commit':subprocess.check_output(['git','rev-parse','HEAD'],cwd=ROOT).decode().strip(),'files':{},'before':{},'tenant_id':{'dev':4,'stage':3,'prod':12}[env],'origin':{'dev':'https://dev.clubunio.ch','stage':'https://stage.clubunio.com','prod':'https://app.clubunio.com'}[env]}
  for n in names:
   old=base64.b64decode(native[n])if native[n]is not None else None;new=(ROOT/n).read_bytes().replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
   ref='848bd57b^'if env=='stage'or n in RETURN else'0ae1b4dc^'
   if env=='dev'and(n in DEV_PREREQUISITES or n in ['app/ClubUnio/Mobile/MobileKeycloakRegistration.php','app/ClubUnio/Services/KeycloakMigrationGateway.php','lang/de/identity_registration.php','lang/en/identity_registration.php']):ref='f1499e12^'
   ancestor=git(ref,n)
   if old is None:assert ancestor is None,n;merged=new
   elif ancestor is None:
    assert old.replace(b'\r\n',b'\n')==new,n;merged=new
   else:
    with tempfile.TemporaryDirectory()as tmp:
     paths=[Path(tmp)/v for v in ['native','base','next']]
     for p,b in zip(paths,[old.replace(b'\r\n',b'\n'),ancestor,new]):p.write_bytes(b)
     r=subprocess.run(['git','merge-file','--stdout',*map(str,paths)],capture_output=True)
     if r.returncode:
      (WORK/(env+'-conflict-'+Path(n).name)).write_bytes(r.stdout);raise RuntimeError('Explicit native merge required: '+n)
     merged=r.stdout
   m['files'][n]=base64.b64encode(merged).decode();m['before'][n]=sha(old)if old else None
  for n,(anchor,replacement)in NATIVE.items():
   old=base64.b64decode(native[n]);text=old.decode()
   if anchor in text:
    assert text.count(anchor)==1
    if replacement not in text:text=text.replace(anchor,replacement)
    m['files'][n]=base64.b64encode(text.encode()).decode();m['before'][n]=sha(old)
  p=WORK/('payload-'+env+'.json');p.write_text(json.dumps(m))
  remote(host,'from pathlib import Path;import json;p=Path('+repr(home)+');p.mkdir(parents=True,exist_ok=True,mode=0o700);print(json.dumps(True))',sudo=env=='dev')
  for f,name in [(p,'payload.json'),(ROOT/'deploy/identity-return/release.py','release.py'),(ROOT/'deploy/identity-return/native-qa.php','qa.php')]:
   if env=='dev':
    temp='/tmp/clubunio-identity-return-'+name
    subprocess.run(['scp','-q',str(f),host+':'+temp],capture_output=True,check=True)
    remote(host,'from pathlib import Path;import json,os;os.umask(0o077);s=Path('+repr(temp)+');d=Path('+repr(home+'/'+name)+');d.write_bytes(s.read_bytes());d.chmod(0o600);s.unlink();print(json.dumps(True))',sudo=True)
   else:subprocess.run(['scp','-q',str(f),host+':'+home+'/'+name],capture_output=True,check=True)
  if env=='dev':
   # Private cache travels only through stdin; never command-line or tool output.
   read=subprocess.run(['ssh','-T','-o','BatchMode=yes',host,'sudo -n cat /var/www/svs-laravel/current/bootstrap/cache/config.php'],capture_output=True,check=True).stdout
   code='from pathlib import Path;import os,sys;os.umask(0o077);h=Path('+repr(home)+');h.mkdir(parents=True,exist_ok=True,mode=0o700);(h/"dev-config.php").write_bytes(sys.stdin.buffer.read())'
   subprocess.run(['ssh','-T','-o','BatchMode=yes','root@vps.clubunio.com','python3 -c '+shlex.quote(code)],input=read,capture_output=True,check=True)
   for f,name in [(p,'payload.json'),(ROOT/'deploy/identity-return/release.py','release.py'),(ROOT/'deploy/identity-return/native-qa.php','qa.php')]:subprocess.run(['scp','-q',str(f),'root@vps.clubunio.com:'+home+'/'+name],capture_output=True,check=True)
  print(json.dumps({'target':env,'prepared':True,'files':len(m['files']),'payload_sha256':sha(p.read_bytes())}));return
 if mode in ['qa','deploy']:
  dest='root@vps.clubunio.com'if mode=='qa'else host
  pin=sha((WORK/('payload-'+env+'.json')).read_bytes())
  result=remote(dest,r'''import subprocess,json
from pathlib import Path
h=Path(HOME);r=subprocess.run(['/usr/bin/python3',str(h/'release.py'),MODE,ENV,str(h/'payload.json'),PIN],capture_output=True);(h/(MODE+'-private.log')).write_bytes(r.stdout+r.stderr);assert r.returncode==0,'Identity operation stopped; inspect private diagnostic';print(r.stdout.decode())'''.replace('HOME',repr(home)).replace('MODE',repr(mode)).replace('ENV',repr(env)).replace('PIN',repr(pin)),sudo=env=='dev'and mode=='deploy',timeout=600)
  if mode=='qa'and env=='dev':
   # Transfer only the technical proof; no database contents or credentials.
   proof=remote(dest,'from pathlib import Path;import json;print((Path('+repr(home)+')/"qa-proof.json").read_text())')
   remote(host,'from pathlib import Path;import json,os;os.umask(0o077);(Path('+repr(home)+')/"qa-proof.json").write_text('+repr(json.dumps(proof))+');print(json.dumps(True))',sudo=True)
  out=ROOT/'deploy/evidence/identity-return-20261209';out.mkdir(parents=True,exist_ok=True);(out/(env+'-'+mode+'.json')).write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));return
 assert env=='prod'
 if mode=='make':
  code=r'''from pathlib import Path
import json,hashlib,datetime,time,uuid,base64,os
os.umask(0o077);h=Path(HOME);r=Path('/root/clubunio-svs-production');app=Path('/home/runcloud/webapps/ClubUnioProd')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
p=h/'payload.json';m=json.loads(p.read_text());q=json.loads((h/'qa-proof.json').read_text());assert q['payload_sha256']==sha(p)and q['native_checks']>=45 and q['rolled_back']and q['provider_requests']==0
assert q['qa_sha256']==sha(h/'qa.php')and q['runner_sha256']==sha(h/'release.py')and time.time()-q['completed_epoch']<10800
runtime=json.loads((r/'runtime-files.json').read_text());assert all(sha(app/n)==v for n,v in runtime.items()),'Unreviewed importer runtime drift'
assert all((sha(app/n)if(app/n).is_file()else None)==v for n,v in m['before'].items()),'Native source drift'
snapshots=sorted((r/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)
snapshot=next(p for p in snapshots if 0<=(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
expected={n:hashlib.sha256(base64.b64decode(m['files'][n])).hexdigest()if n in m['files']else v for n,v in runtime.items()}
gate=r/'release-gate/prod-release-svs-gate.py';artifacts=[p,h/'qa-proof.json',h/'release.py',h/'qa.php']
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':sha(gate),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':None,'migration_live_sql':None,'artifacts':{str(a):sha(a)for a in artifacts},'expected_runtime':expected,'commands':[['/usr/bin/python3',str(h/'release.py'),'deploy','prod',str(p),sha(p)]]}
(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id'],'source_commit':m['source_commit'],'snapshot_utc':json.loads(snapshot.read_text())['completed_utc']}))'''
 elif mode=='seal':
  code=r'''from pathlib import Path
import json
h=Path(HOME);result=json.loads((h/'gate-inspect.json').read_text());proof=Path(result['private_proof']);before=json.loads((proof.parent/'schema-before.json').read_text());after=json.loads((proof.parent/'schema-candidate.json').read_text());assert before==after,'Code-only schema drift'
p=h/'plan.json';m=json.loads(p.read_text());m['expected_schema_sha256']=result['schema_sha256'];p.write_text(json.dumps(m,indent=2));print(json.dumps({'sealed':True,'schema_unchanged':True,'schema_sha256':result['schema_sha256']}))'''
 else:
  code=r'''from pathlib import Path
import subprocess,json
h=Path(HOME);mode=MODE;r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',mode,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+mode+'-private.log')).write_bytes(r.stdout+r.stderr);assert r.returncode==0,'PROD gate stopped; private diagnostic retained';d=json.loads(r.stdout);(h/('gate-'+mode+'.json')).write_text(json.dumps(d,indent=2));print(json.dumps(d))'''.replace('MODE',repr(mode))
 result=remote('root@vps.clubunio.com',code.replace('HOME',repr(home)),timeout=1800)
 public={k:v for k,v in result.items()if k not in ['private_proof','snapshot_dir','command','ticket','permit']}
 out=ROOT/'deploy/evidence/identity-return-20261209';out.mkdir(parents=True,exist_ok=True);(out/('prod-'+mode+'.json')).write_text(json.dumps(public,indent=2)+'\n');print(json.dumps(public))
if __name__=='__main__':main()
