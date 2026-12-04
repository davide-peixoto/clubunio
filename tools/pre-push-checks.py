"""Mandatory full offline verification before every ClubUnio backend push."""
import hashlib
import os
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parent.parent


def fingerprint():
    head = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT)
    diff = subprocess.check_output(['git', 'diff', '--binary', 'HEAD'], cwd=ROOT)
    return hashlib.sha256(head + diff).hexdigest()


def main():
    if (ROOT / 'bootstrap/cache/config.php').exists():
        print('Push blocked: local cached configuration must be isolated before offline tests.', file=sys.stderr)
        return 1
    env = os.environ.copy()
    env.pop('CLUBUNIO_ISOLATED_PG_CONFIG', None)
    env.update({
        'APP_ENV': 'testing', 'APP_URL': 'http://localhost',
        'DB_CONNECTION': 'sqlite', 'DB_DATABASE': ':memory:',
        'SESSION_DRIVER': 'array', 'CACHE_STORE': 'array',
        'QUEUE_CONNECTION': 'sync', 'MAIL_MAILER': 'array',
        'CLUBUNIO_TEST_DB': '0', 'CLUBUNIO_OWNER_NATIVE_TEST': '0',
    })
    before = fingerprint()
    for command in [
        ['php', 'tools/check-translations.php'],
        ['php', 'artisan', 'test', '--compact'],
    ]:
        print('Pre-push: ' + ' '.join(command), flush=True)
        result = subprocess.run(command, cwd=ROOT, env=env)
        if result.returncode:
            print('Push blocked: fix the failed check and rerun the complete suite.', file=sys.stderr)
            return 1
    if fingerprint() != before:
        print('Push blocked: source or HEAD changed during verification. Rerun the complete suite.', file=sys.stderr)
        return 1
    print('Pre-push: complete offline suite and translations passed.', flush=True)
    return 0


if __name__ == '__main__':
    try:
        sys.exit(main())
    except (OSError, subprocess.SubprocessError):
        print('Push blocked: verification could not be completed.', file=sys.stderr)
        sys.exit(1)
