"""DEV-only installer wrapper; retain the original backup, rollback, QA and configuration guards."""
import importlib.util
from pathlib import Path
import re
import sys


def main():
    assert len(sys.argv) in [3, 4] and re.fullmatch(r'[a-f0-9]{40}', sys.argv[2]), 'Pinned full commit required.'
    commit = sys.argv.pop(2)
    path = Path(__file__).with_name('install-team-training-cancellations-dev.py')
    spec = importlib.util.spec_from_file_location('training_release_installer', path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    module.FEATURE_COMMIT = commit
    module.UPLOAD_PATTERN = r'/home/admin/clubunio-registration-representatives-[0-9]+'
    module.BACKUP_PREFIX = '/root/registration-representatives-dev-20261202-'
    module.FILES = [
        'app/ClubUnio/Http/RegistrationPortalController.php',
        'app/ClubUnio/Resources/RegistrationResource.php',
        'app/ClubUnio/Resources/RepresentativeFields.php',
        'app/ClubUnio/Services/RegistrationRepresentativeMigration.php',
        'app/Console/Commands/MigrateRegistrationRepresentatives.php',
        'lang/de/representatives.php', 'lang/en/representatives.php',
        'resources/views/clubunio/portal/registration.blade.php',
        'resources/views/clubunio/public/representatives.blade.php',
        'tools/registration-representatives-native-qa.php',
    ]
    module.main()


if __name__ == '__main__':
    main()
