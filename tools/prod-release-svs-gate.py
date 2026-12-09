#!/usr/bin/env python3
"""Root-only release gate. Never relax the scheduled importer's schema guard.

inspect: restore PROD and apply proposed DDL only on that copy; emit schema for review.
check: require the reviewed schema hash, rehearse delta/repeat and local preservation.
apply: check, execute sealed release commands, verify deployed schema/runtime, pin contract.
"""
import argparse
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import time
import uuid

ROOT = Path('/root/clubunio-svs-production')
APP = Path('/home/runcloud/webapps/ClubUnioProd')
PHP = '/RunCloud/Packages/php83rc/bin/php'
CONTRACT = 'deploy/svs-target-schema-v2.json'
TOKEN = '__CLUBUNIO_REHEARSAL_DATABASE__'
IMPORTER_REVIEW_PATHS = {'app/ClubUnio/Services/SvsDeltaImporter.php', 'tools/test-svs-schema-extension.php'}
COLUMN_SQL = """select table_name,ordinal_position::integer as ordinal_position,column_name,data_type,is_nullable,column_default,is_identity,numeric_precision::integer as numeric_precision,numeric_scale::integer as numeric_scale,character_maximum_length::integer as character_maximum_length,datetime_precision::integer as datetime_precision,collation_name from information_schema.columns where table_schema='clubunio' order by table_name,ordinal_position"""


def require(ok, reason):
    if not ok:
        raise RuntimeError(reason)


def compact(value):
    return json.dumps(value, separators=(',', ':'), ensure_ascii=False)


def digest(value):
    return hashlib.sha256(compact(value).encode()).hexdigest()


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def write(path, value):
    temp = path.with_name(path.name + '.tmp')
    with temp.open('x', encoding='utf-8') as f:
        f.write(json.dumps(value, indent=2, ensure_ascii=False) + '\n')
        f.flush()
        os.fsync(f.fileno())
    temp.chmod(0o600)
    temp.replace(path)


def private(path):
    path = Path(path)
    require(path.is_absolute() and not path.is_symlink(), 'Absolute private regular file required')
    require(path.resolve().is_relative_to(Path('/root/clubunio-releases')) or path.resolve().is_relative_to(ROOT), 'Private release path required')
    # Ancestors must also be root-owned and inaccessible to other users.
    for p in [path, *path.parents]:
        if p == Path('/root'):
            break
        s = p.lstat()
        require(s.st_uid == 0 and not stat.S_ISLNK(s.st_mode) and not s.st_mode & 0o022, 'Unsafe private release ownership')
    return path


def database(name, live=False):
    require((live and name in ['clubunio_prod', 'postgres']) or re.fullmatch(r'clubunio_(?:svs_rehearsal|stage_svs_candidate)_[a-f0-9]{8}', name), 'Database outside release gate scope')
    return name


def run(args, home, data=None, env=None):
    result = subprocess.run(args, input=data, capture_output=True, env=env)
    if result.returncode:
        with (home / 'errors-private.log').open('ab') as log:
            log.write(result.stdout + result.stderr + b'\n')
        raise RuntimeError('Release check failed: ' + Path(args[0]).name + '; private diagnostic retained')
    return result.stdout


def sql(db, query, home):
    database(db, live=True)
    return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt', '-v', 'ON_ERROR_STOP=1', '-d', db], home, query.encode()).decode().strip()


def rows(db, query, home):
    return json.loads(sql(db, 'SET search_path TO public; select coalesce(json_agg(x),\'[]\') from (' + query + ') x', home))


def canonical_constraint(definition):
    # PostgreSQL redistributes varchar-array -> text-array casts when pg_dump
    # is parsed on restore. Normalize only literal varchar arrays, preserving
    # every literal and varchar length; never strip arbitrary casts/checks.
    def array_cast(match):
        body = match[1]
        items = re.findall(r"'(?:[^']|'')*'::character varying(?:\(\d+\))?", body)
        if not items or ', '.join(items) != body:
            return match[0]
        return 'ARRAY[' + ', '.join('(' + item + ')::text' for item in items) + ']'
    return re.sub(r'\(ARRAY\[(.*?)\]\)::text\[\]', array_cast, definition)


