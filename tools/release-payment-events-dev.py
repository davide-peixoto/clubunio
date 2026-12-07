"""DEV-only event foundation bundle using the reviewed integration installer."""
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
DATABASE_FILES = ROOT / 'storage/framework/testing/payment-events-database-20261207'


def module(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    result = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(result)
    return result


def main():
    assert len(sys.argv) == 2 and sys.argv[1] in ['prepare', 'apply']
    release = module('clubunio_payment_events_release', ROOT / 'tools/release-saferpay-dev.py')
    release.OUT = ROOT / 'storage/framework/testing/payment-events-dev-release-r1'
    release.REMOTE = '/root/clubunio-integration-platform-20261207-payment-events-r1'
    release.STAGING = '/tmp/clubunio-payment-events-dev-20261207-r1'
    release.PREVIOUS_HOMES.append('/root/clubunio-integration-platform-20261206-saferpay')
    release.NAMES = [
        'app/ClubUnio/Integrations/Payments/PaymentIdentityStore.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventInbox.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventEnvelope.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventFixtures.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventIngress.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventProcessor.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventInvoiceBridge.php',
        'app/ClubUnio/Integrations/Payments/PaymentEventsDevelopmentSimulation.php',
        'app/ClubUnio/Integrations/Payments/PaymentSimulationAttempts.php',
        'app/ClubUnio/Integrations/Payments/PaymentAdapterRegistry.php',
        'app/ClubUnio/Integrations/Payments/StripeAdapter.php',
        'app/ClubUnio/Integrations/Payments/PayrexxAdapter.php',
        'app/ClubUnio/Integrations/InvoicePaymentService.php',
        'app/Console/Commands/ProcessPaymentEvents.php',
        'app/ClubUnio/Http/PlatformIntegrationsController.php',
        'database/clubunio/2026_12_07_010000_payment_event_foundation.php',
        'lang/de/integrations.php', 'lang/en/integrations.php',
        'resources/views/clubunio/platform/integrations.blade.php',
        'routes/clubunio-platform-integrations.php', 'tools/integration-platform-dev-qa.php',
    ]
    if sys.argv[1] == 'prepare':
        subprocess.run(['scp', '-q', 'root@vps.clubunio.com:/root/clubunio-releases/payment-events-dev-20261207/ddl-applied.json', str(DATABASE_FILES / 'ddl-applied.json')], check=True)
        proof = json.loads((DATABASE_FILES / 'ddl-applied.json').read_text(encoding='utf-8'))
        database = module('clubunio_payment_events_database', ROOT / 'deploy/payment-events-dev-database.py')
        database.HOME = DATABASE_FILES
        assert proof['migration'] == database.MIGRATION
        assert proof['ddl_sha256'] == hashlib.sha256(database.ddl(database.DATABASE).encode()).hexdigest()
        release.DATABASE_PROOF = DATABASE_FILES / 'ddl-applied.json'
        release.prepare()
    else:
        release.apply()


if __name__ == '__main__':
    main()
