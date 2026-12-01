"""Exact DEV/Stage owner migration, encrypted backup, real restore and rollback rehearsal."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import sys

def main():
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    assert len(sys.argv) == 3 and sys.argv[1] in ['dev', 'stage'] and sys.argv[2] in ['prepare', 'apply']
    target, mode = sys.argv[1:]
    database = 'clubunio_' + target
    root = Path('/root/clubunio-releases/material-inventory-' + target + '-20261201')
    key = Path('/root/clubunio-backups/master.key')
    restore = 'clubunio_material_inventory_' + target + '_20261201_test'
    os.umask(0o077)
    root.mkdir(parents=True, exist_ok=True, mode=0o700)
    def run(args, data=None):
        result = subprocess.run(args, input=data, capture_output=True)
        if result.returncode:
            with (root / 'private-errors.log').open('ab') as log:
                log.write(result.stdout + result.stderr + b'\n')
            raise RuntimeError('Private material migration command failed: ' + Path(args[0]).name)
        return result.stdout
    def sql(db, text):
        return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-At', '-v', 'ON_ERROR_STOP=1', '-d', db], text.encode()).decode().strip()
    assert key.is_file() and not key.is_symlink()
    assert sql(database, 'SELECT current_database()') == database
    ddl = (root / 'migration.sql').read_text()
    digest = hashlib.sha256(ddl.encode()).hexdigest()
    assert "current_database()<>'" + database + "'" in ddl and ddl.rstrip().endswith('COMMIT;')
    assert '2026_12_01_070010_material_inventory' in ddl
    if mode == 'apply':
        proof = json.loads((root / 'backup-verified.json').read_text())
        assert proof['database'] == database and proof['ddl_sha256'] == digest
        assert proof['restore_verified'] and proof['live_rollback_verified'] and not (root / 'applied.json').exists()
        sql(database, ddl)
        (root / 'applied.json').write_text(json.dumps({'database': database, 'ddl_sha256': digest, 'migration_applied': True}, indent=2))
        print(json.dumps({'database': database, 'migration_applied': True}))
        return
    assert not (root / 'backup-verified.json').exists()
    cipher = root / 'database.dump.enc'
    assert not cipher.exists()
    dump = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', database])
    run(['openssl', 'enc', '-aes-256-cbc', '-salt', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(key), '-out', str(cipher)], dump)
    decoded = run(['openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(key), '-in', str(cipher)])
    assert hashlib.sha256(dump).digest() == hashlib.sha256(decoded).digest()
    run(['pg_restore', '--file=/dev/null'], decoded)
    assert sql('postgres', "SELECT count(*) FROM pg_database WHERE datname='" + restore + "'") == '0'
    run(['runuser', '-u', 'postgres', '--', 'createdb', '-T', 'template0', restore])
    try:
        sql('postgres', 'REVOKE ALL ON DATABASE ' + restore + ' FROM PUBLIC')
        run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--no-owner', '--no-privileges', '--exit-on-error', '-d', restore], decoded)
        sql(restore, ddl.replace("current_database()<>'" + database + "'", "current_database()<>'" + restore + "'"))
        assert sql(restore, "SELECT count(*) FROM clubunio.migrations WHERE migration='2026_12_01_070010_material_inventory'") == '1'
    finally:
        assert restore in ['clubunio_material_inventory_dev_20261201_test', 'clubunio_material_inventory_stage_20261201_test']
        run(['runuser', '-u', 'postgres', '--', 'dropdb', restore])
    sql(database, ddl.rstrip()[:-len('COMMIT;')] + 'ROLLBACK;\n')
    assert sql(database, "SELECT count(*) FROM clubunio.migrations WHERE migration='2026_12_01_070010_material_inventory'") == '0'
    proof = {'database': database, 'ddl_sha256': digest, 'cipher_sha256': hashlib.sha256(cipher.read_bytes()).hexdigest(), 'restore_verified': True, 'live_rollback_verified': True}
    (root / 'backup-verified.json').write_text(json.dumps(proof, indent=2))
    print(json.dumps(proof))

if __name__ == '__main__':
    main()
