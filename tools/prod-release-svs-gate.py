#!/usr/bin/env python3
"""Validate and deploy sealed ClubUnio releases using an isolated PROD copy."""
import argparse
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import re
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
STATE = 'native-release-state.json'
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
    require(path.is_absolute() and path.is_file() and not path.is_symlink(), 'Absolute private regular file required')
    require(path.resolve().is_relative_to(Path('/root/clubunio-releases')) or path.resolve().is_relative_to(ROOT), 'Private release path required')
    # Ancestors must also be root-owned and inaccessible to other users.
    for p in [path, *path.parents]:
        if p == Path('/root'):
            break
        s = p.lstat()
        require(s.st_uid == 0 and not stat.S_ISLNK(s.st_mode) and not s.st_mode & 0o022, 'Unsafe private release ownership')
    return path


def database(name, live=False):
    require((live and name in ['clubunio_prod', 'postgres']) or re.fullmatch(r'clubunio_svs_rehearsal_[a-f0-9]{8}', name), 'Database outside release gate scope')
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
    # pg_dump flattens the two AND terms produced by BETWEEN. Keep the
    # original baseline spelling only for this exact pure ERP predicate.
    bounds = '(cardinality(modules) >= 1) AND (cardinality(modules) <= 11)'
    modules = ('office', 'bookkeeper', 'admin', 'sales', 'purchase', 'stock',
               'projects', 'manufacturing', 'quality', 'assets', 'erp_admin')
    literals = ', '.join(f"'{module}'::text" for module in modules)
    restored = f'CHECK (({bounds} AND (array_ndims(modules) = 1) AND (modules <@ ARRAY[{literals}])))'
    if definition == restored:
        return restored.replace(bounds, f'({bounds})')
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
    """Read the former schema pin during the one-time transition."""
    return {'columns_sha256': digest(shape['columns']), 'migrations': shape['migrations']}


def compatible(before, after):
    old = {(c['table_name'], c['column_name']): c for c in before['columns']}
    new = {(c['table_name'], c['column_name']): c for c in after['columns']}
    require(all(new.get(k) == v for k, v in old.items()), 'Existing column change requires separate migration review')
    require(set(before['migrations']) <= set(after['migrations']), 'Migration history was removed')


def baseline():
    return json.loads(private(ROOT / STATE).read_text())


def load_plan(path, inspect=False):
    path = private(path)
    p = json.loads(path.read_text())
    require(p['version'] == 2 and re.fullmatch('[a-f0-9]{32}', p['release_id']) and re.fullmatch('[a-f0-9]{40}', p['source_commit']), 'Invalid release identity')
    require(p['gate_sha256'] == sha(Path(__file__)), 'Release gate differs from reviewed tool')
    require(p['target'] == 'clubunio_prod', 'ClubUnio PROD plan required')
    require(not {'snapshot_dir', 'direction', 'importer_overrides'} & p.keys(),
            'Rebuild the legacy release plan for ClubUnio PROD')
    for file, expected in p['artifacts'].items():
        require(re.fullmatch('[a-f0-9]{64}', expected) and sha(private(file)) == expected, 'Release artifact changed')
    require(bool(p['migration_sql']) == bool(p['migration_live_sql']), 'Both copy and live DDL are required')
    if p['migration_sql']:
        require(p['migration_sql'] in p['artifacts'], 'DDL must be a sealed artifact')
        text = private(p['migration_sql']).read_text()
        require(TOKEN in text and 'current_database()' in text and not re.search(r'clubunio_prod|\\connect|dblink|postgres_fdw|COPY\s+.*PROGRAM', text, re.I), 'DDL must explicitly target only the rehearsal placeholder')
        require(p.get('migration_live_sql') in p['artifacts'], 'Exact live DDL must also be sealed')
        live_ddl = private(p['migration_live_sql']).read_text()
        require(live_ddl.replace('clubunio_prod', TOKEN) == text, 'Copy DDL differs from the planned live DDL')
    runtime = baseline()['runtime']
    require(set(p['expected_runtime']) == set(runtime) and all(re.fullmatch('[a-f0-9]{64}', x) for x in p['expected_runtime'].values()), 'Exact protected runtime manifest required')
    expected_changes = p.get('expected_data_changes', [])
    require(isinstance(expected_changes, list) and all(isinstance(t, str) and re.fullmatch('[a-z_][a-z_0-9]*', t) for t in expected_changes)
            and len(set(expected_changes)) == len(expected_changes), 'Expected data changes must list unique table names')
    require(p['migration_sql'] or not expected_changes, 'Expected data changes require sealed migration SQL')
    if not inspect:
        require(re.fullmatch('[a-f0-9]{64}', p.get('expected_schema_sha256', '')), 'Reviewed prospective schema hash required; inspect and review first')
    for command in p['commands']:
        require(len(command) >= 2 and command[0] in ['/usr/bin/python3', PHP, '/bin/bash'] and all(isinstance(x, str) and '\x00' not in x for x in command), 'Argument-array release command required')
        require(command[1] in p['artifacts'], 'Each release command must be a sealed private artifact')
    return p


def quote_ident(name):
    return '"' + name.replace('"', '""') + '"'


def native_snapshot(db, shape, home):
    """Fingerprint every pre-existing row projected onto the original columns."""
    database(db)
    available = {row["tablename"] for row in rows(db, "select tablename from pg_tables where schemaname='clubunio'", home)}
    tables = {}
    for column in shape['columns']:
        if column['table_name'] in available and column['table_name'] != 'migrations':
            tables.setdefault(column['table_name'], []).append(quote_ident(column['column_name']))
    if not tables:
        return {}
    report = " UNION ALL ".join(
        "select " + "'" + table.replace("'", "''") + "'" + " as name, count(*) as count, "
        "encode(sha256(convert_to(coalesce(string_agg(row_hash,'' order by row_hash),''),'UTF8')),'hex') as hash "
        "from (select encode(sha256(convert_to(to_jsonb(t)::text,'UTF8')),'hex') row_hash from (select "
        + ','.join(columns) + ' from clubunio.' + quote_ident(table) + ') t) hashed'
        for table, columns in tables.items()
    )
    return {row['name']: [row['count'], row['hash']] for row in rows(db, report, home)}


