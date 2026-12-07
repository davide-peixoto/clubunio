"""Asset-only DEV correction for payment routing after React navigation."""
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
BASE = '638050ca22682ee10ebcca0b29531afd391ebfac'


def main():
    assert len(sys.argv) == 2 and sys.argv[1] in ['prepare', 'apply']
    spec = importlib.util.spec_from_file_location('routing_spa_release', ROOT / 'tools/release-saferpay-dev.py')
    release = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(release)
    release.OUT = ROOT / 'storage/framework/testing/integration-routing-spa-dev-20261207'
    release.REMOTE = '/root/clubunio-integration-routing-spa-dev-20261207'
    release.STAGING = '/tmp/clubunio-integration-routing-spa-dev-20261207'
    release.PREVIOUS_HOMES += ['/root/clubunio-integration-platform-20261206-saferpay',
        '/root/clubunio-integration-platform-20261207-payment-events-r1',
        '/root/clubunio-integration-platform-20261207-payment-routing-r3',
        '/root/clubunio-integration-navigation-dev-20261207']
    release.NAMES = ['public/js/clubunio-owner.js', 'public/js/clubunio-payment-routing.js']
    for name in release.NAMES:
        before = subprocess.check_output(['git', 'show', BASE + ':' + name], cwd=ROOT)
        release.EXPECTED_BASELINES[name] = hashlib.sha256(release.native(before)).hexdigest()
    if sys.argv[1] == 'prepare':
        release.prepare()
        baseline_path = release.OUT / 'baseline.json'
        baseline = json.loads(baseline_path.read_text(encoding='utf-8'))
        qa_name = 'tools/integration-navigation-dev-qa.php'
        qa = subprocess.check_output(['git', 'show', BASE + ':' + qa_name], cwd=ROOT)
        baseline['protected'][qa_name] = hashlib.sha256(release.native(qa)).hexdigest()
        baseline_path.write_text(json.dumps(baseline, indent=2), encoding='utf-8')
        installer = release.OUT / 'install.py'
        source = installer.read_text(encoding='utf-8')
        begin = source.index("  patch=HOME/'patch-config.php'")
        end = source.index('  raw_qa=run(', begin)
        source = source[:begin] + source[end:]
        source = source.replace("str(root/'tools/integration-platform-dev-qa.php')", "str(root/'tools/integration-navigation-dev-qa.php')")
        source = source.replace("   if name not in ['bootstrap/cache/config.php','bootstrap/cache/routes-v7.php']:assert sha(root/name)==digest", "   assert sha(root/name)==digest")
        source = source.replace("'config_cache_only':True", "'config_cache_only':False")
        installer.write_text(source, encoding='utf-8')
        subprocess.run(['scp', '-q', str(installer), str(baseline_path), 'admin@svs-pi-server:' + release.STAGING + '/'], check=True)
        subprocess.run(release.SSH + ['sudo -n cp ' + release.STAGING + '/install.py ' + release.STAGING + '/baseline.json ' + release.REMOTE + '/'], check=True)
    else:
        release.apply()


if __name__ == '__main__':
    main()
