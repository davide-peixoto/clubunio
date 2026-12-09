"""Pinned second DEV-only simulation delta, validating the prior installed runtime."""
import base64
import hashlib
import io
import json
from pathlib import Path
import shlex
import subprocess
import sys
import tarfile

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'storage/framework/testing/raisenow-dev-release'
SSH=['ssh','-o','BatchMode=yes','-o','ConnectTimeout=10','admin@svs-pi-server']
REMOTE='/root/clubunio-integration-platform-20261206-raisenow'
PREVIOUS='/root/clubunio-integration-platform-20261206-retry1'
NAMES=[
 'app/ClubUnio/Integrations/Payments/RaiseNowAdapter.php',
 'app/ClubUnio/Integrations/Payments/PaymentAdapterRegistry.php',
 'app/ClubUnio/Integrations/Payments/PaymentWebhookVerifier.php',
 'app/ClubUnio/Integrations/IntegrationCatalog.php',
 'app/ClubUnio/Integrations/IntegrationConnections.php',
 'tools/integration-platform-dev-qa.php',
]

def sha(data):return hashlib.sha256(data).hexdigest()
def normal(data):return data.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')

def prepare():
 assert not (OUT/'baseline.json').exists(),'Existing snapshot must be reviewed'
 OUT.mkdir(parents=True,exist_ok=True)
 code=r"""
from pathlib import Path
import hashlib,json,re,socket
assert socket.gethostname()=='svs-pi-server'
root=Path('/var/www/svs-laravel/current').resolve()
assert re.fullmatch('/var/www/svs-laravel/releases/[a-zA-Z0-9-]+',str(root))
previous={}
for home in ['/root/clubunio-integration-platform-20261206-retry1','/root/clubunio-integration-platform-20261206-raisenow','/root/clubunio-integration-platform-20261206-raisenow-incoming']:
 p=Path(home)/'installed.json'
 if p.is_file():previous.update(json.loads(p.read_text())['manifest'])
names=NAMES
protected=['.env','composer.json','composer.lock','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php','app/ClubUnio/Http/RequirePlatformAdministrator.php','app/ClubUnio/Services/PermissionCatalog.php']
def digest(n):return hashlib.sha256((root/n).read_bytes()).hexdigest() if (root/n).is_file() else None
for n in names:
 assert not (root/n).is_symlink()
 assert digest(n)==previous.get(n),'Previous installed runtime changed or unexpected new file: '+n
print(json.dumps({'release':str(root),'files':{n:digest(n) for n in names},'protected':{n:digest(n) for n in protected}}))
""".replace('PREVIOUS',PREVIOUS).replace('names=NAMES','names='+repr(NAMES))
 baseline=json.loads(subprocess.check_output(SSH+['sudo -n python3 -c '+shlex.quote(code)]))
 manifest={};files={}
 for name in NAMES:
  data=normal((ROOT/name).read_bytes());files[name]=data;manifest[name]=sha(data)
 (OUT/'baseline.json').write_text(json.dumps(baseline,indent=2));(OUT/'manifest.json').write_text(json.dumps(manifest,indent=2))
 with tarfile.open(OUT/'integration.tar.gz','w:gz') as archive:
  for name,data in files.items():
   member=tarfile.TarInfo(name);member.size=len(data);member.mode=0o640;archive.addfile(member,io.BytesIO(data))
 installer=(ROOT/'deploy/install-integration-platform-dev.py').read_text().replace('/root/clubunio-integration-platform-20261206-retry1',REMOTE)
 (OUT/'install.py').write_text(installer)
 subprocess.run(SSH+['sudo -n mkdir -p '+REMOTE+'; mkdir -p /tmp/clubunio-raisenow-dev'],check=True)
 subprocess.run(['scp','-q',*[str(OUT/n) for n in ['baseline.json','manifest.json','integration.tar.gz','install.py']],'admin@svs-pi-server:/tmp/clubunio-raisenow-dev/'],check=True)
 remote='sudo -n cp /tmp/clubunio-raisenow-dev/baseline.json /tmp/clubunio-raisenow-dev/manifest.json /tmp/clubunio-raisenow-dev/integration.tar.gz /tmp/clubunio-raisenow-dev/install.py '+REMOTE+'/; sudo -n cp '+PREVIOUS+'/ddl-applied.json '+REMOTE+'/ddl-applied.json'
 subprocess.run(SSH+[remote],check=True)
 print(json.dumps({'prepared':True,'files':len(NAMES),'target':'dev'}))

def apply():
 manifest=json.loads((OUT/'manifest.json').read_text())
 for name,digest in manifest.items():assert sha(normal((ROOT/name).read_bytes()))==digest,'Local source changed since snapshot: '+name
 subprocess.run(SSH+['sudo -n python3 '+REMOTE+'/install.py'],check=True)

if __name__=='__main__':
 assert len(sys.argv)==2 and sys.argv[1] in ['prepare','apply','prepare-incoming','apply-incoming','prepare-development','apply-development']
 if sys.argv[1].endswith('-incoming'):
  PREVIOUS=REMOTE
  REMOTE='/root/clubunio-integration-platform-20261206-raisenow-incoming'
  OUT=ROOT/'storage/framework/testing/raisenow-incoming-dev-release'
  NAMES=['app/ClubUnio/Integrations/Payments/PaymentAdapterRegistry.php','tools/integration-platform-dev-qa.php']
 if sys.argv[1].endswith('-development'):
  PREVIOUS='/root/clubunio-integration-platform-20261206-raisenow-incoming'
  REMOTE='/root/clubunio-integration-platform-20261206-raisenow-development'
  OUT=ROOT/'storage/framework/testing/raisenow-development-dev-release'
  NAMES=[
   'app/ClubUnio/Integrations/Payments/PaymentAdapterRegistry.php',
   'app/ClubUnio/Integrations/Payments/RaiseNowInitialization.php',
   'app/ClubUnio/Integrations/Payments/RaiseNowDevelopmentSimulation.php',
   'app/ClubUnio/Integrations/Payments/RaiseNowOfflineClient.php',
   'app/ClubUnio/Integrations/Payments/RaiseNowFixtureTransport.php',
   'app/ClubUnio/Http/PlatformIntegrationsController.php',
   'lang/de/integrations.php','lang/en/integrations.php',
   'resources/views/clubunio/platform/integrations.blade.php',
   'routes/clubunio-platform-integrations.php','tools/integration-platform-dev-qa.php',
  ]
 prepare() if sys.argv[1].startswith('prepare') else apply()
