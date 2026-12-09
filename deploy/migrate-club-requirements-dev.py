"""Owner-only additive DEV migration after an encrypted, verified database backup."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import sys


def run(args, data=None):
    result = subprocess.run(args, input=data, capture_output=True, timeout=300)
    if result.returncode:
        raise RuntimeError(Path(args[0]).name+': '+result.stderr.decode(errors='replace')[-1500:])
    return result.stdout


def pg(sql):
    return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt',
                '-v', 'ON_ERROR_STOP=1', '-d', 'clubunio_dev'], sql.encode()).strip()


def main():
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    assert len(sys.argv) == 3
    os.umask(0o077)
    artifact = Path(sys.argv[1]).resolve(strict=True)
    assert artifact.is_file() and str(artifact).startswith('/root/')
    assert artifact.stat().st_uid == 0 and not artifact.stat().st_mode & 0o077
    sql = artifact.read_bytes()
    assert hashlib.sha256(sql).hexdigest() == sys.argv[2]
    assert sql.startswith(b'BEGIN;\n') and sql.endswith(b'COMMIT;\n')
    assert b"current_database()<>'clubunio_dev'" in sql and b"current_user<>'postgres'" in sql
    assert sql.count(b'INSERT INTO clubunio.migrations(migration,batch)') == 6
    assert b'GRANT ALL' not in sql and b'clubora.' not in sql
    assert pg("SELECT current_database()||':'||current_user") == b'clubunio_dev:postgres'
    assert pg("SELECT count(*) FROM clubunio.migrations WHERE migration LIKE '2026_11_30_0200%'") == b'0'
    home = Path('/root/clubunio-releases/club-requirements-db-20261130')
    assert not home.exists()
    home.mkdir(parents=True, mode=0o700)
    key = Path('/root/clubunio-backups/master.key')
    assert key.is_file() and not key.is_symlink() and not key.stat().st_mode & 0o077
    dump = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', '-d', 'clubunio_dev'])
    cipher = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:'+str(key)]
    encrypted = run(cipher+['-salt'], dump)
    (home/'database.dump.enc').write_bytes(encrypted)
    restored = run(cipher+['-d'], encrypted)
    assert hashlib.sha256(dump).digest() == hashlib.sha256(restored).digest()
    assert b'TOC Entries' in run(['pg_restore', '--list'], restored)
    (home/'migration.sql').write_bytes(sql)
    (home/'backup-verified.json').write_text(json.dumps({'database': 'clubunio_dev', 'verified': True,
        'backup_sha256': hashlib.sha256(encrypted).hexdigest(), 'ddl_sha256': sys.argv[2]}, indent=2))
    # DDL has exact target/owner guards, short locks, ledger and append-only checks in one transaction.
    pg(sql.decode())
    assert pg("SELECT count(*) FROM clubunio.migrations WHERE migration LIKE '2026_11_30_0200%'") == b'6'
    assert pg('SELECT count(*) FROM clubunio.automatic_team_planning_settings') == b'0'
    evidence = {'database': 'clubunio_dev', 'backup_verified': True, 'migration_applied': True,
                'migrations': 6, 'existing_teams_enabled': 0, 'ddl_sha256': sys.argv[2],
                'source_files_changed': False, 'messages_sent': False}
    (home/'complete.json').write_text(json.dumps(evidence, indent=2)+'\n')
    print(json.dumps(evidence))


if __name__ == '__main__':
    main()
