"""Manual, root/VPS-only native QA for representative-billing migration 020070.

Parent first compiles OFFLINE and reviews the single seventh migration:
  php deploy/emit-club-requirements.php clubunio_billing_qa_20261130 representative-billing
Do NOT select all seven packages: DEV's schema already contains the first six.
Copy the reviewed LF/UTF-8 SQL, this helper and its rollback SQL to private /root
files. Supply independently reviewed full SHA-256 pins (not computed by this
helper as authorization):
  python3 /root/check-representative-billing-ddl.py \
    --ddl /root/reviewed-billing-qa.sql --ddl-sha256 <64-lowercase-hex> \
    --checks /root/check-representative-billing-rollback.sql --checks-sha256 <64-lowercase-hex>

Creates ONLY clubunio_billing_qa_20261130 from template0, then restores a DEV
schema-only/no-ACL dump. Never reuses/drops a DB, reads app secrets, bootstraps
Laravel, executes owner DDL on DEV, or starts workers. The compiled BEGIN/COMMIT
payload is executed unchanged. Synthetic checks are a separate ROLLBACK-only
transaction. QA DB and root-private evidence are retained on success/failure.
This proves native DDL/constraints, not billing-service authorization, external
delivery, concurrency, application login or browser/mobile behavior.
"""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import socket
import stat
import subprocess
import tempfile


QA_DB = 'clubunio_billing_qa_20261130'
SOURCE_DB = 'clubunio_dev'
MIGRATION = '2026_11_30_020070_representative_billing'
PREEXISTING = (
    'representative_relation_types', 'canonical_contacts', 'member_representatives',
    'chat_groups', 'chat_board_functions', 'chat_group_commands',
    'contribution_policies', 'contribution_team_rates', 'contribution_primary_teams',
    'event_eligibility_targets', 'team_material_categories', 'team_material_conditions',
    'team_materials', 'team_material_handovers', 'team_material_events',
    'automatic_team_planning_settings', 'automatic_team_planning_sources', 'automatic_team_planning_events',
)


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def sha(data):
    return hashlib.sha256(data).hexdigest()


def artifact(path, pin):
    require(re.fullmatch('[0-9a-f]{64}', pin), 'Exact independently reviewed SHA-256 required')
    require(path.is_absolute() and path.is_relative_to(Path('/root')) and path.suffix == '.sql', 'Expected private absolute /root SQL artifact')
    require(not any(p.is_symlink() for p in [path, *path.parents]) and path == path.resolve(strict=True), 'Artifact aliases/symlinks refused')
    s = path.stat()
    require(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1 and s.st_mode & 0o077 == 0,
            'Root-owned, root-private regular artifact required')
    require(0 < s.st_size <= 1024 * 1024, 'Empty/oversized SQL artifact')
    data = path.read_bytes()
    require(sha(data) == pin, 'Reviewed SQL artifact hash mismatch')
    data.decode('utf-8', errors='strict')
    require(b'\0' not in data and b'\r' not in data and not data.startswith(b'\xef\xbb\xbf'), 'Expected reviewed LF/UTF-8 SQL')
    return data


def validate_ddl(data):
    text = data.decode('utf-8')
    lines = text.splitlines()
    require(lines[0] == 'BEGIN;' and lines[-1] == 'COMMIT;'
            and lines.count('BEGIN;') == lines.count('COMMIT;') == 1, 'Exact compiler transaction envelope required')
    require(text.count("current_database()<>'" + QA_DB + "'") == 1
            and "current_user<>'postgres'" in text and 'clubora.' not in text, 'Exact normalized QA owner guard required')
    require(not re.search(r'^\s*\\|^\s*(ROLLBACK|END)\s*;|\b(CREATE|ALTER|DROP)\s+(DATABASE|ROLE|USER|SYSTEM|EXTENSION)\b|\b(COPY|PROGRAM|dblink|postgres_fdw|lo_import|pg_read_file|pg_write_file)\b', text, re.I | re.M),
            'Connection, server-wide, external-access or alternate transaction operation refused')
    inserts = re.findall(r'^INSERT INTO clubunio\.migrations\(migration,batch\) SELECT \'([^\']+)\',', text, re.M)
    require(inserts == [MIGRATION], 'Only the seventh migration is accepted; do not replay the first six')
    require(re.findall(r'\bCREATE TABLE\s+([a-z_.]+)', text) == ['clubunio.representative_billing_migrations'], 'Unexpected DDL table')
    require(re.findall(r'\bALTER TABLE\s+([a-z_.]+)', text) == ['clubunio.members'], 'Unexpected DDL alteration')
    require(len(re.findall(r'^INSERT INTO\b', text, re.M)) == 1
            and not re.search(r'\b(UPDATE|DELETE|TRUNCATE)\s+clubunio\.', text, re.I), 'Unexpected data mutation in compiled DDL')
    require("DEFAULT 'legacy'" in text
            and 'FOREIGN KEY(tenant_id,id,billing_representative_id)' in text
            and text.count('REFERENCES clubunio.member_representatives(tenant_id,member_id,id)') == 2,
            'Expected legacy default and same-member/same-tenant FKs missing')


