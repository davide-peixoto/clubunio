"""Pinned Saferpay offline-only DEV delta; no database migration or provider calls."""
import hashlib
import io
import json
from pathlib import Path
import shlex
import subprocess
import sys
import tarfile

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'storage/framework/testing/saferpay-dev-release'
SSH = ['ssh', '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=10', 'admin@svs-pi-server']
REMOTE = '/root/clubunio-integration-platform-20261206-saferpay'
STAGING = '/tmp/clubunio-saferpay-dev-20261206'
PREVIOUS = '/root/clubunio-integration-platform-20261206-raisenow-development'
PREVIOUS_HOMES = [
    '/root/clubunio-integration-platform-20261206-retry1',
    '/root/clubunio-integration-platform-20261206-raisenow',
    '/root/clubunio-integration-platform-20261206-raisenow-incoming',
    '/root/clubunio-integration-platform-20261206-raisenow-development',
]
DATABASE_PROOF = None
EXPECTED_BASELINES = {}
NAMES = [
    'app/ClubUnio/Integrations/Payments/SaferpayAdapter.php',
    'app/ClubUnio/Integrations/Payments/SaferpayPaymentSimulation.php',
    'app/ClubUnio/Integrations/Payments/SaferpayDevelopmentSimulation.php',
    'app/ClubUnio/Integrations/Payments/PaymentAdapterRegistry.php',
    'app/ClubUnio/Integrations/Payments/PaymentRefundSimulation.php',
    'app/ClubUnio/Http/PlatformIntegrationsController.php',
    'lang/de/integrations.php', 'lang/en/integrations.php',
    'resources/views/clubunio/platform/integrations.blade.php',
    'routes/clubunio-platform-integrations.php', 'tools/integration-platform-dev-qa.php',
]


def sha(data):
    return hashlib.sha256(data).hexdigest()


def native(data):
    return data.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')


def prepare():
    assert not OUT.exists(), 'Review existing snapshot before another release'
    code = r'''
from pathlib import Path
import hashlib,json,re,socket
assert socket.gethostname()=='svs-pi-server'
root=Path('/var/www/svs-laravel/current').resolve()
assert re.fullmatch('/var/www/svs-laravel/releases/[a-zA-Z0-9-]+',str(root))
previous={}
for home in RELEASE_PREVIOUS_HOMES:
 p=Path(home)/'installed.json'
 assert p.is_file(),'Missing prior DEV receipt: '+home
 previous.update(json.loads(p.read_text())['manifest'])
names=RELEASE_NAMES
previous.update(RELEASE_EXPECTED_BASELINES)
protected=['.env','composer.json','composer.lock','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php','app/ClubUnio/Http/RequirePlatformAdministrator.php','app/ClubUnio/Services/PermissionCatalog.php']
def digest(n):return hashlib.sha256((root/n).read_bytes()).hexdigest() if (root/n).is_file() else None
for n in names:
 assert not (root/n).is_symlink()
 assert digest(n)==previous.get(n),'Native runtime differs from prior receipt: '+n
assert not Path(RELEASE_HOME).exists(),'Existing remote release must be reviewed'
print(json.dumps({'release':str(root),'files':{n:digest(n) for n in names},'protected':{n:digest(n) for n in protected}}))
'''.replace('RELEASE_NAMES', repr(NAMES)).replace('RELEASE_HOME', repr(REMOTE)).replace('RELEASE_PREVIOUS_HOMES', repr(PREVIOUS_HOMES)).replace('RELEASE_EXPECTED_BASELINES', repr(EXPECTED_BASELINES))
    baseline = json.loads(subprocess.check_output(SSH + ['sudo -n python3 -c ' + shlex.quote(code)]))
    files = {name: native((ROOT / name).read_bytes()) for name in NAMES}
    manifest = {name: sha(data) for name, data in files.items()}
    OUT.mkdir(parents=True)
    (OUT / 'baseline.json').write_text(json.dumps(baseline, indent=2), encoding='utf-8')
    (OUT / 'manifest.json').write_text(json.dumps(manifest, indent=2), encoding='utf-8')
    with tarfile.open(OUT / 'integration.tar.gz', 'w:gz') as archive:
        for name, data in files.items():
            entry = tarfile.TarInfo(name)
            entry.size, entry.mode = len(data), 0o640
            archive.addfile(entry, io.BytesIO(data))
    installer = (ROOT / 'deploy/install-integration-platform-dev.py').read_text(encoding='utf-8')
    installer = installer.replace('/root/clubunio-integration-platform-20261206-retry1', REMOTE)
    (OUT / 'install.py').write_text(installer, encoding='utf-8')
    staging = STAGING
    subprocess.run(SSH + ['sudo -n mkdir -m 700 ' + REMOTE], check=True)
    subprocess.run(SSH + ['mkdir -m 700 ' + staging], check=True)
    names = ['baseline.json', 'manifest.json', 'integration.tar.gz', 'install.py']
    if DATABASE_PROOF is not None:
        proof = json.loads(Path(DATABASE_PROOF).read_text(encoding='utf-8'))
        assert proof['database'] == 'clubunio_dev' and proof['backup_verified'] is True
        (OUT / 'ddl-applied.json').write_bytes(Path(DATABASE_PROOF).read_bytes())
        names.append('ddl-applied.json')
    subprocess.run(['scp', '-q', *[str(OUT / name) for name in names], 'admin@svs-pi-server:' + staging + '/'], check=True)
    subprocess.run(SSH + ['sudo -n cp ' + ' '.join(staging + '/' + name for name in names) + ' ' + REMOTE + '/'], check=True)
    if DATABASE_PROOF is None:
        subprocess.run(SSH + ['sudo -n cp ' + PREVIOUS + '/ddl-applied.json ' + REMOTE + '/ddl-applied.json'], check=True)
    print(json.dumps({'prepared': True, 'target': 'dev', 'files': len(files),
                      'migration': False if DATABASE_PROOF is None else proof['migration']}))


def apply():
    manifest = json.loads((OUT / 'manifest.json').read_text(encoding='utf-8'))
    assert set(manifest) == set(NAMES)
    for name, digest in manifest.items():
        assert sha(native((ROOT / name).read_bytes())) == digest, 'Local source changed: ' + name
    subprocess.run(SSH + ['sudo -n python3 ' + REMOTE + '/install.py'], check=True)


if __name__ == '__main__':
    assert len(sys.argv) == 2 and sys.argv[1] in ['prepare', 'apply']
    prepare() if sys.argv[1] == 'prepare' else apply()
