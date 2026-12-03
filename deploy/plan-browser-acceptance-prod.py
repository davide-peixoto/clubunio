"""Seal one synthetic PROD fixture lifecycle action against approved runtime pins."""
import hashlib,json,os,re,socket,sys,uuid
from pathlib import Path
HOME=Path('/root/clubunio-releases/browser-acceptance-20261204')
BASE=Path('/root/clubunio-svs-production')
APP=Path('/home/runcloud/webapps/ClubUnioProd')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
if os.geteuid()!=0 or socket.getfqdn()!='vps.clubunio.com' or len(sys.argv)!=3:raise RuntimeError('Root VPS, phase and commit required')
phase,commit=sys.argv[1:]
if phase not in ['prepare','retire'] or not re.fullmatch('[a-f0-9]{40}',commit):raise RuntimeError('Invalid release')
os.umask(0o077)
proof=json.loads((HOME/('rehearsal-prod-'+phase+'.json')).read_text())
if not proof['passed'] or proof['fixture_sha256']!=sha(HOME/'browser-acceptance-fixture.php') or proof['config_before']!=sha(APP/'bootstrap/cache/config.php'):raise RuntimeError('Rehearsal mismatch')
runtime=json.loads((BASE/'runtime-files.json').read_text())
if any(sha(APP/name)!=digest for name,digest in runtime.items()):raise RuntimeError('Unreviewed runtime drift')
prior=json.loads(Path('/root/clubunio-releases/registration-attachment-read-20261204/plan.json').read_text())
paths=[Path(__file__).resolve(),HOME/'browser-acceptance-owner.py',HOME/'browser-acceptance-fixture.php',HOME/'browser-acceptance-identities.py',HOME/'identities-prod.json',HOME/('rehearsal-prod-'+phase+'.json'),Path('/root/clubunio-releases/role-mfa-stage-prod-20261203/check-role-mfa-release-provider.py')]
plan={'version':1,'release_id':uuid.uuid4().hex,'source_commit':commit,'gate_sha256':sha(BASE/'release-gate/prod-release-svs-gate.py'),'target':'clubunio_prod','direction':'phpmaker_prod_to_clubunio_prod','snapshot_dir':prior['snapshot_dir'],'migration_sql':None,'migration_live_sql':None,'artifacts':{str(p):sha(p) for p in paths},'expected_runtime':runtime,'commands':[['/usr/bin/python3',str(HOME/'browser-acceptance-owner.py'),'prod',phase]]}
path=HOME/('plan-'+phase+'.json')
with path.open('x') as f:json.dump(plan,f,indent=2)
print(json.dumps({'release_id':plan['release_id'],'plan':str(path),'runtime_pins':len(runtime)}))
