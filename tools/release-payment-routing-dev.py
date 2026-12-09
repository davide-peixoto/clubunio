"""Purpose routing DEV delta; no provider calls, production flags or real payments."""
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
DATABASE_FILES = ROOT / 'storage/framework/testing/payment-routing-database-20261207'


def module(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    result = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(result)
    return result


def main():
    assert len(sys.argv) == 2 and sys.argv[1] in ['prepare', 'apply']
    release = module('clubunio_payment_routing_release', ROOT / 'tools/release-saferpay-dev.py')
    release.OUT = ROOT / 'storage/framework/testing/payment-routing-dev-release-r3'
    release.REMOTE = '/root/clubunio-integration-platform-20261207-payment-routing-r3'
    release.STAGING = '/tmp/clubunio-payment-routing-dev-20261207-r3'
    release.PREVIOUS_HOMES += [
        '/root/clubunio-integration-platform-20261206-saferpay',
        '/root/clubunio-integration-platform-20261207-payment-events-r1',
        '/root/clubunio-integration-platform-20261207-payment-routing-r2',
    ]
    release.NAMES = [
        'app/ClubUnio/Integrations/PaymentRouting.php',
        'app/ClubUnio/Integrations/InvoicePaymentPurpose.php',
        'app/ClubUnio/Integrations/IntegrationConnections.php',
        'app/ClubUnio/Integrations/InvoicePaymentService.php',
        'app/ClubUnio/Integrations/Payments/RoutedPaymentAttempts.php',
        'app/ClubUnio/Mobile/MobileInvoiceController.php',
        'app/ClubUnio/Mobile/MobileInvoicePaymentController.php',
        'app/ClubUnio/Http/PlatformIntegrationsController.php',
        'database/clubunio/2026_12_07_020000_payment_routing.php',
        'database/clubunio/2026_12_07_020010_payment_attempt_routes.php',
        'lang/de/payment_routing.php', 'lang/en/payment_routing.php',
        'resources/views/clubunio/platform/integrations.blade.php',
        'public/js/clubunio-payment-routing.js',
        'routes/clubunio-platform-integrations.php',
        'tools/integration-platform-dev-qa.php', 'tools/payment-routing-dev-qa.php',
    ]
    if sys.argv[1] == 'prepare':
        subprocess.run(['scp', '-q', 'root@vps.clubunio.com:/root/clubunio-releases/payment-routing-dev-20261207/ddl-applied.json', str(DATABASE_FILES / 'ddl-applied.json')], check=True)
        proof = json.loads((DATABASE_FILES / 'ddl-applied.json').read_text(encoding='utf-8'))
        database = module('clubunio_payment_routing_database', ROOT / 'deploy/payment-routing-dev-database.py')
        database.HOME = DATABASE_FILES
        assert proof['migration'] == database.MIGRATION
        assert proof['ddl_sha256'] == hashlib.sha256(database.ddl(database.DATABASE).encode()).hexdigest()
        release.DATABASE_PROOF = DATABASE_FILES / 'ddl-applied.json'
        release.prepare()
        installer = release.OUT / 'install.py'
        source = installer.read_text(encoding='utf-8')
        source = source.replace("str(root/'tools/integration-platform-dev-qa.php')", "str(root/'tools/payment-routing-dev-qa.php')")
        source = source.replace("  assert qa['ok'] and qa['rollback']", "  assert qa['ok'] and qa['rollback']\n  old_raw=run(['runuser','-u','www-data','--','php',str(root/'tools/integration-platform-dev-qa.php'),str(root)])\n  (HOME/'private-existing-qa-output.log').write_bytes(old_raw)\n  old_qa=json.loads(old_raw)\n  assert old_qa['ok'] and old_qa['rollback']\n  qa['checks']+=old_qa['checks']\n  qa['count']+=old_qa['count']")
        installer.write_text(source, encoding='utf-8')
        subprocess.run(['scp', '-q', str(installer), 'admin@svs-pi-server:' + release.STAGING + '/install.py'], check=True)
        subprocess.run(release.SSH + ['sudo -n cp ' + release.STAGING + '/install.py ' + release.REMOTE + '/install.py'], check=True)
    else:
        release.apply()


if __name__ == '__main__':
    main()
