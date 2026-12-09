"""Mandatory full offline verification before every ClubUnio backend push."""
import base64
import os
from pathlib import Path
import shutil
import shutil
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parent.parent


def commits_to_test(updates):
    refs = []
    for line in updates.splitlines():
        fields = line.split()
        if len(fields) != 4:
            raise ValueError('Invalid pre-push update')
        if set(fields[1]) != {'0'}:
            refs.append(fields[1])
    if not refs:
        refs = ['HEAD']
    return sorted({subprocess.check_output(['git', 'rev-parse', ref + '^{commit}'], cwd=ROOT, text=True).strip() for ref in refs})


def check_commit(commit):
    env = os.environ.copy()
    for key in list(env):
        if key.startswith(('CLUBUNIO_', 'DB_')) or key in ['COMPOSER', 'COMPOSER_VENDOR_DIR', 'APP_CONFIG_CACHE']:
            env.pop(key)
    env.update({
        'APP_ENV': 'testing', 'APP_URL': 'http://localhost',
        'DB_CONNECTION': 'sqlite', 'DB_DATABASE': ':memory:',
        'SESSION_DRIVER': 'array', 'CACHE_STORE': 'array',
        'QUEUE_CONNECTION': 'sync', 'MAIL_MAILER': 'array',
        'CLUBUNIO_TEST_DB': '0', 'CLUBUNIO_OWNER_NATIVE_TEST': '0',
        'APP_KEY': 'base64:' + base64.b64encode(os.urandom(32)).decode(),
    })
    home = ROOT / 'storage/framework/testing'
    home.mkdir(parents=True, exist_ok=True)
    checkout = Path(tempfile.mkdtemp(prefix='pre-push-', dir=home))
    registered = False
    try:
        subprocess.run(['git', 'worktree', 'add', '--quiet', '--detach', str(checkout), commit], cwd=ROOT, check=True, stdin=subprocess.DEVNULL)
        registered = True
        # Copy only the public template; never reuse private env, caches or vendor.
        (checkout / '.env').write_bytes((checkout / '.env.example').read_bytes())
        composer = shutil.which('composer')
        if not composer:
            raise FileNotFoundError('Composer is required for isolated verification')
        if os.name == 'nt':
            phar = Path(composer).with_name('composer.phar')
            if not phar.is_file():
                raise FileNotFoundError('composer.phar is required beside the Windows Composer launcher')
            composer_command = ['php', str(phar)]
        else:
            composer_command = [composer]
        for command in [
            composer_command + ['install', '--no-interaction', '--prefer-dist', '--no-scripts', '--no-progress'],
            ['php', 'tools/check-translations.php'],
            ['php', 'artisan', 'test', '--compact'],
        ]:
            print('Pre-push ' + commit[:12] + ': ' + ' '.join(command), flush=True)
            # Windows CreateProcess needs the resolved .bat suffix for Composer.
            executable = shutil.which(command[0], path=env.get('PATH')) or command[0]
            result = subprocess.run([executable, *command[1:]], cwd=checkout, env=env, stdin=subprocess.DEVNULL)
            if result.returncode:
                print('Push blocked: fix the failed check and rerun the complete suite.', file=sys.stderr)
                return 1
        print('Pre-push: complete offline suite and translations passed for ' + commit, flush=True)
        return 0
    finally:
        assert checkout.resolve().is_relative_to(home.resolve())
        if registered:
            subprocess.run(['git', 'worktree', 'remove', '--force', str(checkout)], cwd=ROOT, check=True, stdin=subprocess.DEVNULL)
        else:
            checkout.rmdir()


def main():
    updates = '' if sys.stdin.isatty() else sys.stdin.read()
    for commit in commits_to_test(updates):
        if check_commit(commit):
            return 1
    return 0


if __name__ == '__main__':
    try:
        sys.exit(main())
    except (OSError, ValueError, subprocess.SubprocessError) as error:
        print('Push blocked: verification could not be completed: ' + str(error), file=sys.stderr)
        sys.exit(1)
