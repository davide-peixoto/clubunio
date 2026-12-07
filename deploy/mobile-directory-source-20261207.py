"""Narrow code-only promotion, fresh database-copy rehearsal, and ticket-bound PROD apply."""
import base64
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys
import tempfile
import uuid

PHP = '/RunCloud/Packages/php83rc/bin/php'
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
FILES = {
    'app/ClubUnio/Mobile/MobileTeamsData.php',
    'app/ClubUnio/Mobile/MobileMemberController.php',
    'app/ClubUnio/Mobile/MobileMemberData.php',
    'app/ClubUnio/Mobile/MobileMemberDirectoryData.php',
    'app/ClubUnio/Resources/TeamResource.php',
    'app/ClubUnio/Resources/TeamOrderAction.php',
    'app/ClubUnio/Services/SettingsService.php',
    'app/ClubUnio/Services/TeamOrderSettings.php',
    'app/ClubUnio/Services/TeamPresentationOrder.php',
    'lang/de.json', 'lang/en.json', 'tools/mobile-directory-native-qa.php',
}


COPY_CONFIG_PATCH = r'''$p=$argv[1];$x=json_decode(stream_get_contents(STDIN),true);$c=require $p;$d=&$c['database']['connections']['clubunio'];unset($d['url'],$d['read'],$d['write']);$d['host']='127.0.0.1';$d['port']=5432;$d['sslmode']='disable';unset($d['sslrootcert']);$d['database']=$x['database'];$d['username']=$x['user'];$d['password']=$x['password'];$c['clubunio']['connection']=$d;$c['logging']['default']='null';$c['cache']['default']='array';$c['session']['driver']='array';$c['view']['compiled']=$x['root'].'/storage/framework/views';$c['logging']['channels']['single']['path']=$x['root'].'/storage/logs/laravel.log';file_put_contents($p,'<?php return '.var_export($c,true).';');'''


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