def validate_checks(data):
    text = data.decode('utf-8')
    meaningful = [line for line in text.splitlines() if line.strip() and not line.lstrip().startswith('--')]
    require(meaningful[0] == 'BEGIN;' and meaningful[-1] == 'ROLLBACK;'
            and sum(line == 'ROLLBACK;' for line in meaningful) == 1, 'Checks must end in explicit ROLLBACK')
    require("current_database()<>'" + QA_DB + "'" in text and "current_user<>'postgres'" in text, 'Exact QA-only test guard missing')
    require(not re.search(r'^\s*\\|^\s*COMMIT\s*;|\b(?:DROP\s+(?:DATABASE|SCHEMA)|ALTER\s+ROLE|session_replication_role\s*=)', text, re.I | re.M), 'Unsafe check payload')


def empty_assertion(expected_ledger):
    names = ','.join("'" + name + "'" for name in PREEXISTING)
    ledger = ("IF n<>0 THEN RAISE EXCEPTION 'Expected empty schema-only ledger'; END IF;" if expected_ledger == 0 else
              "IF n<>1 OR NOT EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='" + MIGRATION + "' AND batch>0) THEN RAISE EXCEPTION 'Exact seventh migration ledger required'; END IF;")
    return ("BEGIN READ ONLY; SET LOCAL statement_timeout='45s'; DO $$ DECLARE r record; n bigint; t text; BEGIN "
            "IF current_database()<>'" + QA_DB + "' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Exact isolated QA owner required'; END IF; "
            "IF NOT EXISTS(SELECT 1 FROM pg_database WHERE datname=current_database() AND datdba=(SELECT oid FROM pg_roles WHERE rolname='postgres')) THEN RAISE EXCEPTION 'QA owner mismatch'; END IF; "
            "FOREACH t IN ARRAY ARRAY[" + names + "] LOOP IF to_regclass('clubunio.'||t) IS NULL THEN RAISE EXCEPTION 'Existing six-package schema missing %',t; END IF; END LOOP; "
            "FOR r IN SELECT c.oid::regclass AS rel FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace WHERE s.nspname='clubunio' AND c.relkind IN ('r','p') AND c.relname<>'migrations' LOOP "
            "EXECUTE format('SELECT count(*) FROM %s',r.rel) INTO n; IF n<>0 THEN RAISE EXCEPTION 'Unexpected source/synthetic rows in %',r.rel; END IF; END LOOP; "
            "SELECT count(*) INTO n FROM clubunio.migrations; " + ledger +
            "IF EXISTS(SELECT 1 FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_namespace s ON s.oid=c.relnamespace WHERE s.nspname='clubunio' AND t.tgisinternal AND t.tgenabled='D') THEN RAISE EXCEPTION 'Disabled native constraint trigger'; END IF; "
            "END $$; COMMIT;\n").encode()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--ddl', type=Path, required=True)
    parser.add_argument('--ddl-sha256', required=True)
    parser.add_argument('--checks', type=Path, required=True)
    parser.add_argument('--checks-sha256', required=True)
    args = parser.parse_args()
    require(os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com', 'Root on exact vps.clubunio.com only')
    for binary in ('runuser', 'env', 'psql', 'pg_dump', 'createdb'):
        require(shutil.which(binary, path='/usr/sbin:/usr/bin:/sbin:/bin'), 'Missing native binary: ' + binary)
    ddl, checks = artifact(args.ddl, args.ddl_sha256), artifact(args.checks, args.checks_sha256)
    validate_ddl(ddl)
    validate_checks(checks)
    os.umask(0o077)
    evidence = Path(tempfile.mkdtemp(prefix='clubunio-billing-qa-20261130.', dir='/root'))
    (evidence / 'compiled.sql').write_bytes(ddl)
    (evidence / 'rollback-checks.sql').write_bytes(checks)
    require(sha((evidence / 'compiled.sql').read_bytes()) == args.ddl_sha256
            and sha((evidence / 'rollback-checks.sql').read_bytes()) == args.checks_sha256, 'Private artifact copy hash mismatch')
    stage, created = 'local-peer-identity', False

    def pg(command, data=None, readonly=False, dump=None):
        clean = ['PATH=/usr/bin:/bin', 'HOME=/var/lib/postgresql', 'PGHOST=/var/run/postgresql', 'PGPORT=5432',
                 'PGUSER=postgres', 'PGPASSFILE=/dev/null', 'PGSERVICEFILE=/dev/null', 'PGCONNECT_TIMEOUT=5', 'LC_ALL=C']
        if readonly:
            clean.append('PGOPTIONS=-c default_transaction_read_only=on')
        args_pg = ['runuser', '-u', 'postgres', '--', 'env', '-i', *clean, *command]
        with (evidence / 'run.log').open('ab') as log:
            if dump is not None:
                with dump.open('xb') as output:
                    result = subprocess.run(args_pg, input=data, stdout=output, stderr=log, timeout=300, check=False,
                                            env={'PATH': '/usr/sbin:/usr/bin:/sbin:/bin', 'HOME': '/root', 'LC_ALL': 'C'})
                answer = b''
            else:
                result = subprocess.run(args_pg, input=data, stdout=subprocess.PIPE, stderr=log, timeout=300, check=False,
                                        env={'PATH': '/usr/sbin:/usr/bin:/sbin:/bin', 'HOME': '/root', 'LC_ALL': 'C'})
                answer = result.stdout
                log.write(answer)
        require(result.returncode == 0, 'Native PostgreSQL command failed; inspect private run.log')
        return answer.decode().strip()

    def query(database, text):
        require(database in ('postgres', QA_DB), 'Direct source/other-database SQL is forbidden')
        data = text.encode() if isinstance(text, str) else text
        return pg(['psql', '-X', '-w', '-At', '--set=ON_ERROR_STOP=1', '--set=VERBOSITY=verbose', '--dbname=' + database], data=data)

    try:
        require(query('postgres', "SELECT current_database()||':'||current_user;") == 'postgres:postgres', 'Local peer owner mismatch')
        require(query('postgres', "SELECT count(*) FROM pg_database WHERE datname='" + QA_DB + "';") == '0', 'QA DB already exists; NEVER reuse/drop/replace')
        require(query('postgres', "SELECT count(*) FROM pg_database WHERE datname='clubunio_dev';") == '1', 'Expected DEV schema source missing')
        require(query('postgres', "SELECT count(*) FROM pg_roles WHERE rolname='clubunio_dev_app' AND NOT rolsuper;") == '1', 'Reviewed non-superuser runtime grant role required')
        stage = 'source-schema-only-dump'
        dump = evidence / 'source-schema.sql'
        pg(['pg_dump', '-w', '--schema-only', '--no-owner', '--no-privileges', '--no-publications', '--no-subscriptions',
            '--schema=clubunio', '--dbname=' + SOURCE_DB], readonly=True, dump=dump)
        require(dump.stat().st_size > 0, 'Empty schema-only dump')
        stage = 'create-new-exact-qa'
        pg(['createdb', '-w', '--template=template0', '--owner=postgres', QA_DB])
        created = True
        query('postgres', 'REVOKE ALL ON DATABASE ' + QA_DB + ' FROM PUBLIC; REVOKE ALL ON DATABASE ' + QA_DB +
              " FROM clubunio_dev_app; COMMENT ON DATABASE " + QA_DB + " IS 'Isolated 020070 billing DDL QA; schema only; retained, no workers';")
        require(query('postgres', "SELECT has_database_privilege('clubunio_dev_app','" + QA_DB + "','CONNECT');") == 'f', 'Runtime role must not connect to QA')
        require(query(QA_DB, 'SELECT current_database()||\':\'||current_user;') == QA_DB + ':postgres', 'QA connection mismatch')
        stage = 'restore-empty-schema'
        pg(['psql', '-X', '-w', '--set=ON_ERROR_STOP=1', '--single-transaction', '--dbname=' + QA_DB], data=dump.read_bytes())
        stage = 'empty-existing-six-package-schema'
        query(QA_DB, empty_assertion(0))
        query(QA_DB, "DO $$ BEGIN IF to_regclass('clubunio.representative_billing_migrations') IS NOT NULL OR EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema='clubunio' AND table_name='members' AND column_name IN ('billing_recipient_mode','billing_representative_id','billing_recipient_revision')) THEN RAISE EXCEPTION 'Billing schema already present; no repair/reuse'; END IF; END $$;")
        trigger_sql = "SELECT md5(COALESCE(string_agg(c.relname||':'||t.tgname||':'||t.tgenabled::text,',' ORDER BY c.relname,t.tgname),'')) FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_namespace s ON s.oid=c.relnamespace WHERE s.nspname='clubunio';"
        stage = 'execute-unchanged-reviewed-020070'
        query(QA_DB, ddl)
        query(QA_DB, empty_assertion(1))
        before_triggers = query(QA_DB, trigger_sql)
        stage = 'synthetic-native-checks-rollback'
        query(QA_DB, checks)
        stage = 'verify-empty-after-rollback'
        query(QA_DB, empty_assertion(1))
        require(query(QA_DB, trigger_sql) == before_triggers, 'Trigger states were not restored by rollback')
        result = {'passed': True, 'database': QA_DB, 'ddl_migration': MIGRATION, 'source_schema_only': True,
                  'ddl_sha256': args.ddl_sha256, 'checks_sha256': args.checks_sha256,
                  'source_schema_sha256': sha(dump.read_bytes()), 'synthetic_rows_rolled_back': True,
                  'native_checks': 21, 'qa_retained': True, 'dev_mutated': False, 'workers_started': False}
        (evidence / 'complete.json').write_text(json.dumps(result, indent=2) + '\n')
        print(json.dumps(result | {'evidence': str(evidence)}))
    except BaseException:
        (evidence / 'failure.json').write_text(json.dumps({'stage': stage, 'qa_created': created, 'qa_retained': True,
                                                        'database': QA_DB, 'automatic_cleanup': False}, indent=2) + '\n')
        print('STOPPED: stage=' + stage + '; private evidence=' + str(evidence))
        raise


if __name__ == '__main__':
    main()
