"""Guarded view/style-only DEV release of the compact integration workspace."""
import hashlib
import importlib.util
import json
import shlex
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
BASE = '6df581f1ff6dd3dfe27e289ec90e9e28728e1f45'
SANDBOX_RELEASE = '/root/clubunio-payment-sandbox-utf8-20261207-r1'
SANDBOX_MANIFEST_SHA = 'c994411c0ddb64c0cb441e3321315b27d6af6b8014d8e769ae598b1ce4575fd9'
PREVIOUS_UI_RELEASE = '/root/clubunio-integrations-compact-dev-20261207-r4'
PREVIOUS_UI_MANIFEST_SHA = '2d98b84f4b51b75ef8f0c066f9da3444185842425645c0a5ca3bad7769d2fe1f'


def observe_external_fixture(source):
    old = ' entries={}\n'
    assert source.count(old) == 1
    source = source.replace(old, " external_fixture='tools/payment-sandbox-fixture.php'\n external_fixture_before=sha(root/external_fixture)\n" + old)
    old = "  result={'ok':True"
    assert source.count(old) == 1
    return source.replace(old, "  result={'external_fixture_observation':{'path':external_fixture,'before':external_fixture_before,'after':sha(root/external_fixture),'blocking':False},'ok':True")


def main():
    assert len(sys.argv) == 2 and sys.argv[1] in ['prepare', 'apply']
    spec = importlib.util.spec_from_file_location('compact_release', ROOT / 'tools/release-saferpay-dev.py')
    release = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(release)
    release.OUT = ROOT / 'storage/framework/testing/integrations-compact-dev-20261207-r6'
    release.REMOTE = '/root/clubunio-integrations-compact-dev-20261207-r6'
    release.STAGING = '/tmp/clubunio-integrations-compact-dev-20261207-r6'
    release.PREVIOUS_HOMES += ['/root/clubunio-integration-platform-20261206-saferpay',
        '/root/clubunio-integration-platform-20261207-payment-events-r1',
        '/root/clubunio-integration-platform-20261207-payment-routing-r3',
        '/root/clubunio-integration-navigation-dev-20261207',
        '/root/clubunio-integration-routing-spa-dev-20261207', SANDBOX_RELEASE, PREVIOUS_UI_RELEASE]
    release.NAMES = ['resources/views/clubunio/platform/integrations.blade.php',
        'lang/de/integrations.php', 'lang/en/integrations.php',
        'lang/de/payment_routing.php', 'lang/en/payment_routing.php',
        'public/css/clubunio-integrations.css', 'tools/integrations-compact-dev-qa.php']
    code = 'from pathlib import Path;import json;print(json.dumps(json.loads((Path('+repr(SANDBOX_RELEASE)+')/"installed.json").read_text())["manifest"]))'
    sandbox_manifest = json.loads(subprocess.check_output(release.SSH + ['sudo -n python3 -c ' + shlex.quote(code)]))
    assert hashlib.sha256(json.dumps(sandbox_manifest, sort_keys=True, separators=(',', ':')).encode()).hexdigest() == SANDBOX_MANIFEST_SHA
    code = 'from pathlib import Path;import json;print(json.dumps(json.loads((Path('+repr(PREVIOUS_UI_RELEASE)+')/"installed.json").read_text())["manifest"]))'
    previous_ui = json.loads(subprocess.check_output(release.SSH + ['sudo -n python3 -c ' + shlex.quote(code)]))
    assert hashlib.sha256(json.dumps(previous_ui, sort_keys=True, separators=(',', ':')).encode()).hexdigest() == PREVIOUS_UI_MANIFEST_SHA
    release.EXPECTED_BASELINES.update({name: previous_ui[name] for name in release.NAMES})
    if sys.argv[1] == 'prepare':
        release.prepare()
        baseline_path = release.OUT / 'baseline.json'
        baseline = json.loads(baseline_path.read_text(encoding='utf-8'))
        # This separate, actively edited CLI fixture is neither executed nor written by the UI release.
        external_fixture = 'tools/payment-sandbox-fixture.php'
        baseline['protected'].update({name: digest for name, digest in sandbox_manifest.items()
            if name not in release.NAMES and name != external_fixture})
        for name in ['app/ClubUnio/Integrations/IntegrationCatalog.php']:
            before = subprocess.check_output(['git', 'show', BASE + ':' + name], cwd=ROOT)
            baseline['protected'][name] = hashlib.sha256(release.native(before)).hexdigest()
        baseline_path.write_text(json.dumps(baseline, indent=2), encoding='utf-8')
        installer = release.OUT / 'install.py'
        source = installer.read_text(encoding='utf-8')
        begin = source.index("  patch=HOME/'patch-config.php'")
        end = source.index('  raw_qa=run(', begin)
        source = source[:begin] + "  artisan('view:cache')\n" + source[end:]
        replacements = {
            "str(root/'tools/integration-platform-dev-qa.php')": "str(root/'tools/integrations-compact-dev-qa.php')",
            "'tools/','public/js/'": "'tools/','public/js/','public/css/'",
            "   if name not in ['bootstrap/cache/config.php','bootstrap/cache/routes-v7.php']:assert sha(root/name)==digest": "   assert sha(root/name)==digest",
            "'config_cache_only':True": "'config_cache_only':False",
        }
        for old, new in replacements.items():
            assert source.count(old) == 1, 'Installer contract changed: ' + old
            source = source.replace(old, new)
        source = observe_external_fixture(source)
        installer.write_text(source, encoding='utf-8')
        subprocess.run(['scp', '-q', str(installer), str(baseline_path), 'admin@svs-pi-server:' + release.STAGING + '/'], check=True)
        subprocess.run(release.SSH + ['sudo -n cp ' + release.STAGING + '/install.py ' + release.STAGING + '/baseline.json ' + release.REMOTE + '/'], check=True)
    else:
        release.apply()


if __name__ == '__main__':
    main()
