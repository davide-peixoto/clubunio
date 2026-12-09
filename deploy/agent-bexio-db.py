"""One additive DEV/Stage-only ledger migration, schema backup, transactional rehearsal and minimal grants."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import time


def main():
    env, path, pin = sys.argv[1:]
    assert os.geteuid() == 0 and env in ['dev', 'stage']
    raw = Path(path).read_bytes()
    assert hashlib.sha256(raw).hexdigest() == pin
    sql = raw.decode()
    database = 'clubunio_' + env
    assert "current_database()<>'" + database + "'" in sql
    assert sql.count('CREATE TABLE ') == 1 and 'CREATE TABLE clubunio.assistant_bexio_transfers' in sql
    assert 'REVOKE DELETE,TRUNCATE ON clubunio.assistant_bexio_transfers FROM clubunio_' + env + '_app;' in sql
    assert 'DROP ' not in sql.upper() and sql.rstrip().endswith('COMMIT;')
    os.umask(0o077)
    home = Path('/root/clubunio-releases/agent-bexio-db-' + env + '-' + str(time.time_ns()))
    home.mkdir(mode=0o700)

    def run(args, data=None):
        r = subprocess.run(args, input=data, capture_output=True)
        if r.returncode:
            (home / 'private-error.log').write_bytes(r.stdout + r.stderr)
            raise RuntimeError('Ledger migration failed; private diagnostics retained')
        return r.stdout

    def query(text):
        return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt', '-v', 'ON_ERROR_STOP=1', '-d', database], text.encode()).decode().strip()

    assert query('SELECT current_database()') == database
    assert query("SELECT to_regclass('clubunio.assistant_bexio_transfers') IS NULL") == 't'
    schema = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--schema-only', '--schema=clubunio', '--lock-wait-timeout=10s', database])
    key = '/root/clubunio-backups/master.key'
    assert Path(key).is_file()
    cipher = home / 'schema-before.dump.enc'
    run(['openssl', 'enc', '-aes-256-cbc', '-salt', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + key, '-out', str(cipher)], schema)
    decoded = run(['openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + key, '-in', str(cipher)])
    assert hashlib.sha256(decoded).digest() == hashlib.sha256(schema).digest()
    run(['pg_restore', '--file=/dev/null'], decoded)
    query(sql.rstrip()[:-len('COMMIT;')] + 'ROLLBACK;')
    assert query("SELECT to_regclass('clubunio.assistant_bexio_transfers') IS NULL") == 't'
    query(sql)
    assert query('SELECT count(*) FROM clubunio.assistant_bexio_transfers') == '0'
    result = dict(target=env, applied=True, schema_backup=str(cipher), backup_decode_verified=True,
                  ddl_rollback_verified=True, ddl_sha256=pin, new_ledger_rows=0, existing_business_data_changed=False)
    (home / 'complete.json').write_text(json.dumps(result, indent=2))
    print(json.dumps(result))


if __name__ == '__main__': main()
