"""Pinned DEV-only nine-file auth release, encrypted rollback, one durable flag.

No database migrations, identities, provider settings, roles or factors changed.
Run only after review of baseline.json and the normalized source manifest.
"""
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import urllib.request

HOME = Path('/root/role-mfa-app-20261201-v2')
RELEASE = Path('/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1')
NAMES = {
    'app/ClubUnio/Http/PlatformOidcController.php',
    'app/ClubUnio/Http/RequireStrongWebSession.php',
    'app/ClubUnio/Http/RequirePlatformAdministrator.php',
    'app/ClubUnio/Services/AccountSecurity.php',
    'app/ClubUnio/Services/KeycloakMobileAssurance.php',
    'app/ClubUnio/Services/KeycloakWebAssurance.php',
    'app/ClubUnio/Services/KeycloakLogoutState.php',
    'app/ClubUnio/Services/RoleMfaPolicy.php',
    'config/clubunio-role-mfa.php',
}
FLAG = b'CLUBUNIO_ROLE_MFA_ENABLED'
CONFIG = 'bootstrap/cache/config.php'
CONFIG_CHANGE = r'''
$c=require $argv[1]; $d=$c['database']['connections']['clubunio']??[];
if(($c['app']['url']??null)!=='https://dev.clubunio.ch'
 ||($d['database']??null)!=='clubunio_dev'||($d['username']??null)!=='clubunio_dev_app'
 ||($c['clubunio-role-mfa']['enabled']??false)!==false)throw new RuntimeException('DEV identity/flag');
$before=$c; unset($before['clubunio-role-mfa']);
$c['clubunio-role-mfa']['enabled']=true;
$other=$c; unset($other['clubunio-role-mfa']);
if($before!==$other)throw new RuntimeException('Unexpected config delta');
file_put_contents($argv[2],'<?php return '.var_export($c,true).';'.PHP_EOL,LOCK_EX);
'''


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