def rehearse(p, home, inspect=False):
    before = schema('clubunio_prod', home)
    require(digest(before) == baseline()['schema_sha256'], 'Live schema differs from its approved baseline')
    write(home / 'schema-before.json', before)
    target = 'clubunio_svs_rehearsal_' + uuid.uuid4().hex[:8]
    created = False
    try:
        with (home / 'prod-before.dump').open('xb') as f:
            dump = subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--no-owner', '--lock-wait-timeout=10s', 'clubunio_prod'], stdout=f, stderr=subprocess.PIPE)
            require(dump.returncode == 0, 'PROD backup failed')
        database(target)
        run(['runuser', '-u', 'postgres', '--', 'createdb', '-O', 'userunio', target], home)
        created = True
        sql(target, 'REVOKE ALL ON DATABASE ' + target + ' FROM PUBLIC', home)
        with (home / 'prod-before.dump').open('rb') as f:
            restore = subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--exit-on-error', '--role=userunio', '--no-owner', '--no-privileges', '-d', target], stdin=f, capture_output=True)
            require(restore.returncode == 0, 'PROD copy restore failed')
        restored = schema(target, home)
        write(home / 'schema-restored.json', restored)
        require(restored == before, 'Restored schema differs from captured PROD')
        native = native_snapshot(target, restored, home)
        if p['migration_sql']:
            text = private(p['migration_sql']).read_text().replace(TOKEN, target)
            run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-q', '-v', 'ON_ERROR_STOP=1', '-d', target], home, text.encode())
        after = schema(target, home)
        write(home / 'schema-candidate.json', after)
        compatible(before, after)
        after_native = native_snapshot(target, restored, home)
        changed = sorted(table for table, fingerprint in native.items() if after_native.get(table) != fingerprint)
        if not inspect:
            require(digest(after) == p['expected_schema_sha256'], 'Unreviewed prospective schema change')
            require(changed == sorted(p.get('expected_data_changes', [])),
                    'Data changes differ from reviewed tables: ' + ', '.join(changed))
        return {'status': 'inspection_only' if inspect else 'passed', 'schema_sha256': digest(after),
                'backup_sha256': sha(home / 'prod-before.dump'), 'native_checks': len(native),
                'changed_tables': changed, 'live_writes': False, 'source': 'clubunio_prod'}
    finally:
        pending = []
        if created:
            result = subprocess.run(['runuser', '-u', 'postgres', '--', 'dropdb', target], capture_output=True)
            if result.returncode:
                pending.append(target)
        write(home / 'cleanup.json', {'pending': pending})
        require(not pending, 'Release rehearsal database cleanup failed')


def activate(p, home, original):
    require(baseline() == original, 'Approved ClubUnio baseline changed during release')
    require(digest(schema('clubunio_prod', home)) == p['expected_schema_sha256'], 'Deployed schema differs from tested release')
    require(all(sha(APP / k) == h for k, h in p['expected_runtime'].items()), 'Deployed runtime differs from reviewed release')
    require(all(sha(private(k)) == h for k, h in p['artifacts'].items()), 'Release artifacts changed during deployment')
    write(home / 'native-release-state.before.json', original)
    write(ROOT / STATE, {'schema_sha256': p['expected_schema_sha256'], 'runtime': p['expected_runtime'],
                         'source_commit': p['source_commit'], 'release_proof': str(home / 'proof.json')})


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
    p = load_plan(args.plan, inspect=args.mode == 'inspect')
    home = ROOT / 'release-checks' / p['release_id'] / (args.mode + '-' + uuid.uuid4().hex)
    home.mkdir(mode=0o700, parents=True)
    plan_sha = sha(Path(args.plan))
    original = baseline()
    current_runtime = {k: sha(APP / k) for k in original['runtime']}
    if args.mode == 'apply':
        require(current_runtime == original['runtime'], 'Runtime differs from the approved baseline')
    proof = rehearse(p, home, inspect=args.mode == 'inspect')
    require(sha(Path(args.plan)) == plan_sha and sha(Path(__file__)) == p['gate_sha256'], 'Release plan or gate changed during copy checks')
    require(current_runtime == {k: sha(APP / k) for k in current_runtime}, 'Concurrent runtime change during copy checks')
    require(schema('clubunio_prod', home) == json.loads((home / 'schema-before.json').read_text()), 'Concurrent live schema change during copy checks')
    proof.update(plan_sha256=plan_sha, release_id=p['release_id'], source_commit=p['source_commit'], completed_utc=dt.datetime.now(dt.timezone.utc).isoformat())
    proof['gate_sha256'] = sha(Path(__file__))
    proof['runtime_baseline_mismatches'] = [k for k, h in original['runtime'].items() if current_runtime[k] != h]
    require(baseline() == original, 'Concurrent ClubUnio baseline change')
    write(home / 'proof.json', proof)
    if args.mode == 'apply':
        require(p['commands'], 'A release must declare its deployment commands')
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
            write(home / 'activated.json', {'status': 'activated', 'proof_sha256': sha(home / 'proof.json'), 'baseline_sha256': sha(ROOT / STATE)})
        except BaseException:
            write(home / 'failed.json', {'status': 'release_failed'})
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
