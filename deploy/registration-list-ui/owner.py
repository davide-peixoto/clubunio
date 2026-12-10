"""Narrow, copy-tested UI promotion. PROD installation requires the release gate."""
import base64
import hashlib
import json
import os
import pwd
import shutil
import subprocess
import sys
import time
import uuid
from pathlib import Path

NAMES = {'app/ClubUnio/Resources/RegistrationResource.php', 'lang/de/registration_ui.php', 'lang/en/registration_ui.php'}
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


def main():
    mode, env, name, pin = sys.argv[1:]
    assert os.geteuid() == 0 and env in ['dev', 'stage', 'prod'] and mode in ['qa', 'install']
    payload = Path(name)
    home = payload.parent
    assert home == Path('/root/clubunio-releases/registration-list-ui-' + env + '-20261210')
    assert sha(payload) == pin and not payload.is_symlink()
    os.umask(0o077)
    manifest = json.loads(payload.read_text())
    assert manifest['target'] == env and set(manifest['files']) == NAMES
    files = {n: base64.b64decode(b, validate=True) for n, b in manifest['files'].items()}
    assert all(hashlib.sha256(b).hexdigest() == manifest['hashes'][n] for n, b in files.items())
    if env == 'prod' and mode == 'install':
        ticket = os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
        assert ticket, 'PROD requires a fresh release gate ticket'
        subprocess.run(['/usr/bin/python3', GATE, 'authorize', '--ticket', ticket, '--command-json',
                        json.dumps(['/usr/bin/python3', str(Path(__file__).resolve()), *sys.argv[1:]])], check=True, capture_output=True)
    root = Path('/var/www/svs-laravel/current').resolve() if env == 'dev' and mode == 'install' else (
        home / 'native' if env == 'dev' else Path('/home/runcloud/webapps/ClubUnio' + env.capitalize()))
    user = 'www-data' if env == 'dev' and mode == 'install' else 'clubunio-' + ('stage' if env == 'dev' else env)
    php = '/usr/bin/php' if env == 'dev' and mode == 'install' else '/RunCloud/Packages/php83rc/bin/php'

    def run(args, data=None, actor=False, cwd=None, variables=None):
        result = subprocess.run((['runuser', '-u', user, '--'] if actor else []) + args,
                                input=data, capture_output=True, cwd=cwd or root, env=variables, timeout=900)
        if result.returncode:
            (home / 'private-error.log').write_bytes(result.stdout + result.stderr)
            raise RuntimeError('UI release stopped; private diagnostic retained')
        return result.stdout

    def sql(database, query):
        assert database in ['postgres', 'clubunio_' + env] or database.startswith('clubunio_registration_ui_qa_')
        return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt', '-v', 'ON_ERROR_STOP=1', '-d', database], query.encode()).decode().strip()

    def unchanged():
        assert all(sha(root / n) == h for n, h in manifest['before'].items()), 'Concurrent application source change'
        protected = manifest['protected']
        if mode == 'qa' and env == 'dev':
            # DEV's private env files stay on the Pi; only its pinned cache is transported.
            protected = {n: h for n, h in protected.items() if n in ['bootstrap/cache/config.php', 'composer.lock']}
        assert all(sha(root / n) == h for n, h in protected.items()), 'Protected configuration changed'

    unchanged()
    if mode == 'qa':
        database = 'clubunio_registration_ui_qa_' + uuid.uuid4().hex[:12]
        attempt = home / ('qa-' + uuid.uuid4().hex)
        attempt.mkdir(mode=0o700)
        dump = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', 'clubunio_' + env])
        crypt = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:/root/clubunio-backups/master.key']
        backup = attempt / 'database.dump.enc'
        run(crypt + ['-salt', '-out', str(backup)], dump)
        assert run(crypt + ['-d', '-in', str(backup)]) == dump
        lab_home = Path('/home/runcloud/webapps/ClubUnioStage/storage/app/private') if env == 'dev' else root / 'storage/app/private'
        lab = lab_home / ('registration-ui-qa-' + uuid.uuid4().hex)
        lab.mkdir(mode=0o750)
        group = pwd.getpwnam(user).pw_gid
        os.chown(lab, 0, group)
        created = False
        hba = Path(sql('postgres', 'SHOW hba_file'))
        role = 'clubunio_' + env + '_app'
        rules = [f'host {database} {role} 127.0.0.1/32 scram-sha-256 # {database}\n',
                 f'host {database} {role} ::1/128 scram-sha-256 # {database}\n']
        configured = False
        try:
            run(['runuser', '-u', 'postgres', '--', 'createdb', '-T', 'template0', database])
            created = True
            sql('postgres', f'REVOKE ALL ON DATABASE {database} FROM PUBLIC; GRANT CONNECT ON DATABASE {database} TO {role}')
            # Restore the original grants; do not broaden native application privileges.
            run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--no-owner', '--exit-on-error', '-d', database], dump)
            for n in ['app', 'config', 'routes', 'resources', 'lang', 'database']:
                shutil.copytree(root / n, lab / n, symlinks=False)
            for n in ['bootstrap/app.php', 'bootstrap/providers.php', 'bootstrap/cache/config.php', 'composer.json', 'composer.lock']:
                p = lab / n
                p.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(root / n, p)
            (lab / 'public').mkdir()
            vendor = Path('/home/runcloud/webapps/ClubUnioStage/vendor') if env == 'dev' else root / 'vendor'
            (lab / 'vendor').symlink_to(vendor, target_is_directory=True)
            for n, b in files.items():
                p = lab / n
                p.parent.mkdir(parents=True, exist_ok=True)
                p.write_bytes(b)
            for n in ['storage/framework/views', 'storage/framework/sessions', 'storage/framework/cache/data', 'storage/logs']:
                (lab / n).mkdir(parents=True, exist_ok=True)
            shutil.copy2(home / 'qa.php', lab / 'qa.php')
            shutil.copy2(root / 'app/ClubUnio/Resources/RegistrationResource.php', lab / 'storage/RegistrationResource.before.php')
            (lab / 'qa-meta.json').write_text(json.dumps({'tenant_id': manifest['tenant_id'], 'target': env}))
            for p in [lab, *lab.rglob('*')]:
                if p.is_symlink():
                    continue
                run(['setfacl', '-b', str(p)])
                os.chown(p, 0, group)
                p.chmod(0o750 if p.is_dir() else 0o640)
                run(['setfacl', '-m', 'u:' + user + (':r-x,g::---' if p.is_dir() else ':r--,g::---'), str(p)])
            for p in [lab / 'storage', *list((lab / 'storage').rglob('*'))]:
                os.chown(p, pwd.getpwnam(user).pw_uid, group)
            hba.write_bytes(''.join(rules).encode() + hba.read_bytes())
            configured = True
            sql('postgres', 'SELECT pg_reload_conf()')

            def fingerprint():
                return json.loads(sql(database, "CREATE TEMP TABLE fp(n text,h text);DO $$ DECLARE t record;h text;BEGIN FOR t IN SELECT tablename FROM pg_tables WHERE schemaname='clubunio' ORDER BY tablename LOOP EXECUTE format('SELECT md5(coalesce(string_agg(to_jsonb(r)::text,%L ORDER BY to_jsonb(r)::text),%L)) FROM clubunio.%I r','','',t.tablename)INTO h;INSERT INTO fp VALUES(t.tablename,h);END LOOP;END $$;SELECT coalesce(json_object_agg(n,h),'{}')FROM fp;"))

            before = fingerprint()
            variables = os.environ.copy()
            variables.update(APP_CONFIG_CACHE=str(lab / 'bootstrap/cache/config.php'),
                             APP_SERVICES_CACHE=str(lab / 'storage/services.php'), APP_PACKAGES_CACHE=str(lab / 'storage/packages.php'))
            run([php, str(lab / 'qa.php'), str(lab), database, 'baseline'], actor=True, cwd=lab, variables=variables)
            result = json.loads(run([php, str(lab / 'qa.php'), str(lab), database, 'candidate'], actor=True, cwd=lab, variables=variables))
            assert result['checks'] >= 30 and result['provider_requests'] == 0 and before == fingerprint()
            proof = dict(result, target=env, payload_sha256=pin, owner_sha256=sha(Path(__file__)), qa_sha256=sha(home / 'qa.php'),
                         tables_preserved=len(before), backup_verified=True, completed_epoch=time.time())
            (home / 'qa-proof.json').write_text(json.dumps(proof, indent=2))
            print(json.dumps(proof))
        finally:
            if (lab / 'storage/private-qa-error.log').is_file():
                shutil.copy2(lab / 'storage/private-qa-error.log', home / 'private-qa-error.log')
            if configured:
                content = hba.read_bytes()
                for rule in rules:
                    assert content.count(rule.encode()) == 1
                    content = content.replace(rule.encode(), b'')
                hba.write_bytes(content)
                sql('postgres', 'SELECT pg_reload_conf()')
            if created:
                run(['runuser', '-u', 'postgres', '--', 'dropdb', database])
            assert lab.is_relative_to(lab_home) and lab.name.startswith('registration-ui-qa-')
            shutil.rmtree(lab)
        return

    proof = json.loads((home / 'qa-proof.json').read_text())
    assert proof['payload_sha256'] == pin and proof['owner_sha256'] == sha(Path(__file__)) and proof['qa_sha256'] == sha(home / 'qa.php')
    assert proof['checks'] >= 30 and proof['provider_requests'] == 0 and 0 <= time.time() - proof['completed_epoch'] < 10800
    backup = home / ('install-' + uuid.uuid4().hex)
    backup.mkdir(mode=0o700)
    installed = []
    repaired_acls = {}
    repaired_modes = {}
    for n in files:
        p = root / n
        assert not p.is_symlink() and p.resolve().is_relative_to(root)
        if p.exists():
            saved = backup / n
            saved.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(p, saved)
    try:
        for n, content in files.items():
            p = root / n
            assert sha(p) == manifest['before'][n], 'Concurrent source change'
            assert p.parent.is_dir(), 'Missing translation directory'
            temporary = p.with_name('.' + p.name + '.registration-ui-next')
            assert not temporary.exists()
            if p.exists():
                shutil.copy2(p, temporary)
                old = p.stat()
                os.chown(temporary, old.st_uid, old.st_gid)
                if 'system.posix_acl_access' in os.listxattr(p):
                    assert os.getxattr(p, 'system.posix_acl_access') == os.getxattr(temporary, 'system.posix_acl_access')
            else:
                temporary.touch(mode=0o640)
                os.chown(temporary, 0, pwd.getpwnam(user).pw_gid)
                if env != 'dev':
                    run(['setfacl', '-m', 'u:' + user + ':r--,g:users-rc:---', str(temporary)])
            temporary.write_bytes(content)
            run([php, '-l', str(temporary)])
            assert sha(p) == manifest['before'][n]
            temporary.replace(p)
            installed.append(n)
            if subprocess.run(['runuser', '-u', user, '--', 'test', '-r', str(p)], capture_output=True).returncode:
                for entry in [*reversed(list(p.parents)), p]:
                    if entry == root or not entry.is_relative_to(root):
                        continue
                    access = '-x' if entry.is_dir() else '-r'
                    if subprocess.run(['runuser', '-u', user, '--', 'test', access, str(entry)], capture_output=True).returncode:
                        assert entry.stat().st_uid == 0 and not entry.is_symlink(), 'Unexpected source owner'
                        if env == 'dev' and not shutil.which('getfacl'):
                            assert 'system.posix_acl_access' not in os.listxattr(entry), 'ACL utility required for existing ACL'
                            previous = entry.stat()
                            repaired_modes[str(entry)] = {'uid': previous.st_uid, 'gid': previous.st_gid, 'mode': previous.st_mode & 0o7777}
                            os.chown(entry, 0, pwd.getpwnam(user).pw_gid)
                            entry.chmod((previous.st_mode & 0o7777) | (0o050 if entry.is_dir() else 0o040))
                        else:
                            repaired_acls[str(entry)] = run(['getfacl', '--absolute-names', '--access', str(entry)])
                            run(['setfacl', '-m', 'u:' + user + (':r-x' if entry.is_dir() else ':r--'), str(entry)])
            run(['test', '-r', str(p)], actor=True)
        run([php, 'artisan', 'view:clear'], actor=True)
        probe = "require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$n=Illuminate\\Support\\Facades\\DB::connection('clubunio')->selectOne('select current_database() n')->n;if($n!==$argv[1])exit(3);foreach(['de','en']as$l){if(trans('registration_ui.more_actions',[],$l)==='registration_ui.more_actions')exit(4);}echo json_encode(['boot'=>true,'translations'=>true]);"
        result = json.loads(run([php, '-r', probe, 'clubunio_' + env], actor=True))
        assert all(sha(root / n) == manifest['hashes'][n] for n in files)
        assert all(sha(root / n) == h for n, h in manifest['protected'].items())
        proof = dict(result, target=env, source_commit=manifest['source_commit'], hashes=manifest['hashes'],
                     copy_checks=proof['checks'], tables_preserved=proof['tables_preserved'], business_writes=0,
                     protected_configuration_unchanged=True, selected_source_read_repairs=len(repaired_acls) + len(repaired_modes))
        (backup / 'source-acls-before.json').write_text(json.dumps({n: acl.decode() for n, acl in repaired_acls.items()}, indent=2))
        (backup / 'source-modes-before.json').write_text(json.dumps(repaired_modes, indent=2))
        (home / 'installed.json').write_text(json.dumps(proof, indent=2))
        print(json.dumps(proof))
    except BaseException:
        for n in reversed(installed):
            p = root / n
            assert sha(p) == manifest['hashes'][n], 'Concurrent edit blocks automatic rollback'
            saved = backup / n
            if saved.is_file():
                old = saved.stat()
                shutil.copy2(saved, p)
                os.chown(p, old.st_uid, old.st_gid)
            else:
                p.unlink()
        for name, acl in reversed(list(repaired_acls.items())):
            if Path(name).exists():
                run(['setfacl', '--restore=-'], acl)
        for name, previous in reversed(list(repaired_modes.items())):
            if Path(name).exists():
                os.chown(name, previous['uid'], previous['gid'])
                Path(name).chmod(previous['mode'])
        raise


if __name__ == '__main__':
    main()