def main():
    assert os.geteuid() == 0 and socket.gethostname() == 'svs-pi-server'
    assert Path('/var/www/svs-laravel/current').resolve() == RELEASE
    os.umask(0o077)
    HOME.mkdir(exist_ok=True)
    assert HOME.stat().st_mode & 0o077 == 0
    assert not (HOME / 'installed.json').exists()
    # The first reviewed attempt exposed this dependency and was fully restored.
    # Never publish the stricter platform callback without its actual IdP proof.
    provider = json.loads((HOME / 'platform-provider.json').read_text())
    assert provider.get('client') == 'clubunio-platform-dev' and provider.get('ready') is True
    assert provider.get('platform_mandatory_factor_without_acr') is True
    assert provider.get('mfa_signed_claims_valid') is True and provider.get('mfa_acr') == 'clubunio-mobile-mfa'
    assert provider.get('synthetic_identity_removed') is True
    baseline = json.loads((HOME / 'baseline.json').read_text())
    manifest = json.loads((HOME / 'manifest.json').read_text())
    candidate = RELEASE / 'storage/framework/testing/role-mfa-app-20261201/candidate'
    assert set(manifest) == set(baseline['files']) == NAMES
    assert baseline['release'] == str(RELEASE)
    assert not (RELEASE / 'storage/framework/down').exists()

    def run(args, data=None):
        result = subprocess.run(args, cwd=RELEASE, input=data, capture_output=True)
        if result.returncode:
            with (HOME / 'private-errors.log').open('ab') as log:
                log.write(result.stdout + result.stderr)
            raise RuntimeError('DEV command failed: ' + Path(args[0]).name)
        return result.stdout

    for name, digest in {**baseline['files'], **baseline['protected']}.items():
        assert sha(RELEASE / name) == digest, 'Concurrent change: ' + name
    for name, digest in manifest.items():
        assert sha(candidate / name) == digest
        run(['php', '-l', str(candidate / name)])
    qa = json.loads(run(['runuser', '-u', 'www-data', '--', 'php', 'tools/role-mfa-dev-qa.php', 'dev', '--candidate']))
    assert qa['database_rollback'] and qa['checks'] >= 25
    (HOME / 'candidate-qa.json').write_text(json.dumps(qa, indent=2))
    key = Path('/root/clubunio-backups/master.key')
    if not key.exists(): key = Path('/root/clubunio-releases/app-module-releases-20261130/rollback.key')
    assert key.is_file() and key.stat().st_uid == 0 and key.stat().st_mode & 0o077 == 0
    crypt = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(key)]
    originals = {name: (RELEASE / name).read_bytes() if (RELEASE / name).is_file() else None
                 for name in [*NAMES, '.env', CONFIG]}
    for name in ['.env', CONFIG]:
        encrypted = run(crypt + ['-salt'], originals[name])
        assert run(crypt + ['-d'], encrypted) == originals[name]
        (HOME / (Path(name).name + '.enc')).write_bytes(encrypted)
    for name in NAMES:
        if originals[name] is not None:
            path = HOME / 'before' / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(originals[name])
    env = originals['.env']
    pattern = re.compile(rb'(?m)^[ \t]*(?:export[ \t]+)?' + FLAG + rb'[ \t]*=[^\r\n]*(?:\r?\n|$)')
    assert len(pattern.findall(env)) <= 1
    new_env = pattern.sub(FLAG + b'=true\n', env) if pattern.search(env) else env.rstrip(b'\r\n') + b'\n' + FLAG + b'=true\n'
    assert pattern.sub(b'', env).rstrip(b'\r\n') == pattern.sub(b'', new_env).rstrip(b'\r\n')
    config_next = HOME / 'config-next.php'
    run(['php', '-r', CONFIG_CHANGE, str(RELEASE / CONFIG), str(config_next)])
    run(['php', '-l', str(config_next)])

    def install(name, data):
        target = RELEASE / name
        meta = target.stat() if target.exists() else None
        assert target.parent.is_dir()
        temporary = target.with_name(target.name + '.role-mfa-next')
        assert not temporary.exists()
        try:
            temporary.write_bytes(data)
            os.chmod(temporary, meta.st_mode & 0o777 if meta else 0o644)
            os.chown(temporary, meta.st_uid if meta else 33, meta.st_gid if meta else 33)
            os.replace(temporary, target)
        finally:
            temporary.unlink(missing_ok=True)

    down = False
    try:
        # Recheck all pins immediately before maintenance and mutation.
        for name, digest in {**baseline['files'], **baseline['protected']}.items():
            assert sha(RELEASE / name) == digest
        run(['runuser', '-u', 'www-data', '--', 'php', 'artisan', 'down', '--retry=15'])
        down = True
        for name in sorted(NAMES): install(name, (candidate / name).read_bytes())
        install('.env', new_env)
        install(CONFIG, config_next.read_bytes())
        qa = json.loads(run(['runuser', '-u', 'www-data', '--', 'php', 'tools/role-mfa-dev-qa.php', 'dev']))
        assert qa['database_rollback'] and qa['checks'] >= 25
        (HOME / 'native-qa.json').write_text(json.dumps(qa, indent=2))
        assert sha(RELEASE / 'composer.lock') == baseline['protected']['composer.lock']
        assert all(sha(RELEASE / name) == digest for name, digest in manifest.items())
        run(['php-fpm8.3', '-t'])
        run(['systemctl', 'reload', 'php8.3-fpm'])
        run(['runuser', '-u', 'www-data', '--', 'php', 'artisan', 'up'])
        down = False
        for host in ['dev.clubunio.ch', 'dev-clubunio.svsissach.ch']:
            with urllib.request.urlopen('https://' + host + '/up', timeout=20) as response:
                assert response.status == 200
        proof = {'environment': 'dev', 'source_files': len(NAMES), 'native_checks': qa['checks'],
                 'role_mfa_enabled': True, 'durable_flag': True, 'other_environment_bytes_preserved': True,
                 'other_cached_config_values_preserved': True, 'composer_lock_unchanged': True,
                 'encrypted_backup_roundtrip_verified': True, 'schema_migrations': 0,
                 'database_fixtures_rolled_back': True, 'stage_prod_touched': False}
        (HOME / 'installed.json').write_text(json.dumps(proof, indent=2))
        print(json.dumps(proof))
    except Exception:
        for name, data in originals.items():
            if data is None: (RELEASE / name).unlink(missing_ok=True)
            else: install(name, data)
        run(['systemctl', 'reload', 'php8.3-fpm'])
        if down: run(['runuser', '-u', 'www-data', '--', 'php', 'artisan', 'up'])
        raise
    finally:
        config_next.unlink(missing_ok=True)


if __name__ == '__main__':
    main()