def schema(db, home):
    shape = {
        'columns': rows(db, COLUMN_SQL, home),
        'migrations': [x['migration'] for x in rows(db, 'select migration from clubunio.migrations order by migration', home)],
        'constraints': rows(db, "select t.relname tab,c.conname,c.convalidated,c.condeferrable,c.condeferred,pg_get_constraintdef(c.oid) definition from pg_constraint c join pg_class t on c.conrelid=t.oid join pg_namespace n on t.relnamespace=n.oid where n.nspname='clubunio' order by t.relname,c.conname", home),
        'indexes': rows(db, "select tablename,indexname,indexdef from pg_indexes where schemaname='clubunio' order by tablename,indexname", home),
        'triggers': rows(db, "select c.relname tab,t.tgname,t.tgenabled,pg_get_triggerdef(t.oid) definition from pg_trigger t join pg_class c on c.oid=t.tgrelid join pg_namespace n on n.oid=c.relnamespace where not t.tgisinternal and n.nspname='clubunio' order by c.relname,t.tgname", home),
        'functions': rows(db, "select p.proname,pg_get_function_identity_arguments(p.oid) args,pg_get_functiondef(p.oid) definition,p.prosecdef from pg_proc p join pg_namespace n on n.oid=p.pronamespace where n.nspname='clubunio' and p.prokind='f' order by p.proname,pg_get_function_identity_arguments(p.oid)", home),
    }
    for rule in shape['constraints']:
        rule['definition'] = canonical_constraint(rule['definition'])
    return shape


def contract(shape):
    return {'columns_sha256': digest(shape['columns']), 'migrations': shape['migrations']}


def compatible(before, after):
    old = {(c['table_name'], c['column_name']): c for c in before['columns']}
    new = {(c['table_name'], c['column_name']): c for c in after['columns']}
    require(all(new.get(k) == v for k, v in old.items()), 'Existing column change requires a separate importer review')
    require(set(before['migrations']) <= set(after['migrations']), 'Migration history was removed')


def freshness(snapshot):
    manifest = json.loads((snapshot / 'manifest.json').read_text())
    age = time.time() - dt.datetime.fromisoformat(manifest['completed_utc']).timestamp()
    require(manifest['source'] == 'db_acdf8d_mysvs' and manifest['status'] == 'complete' and 0 <= age <= 10800, 'Fresh exact source snapshot required')
    return sha(snapshot / 'manifest.json')


def load_plan(path, inspect=False):
    path = private(path)
    p = json.loads(path.read_text())
    require(p['version'] == 1 and re.fullmatch('[a-f0-9]{32}', p['release_id']) and re.fullmatch('[a-f0-9]{40}', p['source_commit']), 'Invalid release identity')
    require(p['gate_sha256'] == sha(Path(__file__)), 'Release gate differs from reviewed tool')
    require(p['target'] == 'clubunio_prod' and p['direction'] == 'phpmaker_prod_to_clubunio_prod', 'One-way PROD plan required')
    snapshot = private(p['snapshot_dir'] + '/manifest.json').parent
    require(re.fullmatch(r'/root/clubunio-svs-production/runs/[a-f0-9]{32}/source', snapshot.as_posix()), 'Runner-owned snapshot required')
    freshness(snapshot)
    for file, expected in p['artifacts'].items():
        require(re.fullmatch('[a-f0-9]{64}', expected) and sha(private(file)) == expected, 'Release artifact changed')
    overrides = p.get('importer_overrides', {})
    require(isinstance(overrides, dict) and set(overrides) <= IMPORTER_REVIEW_PATHS, 'Importer override requires separate allowed-path review')
    release = json.loads((ROOT / 'release-files.json').read_text()) if overrides else {}
    for relative, candidate in overrides.items():
        require(relative in release and candidate in p['artifacts'], 'Importer override must replace a sealed existing release file')
        require(sha(ROOT / 'code' / relative) == release[relative], 'Importer starting file differs from approved release')
    if p['migration_sql']:
        require(p['migration_sql'] in p['artifacts'], 'DDL must be a sealed artifact')
        text = private(p['migration_sql']).read_text()
        require(TOKEN in text and 'current_database()' in text and not re.search(r'clubunio_prod|\\connect|dblink|postgres_fdw|COPY\s+.*PROGRAM', text, re.I), 'DDL must explicitly target only the rehearsal placeholder')
        require(p.get('migration_live_sql') in p['artifacts'], 'Exact live DDL must also be sealed')
        live_ddl = private(p['migration_live_sql']).read_text()
        require(live_ddl.replace('clubunio_prod', TOKEN) == text, 'Copy DDL differs from the planned live DDL')
    runtime = json.loads((ROOT / 'runtime-files.json').read_text())
    require(set(p['expected_runtime']) == set(runtime) and all(re.fullmatch('[a-f0-9]{64}', x) for x in p['expected_runtime'].values()), 'Exact full importer runtime manifest required')
    if not inspect:
        require(re.fullmatch('[a-f0-9]{64}', p.get('expected_schema_sha256', '')), 'Reviewed prospective schema hash required; inspect and review first')
    for command in p['commands']:
        require(len(command) >= 2 and command[0] in ['/usr/bin/python3', PHP, '/bin/bash'] and all(isinstance(x, str) and '\x00' not in x for x in command), 'Argument-array release command required')
        require(command[1] in p['artifacts'], 'Each release command must be a sealed private artifact')
    return p, snapshot


