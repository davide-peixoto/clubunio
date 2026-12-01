"""Guarded file-only DEV/Stage delta; never copy configuration or touch PROD."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys
import time

def main():
    assert os.geteuid() == 0 and len(sys.argv) == 3 and sys.argv[1] in ['dev', 'stage']
    target = sys.argv[1]
    upload = Path(sys.argv[2]).resolve()
    assert upload.name == 'material-inventory-' + target + '-20261201'
    expected = {'dev': ('svs-pi-server', '/var/www/svs-laravel/current', '/usr/bin/php', 'www-data', 'php8.3-fpm'),
                'stage': ('vps.clubunio.com', '/home/runcloud/webapps/ClubUnioStage', '/RunCloud/Packages/php83rc/bin/php', 'runcloud', 'php83rc-fpm')}
    host, link, php, user, fpm = expected[target]
    assert socket.gethostname() == host or socket.getfqdn() == host
    root = Path(link).resolve()
    manifest = json.loads((upload / 'manifest.json').read_text())
    assert manifest['target'] == target and Path(manifest['root']) == root
    files = manifest['files']
    assert 1 <= len(files) <= 80
    assert set(files) == set(manifest['baseline'])
    assert set(manifest['protected']) == {'.env', 'bootstrap/cache/config.php', 'composer.lock'}
    def digest(p): return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
    def run(args):
        result = subprocess.run(args, cwd=root, capture_output=True)
        if result.returncode:
            (backup / 'private-errors.log').write_bytes(result.stdout + result.stderr)
            raise RuntimeError('Material source install command failed: ' + Path(args[0]).name)
        return result.stdout.decode().strip()
    for path, sha in manifest['protected'].items():
        assert digest(root / path) == sha, 'Concurrent configuration change'
    for path, sha in files.items():
        relative = Path(path)
        assert not relative.is_absolute() and '..' not in relative.parts and relative.parts[0] in ['app', 'database', 'lang', 'public', 'resources', 'routes', 'tools']
        destination = root / relative
        assert not destination.is_symlink() and destination.resolve().is_relative_to(root)
        assert digest(destination) == manifest['baseline'][path], 'Concurrent source change: ' + path
        assert digest(upload / 'files' / relative) == sha, 'Payload changed: ' + path
        if path.endswith('.php'):
            subprocess.run([php, '-l', str(upload / 'files' / relative)], check=True, capture_output=True)
    backup = Path('/root/material-inventory-' + target + '-20261201-' + str(time.time_ns()))
    backup.mkdir(mode=0o700)
    shutil.copy2(upload / 'manifest.json', backup / 'manifest.json')
    for path in files:
        if (root / path).exists():
            saved = backup / 'files' / path
            saved.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(root / path, saved)
    # Resolve the actual web user from the cached config, never assume Stage's filesystem owner is the worker.
    stat = (root / 'bootstrap/cache/config.php').stat()
    if target == 'stage':
        user = manifest['runtime_user']
        assert user in ['runcloud', 'userunio', 'www-data'] or user.startswith('clubunio')
    php_args = ['runuser', '-u', user, '--', php]
    try:
        for path in files:
            destination = root / path
            old = destination.stat() if destination.exists() else stat
            destination.parent.mkdir(parents=True, exist_ok=True)
            temporary = destination.with_name(destination.name + '.inventory-next')
            shutil.copyfile(upload / 'files' / path, temporary)
            os.chmod(temporary, 0o644)
            os.chown(temporary, old.st_uid, old.st_gid)
            os.replace(temporary, destination)
        run(php_args + ['artisan', 'route:cache'])
        run(php_args + ['artisan', 'view:cache'])
        result = run(php_args + ['tools/material-inventory-native-qa.php', target])
        assert {path: digest(root / path) for path in manifest['protected']} == manifest['protected']
        if target == 'dev':
            run(['systemctl', 'reload', fpm])
    except Exception:
        for path in files:
            destination = root / path
            saved = backup / 'files' / path
            if saved.exists(): shutil.copy2(saved, destination)
            elif destination.exists(): destination.unlink()
        run(php_args + ['artisan', 'route:cache'])
        run(php_args + ['artisan', 'view:cache'])
        if target == 'dev':
            run(['systemctl', 'reload', fpm])
        raise
    proof = {'target': target, 'files': len(files), 'protected_unchanged': True, 'native_qa': result}
    (backup / 'installed.json').write_text(json.dumps(proof, indent=2))
    print(json.dumps({'target': target, 'files': len(files), 'protected_unchanged': True, 'backup': str(backup), 'native_qa': result}))

if __name__ == '__main__':
    main()
