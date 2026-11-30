"""DEV 020070 owner executor, never invoked while authoring/reviewing this tool.

On root VPS only, first preflight (default; no DB writes or backup):
  python3 deploy-representative-billing-db.py --ddl /root/representative-billing-dev.sql \
    --ddl-sha256 5e478089222015a8dfa7c18b623ad95759a48e83ada635b5ba5cc1a4ebc4be51 \
    --qa-evidence /root/<successful-QA>/complete.json --qa-evidence-sha256 <pin> \
    --helpers /root/deploy-club-requirements.py --helpers-sha256 <sealed-helper-pin>
Apply additionally requires --apply --preflight /root/.../preflight.json --preflight-sha256 <pin>.
An existing root-private /root/clubunio-backups/master.key is mandatory; no key creation/copy.

Before unchanged reviewed DDL: full DEV custom-format dump, encrypted on disk,
verified decryption hash, archive listing AND full offline pg_restore rendering.
Plaintext dump exists only in memory; no restore into any database. Failure never
restores a DB or runs down(). No data-conversion command, flags, application code,
workers, SSH, Git, Stage or PROD. Retain all evidence and additive DDL on failure.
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

DEV_SQL_SHA256 = '5e478089222015a8dfa7c18b623ad95759a48e83ada635b5ba5cc1a4ebc4be51'
QA_SQL_SHA256 = 'f96b64bf95e99bede32e0228be3bd98f4ff9e9db833bebb5381d1ba6cf213093'
MIGRATION = '2026_11_30_020070_representative_billing'
HOME = Path('/root/clubunio-releases/representative-billing-db-20261130')
KEY = Path('/root/clubunio-backups/master.key')
OLD = ['2026_11_30_020010_member_representatives', '2026_11_30_020020_club_chat_groups',
       '2026_11_30_020030_contribution_basis', '2026_11_30_020040_event_eligibility',
       '2026_11_30_020050_team_material', '2026_11_30_020060_automatic_team_planning']


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def root_file(path, pin=None):
    require(path.is_absolute() and path.is_relative_to(Path('/root')) and path == path.resolve(strict=True), 'Canonical /root artifact required')
    require(not any(p.is_symlink() for p in [path, *path.parents]), 'Artifact symlink refused')
    s = path.stat()
    require(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1 and not s.st_mode & 0o077, 'Root-private artifact required')
    if pin is not None:
        require(re.fullmatch('[0-9a-f]{64}', pin) and digest(path.read_bytes()) == pin, 'Reviewed artifact SHA-256 mismatch')


def helpers(path, pin):
    root_file(path, pin)
    data = path.read_bytes()
    require(digest(data) == pin, 'Helper changed during read')
    module = types.ModuleType('sealed_billing_db_helpers')
    module.__file__ = str(path)
    exec(compile(data, str(path), 'exec'), module.__dict__)
    return module


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--ddl', type=Path, required=True)
    parser.add_argument('--ddl-sha256', required=True)
    parser.add_argument('--qa-evidence', type=Path, required=True)
    parser.add_argument('--qa-evidence-sha256', required=True)
    parser.add_argument('--helpers', type=Path, required=True)
    parser.add_argument('--helpers-sha256', required=True)
    parser.add_argument('--apply', action='store_true')
    parser.add_argument('--preflight', type=Path)
    parser.add_argument('--preflight-sha256')
    args = parser.parse_args()
    require(os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com', 'Root on exact VPS only')
    os.umask(0o077)
    h = helpers(args.helpers, args.helpers_sha256)
    require(h.MIGRATIONS == OLD, 'Unexpected sealed helper revision; never alter its guards')
    root_file(args.ddl, args.ddl_sha256)
    require(args.ddl_sha256 == DEV_SQL_SHA256, 'Only the reviewed committed DEV 020070 artifact is accepted')
    sql = args.ddl.read_bytes()
    require(digest(sql) == DEV_SQL_SHA256 and sql.startswith(b'BEGIN;\n') and sql.endswith(b'COMMIT;\n'), 'DDL changed/envelope invalid')
    require(sql.count(b"current_database()<>'clubunio_dev'") == 1 and b"current_user<>'postgres'" in sql, 'Exact DEV/owner guards required')
    # Equality measurement only: the bytes actually executed below are NEVER rewritten.
    require(digest(sql.replace(b"current_database()<>'clubunio_dev'", b"current_database()<>'clubunio_billing_qa_20261130'")) == QA_SQL_SHA256,
            'DEV DDL is not identical to tested QA DDL except its exact target guard')
    root_file(args.qa_evidence, args.qa_evidence_sha256)
    qa = h.read_json(args.qa_evidence.read_bytes())
    require(qa.get('passed') is True and qa.get('database') == 'clubunio_billing_qa_20261130'
            and qa.get('ddl_migration') == MIGRATION and qa.get('ddl_sha256') == QA_SQL_SHA256
            and qa.get('native_checks') == 21 and qa.get('synthetic_rows_rolled_back') is True, 'Successful exact native QA proof required')
    h.no_links(HOME)
    HOME.mkdir(parents=True, exist_ok=True, mode=0o700)
    require(HOME.stat().st_uid == 0 and not HOME.stat().st_mode & 0o077, 'Private DB evidence directory required')

    def run_logged(command, data=None):
        # Never log stdin/stdout: pg_dump stdout is plaintext private database content.
        try:
            result = subprocess.run(command, input=data, capture_output=True, timeout=300, check=False,
                                    env={'PATH': '/usr/sbin:/usr/bin:/sbin:/bin', 'HOME': '/root', 'LC_ALL': 'C'})
        except subprocess.TimeoutExpired as error:
            fd, name = tempfile.mkstemp(prefix='command-timeout-', suffix='.log', dir=HOME)
            with os.fdopen(fd, 'wb') as log:
                log.write(b'Native command timed out. stderr only:\n' + (error.stderr or b''))
            raise RuntimeError('Native command timeout; private diagnostics: ' + name) from None
        if result.returncode:
            fd, name = tempfile.mkstemp(prefix='command-failure-', suffix='.log', dir=HOME)
            with os.fdopen(fd, 'wb') as log:
                log.write(('Exit status: ' + str(result.returncode) + '\nstderr only:\n').encode() + result.stderr)
            raise RuntimeError('Native command failed; private diagnostics: ' + name)
        return result.stdout

    def pg(command, data=None, readonly=False):
        env = ['PATH=/usr/bin:/bin', 'HOME=/var/lib/postgresql', 'PGHOST=/var/run/postgresql', 'PGPORT=5432',
               'PGUSER=postgres', 'PGPASSFILE=/dev/null', 'PGSERVICEFILE=/dev/null', 'PGCONNECT_TIMEOUT=5', 'LC_ALL=C']
        if readonly:
            env.append('PGOPTIONS=-c default_transaction_read_only=on')
        return run_logged(['runuser', '-u', 'postgres', '--', 'env', '-i', *env, *command], data=data)

    def query(text):
        return pg(['psql', '-X', '-w', '-qAt', '--set=ON_ERROR_STOP=1', '--dbname=clubunio_dev'],
                  data=text.encode() if isinstance(text, str) else text)

    def state(expected):
        guard = """BEGIN READ ONLY; SET LOCAL statement_timeout='10s';