def native_snapshot(db, mapping, home):
    """Hash existing native rows/extra fields, excluding source-owned mapped columns."""
    columns = rows(db, COLUMN_SQL, home)
    tables = sorted({c['table_name'] for c in columns})
    result = {}
    for table in tables:
        if table == 'migrations':
            continue
        require(re.fullmatch('[a-z_]+', table), 'Unsupported native table name')
        if table == 'tenant_audit_actors':
            result[table] = {compact([x['tenant_id'], x['account_id']]): digest(x) for x in rows(db, 'select * from clubunio.tenant_audit_actors order by tenant_id,account_id', home)}
        elif table not in mapping:
            result[table] = sql(db, 'select md5(coalesce(string_agg(to_jsonb(t)::text,\'\' order by to_jsonb(t)::text),\'\')) from clubunio."' + table + '" t', home)
        else:
            extra = sorted({c['column_name'] for c in columns if c['table_name'] == table} - {c['name'] for c in mapping[table]['columns']})
            if extra or table == 'accounts':
                keys = mapping[table]['pk']
                fields = ','.join('"' + x + '"' for x in sorted(set(extra + keys)))
                data = rows(db, 'select ' + fields + ' from clubunio."' + table + '"', home)
                result[table] = {compact([x[k] for k in keys]): digest(x) for x in data}
    return result


def preserved(before, after, allowed_audit_appends=None):
    for table, old in before.items():
        new = after.get(table)
        if table == 'tenant_audit_actors':
            require(set(new or {}) - set(old) == set(allowed_audit_appends or []), 'Unexpected native audit attribution')
        if isinstance(old, dict):
            require(isinstance(new, dict) and all(new.get(k) == v for k, v in old.items()), 'Local fields changed: ' + table)
        else:
            require(new == old, 'Native data changed: ' + table)


def baseline(home, verify_runtime=False):
    release = json.loads((ROOT / 'release-files.json').read_text())
    require(all(sha(ROOT / 'code' / k) == v for k, v in release.items()), 'Frozen importer changed')
    enabled = json.loads((ROOT / 'live-enabled.json').read_text())
    require(enabled['release_sha256'] == sha(ROOT / 'release-files.json'), 'Importer release not active')
    if verify_runtime:
        runtime = json.loads((ROOT / 'runtime-files.json').read_text())
        require(all(sha(APP / k) == h for k, h in runtime.items()), 'Runtime already differs from approved importer release; separate review required')
    return {'release': sha(ROOT / 'release-files.json'), 'enabled': sha(ROOT / 'live-enabled.json'), 'runtime': sha(ROOT / 'runtime-files.json'), 'ledger': sql('clubunio_prod', 'select coalesce(max(id),0) from migration_control.svs_runs', home)}


