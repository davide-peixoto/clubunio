"""Read-only ClubUnio parity check. Run with Python 3 from the repository root."""
from concurrent.futures import ThreadPoolExecutor
import subprocess
import sys

TARGETS = {
    'dev': ('admin@svs-pi-server', '/var/www/svs-laravel/current'),
    'stage': ('root@vps.clubunio.com', '/home/runcloud/webapps/ClubUnioStage'),
    'prod': ('root@vps.clubunio.com', '/home/runcloud/webapps/ClubUnioProd'),
}
SCOPES = 'app/ClubUnio routes resources/views/clubunio database/clubunio lang/de lang/en'
SHARED = """
app/ClubUnio/Services/BankAccountService.php
app/ClubUnio/Services/BexioPayloadBuilder.php
app/ClubUnio/Services/BexioDispatchTrialService.php
app/ClubUnio/Services/ExpenseAccountingWork.php
app/ClubUnio/Services/ExpenseService.php
app/ClubUnio/Services/RegistrationProcessForms.php
app/ClubUnio/Services/RegistrationReviewService.php
app/ClubUnio/Services/RegistrationProcessService.php
app/ClubUnio/Services/ParentAccessPolicy.php
app/ClubUnio/Services/AutomaticClubIdentity.php
app/ClubUnio/Services/HelpLibrary.php
app/ClubUnio/Services/HelpSuggestions.php
app/ClubUnio/Services/KeycloakLogoutState.php
app/ClubUnio/Resources/RegistrationResource.php
app/ClubUnio/Resources/RegistrationProcessActions.php
app/ClubUnio/Resources/RepresentativeFields.php
resources/views/clubunio/portal/registration-process.blade.php
database/clubunio/2026_11_25_010000_keycloak_logout_watermarks.php
database/clubunio/2026_12_18_180000_sfv_printed_match_number.php
database/clubunio/2026_12_21_200000_expense_accounting_work.php
""".split() + [f'lang/{locale}/{key}.php' for locale in ('de','en')
               for key in ('expense_accounting','registration_process','representatives')]

# Only hashes and project paths leave the system. Normalise line endings, not PHP code.
INVENTORY = """
import hashlib
from pathlib import Path
for root in '%s'.split():
    assert Path(root).is_dir()
    for path in sorted(Path(root).rglob('*.php')):
        if path.is_symlink() or not path.is_file():
            continue
        print(hashlib.sha256(path.read_bytes().replace(b'\\r\\n', b'\\n')).hexdigest(),path)
""" % SCOPES


def read(target):
    host, root = TARGETS[target]
    result = subprocess.run(['ssh', '-o', 'BatchMode=yes', host, 'cd '+root+' && python3 -'],
                            input=INVENTORY, capture_output=True, text=True, timeout=90, check=True)
    return {p: h for h, p in (line.split(' ', 1) for line in result.stdout.splitlines())}


def main():
    with ThreadPoolExecutor(max_workers=3) as pool:
        inventories = list(pool.map(read, TARGETS))
    paths = sorted(set.union(*(set(x) for x in inventories)) | set(SHARED))
    failures = []
    drift = []
    for path in paths:
        values = [x.get(path) for x in inventories]
        if None in values or len(set(values)) != 1:
            drift.append(path)
            if path in SHARED:
                failures.append(path)
            if '--details' in sys.argv or path in SHARED:
                print(' '.join(h[:12] if h else '------------' for h in values), path)
    print('DEV / Stage / PROD | compared:', len(paths), 'different or missing:', len(drift),
          'shared scope:', len(SHARED), 'shared failures:', len(failures))
    return int(bool(failures or ('--strict' in sys.argv and drift)))


if __name__ == '__main__':
    raise SystemExit(main())
