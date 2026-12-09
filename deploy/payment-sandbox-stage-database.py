"""Stage additive database promotion with pinned DEV, E2E, full-suite and restore gates."""
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import sys

HOME = Path('/root/clubunio-releases/payment-sandbox-stage-20261207')
KEY = Path('/root/clubunio-backups/master.key')
DATABASE = 'clubunio_stage'
ROLE = 'clubunio_stage_app'
RESTORE = 'payment_sandbox_stage_restore_20261207'
MIGRATIONS = ['2026_12_06_010000_integration_platform', '2026_12_06_010010_integration_payment_attempts',
              '2026_12_07_010000_payment_event_foundation', '2026_12_07_020000_payment_routing',
              '2026_12_07_020010_payment_attempt_routes', '2026_12_07_030000_sandbox_checkouts']
TABLES = ['integration_connections', 'integration_payment_attempts', 'integration_payment_accounts',
          'integration_payment_transactions', 'integration_payment_events', 'integration_payment_policies',
          'integration_payment_attempt_routes', 'integration_sandbox_checkouts']
IMMUTABLE = ['integration_payment_attempts', 'integration_payment_attempt_routes']


def run(args, data=None):
    result = subprocess.run(args, input=data, capture_output=True)
    if result.returncode:
        with (HOME / 'private-errors.log').open('ab') as log:
            log.write(result.stderr + b'\n')
        raise RuntimeError('Stage preparation command failed: ' + Path(args[0]).name)
    return result.stdout


def sql(database, statement):
    assert database in [DATABASE, RESTORE, 'postgres']
    return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-At', '-v', 'ON_ERROR_STOP=1', '-d', database], statement.encode()).decode().strip()


def acl(database):
    # Names/owners/ACLs only; no application data or credentials.
    return sql(database, "SELECT COALESCE(json_agg(x ORDER BY name)::text,'[]') FROM (SELECT n.nspname||'.'||c.relname AS name, pg_get_userbyid(c.relowner) AS owner,c.relacl::text AS acl FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='clubunio' AND c.relkind IN ('r','S','v')) x")


def absent(database):
    for table in TABLES:
        assert sql(database, "SELECT to_regclass('clubunio." + table + "') IS NULL") == 't', 'Stage framework already partially present'
    names = ','.join("'" + n + "'" for n in MIGRATIONS)
    assert sql(database, 'SELECT count(*) FROM clubunio.migrations WHERE migration IN (' + names + ')') == '0'


def ddl(database, owner, commit=True):
    assert database in [DATABASE, RESTORE] and re.fullmatch('[a-z_][a-z0-9_]*', owner)
    payload = json.loads((HOME / 'ddl.json').read_text(encoding='utf-8-sig'))
    assert payload['migrations'] == MIGRATIONS and len(payload['sql']) == 44
    statements = []
    for original in payload['sql']:
        statement = original.replace('clubora', 'clubunio').strip()
        assert len(statement) < 10000 and re.match(r'\A(?:create table|alter table|create(?: unique)? index) ', statement)
        assert not re.search(r'\b(?:drop|delete|truncate|update|insert|grant|revoke|execute|do|copy)\b', statement, re.I)
        assert not re.search(r'\b(?:public|clubora|clubunio_dev|clubunio_prod)\b', statement)
        statements.append(statement)
    created = re.findall(r'create table "clubunio"\."([a-z_]+)"', '\n'.join(statements))
    assert created == TABLES
    grants = []
    for table in TABLES:
        privileges = 'SELECT,INSERT' if table in IMMUTABLE else 'SELECT,INSERT,UPDATE'
        grants += ['ALTER TABLE clubunio.' + table + ' OWNER TO ' + owner + ';',
                   'REVOKE ALL ON clubunio.' + table + ' FROM PUBLIC;',
                   'REVOKE ALL ON clubunio.' + table + ' FROM ' + ROLE + ';',
                   'GRANT ' + privileges + ' ON clubunio.' + table + ' TO ' + ROLE + ';',
                   'GRANT USAGE,SELECT ON SEQUENCE clubunio.' + table + '_id_seq TO ' + ROLE + ';']
    marks = ["INSERT INTO clubunio.migrations(migration,batch) SELECT '" + n + "',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;" for n in MIGRATIONS]
    return "BEGIN;\nSET LOCAL lock_timeout='10s';\nSET LOCAL statement_timeout='90s';\nDO $$ BEGIN IF current_database()<>'" + database + "' THEN RAISE EXCEPTION 'WRONG_STAGE_DATABASE'; END IF; END $$;\n" + '\n'.join(statements + grants) + '\nLOCK TABLE clubunio.migrations IN SHARE ROW EXCLUSIVE MODE;\n' + '\n'.join(marks) + ('\nCOMMIT;\n' if commit else '\nROLLBACK;\n')


