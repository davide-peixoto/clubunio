"""Backup ONLY: root VPS, full encrypted DEV dump, no DDL/data repair/restore.

Default preflight: --helpers /root/deploy-club-requirements.py --helpers-sha256 <pin>
Create backup with same inputs plus --apply --preflight /root/.../preflight.json
 --preflight-sha256 <pin>. --backup is an alias for --apply; neither mutates a DB.
Evidence: /root/clubunio-releases/billing-remediation-db-20261130 (no reuse).
Existing master.key only. Plaintext dump only in memory, encrypted bytes on disk.
Verifies decrypt hash, archive TOC and full offline pg_restore --file=/dev/null.
Never uses --dbname with pg_restore. No workers, application bootstrap, SSH/Git,
Stage/PROD, schema change or automatic cleanup. Retains failed evidence.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import stat
import subprocess
import tempfile
import types

HOME = Path('/root/clubunio-releases/billing-remediation-db-20261130')
KEY = Path('/root/clubunio-backups/master.key')


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def root_file(path, pin=None):
    require(path.is_absolute() and path.is_relative_to(Path('/root')) and path == path.resolve(strict=True)
            and not any(p.is_symlink() for p in [path,*path.parents]), 'Canonical private /root file required')
    s = path.stat()
    require(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1 and not s.st_mode & 0o077, 'Root-private regular file required')
    if pin is not None:
        require(re.fullmatch('[0-9a-f]{64}', pin) and digest(path.read_bytes()) == pin, 'Artifact pin mismatch')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--helpers', type=Path, required=True)
    parser.add_argument('--helpers-sha256', required=True)
    parser.add_argument('--apply','--backup', dest='apply', action='store_true')
    parser.add_argument('--preflight', type=Path)
    parser.add_argument('--preflight-sha256')
    args = parser.parse_args()
    require(os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com', 'Root on exact VPS only')
    os.umask(0o077)
    root_file(args.helpers, args.helpers_sha256)
    source = args.helpers.read_bytes()
    require(digest(source) == args.helpers_sha256, 'Helper changed during read')
    h = types.ModuleType('sealed_remediation_backup_helpers')
    h.__file__ = str(args.helpers)
    exec(compile(source, str(args.helpers), 'exec'), h.__dict__)
    require(len(h.MIGRATIONS) == 6 and h.MIGRATIONS[-1] == '2026_11_30_020060_automatic_team_planning', 'Unexpected sealed ledger contract')
    migrations = [*h.MIGRATIONS, '2026_11_30_020070_representative_billing']
    root_file(KEY)
    h.no_links(HOME)
    if not args.apply:
        require(args.preflight is None and args.preflight_sha256 is None and not HOME.exists(), 'New backup home required; never overwrite retained evidence')
        HOME.mkdir(parents=True, mode=0o700)
    require(HOME.is_dir() and HOME.stat().st_uid == 0 and not HOME.stat().st_mode & 0o077, 'Private backup home required')

    def run(command, data=None):
        try:
            result = subprocess.run(command, input=data, capture_output=True, timeout=300, check=False,
                                    env={'PATH':'/usr/sbin:/usr/bin:/sbin:/bin','HOME':'/root','LC_ALL':'C'})
        except subprocess.TimeoutExpired as error:
            fd, name = tempfile.mkstemp(prefix='timeout-', suffix='.log', dir=HOME)
            with os.fdopen(fd,'wb') as log:
                log.write(error.stderr or b'Command timeout; stdout/stdin deliberately not recorded')
            raise RuntimeError('Private timeout diagnostics: ' + name) from None
        if result.returncode:
            fd, name = tempfile.mkstemp(prefix='failure-', suffix='.log', dir=HOME)
            with os.fdopen(fd,'wb') as log:
                log.write(result.stderr)  # Never log plaintext dump stdout or stdin.
            raise RuntimeError('Private command diagnostics: ' + name)
        return result.stdout

    def pg(command, data=None):
        return run(['runuser','-u','postgres','--','env','-i','PATH=/usr/bin:/bin','HOME=/var/lib/postgresql',
                    'PGHOST=/var/run/postgresql','PGPORT=5432','PGUSER=postgres','PGPASSFILE=/dev/null',
                    'PGSERVICEFILE=/dev/null','PGCONNECT_TIMEOUT=5','PGOPTIONS=-c default_transaction_read_only=on',*command], data)

    def identity():
        sql = b"""BEGIN READ ONLY; SET LOCAL statement_timeout='10s'; DO $$ BEGIN
 IF current_database()<>'clubunio_dev' OR current_user<>'postgres' OR session_user<>'postgres' THEN RAISE EXCEPTION 'DEV owner execution only'; END IF;
 IF NOT EXISTS(SELECT 1 FROM pg_database WHERE datname='clubunio_dev' AND datdba=(SELECT oid FROM pg_roles WHERE rolname='userunio')) THEN RAISE EXCEPTION 'DB owner userunio required'; END IF;
 IF NOT EXISTS(SELECT 1 FROM pg_namespace WHERE nspname='clubunio' AND nspowner=(SELECT oid FROM pg_roles WHERE rolname='postgres')) THEN RAISE EXCEPTION 'Schema owner postgres required'; END IF;
 END $$; SELECT COALESCE(json_agg(migration ORDER BY migration),'[]'::json) FROM clubunio.migrations WHERE migration LIKE '2026_11_30_0200%'; COMMIT;