def rehearse(p, snapshot, home, inspect=False):
    before = schema('clubunio_prod', home)
    require(contract(before) == json.loads((ROOT / 'code' / CONTRACT).read_text()), 'Live schema is already outside its approved contract; separate review required')
    write(home / 'schema-before.json', before)
    target = 'clubunio_svs_rehearsal_' + uuid.uuid4().hex[:8]
    source = 'clubunio_stage_svs_candidate_' + uuid.uuid4().hex[:8]
    created = []
    try:
        # Exclusive new files, root-private, no shell and no source/provider actions.
        with (home / 'prod-before.dump').open('xb') as f:
            dump = subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--no-owner', '--lock-wait-timeout=10s', 'clubunio_prod'], stdout=f, stderr=subprocess.PIPE)
            require(dump.returncode == 0, 'PROD backup failed')
        for db in [target, source]:
            database(db)
            run(['runuser', '-u', 'postgres', '--', 'createdb', '-O', 'userunio', db], home)
            created.append(db)
            sql(db, 'REVOKE ALL ON DATABASE ' + db + ' FROM PUBLIC', home)
        with (home / 'prod-before.dump').open('rb') as f:
            restore = subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--exit-on-error', '--role=userunio', '--no-owner', '--no-privileges', '-d', target], stdin=f, capture_output=True)
            require(restore.returncode == 0, 'PROD copy restore failed')
        restored = schema(target, home)
        write(home / 'schema-restored.json', restored)
        require(restored == before, 'Restored schema differs from captured PROD')
        if p['migration_sql']:
            text = private(p['migration_sql']).read_text().replace(TOKEN, target)
            run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-q', '-v', 'ON_ERROR_STOP=1', '-d', target], home, text.encode())
        after = schema(target, home)
        write(home / 'schema-candidate.json', after)
        compatible(before, after)
        if inspect:
            return {'status': 'inspection_only', 'schema_sha256': digest(after), 'migrations': len(after['migrations'])}
        require(digest(after) == p['expected_schema_sha256'], 'Unreviewed prospective schema change')
        lab = home / 'code'
        shutil.copytree(ROOT / 'code', lab, symlinks=True)
        for relative, candidate in p.get('importer_overrides', {}).items():
            shutil.copy2(private(candidate), lab / relative)
        write(lab / CONTRACT, contract(after))
        env = os.environ.copy()
        env.pop('CLUBUNIO_SVS_PRODUCTION_PERMIT', None)
        env['CLUBUNIO_SVS_SNAPSHOT_DIR'] = str(snapshot)
        snapshot_sha = freshness(snapshot)
        def php(name, args, label):
            result = run([PHP, str(lab / 'tools' / name), *args], home, env=env)
            (home / (label + '.json')).write_bytes(result)
            return json.loads(result)
        php('build-svs-import-candidate.php', [source, str(snapshot), snapshot_sha], 'build')
        mapping = json.loads((lab / 'deploy/svs-import-mapping-v2.json').read_text())
        native = native_snapshot(target, mapping, home)
        write(home / 'native-before.json', native)
        first = php('run-svs-delta-import.php', ['--apply', source, target, snapshot_sha], 'merge')
        repeat = php('run-svs-delta-import.php', ['--apply', source, target, snapshot_sha], 'repeat')
        require(first['conflicts'] == 0 and repeat['conflicts'] == repeat['inserted'] == repeat['updated'] == 0, 'Delta copy did not converge')
        after_native = native_snapshot(target, mapping, home)
        added = set(after_native.get('tenant_audit_actors', {})) - set(native.get('tenant_audit_actors', {}))
        safe = set()
        if added:
            for row in rows(target, """select a.tenant_id,a.account_id from clubunio.tenant_audit_actors a
                join clubunio.accounts u on u.id=a.account_id
                join clubunio.tenant_accounts m on m.tenant_id=a.tenant_id and m.account_id=a.account_id
                where a.origin='membership' and a.first_support_session is null
                and not u.active and not u.api_only and u.password='' and not m.portal_enabled
                and exists(select 1 from migration_control.svs_state s where s.entity='accounts' and s.target_pk=jsonb_build_object('id',u.id))
                and exists(select 1 from migration_control.svs_state s where s.entity='tenant_accounts' and s.target_pk=jsonb_build_object('tenant_id',m.tenant_id,'account_id',m.account_id))""", home):
                key = compact([row['tenant_id'], row['account_id']])
                if key in added and compact([row['account_id']]) not in native.get('accounts', {}):
                    safe.add(key)
        require(len(safe) == first.get('audit_actor_insertions', 0), 'Unverified imported audit actor count')
        preserved(native, after_native, safe)
        php('test-svs-schema-extension.php', [source, target], 'integration')
        denied = subprocess.run([PHP, str(lab / 'tools/run-svs-delta-import.php'), '--apply', source, 'clubunio_prod', snapshot_sha], env=env, capture_output=True)
        require(denied.returncode != 0 and b'live PROD is forbidden' in denied.stderr, 'Unpermitted live import was not rejected')
        require(schema(target, home) == after, 'Rehearsal changed target schema')
        write(home / 'target-contract.json', contract(after))
        return {'status': 'passed', 'schema_sha256': digest(after), 'snapshot_sha256': snapshot_sha, 'backup_sha256': sha(home / 'prod-before.dump'), 'merge': {k: first[k] for k in ['inserted', 'updated', 'missing_review', 'conflicts']}, 'mapping_version': first['mapping_version'], 'repeat_writes': 0, 'native_checks': len(native), 'live_writes': False}
    finally:
        # Only exact database names that this invocation successfully created.
        pending = []
        for db in reversed(created):
            result = subprocess.run(['runuser', '-u', 'postgres', '--', 'dropdb', db], capture_output=True)
            if result.returncode:
                pending.append(db)
        write(home / 'cleanup.json', {'pending': pending})


