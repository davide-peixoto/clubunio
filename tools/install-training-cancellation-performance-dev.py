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
    module.UPLOAD_PATTERN = r'/home/admin/clubunio-training-performance-[0-9]+'
    module.BACKUP_PREFIX = '/root/training-cancellation-performance-dev-20261201-'
    module.FILES = [
        'app/ClubUnio/Services/KeycloakSportRole.php',
        'app/ClubUnio/Services/MemberAccessService.php',
        'app/ClubUnio/Services/PitchPlanningNotificationService.php',
        'app/ClubUnio/Services/TeamPlanningService.php',
        'tools/team-training-cancellations-dev-qa.php',
    ]
    module.main()


if __name__ == '__main__':
    main()
