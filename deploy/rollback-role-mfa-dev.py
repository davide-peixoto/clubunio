"""Restore this exact DEV auth package from its encrypted/private baseline."""
import importlib.util
import json
import os
from pathlib import Path
import socket
import subprocess
import argparse


def main():
    assert os.geteuid() == 0 and socket.gethostname() == 'svs-pi-server'
    parser = argparse.ArgumentParser()
    parser.add_argument('--release', choices=['role-mfa-app-20261201', 'role-mfa-app-20261201-v2'], default='role-mfa-app-20261201-v2')
    home = Path('/root') / parser.parse_args().release
    spec = importlib.util.spec_from_file_location('release', home / 'install-role-mfa-dev.py')
    release = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(release)
    root = release.RELEASE
    assert Path('/var/www/svs-laravel/current').resolve() == root
    assert (home / 'installed.json').exists() and not (home / 'rolled-back.json').exists()
    baseline = json.loads((home / 'baseline.json').read_text())
    manifest = json.loads((home / 'manifest.json').read_text())
    assert set(manifest) == set(baseline['files']) == release.NAMES
    for name, digest in manifest.items(): assert release.sha(root / name) == digest, 'Concurrent source change: ' + name
    assert release.sha(root / 'composer.lock') == baseline['protected']['composer.lock']
    os.umask(0o077)

    def run(args, data=None):
        result = subprocess.run(args, input=data, cwd=root, capture_output=True)
        if result.returncode:
            with (home / 'private-errors.log').open('ab') as log: log.write(result.stdout + result.stderr)
            raise RuntimeError('Rollback command failed: ' + Path(args[0]).name)
        return result.stdout

    key = Path('/root/clubunio-backups/master.key')
    if not key.exists(): key = Path('/root/clubunio-releases/app-module-releases-20261130/rollback.key')
    assert key.is_file() and key.stat().st_uid == 0 and key.stat().st_mode & 0o077 == 0
    restored = {}
    for name in ['.env', release.CONFIG]:
        restored[name] = run(['openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(key)],
                             (home / (Path(name).name + '.enc')).read_bytes())
        assert release.hashlib.sha256(restored[name]).hexdigest() == baseline['protected'][name]
    # Pin the exact currently installed config/environment delta before restoring.
    expected = home / 'rollback-expected.php'
    original_config = home / 'rollback-original.php'
    original_config.write_bytes(restored[release.CONFIG])
    try:
        run(['php', '-r', release.CONFIG_CHANGE, str(original_config), str(expected)])
        assert (root / release.CONFIG).read_bytes() == expected.read_bytes(), 'Concurrent config change'
    finally:
        original_config.unlink(missing_ok=True); expected.unlink(missing_ok=True)
    pattern = release.re.compile(rb'(?m)^[ \t]*(?:export[ \t]+)?' + release.FLAG + rb'[ \t]*=[^\r\n]*(?:\r?\n|$)')
    current_env = (root / '.env').read_bytes()
    assert pattern.sub(b'', current_env).rstrip(b'\r\n') == pattern.sub(b'', restored['.env']).rstrip(b'\r\n')
    assert len(pattern.findall(current_env)) == 1 and b'=true' in pattern.findall(current_env)[0]
    for name, digest in baseline['files'].items():
        if digest is not None:
            data = (home / 'before' / name).read_bytes()
            assert release.hashlib.sha256(data).hexdigest() == digest
            restored[name] = data

    def install(name, data):
        target = root / name
        assert not target.is_symlink()
        stat = target.stat()
        temp = target.with_name(target.name + '.role-mfa-rollback')
        assert not temp.exists()
        temp.write_bytes(data)
        os.chmod(temp, stat.st_mode & 0o777); os.chown(temp, stat.st_uid, stat.st_gid)
        os.replace(temp, target)

    run(['runuser', '-u', 'www-data', '--', 'php', 'artisan', 'down', '--retry=15'])
    for name, data in restored.items(): install(name, data)
    for name, digest in baseline['files'].items():
        if digest is None: (root / name).unlink()
    for name, digest in {**baseline['files'], **baseline['protected']}.items():
        assert release.sha(root / name) == digest, 'Restoration mismatch: ' + name
    run(['php-fpm8.3', '-t'])
    run(['systemctl', 'reload', 'php8.3-fpm'])
    run(['runuser', '-u', 'www-data', '--', 'php', 'artisan', 'up'])
    proof = {'environment': 'dev', 'all_nine_source_states_restored': True,
             'environment_config_composer_exact_baseline': True, 'role_mfa_enabled': False,
             'reason': 'Platform DEV client needs mandatory OTP flow and ACR mapping; admin session expired',
             'candidate_retained_inactive': True, 'schema_migrations': 0, 'stage_prod_touched': False}
    (home / 'rolled-back.json').write_text(json.dumps(proof, indent=2))
    print(json.dumps(proof))


if __name__ == '__main__':
    main()
