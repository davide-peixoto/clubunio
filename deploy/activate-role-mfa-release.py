"""Pinned auth delta and single config flag; PROD only through the SVS release gate."""
import base64
import hashlib
import json
import os
from pathlib import Path
import pwd
import re
import shutil
import socket
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

HOME = Path('/root/clubunio-releases/role-mfa-stage-prod-20261203')
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
PHP = '/RunCloud/Packages/php83rc/bin/php'
NAMES = {'app/ClubUnio/Http/PlatformOidcController.php', 'tools/role-mfa-release-qa.php'}
FLAG = re.compile(rb'(?m)^[ \t]*(?:export[ \t]+)?CLUBUNIO_ROLE_MFA_ENABLED[ \t]*=[^\r\n]*(?:\r?\n|$)')


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def main():
    require(os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com' and len(sys.argv) == 4, 'VPS root invocation required')
    env, payload_name, pin = sys.argv[1:]
    require(env in ['stage', 'prod'], 'Wrong target')
    payload = Path(payload_name)
    require(payload == HOME / ('payload-' + env + '.json') and not payload.is_symlink() and sha(payload) == pin, 'Wrong payload pin')
    if env == 'prod':
        ticket = os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
        require(ticket, 'Tested PROD wrapper required')
        subprocess.run(['/usr/bin/python3', GATE, 'authorize', '--ticket', ticket, '--command-json',
                        json.dumps(['/usr/bin/python3', str(Path(__file__).resolve()), *sys.argv[1:]])], check=True, capture_output=True)
    manifest = json.loads(payload.read_text())
    require(manifest['target'] == env and set(manifest['files']) == NAMES and set(manifest['before']) == NAMES, 'Wrong source scope')
    for client in ['clubunio-verein-' + env, 'clubunio-platform-' + env]:
        proof = json.loads((HOME / ('provider-' + client + '.json')).read_text())
        require(proof['client'] == client and proof['ready'] and proof['synthetic_identity_removed'] and not proof['messages_sent'], 'Provider gate not passed')
        require(time.time() - 3600 < proof.get('checked_at', 0) <= time.time() + 10, 'Provider proof expired')
    root = Path('/home/runcloud/webapps/ClubUnio' + env.capitalize())
    origin = 'https://app.clubunio.com' if env == 'prod' else 'https://stage.clubunio.com'
    require(root.is_dir() and root.resolve() == root, 'Unexpected application root')
    user = 'clubunio-' + env
    os.umask(0o077)
    backup = HOME / (env + '-before-' + str(time.time_ns()))
    backup.mkdir(mode=0o700)

    def run(args, actor=False, data=None):
        result = subprocess.run((['runuser', '-u', user, '--'] if actor else []) + args, cwd=root, input=data, capture_output=True)
        if result.returncode:
            (backup / 'private-error.log').write_bytes(result.stdout + result.stderr)
            raise RuntimeError('Native command failed; private diagnostic retained')
        return result.stdout

    expected = manifest['before'] | manifest['protected']
    require(all(sha(root / n) == h for n, h in expected.items()), 'Concurrent native change')
    files = {n: base64.b64decode(b, validate=True) for n, b in manifest['files'].items()}
    config_next = backup / 'config-next.php'
    change = r'''
$c=require $argv[1];$env=$argv[3];$origin=$env==='prod'?'https://app.clubunio.com':'https://stage.clubunio.com';
if(($c['app']['url']??null)!==$origin
 ||($c['database']['connections']['clubunio']['database']??null)!=='clubunio_'.$env
 ||($c['clubunio-role-mfa']['enabled']??null)!==false)throw new RuntimeException('Target/flag mismatch');
$c['clubunio-role-mfa']['enabled']=true;
file_put_contents($argv[2],'<?php return '.var_export($c,true).';'.PHP_EOL,LOCK_EX);
'''
    run([PHP, '-r', change, str(root / 'bootstrap/cache/config.php'), str(config_next), env])
    original_env = (root / '.env').read_bytes()
    require(len(FLAG.findall(original_env)) <= 1, 'Duplicate durable flag')
    new_env = FLAG.sub(b'CLUBUNIO_ROLE_MFA_ENABLED=true\n', original_env) if FLAG.search(original_env) else original_env.rstrip(b'\r\n') + b'\nCLUBUNIO_ROLE_MFA_ENABLED=true\n'
    require(FLAG.sub(b'', original_env).rstrip(b'\r\n') == FLAG.sub(b'', new_env).rstrip(b'\r\n'), 'Unexpected ENV delta')
    files.update({'.env': new_env, 'bootstrap/cache/config.php': config_next.read_bytes()})
    key = Path('/root/clubunio-backups/master.key')
    require(key.is_file() and key.stat().st_uid == 0 and not key.stat().st_mode & 0o077, 'Private rollback key required')
    cipher = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(key)]
    originals = {n: (root / n).read_bytes() if (root / n).is_file() else None for n in files}
    for n, contents in originals.items():
        if contents is None:
            continue
        if n in ['.env', 'bootstrap/cache/config.php']:
            encrypted = run(cipher + ['-salt'], data=contents)
            require(run(cipher + ['-d'], data=encrypted) == contents, 'Backup roundtrip mismatch')
            (backup / (n.replace('/', '_') + '.enc')).write_bytes(encrypted)
        else:
            dest = backup / 'source' / n
            dest.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(root / n, dest)
    installed = []

    def replace(name, contents):
        dest = root / name
        require(not dest.is_symlink(), 'Symlink destination rejected')
        tmp = dest.with_name('.' + dest.name + '.role-mfa-next')
        require(not tmp.exists(), 'Temporary destination occupied')
        try:
            if dest.exists():
                shutil.copy2(dest, tmp)
                st = dest.stat()
                os.chown(tmp, st.st_uid, st.st_gid)
            tmp.write_bytes(contents)
            if not dest.exists():
                tmp.chmod(0o640)
                run(['setfacl', '-m', 'u:' + user + ':r--,g:users-rc:---', str(tmp)])
            os.replace(tmp, dest)
        finally:
            tmp.unlink(missing_ok=True)

    try:
        require(all(sha(root / n) == h for n, h in expected.items()), 'Concurrent change before mutation')
        for n, contents in files.items():
            replace(n, contents)
            installed.append(n)
        qa = json.loads(run([PHP, 'tools/role-mfa-release-qa.php', env], actor=True))
        require(qa['checks'] >= 29 and qa['database_rollback'] and not qa['providers_called'], 'Native auth gate failed')
        require(sha(root / '.env.postgresql.local') == manifest['protected']['.env.postgresql.local']
                and sha(root / 'composer.lock') == manifest['protected']['composer.lock'], 'Protected dependencies/DB changed')
        opener = urllib.request.build_opener(NoRedirect())
        for path, strong in [('/vereinslogin/oidc/start', False), ('/platform/oidc/start', True)]:
            passed = False
            for attempt in range(8):
                try:
                    opener.open(origin + path, timeout=20)
                except urllib.error.HTTPError as response:
                    query = urllib.parse.parse_qs(urllib.parse.urlparse(response.headers.get('Location', '')).query)
                    passed = (response.code == 302 and query.get('code_challenge_method') == ['S256']
                              and ('claims' in query) == strong)
                if passed:
                    break
                time.sleep(2)
            require(passed, 'HTTPS login does not reflect tested flag/PKCE')
        require(urllib.request.urlopen(origin + '/up', timeout=20).status == 200, 'Health failed')
        result = dict(target=env, source_commit=manifest['source_commit'], enabled=True, qa=qa,
                      encrypted_backup_verified=True, backup=str(backup), database_migration=False,
                      other_environment_bytes_preserved=True, other_cached_config_preserved=True,
                      https_login_checks=2, health=200, shared_services_restarted=False)
        (HOME / ('complete-' + env + '.json')).write_text(json.dumps(result, indent=2))
        print(json.dumps(result))
    except BaseException:
        for n in reversed(installed):
            require(sha(root / n) == hashlib.sha256(files[n]).hexdigest(), 'Concurrent rollback change')
            if originals[n] is None:
                (root / n).unlink()
            else:
                replace(n, originals[n])
        raise
    finally:
        config_next.unlink(missing_ok=True)


if __name__ == '__main__':
    main()