def main():
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    assert len(sys.argv) == 5
    env, mode, filename, pin = sys.argv[1:]
    assert env in ['stage', 'prod'] and mode in ['rehearse', 'apply']
    os.umask(0o077)
    payload = Path(filename)
    assert payload.is_absolute() and payload.resolve().is_relative_to(Path('/root/clubunio-releases'))
    assert not payload.is_symlink() and sha(payload) == pin
    data = json.loads(payload.read_text())
    assert data['target'] == env and set(data['files']) == FILES == set(data['before'])
    root = Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
    user = 'clubunio-'+env
    home = payload.parent / env
    home.mkdir(mode=0o700, exist_ok=True)

    def run(args, content=None, cwd=None):
        result = subprocess.run(args, input=content, capture_output=True, cwd=cwd)
        if result.returncode:
            with (home/'private-error.log').open('ab') as log:
                log.write(result.stdout+result.stderr+b'\n')
            raise RuntimeError('Native release check failed; private diagnostic retained')
        return result.stdout

    def sql(database, query):
        return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt', '-v', 'ON_ERROR_STOP=1', '-d', database], query.encode()).decode().strip()

    def fingerprints(database):
        tables = json.loads(sql(database, "select json_agg(tablename order by tablename) from pg_tables where schemaname='clubunio'"))
        return {name: sql(database, 'select md5(coalesce(string_agg(to_jsonb(t)::text,\'\' order by to_jsonb(t)::text),\'\')) from clubunio."'+name+'" t') for name in tables}

    protected_names = ['.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'composer.lock']
    protected = {name: sha(root/name) for name in protected_names}
    assert all(sha(root/name) == value for name, value in data['before'].items()), 'Concurrent source change'
    files = {name: base64.b64decode(encoded) for name, encoded in data['files'].items()}
    proof_fields = dict(payload_sha256=pin, owner_sha256=sha(Path(__file__)), protected=protected)

    def qa(app_root, writable=False, actor=False, expected_database=None):
        args = [PHP, str(app_root/'tools/mobile-directory-native-qa.php'), str(app_root), 'rollback' if writable else 'readonly', expected_database or 'clubunio_'+env]
        output = run((['runuser', '-u', user, '--'] if actor else [])+args, cwd=app_root)
        (home/'native-qa-private.log').write_bytes(output)
        result = json.loads(output)
        assert result['checks'] >= 10 and result['failed'] == 0 and result['rollback'] and result['provider_calls'] == 0
        return result

    if mode == 'rehearse':
        database = 'clubunio_mobile_directory_'+uuid.uuid4().hex[:12]
        role = database+'_app'
        secret = uuid.uuid4().hex+uuid.uuid4().hex
        dump = home/('before-'+uuid.uuid4().hex+'.dump')
        # Root-private backup; no live schema/data changes.
        with dump.open('xb') as out:
            result = subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--no-owner', '--lock-wait-timeout=10s', 'clubunio_'+env], stdout=out, stderr=subprocess.PIPE)
            assert result.returncode == 0, 'Database backup failed'
        run(['runuser', '-u', 'postgres', '--', 'createdb', '-O', 'userunio', database])
        lab = Path(tempfile.mkdtemp(prefix='clubunio-mobile-directory-'))
        lab.chmod(0o711)
        role_created = False
        try:
            sql(database, 'REVOKE ALL ON DATABASE '+database+' FROM PUBLIC')
            run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--exit-on-error', '--role=userunio', '--no-owner', '--no-privileges', '-d', database], dump.read_bytes())
            sql(database, "CREATE ROLE "+role+" LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION PASSWORD '"+secret+"'")
            role_created = True
            sql(database, 'GRANT CONNECT ON DATABASE '+database+' TO '+role+'; GRANT USAGE ON SCHEMA clubunio TO '+role+'; GRANT SELECT ON ALL TABLES IN SCHEMA clubunio TO '+role+'; GRANT UPDATE ON clubunio.tenants TO '+role+'; GRANT INSERT,UPDATE ON clubunio.tenant_settings TO '+role+'; GRANT INSERT ON clubunio.setting_changes TO '+role+'; GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA clubunio TO '+role)
            for directory in ['app', 'bootstrap', 'config', 'database', 'routes', 'resources', 'lang']:
                shutil.copytree(root/directory, lab/directory, ignore=shutil.ignore_patterns('cache') if directory == 'bootstrap' else None)
            run(['cp', '-al', str(root/'vendor'), str(lab/'vendor')])
            for name in ['composer.json', 'composer.lock', 'artisan']:
                shutil.copy2(root/name, lab/name)
            for name in ['bootstrap/cache', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'tools']:
                (lab/name).mkdir(parents=True, exist_ok=True)
            cfg = lab/'bootstrap/cache/config.php'
            shutil.copy2(root/'bootstrap/cache/config.php', cfg)

            run([PHP, '-r', COPY_CONFIG_PATCH, str(cfg)], json.dumps(dict(database=database, user=role, password=secret, root=str(lab))).encode())
            for name, content in files.items():
                path = lab/name
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes(content)
                path.chmod(0o640)
                run(['setfacl', '-m', 'u:'+user+':r--,g:users-rc:---', str(path)])
                if path.suffix == '.php':
                    run([PHP, '-l', str(path)])
            # These are independent copies. Never chmod/setfacl hard-linked vendor files.
            for directory in ['app', 'bootstrap', 'config', 'database', 'routes', 'resources', 'lang', 'tools']:
                run(['setfacl', '-R', '-m', 'u:'+user+':r-X,g:users-rc:---', str(lab/directory)])
            run(['setfacl', '-m', 'u:'+user+':r--,g:users-rc:---', str(cfg)])
            for path in [lab/'tools', lab/'bootstrap/cache', lab/'storage', *(lab/'storage').rglob('*')]:
                if path.is_dir():
                    run(['setfacl', '-m', 'u:'+user+':rwx,g:users-rc:---', str(path)])
            before = fingerprints(database)
            result = qa(lab, writable=True, actor=True, expected_database=database)
            assert fingerprints(database) == before, 'Rehearsal left database changes'
            assert all(sha(root/name) == value for name, value in protected.items())
            proof = dict(proof_fields, passed=True, native_qa=result, target=env, preserved_tables=len(before), live_writes=False)
            (home/'rehearse.json').write_text(json.dumps(proof, indent=2))
            print(json.dumps(proof))
        finally:
            run(['runuser', '-u', 'postgres', '--', 'dropdb', database])
            if role_created:
                sql('postgres', 'DROP ROLE '+role)
            assert lab.resolve().parent == Path('/tmp') and lab.name.startswith('clubunio-mobile-directory-')
            shutil.rmtree(lab)
        return

    if env == 'prod':
        ticket = os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
        assert ticket, 'PROD requires tested release-wrapper ticket'
        run(['/usr/bin/python3', GATE, 'authorize', '--ticket', ticket, '--command-json', json.dumps(['/usr/bin/python3', str(Path(__file__).resolve()), *sys.argv[1:]])])
    proof = json.loads((home/'rehearse.json').read_text())
    assert proof['passed'] and all(proof[key] == value for key, value in proof_fields.items()), 'Unreviewed or stale copy proof'
    assert not (home/'applied.json').exists(), 'Release already applied'
    before = home/'source-before'
    metadata = {}
    for name in files:
        path = root/name
        assert not path.is_symlink() and path.resolve().is_relative_to(root)
        if path.exists():
            stat = path.stat()
            metadata[name] = (stat.st_uid, stat.st_gid, stat.st_mode & 0o7777)
            backup = before/name
            backup.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(path, backup)
        else:
            metadata[name] = None
    changed = []
    try:
        for name, content in files.items():
            dest = root/name
            assert dest.parent.is_dir(), 'New directory outside reviewed package'
            temp = dest.with_name('.'+dest.name+'.mobile-directory-next')
            assert not temp.exists()
            if dest.exists():
                shutil.copy2(dest, temp)  # Includes named POSIX ACLs on Linux.
                os.chown(temp, *metadata[name][:2])
            else:
                temp.touch(mode=0o640)
                run(['setfacl', '-m', 'u:'+user+':r--,g:users-rc:---', str(temp)])
            temp.write_bytes(content)
            os.replace(temp, dest)
            changed.append(name)
        result = qa(root, actor=True)
        assert all(sha(root/name) == value for name, value in protected.items()), 'Protected configuration changed'
        assert all(sha(root/name) == hashlib.sha256(content).hexdigest() for name, content in files.items())
        run(['systemctl', 'reload', 'php83rc-fpm'])
        receipt = dict(target=env, files=len(files), native_qa=result, source_commit=data['source_commit'],
                       configuration_preserved=True, data_migration=False, backup=str(before))
        (home/'applied.json').write_text(json.dumps(receipt, indent=2))
        print(json.dumps(receipt))
    except BaseException:
        for name in reversed(changed):
            dest = root/name
            assert sha(dest) == hashlib.sha256(files[name]).hexdigest(), 'Concurrent rollback change'
            if metadata[name] is None:
                dest.unlink()
            else:
                shutil.copy2(before/name, dest)
                os.chown(dest, *metadata[name][:2])
                os.chmod(dest, metadata[name][2])
        run(['systemctl', 'reload', 'php83rc-fpm'])
        raise


if __name__ == '__main__':
    main()