DO $$ BEGIN
 IF current_database()<>'clubunio_dev' OR current_user<>'postgres' OR session_user<>'postgres' THEN RAISE EXCEPTION 'DEV owner identity'; END IF;
 IF NOT EXISTS(SELECT 1 FROM pg_database WHERE datname='clubunio_dev' AND datdba=(SELECT oid FROM pg_roles WHERE rolname='userunio')) THEN RAISE EXCEPTION 'DEV DB owner must be userunio'; END IF;
 IF NOT EXISTS(SELECT 1 FROM pg_namespace WHERE nspname='clubunio' AND nspowner=(SELECT oid FROM pg_roles WHERE rolname='postgres')) THEN RAISE EXCEPTION 'DEV schema owner'; END IF;
END $$;
SELECT COALESCE(json_agg(migration ORDER BY migration),'[]'::json) FROM clubunio.migrations WHERE migration LIKE '2026_11_30_0200%'; COMMIT;
"""
        found = json.loads(query(guard))
        require(found == OLD + ([MIGRATION] if expected else []), 'Exact old-six/new-seventh ledger state required')
        if not expected:
            query("DO $$ BEGIN IF to_regclass('clubunio.representative_billing_migrations') IS NOT NULL OR EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema='clubunio' AND table_name='members' AND column_name IN ('billing_recipient_mode','billing_representative_id','billing_recipient_revision')) THEN RAISE EXCEPTION '020070 schema must be absent'; END IF; END $$;")
        else:
            query("DO $$ BEGIN IF (SELECT count(*) FROM clubunio.representative_billing_migrations)<>0 OR EXISTS(SELECT 1 FROM clubunio.members WHERE billing_recipient_mode<>'legacy' OR billing_representative_id IS NOT NULL OR billing_recipient_revision<>1) THEN RAISE EXCEPTION 'DDL must not convert recipient data'; END IF; IF EXISTS(SELECT 1 FROM pg_constraint WHERE conrelid IN ('clubunio.members'::regclass,'clubunio.representative_billing_migrations'::regclass) AND NOT convalidated) THEN RAISE EXCEPTION 'Unvalidated billing FK/check'; END IF; END $$;")
        return found

    import fcntl
    with (HOME / '.lock').open('a+b') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        state(False)
        root_file(KEY)
        pins = {'ddl_sha256': DEV_SQL_SHA256, 'qa_evidence_sha256': args.qa_evidence_sha256,
                'helpers_sha256': args.helpers_sha256, 'database': 'clubunio_dev', 'migration': MIGRATION}
        if not args.apply:
            require(args.preflight is None and args.preflight_sha256 is None, 'Do not pass apply evidence to preflight')
            home = Path(tempfile.mkdtemp(prefix='preflight-', dir=HOME))
            h.write_json(home / 'preflight.json', pins | {'old_migrations': OLD, 'new_absent': True})
            print(json.dumps({'preflight_only': True, 'path': str(home / 'preflight.json'),
                              'sha256': digest((home / 'preflight.json').read_bytes()), 'db_mutated': False}))
            return
        require(args.preflight is not None and args.preflight_sha256 is not None, 'Apply requires pinned successful preflight')
        root_file(args.preflight, args.preflight_sha256)
        require(args.preflight.is_relative_to(HOME) and args.preflight.name == 'preflight.json', 'Foreign preflight')
        require(h.read_json(args.preflight.read_bytes()) == pins | {'old_migrations': OLD, 'new_absent': True}, 'Preflight no longer matches inputs')
        home = args.preflight.parent
        require(not (home / 'database.dump.enc').exists() and not (home / 'complete.json').exists(), 'No backup/apply reuse; inspect retained evidence')
        (home / 'migration.sql').write_bytes(sql)
        stage = 'encrypted-full-dev-backup'
        ddl_attempted = False
        try:
            dump = pg(['pg_dump', '-w', '-Fc', '--lock-wait-timeout=10s', '--dbname=clubunio_dev'], readonly=True)
            require(0 < len(dump) <= 512 * 1024 * 1024, 'Unexpected backup size; use separately reviewed streaming backup for larger DB')
            cipher = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(KEY)]
            encrypted = run_logged([*cipher, '-salt'], data=dump)
            saved = home / 'database.dump.enc'
            saved.write_bytes(encrypted)
            restored = run_logged([*cipher, '-d'], data=saved.read_bytes())
            require(digest(restored) == digest(dump), 'Backup decryption does not match original dump')
            toc = run_logged(['pg_restore', '--list'], data=restored)
            require(b'TOC Entries' in toc and b'clubunio' in toc, 'Backup archive listing invalid')
            (home / 'archive-toc.txt').write_bytes(toc)
            run_logged(['pg_restore', '--exit-on-error', '--file=/dev/null'], data=restored)
            backup = {'database': 'clubunio_dev', 'verified': True, 'encrypted_sha256': digest(encrypted),
                      'plaintext_sha256': digest(dump), 'full_offline_archive_read': True}
            h.write_json(home / 'backup-verified.json', backup)
            del dump, restored, encrypted
            stage = 'exact-owner-ddl'
            state(False)
            require(digest((home / 'migration.sql').read_bytes()) == DEV_SQL_SHA256, 'DDL artifact changed')
            ddl_attempted = True
            query(sql)  # Original independently pinned BEGIN/COMMIT bytes, unchanged.
            stage = 'post-ddl-assertions'
            migrations = state(True)
            result = pins | {'migration_applied': True, 'backup_verified': True, 'backup': backup,
                             'migrations': migrations, 'user_data_converted': False, 'flags_changed': False,
                             'source_files_changed': False, 'workers_started': False}
            h.write_json(home / 'complete.json', result)
            print(json.dumps({'passed': True, 'evidence': str(home / 'complete.json'),
                              'evidence_sha256': digest((home / 'complete.json').read_bytes()), 'database': 'clubunio_dev'}))
        except BaseException:
            h.write_json(home / 'failure.json', {'stage': stage, 'ddl_may_be_committed': ddl_attempted,
                         'database': 'clubunio_dev', 'automatic_down_or_restore': False, 'evidence_retained': True})
            raise


if __name__ == '__main__':
    main()
