#!/usr/bin/python3
"""Root-owned Stage-only deployment worker. Never run migrations or reset runtime."""
import fcntl
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

ROOT = Path('/home/runcloud/webapps/ClubUnioStage')
STATE = Path('/var/lib/clubunio-stage-deploy')
REPO = STATE / 'repository.git'
PHP = '/RunCloud/Packages/php83rc/bin/php'
RUNTIME = 'clubunio-stage'
ALLOWED = ('app/', 'config/', 'routes/', 'lang/', 'resources/views/', 'resources/js/', 'public/css/', 'public/js/', 'public/images/')
IGNORED = ('docs/', 'deploy/', 'tests/', '.github/')
IGNORED_FILES = {'README.md', 'AGENTS.md', '.gitignore', '.gitattributes', 'phpunit.xml'}


def command(args, **kwargs):
    result = subprocess.run(args, capture_output=True, **kwargs)
    if result.returncode:
        # Never copy provider/credential errors or application contents into the journal.
        raise RuntimeError('Command failed: ' + Path(str(args[0])).name)
    return result.stdout


def git(*args):
    return command(['git', '--git-dir=' + str(REPO), *args])


def classify(name):
    path = PurePosixPath(name)
    if path.is_absolute() or '..' in path.parts or '\\' in name:
        raise RuntimeError('Unsafe source path')
    if name.startswith('database/') or name.endswith('.sql') or name in {'composer.json', 'composer.lock', 'package.json', 'package-lock.json'}:
        raise RuntimeError('Migration/dependency review required: ' + name)
    if name in IGNORED_FILES or name.startswith(IGNORED):
        return False
    if not name.startswith(ALLOWED):
        raise RuntimeError('Unreviewed deployment path: ' + name)
    return True


def normalized(data):
    try:
        data.decode('utf-8')
    except UnicodeDecodeError:
        return data
    return data.replace(b'\r\n', b'\n')


def target(name):
    result = ROOT / name
    for parent in (result, *result.parents):
        if parent == ROOT.parent:
            break
        if parent.is_symlink():
            raise RuntimeError('Symlink in runtime path: ' + name)
    if not result.resolve().is_relative_to(ROOT):
        raise RuntimeError('Runtime path escaped root')
    return result


def blob(revision, name):
    return git('show', revision + ':' + name)


def artisan(action):
    command(['runuser', '-u', RUNTIME, '--', PHP, str(ROOT / 'artisan'), action], cwd=ROOT)


def write_state(value):
    temp = STATE / 'state.next.json'
    temp.write_text(json.dumps(value, indent=2))
    temp.chmod(0o600)
    os.replace(temp, STATE / 'state.json')


def deploy():
    state = json.loads((STATE / 'state.json').read_text())
    git('fetch', '--quiet', 'origin', 'refs/heads/stage:refs/remotes/origin/stage')
    revision = git('rev-parse', 'refs/remotes/origin/stage').decode().strip()
    previous = state['revision']
    if revision == previous:
        print('Stage already current: ' + revision[:12])
        return
    git('merge-base', '--is-ancestor', previous, revision)
    changes = []
    for line in git('diff', '--name-status', '--no-renames', previous, revision).decode().splitlines():
        status, name = line.split('\t', 1)
        if not classify(name):
            continue
        if status not in {'A', 'M', 'D'}:
            raise RuntimeError('Unsupported change: ' + name)
        path = target(name)
        if status != 'A':
            if not path.is_file() or normalized(path.read_bytes()) != normalized(blob(previous, name)):
                raise RuntimeError('Runtime conflict; preserved: ' + name)
        elif path.exists():
            raise RuntimeError('Untracked runtime file; preserved: ' + name)
        content = None if status == 'D' else blob(revision, name)
        mode = git('ls-tree', revision, '--', name).decode().split(' ', 1)[0] if content is not None else ''
        if content is not None and mode not in {'100644', '100755'}:
            raise RuntimeError('Only regular source files allowed')
        changes.append((status, name, content))
    if not changes:
        write_state({'revision': revision, 'previous': previous, 'files': 0})
        print('Stage documentation-only revision: ' + revision[:12])
        return
    backup = STATE / 'backups' / (time.strftime('%Y%m%d-%H%M%S') + '-' + revision[:12])
    backup.mkdir(parents=True, mode=0o700)
    applied = []
    down = False
    try:
        for status, name, content in changes:
            if content is not None and name.endswith('.php'):
                with tempfile.NamedTemporaryFile(suffix='.php', dir=STATE) as handle:
                    handle.write(content)
                    handle.flush()
                    command([PHP, '-l', handle.name])
            path = target(name)
            if status != 'A':
                saved = backup / name
                saved.parent.mkdir(parents=True, exist_ok=True)
                command(['cp', '-a', str(path), str(saved)])
        (backup / 'manifest.json').write_text(json.dumps({'previous': previous, 'revision': revision,
            'changes': [{'status': s, 'path': n, 'sha256': hashlib.sha256(c).hexdigest() if c else None} for s, n, c in changes]}, indent=2))
        # Do not take ownership of an operator's maintenance window.
        if (ROOT / 'storage/framework/down').exists():
            raise RuntimeError('Existing maintenance window; deployment postponed')
        artisan('down')
        down = True
        for status, name, content in changes:
            path = target(name)
            if content is None:
                path.unlink()
            else:
                missing = []
                parent = path.parent
                while not parent.exists():
                    missing.append(parent)
                    parent = parent.parent
                for directory in reversed(missing):
                    directory.mkdir(mode=0o750)
                    command(['setfacl', '-m', 'u:' + RUNTIME + ':r-x,g:users-rc:---', str(directory)])
                    if name.startswith('public/'):
                        command(['setfacl', '-m', 'u:runcloud-www:r-x', str(directory)])
                template = path if path.exists() else ROOT / ('public/index.php' if name.startswith('public/') else 'app/ClubUnio/Http/WebsiteApiController.php')
                acl = command(['getfacl', '--access', str(template)])
                with tempfile.NamedTemporaryFile(dir=path.parent, delete=False) as handle:
                    pending = Path(handle.name)
                    handle.write(content)
                try:
                    command(['setfacl', '--set-file=-', str(pending)], input=acl)
                    os.replace(pending, path)
                finally:
                    pending.unlink(missing_ok=True)
            applied.append((status, name))
        artisan('view:cache')
        artisan('route:cache')
        artisan('config:cache')
        artisan('up')
        down = False
        try:
            urllib.request.urlopen('https://stage.clubunio.com/api/v1/context', timeout=20)
            raise RuntimeError('Anonymous API unexpectedly allowed')
        except urllib.error.HTTPError as response:
            if response.code != 401:
                raise RuntimeError('Stage API health check failed')
        write_state({'revision': revision, 'previous': previous, 'files': len(changes), 'backup': str(backup)})
        print('Stage deployed: ' + revision[:12] + '; files=' + str(len(changes)))
    except Exception:
        if applied and not down:
            artisan('down')
            down = True
        for status, name in reversed(applied):
            path = target(name)
            if status == 'A':
                path.unlink(missing_ok=True)
            else:
                command(['cp', '-a', str(backup / name), str(path)])
        if applied:
            for action in ['view:cache', 'route:cache', 'config:cache']:
                artisan(action)
        if down:
            artisan('up')
        raise


if __name__ == '__main__':
    if os.geteuid() != 0 or len(__import__('sys').argv) != 1:
        raise SystemExit('Root-owned Stage service only; no arguments accepted')
    with (STATE / 'deploy.lock').open('w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        deploy()
