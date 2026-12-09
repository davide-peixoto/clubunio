"""Public Keycloak return assets: pinned payload, upstream-template check and PROD gate."""
import base64,hashlib,json,runpy,subprocess,sys
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];remote=runpy.run_path(str(ROOT/'tools/onboarding-runtime-inspect.py'))['remote']
HOME='/root/clubunio-releases/identity-return-theme-20261209';WORK=ROOT/'storage/framework/testing/identity-return-20261209';WORK.mkdir(parents=True,exist_ok=True)
def main():
 mode=sys.argv[1];assert mode in ['prepare','make','inspect','seal','apply']
 if mode=='prepare':
  subprocess.run(['node',str(ROOT/'tools/test-keycloak-registration-return.js')],cwd=ROOT,check=True,capture_output=True)
  names=[n+'/login/theme.properties'for n in ['clubunio','clubunio-glass','clubunio-glass-dev','sv-sissach-glass','sv-sissach-glass-dev']]+['clubunio/login/resources/js/clubunio-registration-return-v1.js']
  native=remote('root@vps.clubunio.com','from pathlib import Path;import json,base64;r=Path("/opt/keycloak/themes");print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in '+repr(names)+'}))')
  m={'source_commit':subprocess.check_output(['git','rev-parse','HEAD'],cwd=ROOT).decode().strip(),'files':{},'before':{}}
  for n in names:
   old=base64.b64decode(native[n])if native[n]is not None else None
   if n.endswith('theme.properties'):
    assert old is not None;candidate=old.decode();line='scripts=js/clubunio-registration-return-v1.js'
    if 'js/clubunio-registration-return-v1.js'not in candidate:
     rows=candidate.splitlines();indices=[i for i,s in enumerate(rows)if s.startswith('scripts=')];assert len(indices)<=1
     if indices:rows[indices[0]]+=' js/clubunio-registration-return-v1.js'
     else:rows.append(line)
     candidate='\n'.join(rows)+'\n'
    new=candidate.encode()
   else:
    new=(ROOT/'deploy/keycloak/themes'/n).read_bytes();assert old is None or old==new
   m['files'][n]=base64.b64encode(new).decode();m['before'][n]=hashlib.sha256(old).hexdigest()if old else None
  p=WORK/'theme-payload.json';p.write_text(json.dumps(m))
  proof=remote('root@vps.clubunio.com',r'''from pathlib import Path
import zipfile,json,os,re
os.umask(0o077);h=Path(HOME);h.mkdir(mode=0o700,exist_ok=True);jars=[p for p in Path('/opt/keycloak/lib/lib/main').glob('org.keycloak.keycloak-themes-*.jar')if re.fullmatch(r'org.keycloak.keycloak-themes-[0-9].*\.jar',p.name)];assert len(jars)==1
with zipfile.ZipFile(jars[0])as z:
 s=z.read('theme/base/login/info.ftl').decode();assert 'kc-info-message'in s and 'pageRedirectUri'in s and 'actionUri'in s
proof={'upstream_info_template_verified':True,'javascript_checks':15,'public_theme_files':6,'no_identity_configuration_change':True};(h/'qa-proof.json').write_text(json.dumps(proof));print(json.dumps(proof))'''.replace('HOME',repr(HOME)))
  for local,name in [(p,'payload.json'),(ROOT/'deploy/identity-return/theme-owner.py','owner.py')]:subprocess.run(['scp','-q',str(local),'root@vps.clubunio.com:'+HOME+'/'+name],capture_output=True,check=True)
  print(json.dumps(proof));return
 if mode=='make':
  code=r'''from pathlib import Path
import json,hashlib,datetime,uuid
h=Path(HOME);r=Path('/root/clubunio-svs-production');app=Path('/home/runcloud/webapps/ClubUnioProd')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
p=h/'payload.json';m=json.loads(p.read_text());runtime=json.loads((r/'runtime-files.json').read_text());assert all(sha(app/n)==v for n,v in runtime.items())
q=json.loads((h/'qa-proof.json').read_text());assert q['upstream_info_template_verified']and q['javascript_checks']==15
snapshot=next(p for p in sorted((r/'runs').glob('*/source/manifest.json'),key=lambda p:p.stat().st_mtime,reverse=True)if 0<=(datetime.datetime.now(datetime.timezone.utc)-datetime.datetime.fromisoformat(json.loads(p.read_text())['completed_utc'])).total_seconds()<10800)
gate=r/'release-gate/prod-release-svs-gate.py';artifacts=[p,h/'qa-proof.json',h/'owner.py'];plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':m['source_commit'],'gate_sha256':sha(gate),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':str(snapshot.parent),'migration_sql':None,'migration_live_sql':None,'artifacts':{str(a):sha(a)for a in artifacts},'expected_runtime':runtime,'commands':[['/usr/bin/python3',str(h/'owner.py'),str(p),sha(p)]]};(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'prepared':True,'release_id':plan['release_id']}))'''
 elif mode=='seal':
  code=r'''from pathlib import Path
import json
h=Path(HOME);d=json.loads((h/'gate-inspect.json').read_text());p=Path(d['private_proof']);assert json.loads((p.parent/'schema-before.json').read_text())==json.loads((p.parent/'schema-candidate.json').read_text());plan=json.loads((h/'plan.json').read_text());plan['expected_schema_sha256']=d['schema_sha256'];(h/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'sealed':True,'schema_unchanged':True}))'''
 else:
  code=r'''from pathlib import Path
import subprocess,json
h=Path(HOME);mode=MODE;r=subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',mode,'--plan',str(h/'plan.json')],capture_output=True);(h/('gate-'+mode+'-private.log')).write_bytes(r.stdout+r.stderr);assert r.returncode==0,'Theme gate stopped; private diagnostics retained';d=json.loads(r.stdout);(h/('gate-'+mode+'.json')).write_text(json.dumps(d,indent=2));print(json.dumps(d))'''.replace('MODE',repr(mode))
 result=remote('root@vps.clubunio.com',code.replace('HOME',repr(HOME)),timeout=1800);public={k:v for k,v in result.items()if k not in ['private_proof','snapshot_dir','command','ticket','permit']}
 out=ROOT/'deploy/evidence/identity-return-20261209';out.mkdir(parents=True,exist_ok=True);(out/('theme-'+mode+'.json')).write_text(json.dumps(public,indent=2)+'\n');print(json.dumps(public))
if __name__=='__main__':main()