def verify(database):
    for table in TABLES:
        assert sql(database, 'SELECT count(*) FROM clubunio.' + table) == '0'
        for privilege in ['SELECT', 'INSERT', 'UPDATE', 'DELETE']:
            allowed = privilege in (['SELECT', 'INSERT'] if table in IMMUTABLE else ['SELECT', 'INSERT', 'UPDATE'])
            assert sql(database, "SELECT has_table_privilege('" + ROLE + "','clubunio." + table + "','" + privilege + "')") == ('t' if allowed else 'f'), 'Stage privilege mismatch: ' + table + '/' + privilege
    names = ','.join("'" + n + "'" for n in MIGRATIONS)
    assert sql(database, 'SELECT count(*) FROM clubunio.migrations WHERE migration IN (' + names + ')') == str(len(MIGRATIONS))
    for name in ['sandbox_transaction_scope_fk', 'payment_policy_connection_scope_fk', 'payment_route_attempt_scope_fk']:
        assert sql(database, "SELECT count(*) FROM pg_constraint WHERE connamespace='clubunio'::regnamespace AND conname='" + name + "' AND contype='f'") == '1'


def promotion_gates():
    gates = json.loads((HOME / 'promotion-gates.json').read_text())
    assert gates['target'] == 'stage' and gates['root'] == '/home/runcloud/webapps/ClubUnioStage' and gates['version'] == 1
    expected_artifacts = {'manifest.json', 'stage-snapshot.json', 'ddl.json', 'payment-sandbox-stage.tar.gz', 'install.py', 'database.py', 'worker.py'}
    expected_receipts = {'dev-installed.json', 'provider-e2e.json', 'full-suite.json', 'backup-verified.json'}
    assert set(gates['artifacts']) == expected_artifacts and set(gates['receipts']) == expected_receipts
    for name, digest in {**gates['artifacts'], **gates['receipts']}.items():
        path = HOME / name
        assert path.is_file() and not path.is_symlink() and hashlib.sha256(path.read_bytes()).hexdigest() == digest, 'Pinned promotion artifact changed: ' + name
    manifest = json.loads((HOME / 'manifest.json').read_text())
    assert manifest['target'] == 'stage' and manifest['installable'] and manifest['blocked'] == [] and manifest['root'] == gates['root']
    assert not manifest['requires_stage_asset_build'], 'Reviewed Stage asset build required before installation'
    dev = json.loads((HOME / 'dev-installed.json').read_text())
    assert dev['ok'] is True and dev['target'] == 'dev' and dev['qa']['ok'] and dev['qa']['rollback'] and dev['qa']['count'] >= 40
    e2e = json.loads((HOME / 'provider-e2e.json').read_text())
    assert e2e['ok'] is True and e2e['target'] == 'dev' and e2e['mode'] == 'sandbox'
    for provider in ['stripe', 'sumup', 'saferpay']:
        assert all(e2e['providers'][provider][case] is True for case in ['success', 'decline', 'webhook', 'return_page_http_and_hint']), 'DEV provider acceptance incomplete: ' + provider
    assert e2e['native_app_scheme_verified'] is True and e2e['mobile_tests_passed'] is True
    suite = json.loads((HOME / 'full-suite.json').read_text())
    assert suite['ok'] is True and suite['isolated'] is True and re.fullmatch('[a-f0-9]{40}', suite['commit'])
    assert suite['command'] == 'python tools/pre-push-checks.py'
    assert suite['source_manifest_sha256'] == manifest['source_manifest_sha256'], 'Full suite is not pinned to proposed Stage sources'
    backup = json.loads((HOME / 'backup-verified.json').read_text())
    assert backup['database'] == DATABASE and backup['restore_verified'] and backup['rollback_verified'] and backup['preserved_existing_acl']
    assert backup['ddl_json_sha256'] == gates['artifacts']['ddl.json']
    return manifest, backup


