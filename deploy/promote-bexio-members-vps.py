"""Reviewed Bexio-only VPS rollout; no environment or connection cloning."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess

BASE = Path('/root/clubunio-releases/bexio-members-20261130')
PHP = '/RunCloud/Packages/php83rc/bin/php'
KEY = '/root/clubunio-backups/master.key'


def run(args, user=None, cwd=None, data=None):
    if user:
        args = ['runuser', '-u', user, '--'] + args
    result = subprocess.run(args, input=data, cwd=cwd, capture_output=True)
    if result.returncode:
        with (BASE / 'errors-private.log').open('ab') as log:
            log.write(result.stdout + result.stderr + b'\n')
        raise RuntimeError('Command failed: ' + Path(args[0]).name)
    return result.stdout


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


def normalized(path):
    return hashlib.sha256(path.read_bytes().replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')).hexdigest() if path.is_file() else None


def cipher(data, decrypt=False):
    return run(['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + KEY] + (['-d'] if decrypt else ['-salt']), data=data)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('environment', choices=['stage', 'prod'])
    args = parser.parse_args()
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    os.umask(0o077)
    env = args.environment
    app = Path('/home/runcloud/webapps/ClubUnio' + env.capitalize())
    user = 'clubunio-' + env
    database = 'clubunio_' + env
    home = BASE / env
    home.mkdir(mode=0o700, exist_ok=True)
    assert not any(home.iterdir()), 'Existing rollout evidence requires explicit resume'
    manifest = json.loads((BASE / ('prod-manifest.json' if env == 'prod' else 'vps-manifest.json')).read_text())
    assert len(manifest['files']) == 41 and manifest['source'] == 'e03ca58962d9f3da2f3b8e44187373ae406c4f35'
    for item in manifest['files']:
        path = item['path']
        assert '..' not in Path(path).parts and path.startswith(('app/ClubUnio/', 'config/clubunio-bexio-', 'database/clubunio/2026_11_28_', 'lang/de/bexio_', 'lang/en/bexio_', 'resources/views/clubunio/', 'routes/console.php'))
        assert normalized(app / path) == item['before'], 'Concurrent source change: ' + path
        payload = BASE / item.get('payload', 'vps-payload/' + path)
        assert payload.is_relative_to(BASE) and '..' not in payload.parts
        assert sha(payload) == item['after'], 'Payload mismatch'
        run([PHP, '-l', str(payload)])
    protected_paths = ['composer.lock', 'config/auth.php', 'app/ClubUnio/Services/AccountSecurity.php',
                       'app/ClubUnio/Http/PlatformOidcController.php', 'app/Providers/Filament/ClubUnioPanelProvider.php',
                       'app/ClubUnio/Services/AzureDocumentReader.php']
    protected_paths += ['app/ClubUnio/Mobile/MobileAccess.php', 'app/ClubUnio/Mobile/MobileMemberData.php']
    protected_paths += [p.name for p in app.glob('.env*') if p.is_file()]
    protected = {p: sha(app / p) for p in protected_paths}
    native_check = app / 'deploy/check-vps-bexio-member-invoices.php'
    assert not native_check.exists(), 'Acceptance helper already exists'
    dump = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', database])
    encrypted = cipher(dump)
    (home / 'database.dump.enc').write_bytes(encrypted)
    run(['pg_restore', '--file=/dev/null'], data=cipher(encrypted, decrypt=True))
    before = home / 'before'
    before.mkdir(mode=0o700)
    originals, acls = {}, {}
    for item in manifest['files']:
        path = item['path']
        originals[path] = sha(app / path)
        if originals[path]:
            to = before / path
            to.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(app / path, to)
            acls[path] = run(['getfacl', '-p', str(app / path)]).decode()
    cache = app / 'bootstrap/cache/config.php'
    cache_acl = run(['getfacl', '-p', str(cache)]).decode()
    (home / 'config-cache.enc').write_bytes(cipher(cache.read_bytes()))
    (home / 'baseline.json').write_text(json.dumps({'files': originals, 'protected': protected, 'acls': acls, 'config_acl': cache_acl}, indent=2))
    sql = (BASE / (env + '-migration.sql')).read_bytes()
    run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-v', 'ON_ERROR_STOP=1', '-d', database], data=sql)
    assert not (app / 'storage/framework/down').exists(), 'Target already in maintenance'
    applied = False
    try:
        run([PHP, str(app / 'artisan'), 'down', '--retry=30'], user=user, cwd=app)
        applied = True
        for item in manifest['files']:
            path = item['path']
            to = app / path
            assert not to.is_symlink()
            missing = []
            directory = to.parent
            while not directory.exists():
                missing.append(directory)
                directory = directory.parent
            for directory in reversed(missing):
                directory.mkdir(mode=0o750)
                run(['setfacl', '-m', 'u:' + user + ':r-x,g:users-rc:---', str(directory)])
            shutil.copyfile(BASE / item.get('payload', 'vps-payload/' + path), to)
            os.chown(to, 0, 0)
            os.chmod(to, 0o640)
            run(['setfacl', '-m', 'u:' + user + ':r--,g:users-rc:---', str(to)])
        run([PHP, str(BASE / 'prepare-vps-bexio-config.php'), env])
        shutil.copyfile(BASE / 'check-vps-bexio-member-invoices.php', native_check)
        os.chown(native_check, 0, 0)
        os.chmod(native_check, 0o640)
        run(['setfacl', '-m', 'u:' + user + ':r--,g:users-rc:---', str(native_check)])
        run([PHP, str(app / 'artisan'), 'view:cache'], user=user, cwd=app)
        checks = run([PHP, str(native_check), env], user=user, cwd=app)
        (home / 'native-checks.txt').write_bytes(checks)
        assert b'PASS summary checks=12' in checks and b'PASS rollback-confirmed' in checks
        assert all(sha(app / item['path']) == item['after'] for item in manifest['files'])
        assert all(sha(app / p) == digest for p, digest in protected.items())
        run([PHP, str(app / 'artisan'), 'up'], user=user, cwd=app)
        run(['systemctl', 'reload', 'php83rc-fpm'])
        origin = 'https://stage.clubunio.com' if env == 'stage' else 'https://app.clubunio.com'
        http = {}
        for path, expected in [('/up', 200), ('/login', 302), ('/bexio-reconciliation', 302), ('/api/mobile/v1/context', 401)]:
            headers = ['-H', 'Accept: application/json'] if path.startswith('/api/') else []
            status = int(run(['curl', '--max-time', '30', '--silent', '--show-error', *headers, '-o', '/dev/null', '-w', '%{http_code}', origin + path]))
            http[path] = status
            assert status == expected, 'Unexpected status: ' + path
        evidence = {'environment': env, 'database': database, 'files': 41, 'native_checks': 12,
                    'protected_unchanged': True, 'external_operations_enabled': False, 'http': http,
                    'backup_sha256': hashlib.sha256(encrypted).hexdigest(), 'source': manifest['source']}
        (home / 'complete.json').write_text(json.dumps(evidence, indent=2))
        print(json.dumps(evidence))
    except Exception:
        if applied:
            for path, digest in originals.items():
                to = app / path
                if digest:
                    shutil.copyfile(before / path, to)
                    acl = home / 'restore.acl'
                    acl.write_text(acls[path])
                    run(['setfacl', '--restore=' + str(acl)])
                elif to.is_file():
                    to.unlink()
            cache.write_bytes(cipher((home / 'config-cache.enc').read_bytes(), decrypt=True))
            if native_check.is_file():
                native_check.unlink()
            acl = home / 'restore-config.acl'
            acl.write_text(cache_acl)
            run(['setfacl', '--restore=' + str(acl)])
            run([PHP, str(app / 'artisan'), 'view:cache'], user=user, cwd=app)
            run([PHP, str(app / 'artisan'), 'up'], user=user, cwd=app)
            run(['systemctl', 'reload', 'php83rc-fpm'])
        raise


if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print(json.dumps({'ok': False, 'error_class': type(error).__name__, 'error': str(error) if isinstance(error, (RuntimeError, AssertionError)) else 'Private log retained'}))
        raise SystemExit(1)