def activate(p, home, original):
    require(baseline(home) == original, 'Importer or ledger changed during release')
    require(digest(schema('clubunio_prod', home)) == p['expected_schema_sha256'], 'Deployed schema differs from tested release')
    require(all(sha(APP / k) == h for k, h in p['expected_runtime'].items()), 'Deployed runtime differs from reviewed release')
    # Recheck every sealed artifact before enabling the new contract.
    require(all(sha(private(k)) == h for k, h in p['artifacts'].items()), 'Release artifacts changed during deployment')
    for name in ['release-files.json', 'runtime-files.json', 'live-enabled.json']:
        shutil.copy2(ROOT / name, home / (name + '.before'))
    shutil.copy2(ROOT / 'code' / CONTRACT, home / 'target-contract.before.json')
    (ROOT / 'live-enabled.json').unlink()
    for relative, candidate in p.get('importer_overrides', {}).items():
        destination = ROOT / 'code' / relative
        backup = home / 'importer-before' / relative
        backup.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(destination, backup)
        temporary = destination.with_name(destination.name + '.release-next')
        require(not temporary.exists() and not destination.is_symlink(), 'Unsafe importer destination')
        shutil.copy2(destination, temporary)
        temporary.write_bytes(private(candidate).read_bytes())
        require(sha(temporary) == p['artifacts'][candidate], 'Importer candidate differs from copy-tested artifact')
        temporary.replace(destination)
    write(ROOT / 'code' / CONTRACT, json.loads((home / 'target-contract.json').read_text()))
    release = json.loads((ROOT / 'release-files.json').read_text())
    for relative, candidate in p.get('importer_overrides', {}).items():
        require(sha(ROOT / 'code' / relative) == p['artifacts'][candidate], 'Installed importer differs from copy-tested artifact')
        release[relative] = p['artifacts'][candidate]
    release[CONTRACT] = sha(ROOT / 'code' / CONTRACT)
    write(ROOT / 'release-files.json', release)
    write(ROOT / 'runtime-files.json', p['expected_runtime'])
    enabled = json.loads((home / 'live-enabled.json.before').read_text())
    enabled.update(release_sha256=sha(ROOT / 'release-files.json'), review_commit=p['source_commit'], release_proof=str(home / 'proof.json'))
    write(ROOT / 'live-enabled.json', enabled)