"""
        found = json.loads(pg(['psql','-X','-w','-qAt','--set=ON_ERROR_STOP=1','--dbname=clubunio_dev'], sql))
        require(found == migrations, 'Exact seven existing migrations required')

    import fcntl
    with (HOME / '.lock').open('a+b') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        identity()
        plan = {'task':'billing-review-remediation-20261130','database':'clubunio_dev',
                'helpers_sha256':args.helpers_sha256,'migrations':migrations,'ddl_permitted':False}
        proof = HOME / 'preflight.json'
        if not args.apply:
            h.write_json(proof, plan)
            print(json.dumps({'preflight':str(proof),'preflight_sha256':digest(proof.read_bytes()),'database_mutated':False}))
            return
        require(args.preflight == proof and args.preflight_sha256, 'Pinned preflight required')
        root_file(proof, args.preflight_sha256)
        require(h.read_json(proof.read_bytes()) == plan, 'Backup inputs changed')
        saved = HOME / 'database.dump.enc'
        require(not saved.exists() and not (HOME / 'complete.json').exists(), 'No backup reuse or overwrite')
        stage = 'full-dev-dump'
        try:
            dump = pg(['pg_dump','-w','-Fc','--lock-wait-timeout=10s','--dbname=clubunio_dev'])
            require(0 < len(dump) <= 512 * 1024 * 1024, 'Unexpected backup size; no writes performed')
            cipher = ['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:' + str(KEY)]
            stage = 'encrypt-and-verify'
            encrypted = run([*cipher,'-salt'], dump)
            saved.write_bytes(encrypted)
            restored = run([*cipher,'-d'], saved.read_bytes())
            require(digest(restored) == digest(dump), 'Decryption hash mismatch')
            toc = run(['pg_restore','--list'], restored)
            require(b'TOC Entries' in toc and b'clubunio' in toc, 'Invalid full DEV archive')
            (HOME / 'archive-toc.txt').write_bytes(toc)
            run(['pg_restore','--exit-on-error','--file=/dev/null'], restored)
            identity()
            result = plan | {'backup_verified':True,'encrypted_sha256':digest(encrypted),'plaintext_sha256':digest(dump),
                             'full_offline_archive_read':True,'database_mutated':False,'workers_started':False}
            h.write_json(HOME / 'complete.json', result)
            print(json.dumps({'complete':str(HOME / 'complete.json'),'sha256':digest((HOME / 'complete.json').read_bytes()),'backup_verified':True}))
        except BaseException:
            h.write_json(HOME / 'failure.json', {'stage':stage,'database_mutated':False,'automatic_cleanup':False})
            raise


if __name__ == '__main__':
    main()
