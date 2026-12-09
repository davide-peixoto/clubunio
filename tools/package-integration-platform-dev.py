"""Prepare an explicit DEV-only integration delta; never deploy or alter configuration."""
import base64
import hashlib
import io
import json
from pathlib import Path
import shlex
import subprocess
import tarfile
import argparse

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'storage/framework/testing/integration-platform-release'
SSH = ['ssh', '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=10', 'admin@svs-pi-server']
FIXED = [
    'tools/integration-platform-dev-qa.php',
    'app/ClubUnio/Http/PlatformIntegrationsController.php',
    'app/ClubUnio/Mobile/MobileInvoicePaymentController.php',
    'app/ClubUnio/Mobile/MobileController.php', 'app/ClubUnio/Mobile/MobileInvoiceController.php',
    'app/ClubUnio/Mobile/MobileMemberData.php', 'config/clubunio-integration-platform.php',
    'database/clubunio/2026_12_06_010000_integration_platform.php',
    'database/clubunio/2026_12_06_010010_integration_payment_attempts.php',
    'lang/de/integrations.php', 'lang/en/integrations.php',
    'lang/de/invoice_payment.php', 'lang/en/invoice_payment.php',
    'resources/views/clubunio/platform/integrations.blade.php',
    'resources/views/clubunio/platform/show.blade.php',
    'routes/clubunio-platform.php', 'routes/clubunio-platform-integrations.php', 'routes/mobile.php',
]

def normal(data):
    return data.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')

def sha(data): return hashlib.sha256(data).hexdigest()

def prepare(source_base='HEAD'):
    source_base=subprocess.check_output(['git','-C',str(ROOT),'rev-parse',source_base]).decode().strip()
    assert not (OUT / 'baseline.json').exists(), 'Review existing baseline before retry'
    OUT.mkdir(parents=True, exist_ok=True)
    names = sorted(set(FIXED + [str(p.relative_to(ROOT)).replace('\\', '/') for p in (ROOT / 'app/ClubUnio/Integrations').rglob('*.php')]))
    remote = r"""
import base64,hashlib,json,pathlib,re,sys,socket
assert socket.gethostname()=='svs-pi-server'
root=pathlib.Path('/var/www/svs-laravel/current').resolve()
assert re.fullmatch('/var/www/svs-laravel/releases/[a-zA-Z0-9-]+',str(root))
def item(name):
 p=root/name;assert not p.is_symlink()
 return {'sha256':hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None,'data':base64.b64encode(p.read_bytes()).decode() if p.is_file() else None}
names=json.load(sys.stdin)
protected=['.env','composer.json','composer.lock','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php','app/ClubUnio/Services/OwnerSupport.php','app/ClubUnio/Services/PermissionCatalog.php','app/ClubUnio/Http/RequirePlatformAdministrator.php']
print(json.dumps({'release':str(root),'files':{n:item(n) for n in names},'protected':{n:hashlib.sha256((root/n).read_bytes()).hexdigest() if (root/n).is_file() else None for n in protected}}))
"""
    live = json.loads(subprocess.check_output(SSH + ['sudo -n python3 -c ' + shlex.quote(remote)], input=json.dumps(names).encode()))
    baseline = {'source_base':source_base,'release':live['release'], 'files':{}, 'protected':live['protected']}
    manifest = {}; conflicts = []
    for name in names:
        target = OUT / 'candidate' / name; target.parent.mkdir(parents=True, exist_ok=True)
        candidate = normal((ROOT/name).read_bytes()); actual=live['files'][name]
        baseline['files'][name]=actual['sha256']
        target.write_bytes(candidate)
        if actual['data'] is not None:
            before = base64.b64decode(actual['data']); native=normal(before)
            snapshot=OUT/'before'/name; snapshot.parent.mkdir(parents=True,exist_ok=True);snapshot.write_bytes(before)
            base=subprocess.run(['git','-C',str(ROOT),'show',source_base+':'+name],capture_output=True)
            if base.returncode:
                assert native == candidate, 'Unexpected native-only integration file: '+name
            elif normal(base.stdout) != native:
                (OUT/'base').write_bytes(normal(base.stdout));(OUT/'native').write_bytes(native)
                merged=subprocess.run(['git','merge-file','-p',str(target),str(OUT/'base'),str(OUT/'native')],capture_output=True)
                target.write_bytes(merged.stdout)
                if merged.returncode: conflicts.append(name)
        manifest[name]=sha(target.read_bytes())
    (OUT/'baseline.json').write_text(json.dumps(baseline,indent=2))
    (OUT/'manifest.json').write_text(json.dumps(manifest,indent=2))
    assert not conflicts, 'Review native merge conflicts: '+', '.join(conflicts)
    with tarfile.open(OUT/'integration.tar.gz','w:gz') as archive:
        for name in manifest:
            data=(OUT/'candidate'/name).read_bytes();info=tarfile.TarInfo(name);info.size=len(data);info.mode=0o640
            archive.addfile(info,io.BytesIO(data))
    print(json.dumps({'prepared':True,'files':len(manifest),'release':baseline['release']}))

if __name__ == '__main__':
    parser=argparse.ArgumentParser();parser.add_argument('--source-base',default='HEAD');args=parser.parse_args();prepare(args.source_base)