def main():
    assert len(sys.argv) == 2 and sys.argv[1] in ['prepare', 'apply']
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    os.umask(0o077)
    HOME.mkdir(parents=True, exist_ok=True, mode=0o700)
    assert not HOME.is_symlink()
    if sys.argv[1] == 'apply':
        manifest, proof = promotion_gates()
        assert not (HOME / 'ddl-applied.json').exists()
        absent(DATABASE)
        owner = sql(DATABASE, "SELECT pg_get_userbyid(nspowner) FROM pg_namespace WHERE nspname='clubunio'")
        statement = ddl(DATABASE, owner)
        assert hashlib.sha256(statement.encode()).hexdigest() == proof['ddl_sha256']
        before_acl = json.loads(acl(DATABASE))
        sql(DATABASE, statement)
        verify(DATABASE)
        after_acl = {r['name']: r for r in json.loads(acl(DATABASE))}
        assert all(after_acl.get(r['name']) == r for r in before_acl)
        receipt = {'ok': True, 'database': DATABASE, 'backup_verified': True, 'ddl_sha256': proof['ddl_sha256'], 'preserved_existing_acl': True, 'migrations': MIGRATIONS}
        (HOME / 'ddl-applied.json').write_text(json.dumps(receipt, indent=2))
        print(json.dumps(receipt))
        return
    assert not (HOME / 'backup-verified.json').exists()
    assert KEY.is_file() and not KEY.is_symlink()
    assert sql(DATABASE, 'SELECT current_database()') == DATABASE
    absent(DATABASE)
    baseline_acl = acl(DATABASE)
    owner = sql(DATABASE, "SELECT pg_get_userbyid(nspowner) FROM pg_namespace WHERE nspname='clubunio'")
    statement = ddl(DATABASE, owner)
    (HOME / 'proposed-ddl.sql').write_text(statement)
    cipher = HOME / 'stage-database.dump.enc'
    assert not cipher.exists()
    dump = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', DATABASE])
    run(['openssl', 'enc', '-aes-256-cbc', '-salt', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(KEY), '-out', str(cipher)], dump)
    decoded = run(['openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(KEY), '-in', str(cipher)])
    assert hashlib.sha256(dump).digest() == hashlib.sha256(decoded).digest()
    run(['pg_restore', '--file=/dev/null'], decoded)
    assert sql('postgres', "SELECT count(*) FROM pg_database WHERE datname='" + RESTORE + "'") == '0'
    run(['runuser', '-u', 'postgres', '--', 'createdb', '-T', 'template0', RESTORE])
    try:
        sql('postgres', 'REVOKE ALL ON DATABASE ' + RESTORE + ' FROM PUBLIC')
        # Preserve original ownership and ACLs during restore, unlike --no-owner/--no-privileges.
        run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--exit-on-error', '-d', RESTORE], decoded)
        assert acl(RESTORE) == baseline_acl, 'Restored Stage ACLs differ'
        absent(RESTORE)
        sql(RESTORE, ddl(RESTORE, owner))
        verify(RESTORE)
        restored_acl = {r['name']: r for r in json.loads(acl(RESTORE))}
        assert all(restored_acl.get(r['name']) == r for r in json.loads(baseline_acl)), 'Existing Stage ownership or ACL changed'
    finally:
        assert RESTORE == 'payment_sandbox_stage_restore_20261207'
        run(['runuser', '-u', 'postgres', '--', 'dropdb', RESTORE])
    # Real Stage receives only transactional DDL ending in ROLLBACK, never COMMIT.
    sql(DATABASE, ddl(DATABASE, owner, commit=False))
    absent(DATABASE)
    assert acl(DATABASE) == baseline_acl
    proof = {'prepared_only': True, 'ddl_json_sha256': hashlib.sha256((HOME / 'ddl.json').read_bytes()).hexdigest(), 'database': DATABASE, 'restore_verified': True, 'rollback_verified': True,
             'preserved_existing_acl': True, 'migrations': MIGRATIONS, 'tables': TABLES,
             'ddl_sha256': hashlib.sha256(statement.encode()).hexdigest(),
             'cipher_sha256': hashlib.sha256(cipher.read_bytes()).hexdigest()}
    (HOME / 'backup-verified.json').write_text(json.dumps(proof, indent=2))
    print(json.dumps(proof))


if __name__ == '__main__':
    main()
