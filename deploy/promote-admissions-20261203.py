"""Root-owned admissions release adapter. No tenant activation/backfill on live.

Usage: owner.py stage|prod MODE PAYLOAD SHA256 [ORIGINAL_REHEARSAL_JSON SHA256]
PROD live actions require exact authorization from the installed release wrapper.
prepare includes a fresh encrypted full restore and a live DDL ROLLBACK probe.
rehearse runs candidate business QA and the parent legacy CLI on a disposable copy.
"""
import base64
import datetime as dt
import fcntl
import hashlib
import json
import os
from pathlib import Path
import pwd
import re
import shutil
import socket
import stat
import subprocess
import sys
import uuid

GATE = Path('/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py')
PHP = '/RunCloud/Packages/php83rc/bin/php'
KEY = Path('/root/clubunio-backups/master.key')
TOKEN = '__CLUBUNIO_REHEARSAL_DATABASE__'
MIGRATIONS = ['2026_12_03_020000_registration_process', '2026_12_03_020010_admission_contributions',
              '2026_12_03_020020_admission_invoice_snapshots']
TABLES = ['registration_process_policies', 'registration_process_options', 'registration_processes',
          'registration_trials', 'registration_trial_feedback', 'registration_process_events',
          'admission_contribution_policies', 'admission_contribution_terms', 'admission_invoice_snapshots']
