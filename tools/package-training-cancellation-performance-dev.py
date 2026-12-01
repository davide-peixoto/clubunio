"""Reuse the reviewed DEV packager for a closed, explicitly committed performance delta."""
import importlib.util
from pathlib import Path
import re
import sys


def main():
    assert len(sys.argv) >= 2 and re.fullmatch(r'[a-f0-9]{7,40}', sys.argv[1]), 'Explicit source commit required.'
    commit = sys.argv.pop(1)
    path = Path(__file__).with_name('package-team-training-cancellations-dev.py')
    spec = importlib.util.spec_from_file_location('training_release_packager', path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    module.FEATURE = commit
    module.OUT = module.ROOT / 'storage/framework/testing/training-cancellation-performance-dev-20261201'
    module.FILES = [
        'app/ClubUnio/Services/KeycloakSportRole.php',
        'app/ClubUnio/Services/MemberAccessService.php',
        'app/ClubUnio/Services/PitchPlanningNotificationService.php',
        'app/ClubUnio/Services/TeamPlanningService.php',
    ]
    module.main()


if __name__ == '__main__':
    main()