def authorize(ticket, command):
    t = json.loads(private(ticket).read_text())
    require(t['phase'] == 'deploy' and time.time() < t['expires_at'], 'Release ticket expired or not deployable')
    require(command in t['commands'] and len(command) >= 2, 'Command not in tested release')
    require(sha(private(command[1])) == t['artifacts'][command[1]], 'Deployment script changed')
    parent = os.getppid()
    status_text = Path('/proc/' + str(parent) + '/status').read_text()
    grandparent = int(re.search(r'^PPid:\s+(\d+)', status_text, re.M)[1])
    require(grandparent == t['wrapper_pid'], 'Command was not started by the tested release wrapper')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mode', choices=['inspect', 'check', 'apply', 'authorize'])
    parser.add_argument('--plan')
    parser.add_argument('--ticket')
    parser.add_argument('--command-json')
    args = parser.parse_args()
    require(os.geteuid() == 0, 'Root-only release gate')
    os.umask(0o077)
    if args.mode == 'authorize':
        authorize(args.ticket, json.loads(args.command_json))
        return
    import fcntl
    lock = (ROOT / 'cycle.lock').open('a')
    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    p, snapshot = load_plan(args.plan, inspect=args.mode == 'inspect')
    home = ROOT / 'release-checks' / p['release_id'] / (args.mode + '-' + uuid.uuid4().hex)
    home.mkdir(mode=0o700, parents=True)
    plan_sha = sha(Path(args.plan))
    # Copy-only diagnostics remain usable when an older deployment is already
    # outside its pins. Such diagnostics never enable a contract. Applying a new
    # release still requires an approved, exact starting runtime.
    original = baseline(home, verify_runtime=args.mode == 'apply')
    current_runtime = {k: sha(APP / k) for k in json.loads((ROOT / 'runtime-files.json').read_text())}
    proof = rehearse(p, snapshot, home, inspect=args.mode == 'inspect')
    require(sha(Path(args.plan)) == plan_sha and sha(Path(__file__)) == p['gate_sha256'], 'Release plan or gate changed during copy checks')
    require(current_runtime == {k: sha(APP / k) for k in current_runtime}, 'Concurrent runtime change during copy checks')
    require(schema('clubunio_prod', home) == json.loads((home / 'schema-before.json').read_text()), 'Concurrent live schema change during copy checks')
    proof.update(plan_sha256=plan_sha, release_id=p['release_id'], source_commit=p['source_commit'], completed_utc=dt.datetime.now(dt.timezone.utc).isoformat())
    proof['gate_sha256'] = sha(Path(__file__))
    proof['runtime_baseline_mismatches'] = [k for k, h in json.loads((ROOT / 'runtime-files.json').read_text()).items() if current_runtime[k] != h]
    require(baseline(home) == original, 'Concurrent importer state change')
    write(home / 'proof.json', proof)
    if args.mode == 'apply':
        require(p['commands'], 'A release must declare its deployment commands')
        freshness(snapshot)
        ticket = home / 'ticket.json'
        write(ticket, {'phase': 'deploy', 'wrapper_pid': os.getpid(), 'expires_at': time.time() + 3600, 'commands': p['commands'], 'artifacts': p['artifacts'], 'proof_sha256': sha(home / 'proof.json')})
        try:
            env = os.environ.copy()
            env['CLUBUNIO_SVS_RELEASE_TICKET'] = str(ticket)
            env.pop('CLUBUNIO_SVS_PRODUCTION_PERMIT', None)
            for command in p['commands']:
                require(all(sha(private(k)) == h for k, h in p['artifacts'].items()), 'Release artifact changed before deployment')
                run(command, home, env=env)
            require(sha(Path(args.plan)) == plan_sha, 'Release plan changed during deployment')
            activate(p, home, original)
            write(home / 'activated.json', {'status': 'activated', 'proof_sha256': sha(home / 'proof.json'), 'contract_sha256': sha(ROOT / 'code' / CONTRACT)})
        except BaseException:
            # A failed/partial deployment must never leave the old importer enabled.
            if (ROOT / 'live-enabled.json').exists():
                shutil.copy2(ROOT / 'live-enabled.json', home / 'live-enabled.failed.json')
                (ROOT / 'live-enabled.json').unlink()
            write(home / 'failed.json', {'status': 'release_failed_import_disabled'})
            raise
        finally:
            ticket.unlink(missing_ok=True)
    print(json.dumps({'status': proof['status'] if args.mode != 'apply' else 'activated', 'private_proof': str(home / 'proof.json'), 'schema_sha256': proof['schema_sha256']}))


if __name__ == '__main__':
    try:
        main()
    except Exception as e:
        print(json.dumps({'status': 'stopped', 'reason': str(e) if isinstance(e, RuntimeError) else type(e).__name__}), file=sys.stderr)
        sys.exit(1)