PROTECTED = {'.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'composer.lock'}
CLI = 'tools/admission-legacy-migration.php'


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


def write(path, value):
    with path.open('x', encoding='utf-8') as f:
        json.dump(value, f, indent=2)
        f.write('\n')
    path.chmod(0o600)


def record(path, value):
    temporary = path.with_name('.' + path.name + '.' + uuid.uuid4().hex)
    write(temporary, value)
    os.replace(temporary, path)


def private(path):
    p = Path(path)
    require(p.is_absolute() and p.is_file() and p.resolve() == p and p.is_relative_to('/root/clubunio-releases'), 'Root-private regular release artifact required')
    for ancestor in [p, *p.parents]:
        if ancestor == Path('/root'):
            break
        s = ancestor.lstat()
        require(s.st_uid == 0 and not stat.S_ISLNK(s.st_mode) and not s.st_mode & 0o022, 'Unsafe release ownership or permissions')
    return p


class Release:
    def __init__(self, env, mode, payload_name, pin):
        require(os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com', 'VPS root execution required')
        self.env, self.mode = env, mode
        self.payload = private(payload_name)
        self.home = self.payload.parent
        self.pin = pin
        require(re.fullmatch('[a-f0-9]{64}', pin) and sha(self.payload) == pin, 'Payload SHA256 mismatch')
        self.m = json.loads(self.payload.read_text())
        self.root = Path('/home/runcloud/webapps/ClubUnio' + env.capitalize())
        self.db, self.role, self.user = 'clubunio_' + env, 'clubunio_' + env + '_app', 'clubunio-' + env
        require(self.root.is_dir() and self.root.resolve() == self.root and self.m['version'] == 1
                and self.m['target'] == env and self.m['root'] == str(self.root), 'Wrong target/root')
        require(self.m['tenant_ids'] == ([1, 3] if env == 'stage' else [12]) and self.m['cli'] == CLI, 'Wrong release tenant/CLI scope')
        require(sha(private(Path(__file__).resolve())) == self.m['owner_sha256'], 'Owner adapter differs from sealed payload')
        self.files = {n: base64.b64decode(b, validate=True) for n, b in self.m['files'].items()}
        allowlist = sorted(self.files)
        require(49 <= len(allowlist) <= 60 and set(allowlist) == set(self.m['before'])
                and hashlib.sha256(json.dumps(allowlist, separators=(',', ':')).encode()).hexdigest() == self.m['allowlist_sha256'], 'Wrong admissions source inventory')
        require({CLI, 'tools/admission-native-qa.php', 'app/ClubUnio/Services/AdmissionLegacyMigrationService.php'} <= set(allowlist), 'Required business QA/CLI sources absent')
        for n in allowlist:
            p = Path(n)
            require(not p.is_absolute() and '..' not in p.parts and '\\' not in n and ':' not in n and n not in PROTECTED
                    and n.startswith(('app/', 'database/clubunio/', 'lang/', 'resources/views/', 'routes/', 'public/css/', 'tools/admission-')), 'Unsafe source path')
            require(not (self.root / p).is_symlink() and (self.root / p).resolve().is_relative_to(self.root), 'Source escapes root')
        require(set(self.m['protected']) == PROTECTED, 'Incomplete protected configuration inventory')
        self.ddl_path = private(self.home / 'migration-live.sql')
        self.ddl = self.ddl_path.read_text()
        require(sha(self.ddl_path) == self.m['ddl_sha256'] and self.ddl.startswith('BEGIN;\n') and self.ddl.endswith('COMMIT;\n')
                and "current_database()<>'" + self.db + "'" in self.ddl, 'Wrong guarded DDL')
        require(not re.search(r'\bDROP\b|\\connect|dblink|postgres_fdw|COPY\s+.*PROGRAM', self.ddl, re.I), 'Unsafe admissions DDL')
        require(all('CREATE TABLE clubunio.' + t + ' ' in self.ddl for t in TABLES), 'Incomplete admissions DDL')
        copy = private(self.home / 'migration-rehearsal.sql').read_text()
        require(copy == self.ddl.replace(self.db, TOKEN), 'Copy/live DDL differ')
        self.evidence = self.home / (mode + '-' + uuid.uuid4().hex)
        self.evidence.mkdir(mode=0o700)
        if env == 'prod' and mode in ['db-apply', 'source-apply', 'source-rollback', 'legacy-apply']:
            ticket = os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
            require(ticket, 'Actual tested PROD wrapper ticket required')
            self.run(['/usr/bin/python3', str(GATE), 'authorize', '--ticket', ticket, '--command-json',
                      json.dumps(['/usr/bin/python3', str(Path(__file__).resolve()), *sys.argv[1:]])])

    def run(self, args, data=None, actor=False, cwd=None):
        environment = os.environ.copy()
        for name in ['APP_CONFIG_CACHE', 'APP_ROUTES_CACHE', 'APP_EVENTS_CACHE', 'APP_PACKAGES_CACHE',
                     'APP_SERVICES_CACHE', 'LARAVEL_STORAGE_PATH']:
            environment.pop(name, None)
        result = subprocess.run((['runuser', '-u', self.user, '--'] if actor else []) + args,
                                cwd=cwd or self.root, input=data, capture_output=True, env=environment)
        if result.returncode:
            with (self.evidence / 'errors-private.log').open('ab') as f:
                f.write(result.stdout + result.stderr + b'\n')
            raise RuntimeError('Admissions step failed: ' + Path(args[0]).name + '; private diagnostic retained')
        return result.stdout

    def sql(self, db, query):
        require(db in ['postgres', self.db] or re.fullmatch('clubunio_admissions_' + self.env + '_[a-f0-9]{8}', db), 'Database outside admissions scope')
        return self.run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt', '-v', 'ON_ERROR_STOP=1', '-d', db], query.encode()).decode().strip()

    def schema(self, db):
        query = """SELECT json_build_object(
          'columns',(SELECT json_agg(x) FROM (SELECT table_name,column_name,ordinal_position,data_type,is_nullable,column_default,is_identity,numeric_precision,numeric_scale,character_maximum_length,datetime_precision,collation_name,is_generated,generation_expression FROM information_schema.columns WHERE table_schema='clubunio' ORDER BY table_name,ordinal_position)x),
          'migrations',(SELECT json_agg(migration ORDER BY migration) FROM clubunio.migrations),
          'constraints',(SELECT json_agg(x) FROM (SELECT c.relname,t.conname,pg_get_constraintdef(t.oid),t.convalidated,t.condeferrable,t.condeferred FROM pg_constraint t JOIN pg_class c ON c.oid=t.conrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='clubunio' ORDER BY c.relname,t.conname)x),
          'indexes',(SELECT json_agg(x) FROM (SELECT tablename,indexname,indexdef FROM pg_indexes WHERE schemaname='clubunio' ORDER BY tablename,indexname)x),
          'triggers',(SELECT json_agg(x) FROM (SELECT c.relname,t.tgname,t.tgenabled,pg_get_triggerdef(t.oid) FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='clubunio' AND NOT t.tgisinternal ORDER BY c.relname,t.tgname)x),
          'functions',(SELECT json_agg(x) FROM (SELECT p.proname,pg_get_functiondef(p.oid) FROM pg_proc p JOIN pg_namespace n ON n.oid=p.pronamespace WHERE n.nspname='clubunio' AND p.prokind='f' ORDER BY p.proname,pg_get_function_identity_arguments(p.oid))x))"""
        return hashlib.sha256(self.sql(db, query).encode()).hexdigest()

    def protected(self):
        require(all(sha(self.root / n) == h for n, h in self.m['protected'].items()), 'Protected native configuration changed')

    def baseline(self):
        self.protected()
        require(all(sha(self.root / n) == h for n, h in self.m['before'].items()), 'Concurrent native source change')

    def absent(self, db):
        require(self.sql(db, "SELECT count(*) FROM clubunio.migrations WHERE migration IN ('" + "','".join(MIGRATIONS) + "')") == '0', 'Admissions migration already present; review partial/repeated release')
        require(self.sql(db, "SELECT count(*) FROM pg_tables WHERE schemaname='clubunio' AND tablename IN ('" + "','".join(TABLES) + "')") == '0', 'Admissions table already exists')

    def verify_db(self, db):
        require(self.sql(db, "SELECT count(*) FROM clubunio.migrations WHERE migration IN ('" + "','".join(MIGRATIONS) + "')") == '3', 'Three migration records required')
        require(self.sql(db, "SELECT count(*) FROM pg_tables WHERE schemaname='clubunio' AND tablename IN ('" + "','".join(TABLES) + "')") == '9', 'Nine admissions tables required')
        require(self.sql(db, "SELECT count(*) FROM pg_trigger WHERE tgname='admission_invoice_snapshot_immutable' AND tgrelid='clubunio.admission_invoice_snapshots'::regclass AND NOT tgisinternal AND tgenabled='O'") == '1', 'Immutable snapshot trigger absent')
        for table in TABLES:
            privileges = ['SELECT', 'INSERT'] if table == 'admission_invoice_snapshots' else ['SELECT', 'INSERT', 'UPDATE', 'DELETE']
            for privilege in privileges:
                require(self.sql(db, "SELECT has_table_privilege('" + self.role + "','clubunio." + table + "','" + privilege + "')") == 't', 'App-role table grant missing')
            require(self.sql(db, "SELECT has_sequence_privilege('" + self.role + "','clubunio." + table + "_id_seq','USAGE,SELECT')") == 't', 'App-role sequence grant missing')
        for privilege in ['UPDATE', 'DELETE', 'TRUNCATE', 'TRIGGER']:
            require(self.sql(db, "SELECT has_table_privilege('" + self.role + "','clubunio.admission_invoice_snapshots','" + privilege + "')") == 'f', 'Snapshot app role is overprivileged')

    def backup(self):
        private_key = KEY.lstat()
        require(stat.S_ISREG(private_key.st_mode) and private_key.st_uid == 0 and not private_key.st_mode & 0o077, 'Unsafe backup encryption key')
        dump = self.run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', self.db])
        cipher = self.evidence / 'database.dump.enc'
        self.run(['openssl', 'enc', '-aes-256-cbc', '-salt', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(KEY), '-out', str(cipher)], dump)
        restored = self.run(['openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(KEY), '-in', str(cipher)])
        require(hashlib.sha256(dump).digest() == hashlib.sha256(restored).digest(), 'Encrypted backup readback differs')
        return restored, cipher

    def clone(self, dump):
        name = 'clubunio_admissions_' + self.env + '_' + uuid.uuid4().hex[:8]
        require(self.sql('postgres', "SELECT count(*) FROM pg_database WHERE datname='" + name + "'") == '0', 'Copy DB already exists')
        self.run(['runuser', '-u', 'postgres', '--', 'createdb', '-T', 'template0', name])
        try:
            self.sql(name, 'REVOKE ALL ON DATABASE ' + name + ' FROM PUBLIC')
            self.run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--no-owner', '--no-privileges', '--exit-on-error', '-d', name], dump)
            self.absent(name)
            self.sql(name, self.ddl.replace(self.db, name))
            # QA has the native app role, but only this disposable copy gains these grants.
            self.sql(name, 'GRANT CONNECT ON DATABASE ' + name + ' TO ' + self.role + '; GRANT USAGE ON SCHEMA clubunio TO ' + self.role
                     + '; GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA clubunio TO ' + self.role
                     + '; GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA clubunio TO ' + self.role
                     + '; REVOKE ALL ON clubunio.admission_invoice_snapshots FROM ' + self.role
                     + '; GRANT SELECT,INSERT ON clubunio.admission_invoice_snapshots TO ' + self.role)
            self.verify_db(name)
            return name
        except BaseException:
            self.drop(name)
            raise

    def drop(self, name):
        require(re.fullmatch('clubunio_admissions_' + self.env + '_[a-f0-9]{8}', name), 'Refusing non-copy cleanup')
        self.run(['runuser', '-u', 'postgres', '--', 'dropdb', name])

    def prepare(self):
        self.baseline()
        self.absent(self.db)
        before = self.schema(self.db)
        dump, cipher = self.backup()
        clone = self.clone(dump)
        try:
            require(self.sql(clone, "SELECT count(*) FROM clubunio.migrations") == str(int(self.sql(self.db, 'SELECT count(*) FROM clubunio.migrations')) + 3), 'Restore/migration ledger count differs')
        finally:
            self.drop(clone)
        self.sql(self.db, self.ddl[:-len('COMMIT;\n')] + 'ROLLBACK;\n')
        require(self.schema(self.db) == before, 'Live DDL rollback changed schema')
        self.baseline()
        receipt = {'payload_sha256': self.pin, 'ddl_sha256': self.m['ddl_sha256'], 'schema_before_sha256': before,
                   'backup': str(cipher), 'cipher_sha256': sha(cipher), 'restore_verified': True,
                   'live_rollback_verified': True, 'prepared_utc': dt.datetime.now(dt.timezone.utc).isoformat()}
        write(self.evidence / 'verified.json', receipt)
        record(self.home / ('prepared-' + self.pin + '.json'), receipt)
        return receipt

    def prepared(self):
        receipt = json.loads(private(self.home / ('prepared-' + self.pin + '.json')).read_text())
        age = (dt.datetime.now(dt.timezone.utc) - dt.datetime.fromisoformat(receipt['prepared_utc'])).total_seconds()
        require(0 <= age <= 10800 and receipt['payload_sha256'] == self.pin and receipt['ddl_sha256'] == self.m['ddl_sha256']
                and receipt['restore_verified'] and receipt['live_rollback_verified'], 'Fresh matching restore/rollback proof required')
        require(sha(private(receipt['backup'])) == receipt['cipher_sha256'], 'Encrypted backup changed')
        require(self.schema(self.db) == receipt['schema_before_sha256'], 'Native schema changed since preparation')
        return receipt

    def db_apply(self):
        self.baseline()
        self.prepared()
        self.absent(self.db)
        proof = json.loads(private(self.home / ('rehearsed-' + self.pin + '.json')).read_text())
        require(proof['payload_sha256'] == self.pin and proof['business_qa_passed'] and proof['legacy_rehearsed'], 'Candidate business rehearsal required before DDL apply')
        self.sql(self.db, self.ddl)
        self.verify_db(self.db)
        receipt = {'payload_sha256': self.pin, 'applied': True, 'schema_after_sha256': self.schema(self.db)}
        write(self.home / ('db-applied-' + self.pin + '.json'), receipt)
        return receipt

    def acl(self, path):
        return self.run(['getfacl', '-cp', str(path)]).decode()

    def restore_metadata(self, path, metadata):
        os.chown(path, metadata['uid'], metadata['gid'])
        path.chmod(metadata['mode'])
        self.run(['setfacl', '--set-file=-', str(path)], metadata['acl'].encode())
        st = path.stat()
        require((st.st_uid, st.st_gid, stat.S_IMODE(st.st_mode)) == (metadata['uid'], metadata['gid'], metadata['mode'])
                and self.acl(path) == metadata['acl'], 'Named ACL or file metadata was not preserved')

    def new_acl(self, path, directory=False, public=False):
        path.chmod(0o750 if directory else 0o640)
        rules = 'u:' + self.user + (':r-x' if directory else ':r--') + ',g:users-rc:---'
        if public:
            rules += ',u:runcloud-www:' + ('r-x' if directory else 'r--')
        self.run(['setfacl', '-m', rules, str(path)])

    def caches(self, root):
        for command in ['route:cache', 'view:cache']:
            self.run([PHP, 'artisan', command], actor=True, cwd=root)

    def native_qa(self, root, clone=None):
        result = json.loads(self.run([PHP, 'tools/admission-native-qa.php', str(root), self.env] + ([clone] if clone else []), actor=True, cwd=root))
        require(result['failed'] is False and result['rollback'] is True and result['outbound'] == 0
                and len(result['checks']) >= 26, 'Native admissions business QA rejected')
        return result

    def candidate(self, clone, root):
        base = self.root / 'storage/framework/admissions-qa'
        require(base.resolve().is_relative_to(self.root / 'storage'), 'Candidate base escapes storage')
        base.mkdir(mode=0o750, exist_ok=True)
        self.new_acl(base, directory=True)
        root.mkdir(mode=0o750)
        self.new_acl(root, directory=True)
        for directory in ['app', 'bootstrap', 'config', 'database', 'lang', 'resources', 'routes']:
            shutil.copytree(self.root / directory, root / directory, symlinks=False,
                            ignore=lambda p, ns: [n for n in ns if n == 'cache' and Path(p).name == 'bootstrap'])
        for name in ['artisan', 'composer.json', 'composer.lock']:
            shutil.copy2(self.root / name, root / name)
        def link_or_copy(source, dest):
            try:
                if Path(source).is_symlink():
                    shutil.copy2(Path(source).resolve(), dest)
                else:
                    os.link(source, dest)
            except OSError:
                shutil.copy2(source, dest)
            return dest
        # Never symlink vendor: Composer's baseDir must resolve to this candidate.
        shutil.copytree(self.root / 'vendor', root / 'vendor', copy_function=link_or_copy)
        require(not any(p.is_symlink() for p in (root / 'vendor').rglob('*')), 'Candidate vendor must not contain symlinks')
        for name, data in self.files.items():
            dest = root / name
            dest.parent.mkdir(parents=True, exist_ok=True)
            if dest.exists():
                dest.unlink()
            dest.write_bytes(data)
            self.new_acl(dest, public=name.startswith('public/'))
        for name in ['bootstrap/cache', 'storage/framework/cache/data', 'storage/framework/sessions',
                     'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/app/public']:
            dest = root / name
            dest.mkdir(parents=True, exist_ok=True)
        for p in root.rglob('*'):
            if p.is_dir():
                self.run(['setfacl', '-m', 'u:' + self.user + ':r-x', str(p)])
        for name in ['bootstrap/cache', 'storage']:
            account = pwd.getpwnam(self.user)
            self.run(['chown', '-R', str(account.pw_uid) + ':' + str(account.pw_gid), str(root / name)])
        program = '''$c=require $argv[1]; $root=$argv[2]; $db=$argv[3];
        $c['database']['connections']['clubunio']['database']=$db;
        $c['database']['connections']['clubunio']['url']=null;
        $c['cache']['default']='array'; $c['session']['driver']='array';
        $c['view']['compiled']=$root.'/storage/framework/views';
        $c['logging']['channels']['single']['path']=$root.'/storage/logs/laravel.log';
        foreach(['local','private'] as $d) $c['filesystems']['disks'][$d]['root']=$root.'/storage/app/private';
        $c['filesystems']['disks']['public']['root']=$root.'/storage/app/public';
        file_put_contents($root.'/bootstrap/cache/config.php', '<?php return '.var_export($c,true).';');'''
        self.run([PHP, '-r', program, str(self.root / 'bootstrap/cache/config.php'), str(root), clone])
        config = root / 'bootstrap/cache/config.php'
        os.chown(config, 0, 0)
        self.new_acl(config)
        return root

    def rehearse(self):
        self.baseline()
        receipt = self.prepared()
        dump = self.run(['openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(KEY), '-in', receipt['backup']])
        clone = self.clone(dump)
        root = None
        try:
            root = self.root / 'storage/framework/admissions-qa' / uuid.uuid4().hex
            self.candidate(clone, root)
            self.caches(root)
            qa = self.native_qa(root, clone)
            # The parent CLI owns policy/backfill logic and its outer rollback contract.
            raw = self.run([PHP, CLI, str(root), self.env, 'rehearse', clone], actor=True, cwd=root)
            legacy = json.loads(raw)
            require(legacy.get('version') == 1 and legacy.get('target') == self.env
                    and legacy.get('rollback') is True and legacy.get('outbound') == 0
                    and sorted(t['tenant_id'] for t in legacy['tenants']) == self.m['tenant_ids']
                    and all(t['replay_writes'] == 0 and t['historical_business_data_unchanged'] is True for t in legacy['tenants']), 'Legacy rehearsal returned wrong scope or unsafe result')
            write(self.evidence / 'legacy-rehearsal.json', legacy)
            result = {'payload_sha256': self.pin, 'business_qa_passed': True, 'legacy_rehearsed': True,
                      'qa': qa, 'legacy_evidence': str(self.evidence / 'legacy-rehearsal.json'),
                      'copy_database': clone, 'candidate_root': str(root)}
            self.baseline()
        finally:
            cleanup = []
            if root is not None and root.exists():
                require(root.resolve().parent == (self.root / 'storage/framework/admissions-qa').resolve()
                        and re.fullmatch('[a-f0-9]{32}', root.name), 'Unsafe candidate cleanup target')
                try:
                    shutil.rmtree(root)
                except OSError:
                    cleanup.append(str(root))
            try:
                self.drop(clone)
            except BaseException:
                cleanup.append(clone)
            write(self.evidence / 'cleanup.json', {'pending': cleanup})
            require(not cleanup, 'Disposable rehearsal cleanup incomplete; private evidence retained')
        record(self.home / ('rehearsed-' + self.pin + '.json'), result)
        return result

    def source_apply(self):
        self.baseline()
        receipt = json.loads(private(self.home / ('db-applied-' + self.pin + '.json')).read_text())
        require(receipt['payload_sha256'] == self.pin and receipt['applied'], 'Owner DB phase not applied')
        self.verify_db(self.db)
        require(not (self.root / 'storage/framework/down').exists(), 'Another maintenance operation is active')
        before, metadata, installed, directories = self.evidence / 'before', {}, [], []
        temporaries = []
        for name, data in self.files.items():
            p = self.root / name
            if p.exists():
                st = p.stat()
                metadata[name] = {'uid': st.st_uid, 'gid': st.st_gid, 'mode': stat.S_IMODE(st.st_mode), 'acl': self.acl(p)}
                dest = before / name
                dest.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(p, dest)
            else:
                metadata[name] = None
            if name.endswith('.php'):
                lint = self.evidence / ('lint-' + str(len(metadata)) + '.php')
                lint.write_bytes(data)
                self.run([PHP, '-l', str(lint)])
        write(self.evidence / 'metadata.json', metadata)
        maintenance, safe_to_resume = False, False
        try:
            self.run([PHP, 'artisan', 'down', '--retry=10'], actor=True)
            maintenance = True
            for name, data in self.files.items():
                dest = self.root / name
                parents, parent = [], dest.parent
                while not parent.exists():
                    parents.append(parent)
                    parent = parent.parent
                for parent in reversed(parents):
                    parent.mkdir(mode=0o750)
                    directories.append(str(parent))
                    self.new_acl(parent, directory=True, public=name.startswith('public/'))
                temp = dest.with_name('.' + dest.name + '.admissions-next')
                require(not temp.exists() and not temp.is_symlink(), 'Concurrent temporary source exists')
                with temp.open('xb') as f:
                    f.write(data)
                temporaries.append(temp)
                if metadata[name] is not None:
                    self.restore_metadata(temp, metadata[name])
                else:
                    self.new_acl(temp, public=name.startswith('public/'))
                os.replace(temp, dest)
                installed.append(name)
                self.run(['runuser', '-u', self.user, '--', 'test', '-r', str(dest)])
            self.caches(self.root)
            qa = self.native_qa(self.root)
            self.protected()
            require(all(sha(self.root / n) == hashlib.sha256(b).hexdigest() for n, b in self.files.items()), 'Installed candidate hash differs')
            self.run(['systemctl', 'reload', 'php83rc-fpm'])
            write(self.evidence / 'installed.json', {'payload_sha256': self.pin, 'files': installed, 'new_directories': directories})
            write(self.home / ('source-installed-' + self.pin + '.json'), {'backup': str(self.evidence), 'payload_sha256': self.pin})
            safe_to_resume = True
            return {'files': len(installed), 'backup': str(self.evidence), 'qa': qa, 'protected_preserved': True, 'business_backfill_applied': False}
        except BaseException:
            for temp in temporaries:
                if temp.exists():
                    require(not temp.is_symlink() and temp.resolve().is_relative_to(self.root), 'Unsafe temporary source cleanup')
                    temp.unlink()
            self.rollback_sources(self.evidence, metadata, installed, directories)
            safe_to_resume = True
            raise
        finally:
            if maintenance and safe_to_resume:
                self.run([PHP, 'artisan', 'up'], actor=True)
            elif maintenance:
                write(self.evidence / 'maintenance-retained.json', {'reason': 'Source recovery incomplete; reviewed recovery required'})

    def rollback_sources(self, backup, metadata, installed, directories):
        for table in TABLES:
            require(self.sql(self.db, 'SELECT count(*) FROM clubunio.' + table) == '0', 'Admissions decisions/configuration now exist; retain a compatible reader and review recovery')
        for name in reversed(installed):
            dest = self.root / name
            require(sha(dest) == hashlib.sha256(self.files[name]).hexdigest(), 'Concurrent rollback source change')
            if metadata[name] is None:
                dest.unlink()
            else:
                require(sha(backup / 'before' / name) == self.m['before'][name], 'Source backup hash changed')
                shutil.copy2(backup / 'before' / name, dest)
                self.restore_metadata(dest, metadata[name])
        for directory in reversed(directories):
            p = Path(directory)
            require(p.resolve().is_relative_to(self.root), 'Rollback directory escapes root')
            p.rmdir()
        self.protected()
        self.caches(self.root)
        self.run(['systemctl', 'reload', 'php83rc-fpm'])
        write(self.evidence / 'rolled-back.json', {'sources_rolled_back': True, 'additive_schema_retained': True})

    def source_rollback(self):
        self.protected()
        receipt = json.loads(private(self.home / ('source-installed-' + self.pin + '.json')).read_text())
        backup = private(Path(receipt['backup']) / 'metadata.json').parent
        require(backup.parent == self.home and receipt['payload_sha256'] == self.pin, 'Wrong source rollback evidence')
        metadata = json.loads((backup / 'metadata.json').read_text())
        installed = json.loads(private(backup / 'installed.json').read_text())
        require(installed['payload_sha256'] == self.pin, 'Wrong installed source receipt')
        # Recovery intentionally retains additive schema and any subsequent business decisions.
        require(not (self.root / 'storage/framework/down').exists(), 'Another maintenance operation is active')
        self.run([PHP, 'artisan', 'down', '--retry=10'], actor=True)
        restored = False
        try:
            self.rollback_sources(backup, metadata, installed['files'], installed['new_directories'])
            restored = True
        finally:
            if restored:
                self.run([PHP, 'artisan', 'up'], actor=True)
            else:
                write(self.evidence / 'maintenance-retained.json', {'reason': 'Source recovery incomplete; reviewed recovery required'})
        return {'sources_rolled_back': True, 'additive_schema_retained': True}


    def legacy_apply(self):
        require(len(sys.argv) == 7, 'legacy-apply requires original rehearsal JSON and SHA256')
        expected = private(sys.argv[5])
        require(re.fullmatch('[a-f0-9]{64}', sys.argv[6]) and sha(expected) == sys.argv[6], 'Legacy expected baseline artifact changed')
        spec = json.loads(expected.read_text())
        require(spec['version'] == 1 and spec['target'] == self.env and spec.get('rollback') is True
                and spec.get('outbound') == 0 and sorted(t['tenant_id'] for t in spec['tenants']) == self.m['tenant_ids']
                and all(t['replay_writes'] == 0 and t['historical_business_data_unchanged'] is True for t in spec['tenants']), 'Original successful scoped legacy rehearsal required')
        self.protected()
        self.verify_db(self.db)
        require(all(sha(self.root / n) == hashlib.sha256(b).hexdigest() for n, b in self.files.items()), 'Installed sources differ from sealed candidate')
        result = json.loads(self.run([PHP, CLI, str(self.root), self.env, 'apply'], expected.read_bytes(), actor=True))
        require(result.get('applied') is True and result.get('outbound') == 0 and result.get('target') == self.env
                and sorted(t['tenant_id'] for t in result['tenants']) == self.m['tenant_ids']
                and all(t['replay_writes'] == 0 and t['historical_business_data_unchanged'] is True for t in result['tenants']), 'Legacy CLI did not confirm safe scoped application')
        write(self.evidence / 'legacy-applied.json', result)
        self.protected()
        return {'legacy_applied': True, 'tenant_ids': self.m['tenant_ids'], 'private_result': str(self.evidence / 'legacy-applied.json')}


def main():
    require(len(sys.argv) in [5, 7], 'Use ENV MODE PAYLOAD SHA256 [ORIGINAL_REHEARSAL_JSON SHA256]')
    env, mode, payload, pin = sys.argv[1:5]
    require(env in ['stage', 'prod'] and mode in ['prepare', 'rehearse', 'db-apply', 'source-apply', 'source-rollback', 'legacy-apply'], 'Unsupported admissions action')
    require(len(sys.argv) == (7 if mode == 'legacy-apply' else 5), 'Unexpected action arguments')
    os.umask(0o077)
    release = Release(env, mode, payload, pin)
    lock = Path('/root/clubunio-releases/.admissions-' + env + '.lock').open('a')
    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    result = getattr(release, mode.replace('-', '_'))()
    write(release.evidence / 'complete.json', result)
    print(json.dumps({'target': env, 'mode': mode, 'status': 'passed', 'private_evidence': str(release.evidence),
                      'payload_sha256': pin, 'live_backfill_applied': mode == 'legacy-apply'}))


if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print(json.dumps({'status': 'stopped', 'reason': str(error) if isinstance(error, RuntimeError) else type(error).__name__}), file=sys.stderr)
        raise SystemExit(1)
