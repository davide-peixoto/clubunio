"""Package only reviewed app-module release changes; never copy private runtime configuration."""
from pathlib import Path
import hashlib
import json
import subprocess
import tarfile

ROOT=Path(__file__).resolve().parents[1]
OUTPUT=ROOT/'storage/app/app-module-releases-20261130'
TRACKED=[
 'app/ClubUnio/Mobile/ChatAccess.php','app/ClubUnio/Mobile/MobileAccess.php',
 'app/ClubUnio/Mobile/MobileAccountController.php','app/ClubUnio/Mobile/MobileBootstrapState.php',
 'app/ClubUnio/Mobile/MobileMiddleware.php','app/ClubUnio/Models/Tenant.php',
 'app/ClubUnio/Services/MobileModuleSettings.php','app/Providers/Filament/ClubUnioPanelProvider.php','config/clubunio-mobile.php',
]
NEW=[
 'app/ClubUnio/Models/MobileModuleRelease.php','app/ClubUnio/Services/MobileModuleReleases.php',
 'app/ClubUnio/Resources/MobileModuleReleaseResource.php','app/ClubUnio/Resources/MobileModuleReleaseResource/Pages/ManageRecords.php',
 'lang/de/app-modules.php','lang/en/app-modules.php','database/clubunio/2026_11_30_010000_mobile_module_releases.php',
]

def main():
 OUTPUT.mkdir(parents=True,exist_ok=True)
 patch=subprocess.check_output(['git','diff','--no-ext-diff','--binary','HEAD','--',*TRACKED],cwd=ROOT)
 assert patch and all(line.decode().split(' b/')[1] in TRACKED for line in patch.splitlines() if line.startswith(b'diff --git '))
 (OUTPUT/'delta.patch').write_bytes(patch.replace(b'clubora.',b'clubunio.'))
 for name in NEW:
  target=OUTPUT/'new'/name;target.parent.mkdir(parents=True,exist_ok=True)
  target.write_bytes((ROOT/name).read_bytes().replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.'))
 for env in ['dev','stage','prod']:
  sql=subprocess.check_output(['php','deploy/emit-mobile-module-releases.php','clubunio_'+env],cwd=ROOT)
  (OUTPUT/(env+'.sql')).write_bytes(sql)
 manifest={'tracked':TRACKED,'new':NEW,'hashes':{str(p.relative_to(OUTPUT)).replace('\\','/'):hashlib.sha256(p.read_bytes()).hexdigest() for p in OUTPUT.rglob('*') if p.is_file() and p.suffix!='.tar' and p.name!='manifest.json'}}
 (OUTPUT/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
 with tarfile.open(OUTPUT/'payload.tar','w') as archive:
  for name in ['delta.patch','manifest.json','dev.sql','stage.sql','prod.sql',*['new/'+p for p in NEW]]:archive.add(OUTPUT/name,arcname=name)
 print('Prepared reviewed source delta and offline DDL:',OUTPUT/'payload.tar')

if __name__=='__main__':main()
