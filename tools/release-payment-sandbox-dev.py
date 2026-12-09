"""Pinned sandbox-only DEV delta. Native auth additions remain outside this release."""
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
BASE = '6df581f1'


def module(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    result = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(result)
    return result


def main():
    assert len(sys.argv) == 2 and sys.argv[1] in ['prepare', 'apply']
    release = module('sandbox_dev_release', ROOT / 'tools/release-saferpay-dev.py')
    release.OUT = ROOT / 'storage/framework/testing/payment-sandbox-dev-release-r4'
    release.REMOTE = '/root/clubunio-integration-platform-20261207-payment-sandbox-r4'
    release.STAGING = '/tmp/clubunio-payment-sandbox-dev-20261207-r4'
    release.PREVIOUS_HOMES.append('/root/clubunio-integration-platform-20261207-payment-sandbox-r3')
    release.NAMES = [
        'app/ClubUnio/Integrations/PaymentRouting.php', 'app/ClubUnio/Integrations/InvoicePaymentService.php',
        'app/ClubUnio/Integrations/Payments/PaymentIdentityStore.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventInbox.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventIngress.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventProcessor.php',
        'app/ClubUnio/Mobile/MobileInvoicePaymentController.php',
        'app/ClubUnio/Http/PlatformIntegrationsController.php',
        'app/Console/Commands/ProcessSandboxPaymentEvents.php',
        'bootstrap/app.php', 'config/clubunio-payment-sandbox.php',
        'database/clubunio/2026_12_07_030000_sandbox_checkouts.php',
        'lang/de/payment_sandbox.php', 'lang/en/payment_sandbox.php',
        'resources/views/clubunio/payments/sandbox-return.blade.php',
        'resources/views/clubunio/platform/integrations.blade.php',
        'routes/clubunio-platform-integrations.php', 'routes/mobile.php', 'routes/console.php',
        'tools/payment-sandbox-native-qa.php', 'tools/payment-sandbox-configure.php', 'tools/payment-sandbox-fixture.php',
    ] + [str(p.relative_to(ROOT)).replace('\\', '/') for p in sorted((ROOT / 'app/ClubUnio/Integrations/Payments/Sandbox').glob('*.php'))]
    original_native = release.native
    bootstrap = original_native((ROOT / 'bootstrap/app.php').read_bytes())
    # These unrelated auth changes are present locally but have not been released on DEV.
    merged = bootstrap.replace(b'            \\App\\ClubUnio\\Http\\KeycloakBackchannelController::routes();\n', b'').replace(b", 'logout_token'", b'')
    release.native = lambda data: merged if original_native(data) == bootstrap else original_native(data)
    for name in release.NAMES:
        result = subprocess.run(['git', 'show', BASE + ':' + name], cwd=ROOT, capture_output=True)
        if result.returncode == 0:
            release.EXPECTED_BASELINES[name] = hashlib.sha256(original_native(result.stdout)).hexdigest()
    release.EXPECTED_BASELINES['bootstrap/app.php'] = 'b859545cbfd4800ea0865aae7663b400afdd2de9d04eba33ed7b8a1274a6f305'
    release.EXPECTED_BASELINES.update(json.loads((ROOT / 'storage/framework/testing/payment-sandbox-dev-release-r3/manifest.json').read_text()))
    if sys.argv[1] == 'apply':
        release.apply()
        return
    proof_home = ROOT / 'storage/framework/testing/payment-sandbox-database-20261207'
    subprocess.run(['scp', '-q', 'root@vps.clubunio.com:/root/clubunio-releases/payment-sandbox-dev-20261207/ddl-applied.json', str(proof_home / 'ddl-applied.json')], check=True)
    proof = json.loads((proof_home / 'ddl-applied.json').read_text())
    assert proof['migration'] == '2026_12_07_030000_sandbox_checkouts'
    release.DATABASE_PROOF = proof_home / 'ddl-applied.json'
    release.prepare()
    installer = release.OUT / 'install.py'
    text = installer.read_text()
    text = text.replace("'app/ClubUnio/','app/Console/Commands/'", "'bootstrap/app.php','app/ClubUnio/','app/Console/Commands/'")
    text = text.replace("$c['clubunio-integration-platform']=['enabled'=>true,'development'=>true];", "$c['clubunio-integration-platform']=['enabled'=>true,'development'=>true];$c['clubunio-payment-sandbox']=['enabled'=>true,'deployment'=>'dev','providers'=>['stripe','sumup','saferpay']];")
    text = text.replace("str(root/'tools/integration-platform-dev-qa.php'),str(root)", "str(root/'tools/payment-sandbox-native-qa.php'),str(root),'dev'")
    installer.write_text(text)
    subprocess.run(['scp', '-q', str(installer), 'admin@svs-pi-server:' + release.STAGING + '/install.py'], check=True)
    subprocess.run(release.SSH + ['sudo -n cp ' + release.STAGING + '/install.py ' + release.REMOTE + '/install.py'], check=True)


if __name__ == '__main__':
    main()
