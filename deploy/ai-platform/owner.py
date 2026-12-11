"""Scoped, copy-tested AI platform promotion. PROD installation requires the release gate."""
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

ALLOWED_PREFIXES = ('app/', 'config/', 'resources/', 'lang/', 'database/clubunio/', 'routes/', 'public/')
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


def main():
    mode, env, name, pin = sys.argv[1:]
    assert os.geteuid() == 0 and env in ['dev', 'stage', 'prod'] and mode in ['qa', 'install', 'ddl']
    assert mode != 'ddl' or env == 'dev'
    payload = Path(name)
    home = payload.parent
    assert home == Path('/root/clubunio-releases/ai-platform-' + env + '-20261210')
    assert sha(payload) == pin and not payload.is_symlink()
    os.umask(0o077)
    manifest = json.loads(payload.read_text())
    assert manifest['target'] == env and 1 <= len(manifest['files']) <= 80
    assert all(n.startswith(ALLOWED_PREFIXES) and '..' not in Path(n).parts for n in manifest['files'])
    files = {n: base64.b64decode(b, validate=True) for n, b in manifest['files'].items()}
    assert all(hashlib.sha256(b).hexdigest() == manifest['hashes'][n] for n, b in files.items())
    cost_units = manifest.get('cost_units', {})
    expected_units = {'clubunio-openai-costs-'+env+'.'+kind for kind in ['service','timer']} if env != 'dev' else set()
    assert set(cost_units) == set(manifest.get('cost_unit_hashes', {})) == set(manifest.get('cost_units_before', {})) == expected_units
    assert all(hashlib.sha256(text.encode()).hexdigest() == manifest['cost_unit_hashes'][name] for name, text in cost_units.items())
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
        assert database in ['postgres', 'clubunio_prod', 'clubunio_' + env] or database.startswith('clubunio_ai_platform_qa_')
        return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt', '-v', 'ON_ERROR_STOP=1', '-d', database], query.encode()).decode().strip()

    def stopped_importer():
        timer = subprocess.run(['systemctl', 'is-active', '--quiet', 'clubunio-svs-production.timer'], capture_output=True).returncode == 0
        cron = subprocess.run(['crontab', '-l'], capture_output=True)
        scheduled = b'clubunio-svs-production' in cron.stdout
        assert not timer and not scheduled, 'Normal source importer must remain stopped'
        return {'normal_timer_active': timer, 'normal_cron_present': scheduled,
                'live_ledger_id': int(sql('clubunio_prod', 'select coalesce(max(id),0) from migration_control.svs_runs'))}

    def cost_units_unchanged():
        for name, old in manifest.get('cost_units_before', {}).items():
            path = Path('/etc/systemd/system') / name
            assert not path.is_symlink() and not old['is_symlink'], 'Dedicated cost unit is a symlink'
            assert sha(path) == old['sha256'], 'Concurrent dedicated cost unit change'
            if path.is_file():
                info = path.stat()
                assert info.st_uid == 0 and not (info.st_mode & 0o022), 'Unsafe dedicated cost unit ownership or permissions'
        existing = [name for name in cost_units if manifest['cost_units_before'][name]['sha256'] is not None]
        if existing:
            assert len(existing) == 2 and all(manifest['cost_units_before'][n]['sha256'] == manifest['cost_unit_hashes'][n] for n in cost_units), 'Existing cost units require review'
            timer = 'clubunio-openai-costs-'+env+'.timer'
            before = manifest['cost_units_before'][timer]
            assert before['enabled'] == 'enabled' and before.get('active') == 'active', 'Existing paused cost timer requires review'
            assert run(['systemctl', 'is-enabled', timer]).decode().strip() == 'enabled'
            assert run(['systemctl', 'is-active', timer]).decode().strip() == 'active'

    def validate_cost_units(directory):
        if not cost_units:
            return {'required': False, 'validated': True, 'kind': 'existing-dev-application-scheduler'}
        directory.mkdir(mode=0o700)
        names = []
        for name, text in cost_units.items():
            path = directory / name
            path.write_text(text)
            path.chmod(0o644)
            names.append(str(path))
        run(['systemd-analyze', 'verify', *names])
        run(['systemd-analyze', 'calendar', '*-*-* 03:40:00 Europe/Zurich'])
        return {'required': True, 'validated': True, 'kind': 'dedicated-cost-only', 'timezone': 'Europe/Zurich', 'calendar': '*-*-* 03:40:00 Europe/Zurich'}

    def unchanged():
        assert all(sha(root / n) == h for n, h in manifest['before'].items()), 'Concurrent application source change'
        protected = manifest['protected']
        if mode != 'install' and env == 'dev':
            # DEV's private env files stay on the Pi; only its pinned cache is transported.
            protected = {n: h for n, h in protected.items() if n in ['bootstrap/cache/config.php', 'composer.lock']}
        assert all(sha(root / n) == h for n, h in protected.items()), 'Protected configuration changed'
        cost_units_unchanged()

    unchanged()
    if mode == 'qa':
        database = 'clubunio_ai_platform_qa_' + uuid.uuid4().hex[:12]
        attempt = home / ('qa-' + uuid.uuid4().hex)
        attempt.mkdir(mode=0o700)
        cost_preview = validate_cost_units(attempt / 'cost-units')
        dump = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', 'clubunio_' + env])
        crypt = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:/root/clubunio-backups/master.key']
        backup = attempt / 'database.dump.enc'
        run(crypt + ['-salt', '-out', str(backup)], dump)
        assert run(crypt + ['-d', '-in', str(backup)]) == dump
        lab_home = Path('/home/runcloud/webapps/ClubUnioStage/storage/app/private') if env == 'dev' else root / 'storage/app/private'
        lab = lab_home / ('ai-platform-qa-' + uuid.uuid4().hex)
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
            for n in ['css/clubunio-owner.css', 'js/clubunio-owner.js']:
                p = lab / 'public' / n
                p.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(root / 'public' / n, p)
            vendor = Path('/home/runcloud/webapps/ClubUnioStage/vendor') if env == 'dev' else root / 'vendor'
            (lab / 'vendor').symlink_to(vendor, target_is_directory=True)
            for n, b in files.items():
                p = lab / n
                p.parent.mkdir(parents=True, exist_ok=True)
                p.write_bytes(b)
            for n in ['storage/framework/views', 'storage/framework/sessions', 'storage/framework/cache/data', 'storage/logs']:
                (lab / n).mkdir(parents=True, exist_ok=True)
            shutil.copy2(home / 'qa.php', lab / 'qa.php')
            (lab / 'qa-meta.json').write_text(json.dumps({'tenant_id': manifest['tenant_id'], 'target': env, 'legacy_vector': manifest.get('legacy_vector')}))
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
                return json.loads(sql(database, "CREATE TEMP TABLE fp(n text,h text);DO $$ DECLARE t record;h text;j text;BEGIN FOR t IN SELECT tablename FROM pg_tables WHERE schemaname='clubunio' ORDER BY tablename LOOP j:=CASE WHEN t.tablename='tenant_ai_usage' THEN 'to_jsonb(r)-''feature''-''actor_id''' ELSE 'to_jsonb(r)' END;EXECUTE format('SELECT md5(coalesce(string_agg((%s)::text,%L ORDER BY (%s)::text),%L)) FROM clubunio.%I r',j,'',j,'',t.tablename)INTO h;INSERT INTO fp VALUES(t.tablename,h);END LOOP;END $$;SELECT coalesce(json_object_agg(n,h),'{}')FROM fp;"))

            before_ddl = fingerprint()
            sql(database, manifest['ddl'].replace('__CLUBUNIO_DATABASE__', database))
            after_ddl = fingerprint()
            assert all(after_ddl[n] == v for n, v in before_ddl.items() if n != 'migrations'), 'Migration altered existing business rows'
            before = after_ddl
            variables = os.environ.copy()
            variables.update(APP_CONFIG_CACHE=str(lab / 'bootstrap/cache/config.php'),
                             APP_SERVICES_CACHE=str(lab / 'storage/services.php'), APP_PACKAGES_CACHE=str(lab / 'storage/packages.php'))
            result = json.loads(run([php, str(lab / 'qa.php'), str(lab), database, 'candidate'], actor=True, cwd=lab, variables=variables))
            assert result['checks'] >= 25 and result['provider_requests'] == 0 and before == fingerprint()
            proof = dict(result, target=env, payload_sha256=pin, owner_sha256=sha(Path(__file__)), qa_sha256=sha(home / 'qa.php'),
                         tables_preserved=len(before), backup_verified=True, completed_epoch=time.time(), normal_importer=stopped_importer(), cost_unit_preview=cost_preview)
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
            assert lab.is_relative_to(lab_home) and lab.name.startswith('ai-platform-qa-')
            shutil.rmtree(lab)
        return

    proof = json.loads((home / 'qa-proof.json').read_text())
    assert proof['payload_sha256'] == pin and proof['owner_sha256'] == sha(Path(__file__)) and proof['qa_sha256'] == sha(home / 'qa.php')
    assert proof['checks'] >= 25 and proof['provider_requests'] == 0 and 0 <= time.time() - proof['completed_epoch'] < 10800
    if mode == 'ddl':
        importer_before = stopped_importer()
        backup = home / ('dev-schema-' + uuid.uuid4().hex)
        backup.mkdir(mode=0o700)
        dump = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', 'clubunio_dev'])
        crypt = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:/root/clubunio-backups/master.key']
        run(crypt + ['-salt', '-out', str(backup / 'database.dump.enc')], dump)
        assert run(crypt + ['-d', '-in', str(backup / 'database.dump.enc')]) == dump
        sql('clubunio_dev', manifest['ddl'].replace('__CLUBUNIO_DATABASE__', 'clubunio_dev'))
        assert stopped_importer() == importer_before
        print(json.dumps({'target': env, 'schema_applied': True, 'backup_verified': True, 'payload_sha256': pin, 'normal_importer': importer_before}))
        return
    if env != 'dev':
        importer_before = stopped_importer()
    backup = home / ('install-' + uuid.uuid4().hex)
    backup.mkdir(mode=0o700)
    if env != 'dev':
        dump = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', 'clubunio_' + env])
        crypt = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:/root/clubunio-backups/master.key']
        run(crypt + ['-salt', '-out', str(backup / 'database.dump.enc')], dump)
        assert run(crypt + ['-d', '-in', str(backup / 'database.dump.enc')]) == dump
    installed = []
    repaired_acls = {}
    repaired_modes = {}
    new_cost_units = []
    if cost_units:
        unit_backup = backup / 'systemd-before'
        unit_backup.mkdir(mode=0o700)
        (unit_backup / 'state.json').write_text(json.dumps(manifest['cost_units_before'], indent=2))
        for name in cost_units:
            path = Path('/etc/systemd/system') / name
            if path.is_file():
                shutil.copy2(path, unit_backup / name)
    route_cache = root / 'bootstrap/cache/routes-v7.php'
    route_before = None
    if route_cache.is_file():
        old = route_cache.stat()
        route_before = (old.st_uid, old.st_gid, old.st_mode & 0o7777)
        shutil.copy2(route_cache, backup / 'routes-v7.before.php')
    for n in files:
        p = root / n
        assert not p.is_symlink() and p.resolve().is_relative_to(root)
        if p.exists():
            saved = backup / n
            saved.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(p, saved)
    try:
        # Make every new class/catalog/route available before changing any
        # existing caller. Stable ordering retains the reviewed order inside
        # each group; the route cache is rebuilt only after all files and DDL.
        install_names = sorted(files, key=lambda n: manifest['before'][n] is not None)
        for n in install_names:
            content = files[n]
            p = root / n
            assert sha(p) == manifest['before'][n], 'Concurrent source change'
            p.parent.mkdir(parents=True, exist_ok=True, mode=0o750)
            assert p.parent.resolve().is_relative_to(root)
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
            if p.suffix == '.php':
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
        # DDL execution is local PostgreSQL only; DEV uses a separately sealed
        # VPS database command before its Pi code install, never another target.
        if env != 'dev':
            sql('clubunio_' + env, manifest['ddl'].replace('__CLUBUNIO_DATABASE__', 'clubunio_' + env))
        run([php, 'artisan', 'route:cache'], actor=True)
        run([php, 'artisan', 'view:clear'], actor=True)
        probe = "require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$n=Illuminate\\Support\\Facades\\DB::connection('clubunio')->selectOne('select current_database() n')->n;if($n!==$argv[1])exit(3);if(!app(App\\ClubUnio\\Services\\TenantAiPolicy::class)->ready()||!app(App\\ClubUnio\\Services\\PlatformAiBilling::class)->ready()||!app(App\\ClubUnio\\Services\\PlatformOpenAiCosts::class)->ready())exit(4);foreach(['de','en']as$l){if(trans('ai_platform.title',[],$l)==='ai_platform.title')exit(5);}echo json_encode(['boot'=>true,'translations'=>true,'policy_ready'=>true,'billing_ready'=>true,'provider_costs_ready'=>true]);"
        result = json.loads(run([php, '-r', probe, 'clubunio_' + env], actor=True))
        assert all(sha(root / n) == manifest['hashes'][n] for n in files)
        assert all(sha(root / n) == h for n, h in manifest['protected'].items())
        if env == 'prod' and manifest.get('legacy_vector'):
            legacy_php = "require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$m=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$d=Illuminate\\Support\\Facades\\DB::connection('clubunio');if($d->selectOne('select current_database() n')->n!=='clubunio_prod')exit(3);$t=App\\ClubUnio\\Models\\Tenant::findOrFail($m['tenant_id']);$u=App\\ClubUnio\\Models\\Account::where('active',true)->where('api_only',false)->whereHas('tenants',fn($q)=>$q->where('tenant_id',$t->id)->where('role','admin'))->firstOrFail();echo json_encode(app(App\\ClubUnio\\Services\\TenantAiLegacyStoreMigration::class)->adopt($u,$t,$m['legacy_vector']),JSON_THROW_ON_ERROR);"
            # Credentials and store assertions remain stdin-only and root-private.
            result['legacy_vector'] = json.loads(run([php, '-r', legacy_php], json.dumps(manifest).encode(), actor=True))
        if cost_units:
            assert proof.get('cost_unit_preview', {}).get('validated'), 'Dedicated cost unit was not previewed'
            cost_units_unchanged()
            unit_before = manifest['cost_units_before']
            existing = [name for name in cost_units if unit_before[name]['sha256'] is not None]
            if existing:
                # Preserve any pre-existing operator-managed pause/definition.
                # An identical active prior release is safe to reuse; differing
                # or partly installed units require separate review.
                assert len(existing) == 2 and all(unit_before[n]['sha256'] == manifest['cost_unit_hashes'][n] for n in cost_units), 'Existing cost units require review'
                timer = 'clubunio-openai-costs-'+env+'.timer'
                assert unit_before[timer]['enabled'] == 'enabled', 'Existing paused cost timer must not be silently enabled'
            else:
                for name, text in cost_units.items():
                    path = Path('/etc/systemd/system') / name
                    temporary = path.with_name('.'+name+'.ai-next')
                    assert not temporary.exists() and not path.exists()
                    temporary.write_text(text)
                    temporary.chmod(0o644)
                    os.chown(temporary, 0, 0)
                    temporary.replace(path)
                    new_cost_units.append(name)
                (backup / 'created-cost-units.json').write_text(json.dumps(new_cost_units))
            run(['systemctl', 'daemon-reload'])
            run(['systemd-analyze', 'verify', *[str(Path('/etc/systemd/system')/n) for n in cost_units]])
            service = 'clubunio-openai-costs-'+env+'.service'
            timer = 'clubunio-openai-costs-'+env+'.timer'
            began = int(time.time())
            run(['systemctl', 'start', service])
            state = dict(line.split('=', 1) for line in run(['systemctl', 'show', service, '-p', 'Result', '-p', 'ExecMainStatus']).decode().splitlines() if '=' in line)
            assert state.get('Result') == 'success' and state.get('ExecMainStatus') == '0', 'Initial cost synchronization command failed'
            journal = run(['journalctl', '-u', service, '--since=@'+str(began), '-o', 'cat', '--no-pager']).decode()
            (backup / 'cost-first-run-private.log').write_text(journal)
            outcomes = []
            for line in journal.splitlines():
                try:
                    value = json.loads(line)
                except (ValueError, TypeError):
                    continue
                if isinstance(value, dict) and set(value) == {'status','fetched','failed'}:
                    outcomes.append(value)
            assert outcomes and outcomes[-1]['failed'] == 0, 'Missing redacted first cost-sync outcome'
            run(['systemctl', 'enable', '--now', timer])
            assert run(['systemctl', 'is-enabled', timer]).decode().strip() == 'enabled'
            assert run(['systemctl', 'is-active', timer]).decode().strip() == 'active'
            assert all(sha(Path('/etc/systemd/system')/n) == manifest['cost_unit_hashes'][n] for n in cost_units)
            result['cost_scheduler'] = {'kind':'dedicated-cost-only','timer':timer,'enabled':True,'active':True,
                'calendar':'*-*-* 03:40:00 Europe/Zurich','first_run':outcomes[-1],'first_run_exit':0}
        proof = dict(result, target=env, source_commit=manifest['source_commit'], hashes=manifest['hashes'],
                     copy_checks=proof['checks'], tables_preserved=proof['tables_preserved'], business_writes=0,
                     protected_configuration_unchanged=True, selected_source_read_repairs=len(repaired_acls) + len(repaired_modes))
        if env != 'dev':
            assert stopped_importer() == importer_before
            proof['normal_importer'] = importer_before
        (backup / 'source-acls-before.json').write_text(json.dumps({n: acl.decode() for n, acl in repaired_acls.items()}, indent=2))
        (backup / 'source-modes-before.json').write_text(json.dumps(repaired_modes, indent=2))
        (home / 'installed.json').write_text(json.dumps(proof, indent=2))
        print(json.dumps(proof))
    except BaseException:
        if new_cost_units:
            timer = 'clubunio-openai-costs-'+env+'.timer'
            service = 'clubunio-openai-costs-'+env+'.service'
            if timer in new_cost_units:
                subprocess.run(['systemctl', 'disable', '--now', timer], capture_output=True)
            if service in new_cost_units:
                subprocess.run(['systemctl', 'stop', service], capture_output=True)
            for name in reversed(new_cost_units):
                path = Path('/etc/systemd/system') / name
                assert sha(path) == manifest['cost_unit_hashes'][name], 'Concurrent unit edit blocks rollback'
                path.unlink()
            run(['systemctl', 'daemon-reload'])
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
        if (backup / 'routes-v7.before.php').is_file():
            shutil.copy2(backup / 'routes-v7.before.php', route_cache)
            os.chown(route_cache, route_before[0], route_before[1])
            route_cache.chmod(route_before[2])
        raise


if __name__ == '__main__':
    main()
