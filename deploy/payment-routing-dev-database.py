"""DEV-only additive DDL from Laravel's PostgreSQL grammar; encrypted restore rehearsal."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import sys

HOME = Path('/root/clubunio-releases/payment-routing-dev-20261207')
KEY = Path('/root/clubunio-backups/master.key')
DATABASE = 'clubunio_dev'
RESTORE = 'payment_routing_restore_20261207'
TABLES = ['integration_payment_policies', 'integration_payment_attempt_routes']
MIGRATION = '2026_12_07_020000_payment_routing'
SECOND_MIGRATION = '2026_12_07_020010_payment_attempt_routes'


def run(args, data=None):
    result = subprocess.run(args, input=data, capture_output=True)
    if result.returncode:
        with (HOME / 'private-errors.log').open('ab') as log:
            log.write(result.stdout + result.stderr + b'\n')
        raise RuntimeError('DEV database command failed: ' + Path(args[0]).name)
    return result.stdout


def sql(database, statement):
    return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-At', '-v', 'ON_ERROR_STOP=1', '-d', database], statement.encode()).decode().strip()


def ddl(database):
    raw = (HOME / 'ddl.sql').read_text(encoding='utf-8')
    assert len(raw) < 30000 and 'create table "clubunio"."integration_payment_policies"' in raw
    assert raw.count('create table ') == 2
    assert not any(word in raw.lower() for word in ['drop ', 'delete ', 'truncate ', 'update ', 'clubora'])
    return "BEGIN;\nSET LOCAL lock_timeout='10s';\nSET LOCAL statement_timeout='60s';\n" + (
        "DO $$ BEGIN IF current_database()<>'" + database + "' THEN RAISE EXCEPTION 'WRONG_DATABASE'; END IF; END $$;\n"
    ) + raw + '\n' + '\n'.join(
        'ALTER TABLE clubunio.' + table + ' OWNER TO userunio;\n'
        'REVOKE ALL ON clubunio.' + table + ' FROM PUBLIC;\n' +
        ('GRANT SELECT,INSERT,UPDATE ON clubunio.' if table == 'integration_payment_policies' else 'GRANT SELECT,INSERT ON clubunio.') + table + ' TO clubunio_dev_app;\n'
        'GRANT USAGE,SELECT ON SEQUENCE clubunio.' + table + '_id_seq TO clubunio_dev_app;'
        for table in TABLES
    ) + '\nLOCK TABLE clubunio.migrations IN SHARE ROW EXCLUSIVE MODE;\n' + (
        "INSERT INTO clubunio.migrations(migration,batch) SELECT '" + MIGRATION + "',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\n" +
        "INSERT INTO clubunio.migrations(migration,batch) SELECT '" + SECOND_MIGRATION + "',MAX(batch) FROM clubunio.migrations;\nCOMMIT;\n"
    )


def absent(database):
    for table in TABLES:
        assert sql(database, "SELECT to_regclass('clubunio." + table + "') IS NULL") == 't'
    assert sql(database, "SELECT count(*) FROM clubunio.migrations WHERE migration IN ('" + MIGRATION + "','" + SECOND_MIGRATION + "')") == '0'
    assert sql(database, "SELECT count(*) FROM pg_constraint WHERE connamespace='clubunio'::regnamespace AND conname IN ('payment_connection_tenant_unique','payment_attempt_scope_unique')") == '0'


def verify(database):
    for table in TABLES:
        assert sql(database, 'SELECT count(*) FROM clubunio.' + table) == '0'
        for privilege in (['SELECT', 'INSERT', 'UPDATE'] if table == 'integration_payment_policies' else ['SELECT', 'INSERT']):
            assert sql(database, "SELECT has_table_privilege('clubunio_dev_app','clubunio." + table + "','" + privilege + "')") == 't'
    assert sql(database, "SELECT count(*) FROM clubunio.migrations WHERE migration IN ('" + MIGRATION + "','" + SECOND_MIGRATION + "')") == '2'
    assert sql(database, "SELECT has_table_privilege('clubunio_dev_app','clubunio.integration_payment_attempts','UPDATE')") == 'f'
    assert sql(database, "SELECT has_table_privilege('clubunio_dev_app','clubunio.integration_payment_attempt_routes','UPDATE')") == 'f'
    assert sql(database, "SELECT count(*) FROM pg_constraint WHERE connamespace='clubunio'::regnamespace AND conname IN ('payment_policy_connection_scope_fk','payment_route_attempt_scope_fk','payment_route_connection_scope_fk') AND contype='f'") == '3'


def main():
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    assert len(sys.argv) == 2 and sys.argv[1] in ['prepare', 'apply']
    os.umask(0o077)
    HOME.mkdir(parents=True, exist_ok=True, mode=0o700)
    assert not HOME.is_symlink()
    statement = ddl(DATABASE)
    digest = hashlib.sha256(statement.encode()).hexdigest()
    if sys.argv[1] == 'apply':
        proof = json.loads((HOME / 'backup-verified.json').read_text())
        assert proof['restore_verified'] and proof['rollback_verified'] and proof['ddl_sha256'] == digest
        assert not (HOME / 'ddl-applied.json').exists()
        absent(DATABASE)
        sql(DATABASE, statement)
        verify(DATABASE)
        result = {'database': DATABASE, 'migration': MIGRATION, 'tables': TABLES, 'ddl_sha256': digest, 'backup_verified': True}
        (HOME / 'ddl-applied.json').write_text(json.dumps(result, indent=2))
        print(json.dumps(result))
        return
    absent(DATABASE)
    assert KEY.is_file() and not KEY.is_symlink()
    assert not (HOME / 'backup-verified.json').exists()
    cipher = HOME / 'database.dump.enc'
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
        run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--no-owner', '--no-privileges', '--exit-on-error', '-d', RESTORE], decoded)
        count = int(sql(RESTORE, "SELECT count(*) FROM information_schema.tables WHERE table_schema='clubunio'"))
        assert count > 100
        absent(RESTORE)
        sql(RESTORE, ddl(RESTORE))
        verify(RESTORE)
        assert int(sql(RESTORE, "SELECT count(*) FROM information_schema.tables WHERE table_schema='clubunio'")) == count + 2
    finally:
        assert RESTORE == 'payment_routing_restore_20261207'
        run(['runuser', '-u', 'postgres', '--', 'dropdb', RESTORE])
    sql(DATABASE, statement.rsplit('COMMIT;', 1)[0] + 'ROLLBACK;')
    absent(DATABASE)
    result = {'database': DATABASE, 'restore_verified': True, 'rollback_verified': True,
              'restored_tables': count, 'ddl_sha256': digest, 'cipher_sha256': hashlib.sha256(cipher.read_bytes()).hexdigest()}
    (HOME / 'backup-verified.json').write_text(json.dumps(result, indent=2))
    print(json.dumps(result))


if __name__ == '__main__':
    main()
