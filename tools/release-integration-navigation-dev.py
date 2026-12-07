"""Visible DEV navigation to tenant integrations; guarded against native source drift."""
import importlib.util
import hashlib
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
BASE = '67863e5bf8ef3719f34cd3ebdefd398a700180eb'


def main():
    assert len(sys.argv) == 2 and sys.argv[1] in ['prepare', 'apply']
    spec = importlib.util.spec_from_file_location('navigation_release', ROOT / 'tools/release-saferpay-dev.py')
    release = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(release)
    release.OUT = ROOT / 'storage/framework/testing/integration-navigation-dev-20261207'
    release.REMOTE = '/root/clubunio-integration-navigation-dev-20261207'
    release.STAGING = '/tmp/clubunio-integration-navigation-dev-20261207'
    release.PREVIOUS_HOMES += ['/root/clubunio-integration-platform-20261206-saferpay',
        '/root/clubunio-integration-platform-20261207-payment-events-r1',
        '/root/clubunio-integration-platform-20261207-payment-routing-r3']
    release.NAMES = ['resources/views/clubunio/platform/show.blade.php', 'tools/integration-navigation-dev-qa.php']
    for name in release.NAMES[:1]:
        before = subprocess.check_output(['git', 'show', BASE + ':' + name], cwd=ROOT)
        release.EXPECTED_BASELINES[name] = hashlib.sha256(release.native(before)).hexdigest()
    if sys.argv[1] == 'prepare':
        release.prepare()
        installer = release.OUT / 'install.py'
        source = installer.read_text(encoding='utf-8').replace("str(root/'tools/integration-platform-dev-qa.php')", "str(root/'tools/integration-navigation-dev-qa.php')")
        installer.write_text(source, encoding='utf-8')
        subprocess.run(['scp', '-q', str(installer), 'admin@svs-pi-server:' + release.STAGING + '/install.py'], check=True)
        subprocess.run(release.SSH + ['sudo -n cp ' + release.STAGING + '/install.py ' + release.REMOTE + '/install.py'], check=True)
    else:
        release.apply()


if __name__ == '__main__':
    main()
