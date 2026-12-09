#!/usr/bin/env bash
# Run manually as root on the VPS after reviewing the QA compiler output; never automatically.
# Usage: bash check-club-requirements-ddl.sh /root/<reviewed-qa-compiled-file>.sql
# Never rewrites a DEV guard, drops/replaces a database, bootstraps Laravel, or starts workers.
# The QA database and private evidence directory are deliberately retained on failure/success.
set -Eeuo pipefail
umask 077
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
export LC_ALL=C

case "${2:-v1}" in
    v1) readonly qa_db=clubunio_requirements_qa_20261130 ;;
    v2) readonly qa_db=clubunio_requirements_qa_20261130_v2 ;;
    *) printf 'REFUSED: Only reviewed QA revision v1 or v2 is accepted.\n' >&2; exit 1 ;;
esac
readonly source_db=clubunio_dev
stage=preflight
created=0
evidence='not-created'

fail() {
    printf 'REFUSED: %s\nStage: %s; qa_created=%s; evidence=%s\n' "$*" "$stage" "$created" "$evidence" >&2
    exit 1
}
on_error() {
    local code=$?
    printf '\nFAILED stage=%s status=%s qa_created=%s\nEvidence: %s\n' "$stage" "$code" "$created" "$evidence" >&2
    printf 'No database is deleted. No missing FK/unique key is automatically repaired.\n' >&2
    exit "$code"
}
trap on_error ERR

[[ $EUID -eq 0 ]] || fail 'Root on the reviewed VPS is required.'
[[ $# -ge 1 && $# -le 2 ]] || fail 'Pass a reviewed /root/...sql artifact and optional v1/v2 revision.'
for binary in sudo psql pg_dump createdb realpath stat sha256sum mktemp grep sed awk tee; do
    command -v "$binary" >/dev/null || fail "Required native binary missing: $binary"
done
artifact=$(realpath -e -- "$1")
[[ $artifact == /root/*.sql && -f $artifact ]] || fail 'Compiled artifact must resolve to a regular /root/...sql file.'
[[ $(stat -c '%u' -- "$artifact") == 0 ]] || fail 'Compiled artifact must be owned by root.'
mode=$(stat -c '%a' -- "$artifact")
(( (8#$mode & 0022) == 0 )) || fail 'Compiled artifact must not be group/world writable.'

evidence=$(mktemp -d /root/clubunio-requirements-qa-20261130.XXXXXXXX)
readonly evidence
exec > >(tee -a "$evidence/run.log") 2>&1
cp -- "$artifact" "$evidence/compiled.sql"
readonly sql="$evidence/compiled.sql"
sha256sum -- "$sql"

[[ $(sed -n '1p' "$sql") == 'BEGIN;' ]] || fail 'Expected the reviewed compiler BEGIN envelope.'
[[ $(sed -n '$p' "$sql") == 'COMMIT;' ]] || fail 'Expected the reviewed compiler COMMIT envelope.'
[[ $(grep -c '^BEGIN;$' "$sql") == 1 && $(grep -c '^COMMIT;$' "$sql") == 1 ]] || fail 'Unexpected nested transaction envelope.'
grep -Fq "current_database()<>'$qa_db'" "$sql" || fail 'Exact QA database guard missing; DEV artifacts are not accepted.'
grep -Fq "current_user<>'postgres'" "$sql" || fail 'Postgres owner guard missing.'
if grep -Eq '^[[:space:]]*\\|^[[:space:]]*(ROLLBACK|END)[[:space:]]*;|\b(CREATE|ALTER|DROP)[[:space:]]+(DATABASE|ROLE|USER|SYSTEM|EXTENSION)\b|\b(dblink|postgres_fdw|lo_import|pg_read_file|pg_write_file)\b' "$sql"; then
    fail 'Unexpected connection, transaction, server-wide or external-access operation in compiled artifact.'
fi

readonly migrations=(
    2026_11_30_020010_member_representatives
    2026_11_30_020020_club_chat_groups
    2026_11_30_020030_contribution_basis
    2026_11_30_020040_event_eligibility
    2026_11_30_020050_team_material
    2026_11_30_020060_automatic_team_planning
)
for migration in "${migrations[@]}"; do
    grep -Fq "INSERT INTO clubunio.migrations(migration,batch) SELECT '$migration'," "$sql" || fail "Full package ledger entry missing: $migration"
done
[[ $(grep -c '^INSERT INTO clubunio.migrations(migration,batch)' "$sql") == ${#migrations[@]} ]] || fail 'Unexpected compiler ledger entries.'

# Fixed local Unix socket, clean libpq environment, no passwords/services/psqlrc.
# No ALTER ROLE/SYSTEM and no application settings or secrets are copied.
pg() {
    sudo -u postgres -- env -i PATH=/usr/bin:/bin HOME=/var/lib/postgresql \
        PGHOST=/var/run/postgresql PGPORT=5432 PGUSER=postgres PGPASSFILE=/dev/null PGCONNECT_TIMEOUT=5 \
        "$@"
}
query() {
    local database=$1
    shift
    pg psql -X -w --set=ON_ERROR_STOP=1 --set=VERBOSITY=verbose --dbname="$database" "$@"
}

[[ $(query postgres -Atc "SELECT current_user") == postgres ]] || fail 'Local peer-authenticated postgres owner required.'
exists=$(query postgres -Atc "SELECT count(*) FROM pg_database WHERE datname='$qa_db'")
[[ $exists == 0 ]] || fail 'QA database already exists; no replacement, reuse or automatic cleanup.'
[[ $(query postgres -Atc "SELECT count(*) FROM pg_roles WHERE rolname='clubunio_dev_app'") == 1 ]] || fail 'Existing compiler grant role missing; global roles are not created by QA.'

stage=source-schema-only-dump
# The only source connection: pg_dump schema-only, no source rows or ACL/ownership.
pg env PGOPTIONS='-c default_transaction_read_only=on' pg_dump -w \
    --schema-only --no-owner --no-privileges --no-publications --no-subscriptions \
    --schema=clubunio --dbname="$source_db" > "$evidence/source-schema.sql"
[[ -s $evidence/source-schema.sql ]] || fail 'Schema-only dump is empty.'
sha256sum -- "$evidence/source-schema.sql"

stage=create-isolated-qa
# createdb also rejects a concurrent creation; there is no DROP DATABASE path.
pg createdb -w --template=template0 --owner=postgres "$qa_db"
created=1
query postgres -c "REVOKE CONNECT ON DATABASE $qa_db FROM PUBLIC; COMMENT ON DATABASE $qa_db IS 'Isolated requirements DDL QA 2026-11-30; schema only; no application workers';"
[[ $(query "$qa_db" -Atc "SELECT current_database()||':'||current_user") == "$qa_db:postgres" ]] || fail 'QA connection identity mismatch.'

stage=restore-empty-schema
query "$qa_db" -q --single-transaction < "$evidence/source-schema.sql"

stage=baseline-fk-unique-preflight
query "$qa_db" <<'SQL'
BEGIN;
SET LOCAL statement_timeout='45s';
DO $$
DECLARE r record; target regclass; keys smallint[]; problems integer := 0; n bigint;
BEGIN
 IF current_database() NOT IN ('clubunio_requirements_qa_20261130','clubunio_requirements_qa_20261130_v2') OR current_user<>'postgres' THEN
   RAISE EXCEPTION 'Exact isolated QA owner required';
 END IF;
 IF to_regclass('clubunio.migrations') IS NULL THEN RAISE EXCEPTION 'Schema-only migration ledger is missing'; END IF;
 SELECT count(*) INTO n FROM clubunio.migrations;
 IF n<>0 THEN RAISE EXCEPTION 'Expected empty schema-only ledger, got % rows', n; END IF;
 FOR r IN SELECT c.oid::regclass AS relation FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace
          WHERE s.nspname='clubunio' AND c.relkind IN ('r','p') LOOP
   EXECUTE format('SELECT count(*) FROM %s',r.relation) INTO n;
   IF n<>0 THEN RAISE EXCEPTION 'Source rows unexpectedly present in %: %',r.relation,n; END IF;
 END LOOP;
 -- Collect all known PREEXISTING composite FK targets, not just contributions.
 -- chat_attachments(tenant_id,id) and team_seasons(tenant_id,season_id,id)
 -- are intentionally omitted: their supporting unique keys are part of this DDL.
 FOR r IN SELECT * FROM (VALUES
   ('seasons',ARRAY['tenant_id','id']), ('members',ARRAY['tenant_id','id']),
   ('registrations',ARRAY['tenant_id','id']), ('tenant_accounts',ARRAY['tenant_id','account_id']),
   ('team_seasons',ARRAY['tenant_id','id']), ('contribution_prices',ARRAY['tenant_id','id']),
   ('chat_conversations',ARRAY['tenant_id','id']), ('club_functions',ARRAY['tenant_id','id']),
   ('club_events',ARRAY['tenant_id','id']), ('material_receipts',ARRAY['tenant_id','id']),
   ('team_events',ARRAY['tenant_id','id'])
 ) AS required(table_name,column_names) LOOP
   target := to_regclass('clubunio.'||r.table_name);
   IF target IS NULL THEN
     RAISE WARNING 'PREEXISTING FK TARGET MISSING: clubunio.%',r.table_name;
     problems := problems+1; CONTINUE;
   END IF;
   SELECT array_agg(a.attnum ORDER BY a.attnum) INTO keys FROM pg_attribute a
     WHERE a.attrelid=target AND NOT a.attisdropped AND a.attname=ANY(r.column_names);
   IF cardinality(keys) IS DISTINCT FROM cardinality(r.column_names) OR NOT EXISTS (
     SELECT 1 FROM pg_index i WHERE i.indrelid=target AND i.indisunique AND i.indisvalid
       AND i.indisready AND i.indimmediate AND i.indpred IS NULL AND i.indexprs IS NULL
       AND i.indnkeyatts=cardinality(keys)
       AND ARRAY(SELECT k::smallint FROM unnest(i.indkey) WITH ORDINALITY AS x(k,pos)
                 WHERE pos<=i.indnkeyatts ORDER BY k)=keys
   ) THEN
     RAISE WARNING 'PREEXISTING FK UNIQUE KEY MISSING: clubunio.% (%)',r.table_name,array_to_string(r.column_names,',');
     problems := problems+1;
   END IF;
 END LOOP;
 IF problems>0 THEN RAISE EXCEPTION '% preexisting FK/unique prerequisites missing; no schema repair attempted',problems; END IF;
END $$;
COMMIT;
SQL

# Keep compiler guard/DDL/ledger byte-for-byte; only delay its final COMMIT
# until structural assertions have succeeded in the very same transaction.
stage=transactional-ddl-ledger-assertions
sed '$d' "$sql" > "$evidence/ddl-with-assertions.sql"
cat >> "$evidence/ddl-with-assertions.sql" <<'SQL'
DO $$
DECLARE t text; n bigint; expected text[] := ARRAY[
 'representative_relation_types','canonical_contacts','member_representatives',
 'chat_groups','chat_board_functions','chat_group_commands',
 'contribution_policies','contribution_team_rates','contribution_primary_teams',
 'event_eligibility_targets','team_material_categories','team_material_conditions',
 'team_materials','team_material_handovers','team_material_events',
 'automatic_team_planning_settings','automatic_team_planning_sources','automatic_team_planning_events'];
BEGIN
 IF current_database() NOT IN ('clubunio_requirements_qa_20261130','clubunio_requirements_qa_20261130_v2') OR current_user<>'postgres' THEN RAISE EXCEPTION 'QA identity changed'; END IF;
 IF NOT EXISTS (SELECT 1 FROM pg_database WHERE datname=current_database() AND datdba=(SELECT oid FROM pg_roles WHERE rolname='postgres')) THEN
   RAISE EXCEPTION 'QA database owner is not postgres';
 END IF;
 FOREACH t IN ARRAY expected LOOP
   IF to_regclass('clubunio.'||t) IS NULL THEN RAISE EXCEPTION 'DDL table missing: %',t; END IF;
   IF EXISTS (SELECT 1 FROM pg_class WHERE oid=to_regclass('clubunio.'||t) AND relowner<>(SELECT oid FROM pg_roles WHERE rolname='postgres')) THEN
     RAISE EXCEPTION 'Unexpected owner on %',t;
   END IF;
   IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid=to_regclass('clubunio.'||t) AND contype='f') THEN
     RAISE EXCEPTION 'No FK on new table %',t;
   END IF;
   IF EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid=to_regclass('clubunio.'||t) AND NOT convalidated) THEN
     RAISE EXCEPTION 'Unvalidated constraint on %',t;
   END IF;
   EXECUTE format('SELECT count(*) FROM clubunio.%I',t) INTO n;
   IF n<>0 THEN RAISE EXCEPTION 'Unexpected non-ledger rows after schema-only DDL in %',t; END IF;
 END LOOP;
 SELECT count(*) INTO n FROM clubunio.migrations;
 IF n<>6 OR EXISTS (SELECT 1 FROM clubunio.migrations WHERE migration NOT IN (
   '2026_11_30_020010_member_representatives','2026_11_30_020020_club_chat_groups',
   '2026_11_30_020030_contribution_basis','2026_11_30_020040_event_eligibility',
   '2026_11_30_020050_team_material','2026_11_30_020060_automatic_team_planning'))
   OR (SELECT count(DISTINCT migration) FROM clubunio.migrations)<>6 THEN
   RAISE EXCEPTION 'Expected exactly the six package migration ledger entries';
 END IF;
 IF (SELECT count(*) FROM pg_constraint WHERE conrelid='clubunio.contribution_team_rates'::regclass AND contype='f' AND array_length(conkey,1)=3)<>1
 OR (SELECT count(*) FROM pg_constraint WHERE conrelid='clubunio.contribution_primary_teams'::regclass AND contype='f' AND array_length(conkey,1)=3)<>1 THEN
   RAISE EXCEPTION 'Contribution tenant/season/team composite FK missing';
 END IF;
END $$;
COMMIT;
SQL
query "$qa_db" < "$evidence/ddl-with-assertions.sql"

stage=synthetic-contribution-fk-unique-checks-rollback
query "$qa_db" <<'SQL'
BEGIN;
SET LOCAL statement_timeout='45s';
SET LOCAL lock_timeout='5s';
DO $$
DECLARE r record;
BEGIN
 IF current_database() NOT IN ('clubunio_requirements_qa_20261130','clubunio_requirements_qa_20261130_v2') OR current_user<>'postgres' THEN RAISE EXCEPTION 'Exact QA owner required'; END IF;
 -- Disable only user triggers, only in this rollback-only QA transaction.
 -- Internal FK/constraint triggers MUST remain enabled for the assertions below.
 FOR r IN SELECT c.oid::regclass AS relation FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace
          WHERE s.nspname='clubunio' AND c.relkind IN ('r','p') LOOP
   EXECUTE format('ALTER TABLE %s DISABLE TRIGGER USER',r.relation);
 END LOOP;
END $$;
CREATE FUNCTION pg_temp.expect_sqlstate(label text, command text, wanted text) RETURNS void LANGUAGE plpgsql AS $$
DECLARE actual text; detail text;
BEGIN
 BEGIN
   EXECUTE command;
 EXCEPTION WHEN OTHERS THEN
   GET STACKED DIAGNOSTICS actual=RETURNED_SQLSTATE, detail=MESSAGE_TEXT;
   IF actual=wanted THEN RAISE NOTICE 'PASS % SQLSTATE=%',label,actual; RETURN; END IF;
   RAISE EXCEPTION '%: expected %, got %: %',label,wanted,actual,detail;
 END;
 RAISE EXCEPTION '% unexpectedly succeeded; expected %',label,wanted;
END $$;
INSERT INTO clubunio.tenants(id,slug,name) VALUES
 (910000001,'qa-ddl-a-20261130','QA synthetic A'),(910000002,'qa-ddl-b-20261130','QA synthetic B');
INSERT INTO clubunio.seasons(id,tenant_id,name) VALUES
 (910000001,910000001,'QA S1'),(910000002,910000001,'QA S2'),(910000003,910000002,'QA foreign');
INSERT INTO clubunio.teams(id,tenant_id,name) VALUES (910000001,910000001,'QA A'),(910000002,910000002,'QA B');
INSERT INTO clubunio.team_seasons(id,tenant_id,team_id,season_id,label) VALUES
 (910000001,910000001,910000001,910000001,'QA A/S1'),
 (910000002,910000001,910000001,910000002,'QA A/S2'),
 (910000003,910000002,910000002,910000003,'QA B/foreign');
INSERT INTO clubunio.members(id,tenant_id,legacy_id,first_name,last_name) VALUES
 (910000001,910000001,910000001,'QA','A'),(910000002,910000002,910000002,'QA','B');
INSERT INTO clubunio.contribution_prices(id,tenant_id,name,amount) VALUES
 (910000001,910000001,'QA own',250.0050),(910000002,910000002,'QA foreign',400);
INSERT INTO clubunio.contribution_policies(tenant_id,season_id,basis,multiple_teams)
 VALUES(910000001,910000001,'team','highest_contribution');
INSERT INTO clubunio.contribution_team_rates(tenant_id,season_id,team_season_id,price_id)
 VALUES(910000001,910000001,910000001,910000001);
INSERT INTO clubunio.contribution_primary_teams(tenant_id,season_id,member_id,team_season_id)
 VALUES(910000001,910000001,910000001,910000001);

SELECT pg_temp.expect_sqlstate('policy duplicate including inactive',
 'INSERT INTO clubunio.contribution_policies(tenant_id,season_id,basis,active) VALUES(910000001,910000001,''birth_year'',false)','23505');
SELECT pg_temp.expect_sqlstate('policy foreign season',
 'INSERT INTO clubunio.contribution_policies(tenant_id,season_id,basis) VALUES(910000001,910000003,''team'')','23503');
SELECT pg_temp.expect_sqlstate('policy invalid strategy',
 'INSERT INTO clubunio.contribution_policies(tenant_id,season_id,basis) VALUES(910000001,910000002,''invalid'')','23514');
SELECT pg_temp.expect_sqlstate('policy revision positive',
 'INSERT INTO clubunio.contribution_policies(tenant_id,season_id,basis,revision) VALUES(910000001,910000002,''team'',0)','23514');
SELECT pg_temp.expect_sqlstate('tariff duplicate',
 'INSERT INTO clubunio.contribution_team_rates(tenant_id,season_id,team_season_id,price_id) VALUES(910000001,910000001,910000001,910000001)','23505');
SELECT pg_temp.expect_sqlstate('tariff wrong season same tenant',
 'INSERT INTO clubunio.contribution_team_rates(tenant_id,season_id,team_season_id,price_id) VALUES(910000001,910000002,910000001,910000001)','23503');
SELECT pg_temp.expect_sqlstate('tariff foreign team',
 'INSERT INTO clubunio.contribution_team_rates(tenant_id,season_id,team_season_id,price_id) VALUES(910000001,910000003,910000003,910000001)','23503');
SELECT pg_temp.expect_sqlstate('tariff foreign price',
 'INSERT INTO clubunio.contribution_team_rates(tenant_id,season_id,team_season_id,price_id) VALUES(910000001,910000002,910000002,910000002)','23503');
SELECT pg_temp.expect_sqlstate('primary duplicate including inactive',
 'INSERT INTO clubunio.contribution_primary_teams(tenant_id,season_id,member_id,team_season_id,active) VALUES(910000001,910000001,910000001,910000001,false)','23505');
SELECT pg_temp.expect_sqlstate('primary foreign member',
 'INSERT INTO clubunio.contribution_primary_teams(tenant_id,season_id,member_id,team_season_id) VALUES(910000001,910000001,910000002,910000001)','23503');
SELECT pg_temp.expect_sqlstate('primary wrong season same tenant',
 'INSERT INTO clubunio.contribution_primary_teams(tenant_id,season_id,member_id,team_season_id) VALUES(910000001,910000002,910000001,910000001)','23503');
SELECT pg_temp.expect_sqlstate('primary foreign team',
 'INSERT INTO clubunio.contribution_primary_teams(tenant_id,season_id,member_id,team_season_id) VALUES(910000001,910000002,910000001,910000003)','23503');
ROLLBACK;
SQL

stage=post-rollback-evidence
query "$qa_db" <<'SQL'
BEGIN READ ONLY;
DO $$
DECLARE r record; n bigint;
BEGIN
 IF current_database() NOT IN ('clubunio_requirements_qa_20261130','clubunio_requirements_qa_20261130_v2') OR current_user<>'postgres' THEN RAISE EXCEPTION 'QA identity changed'; END IF;
 FOR r IN SELECT c.oid::regclass AS relation FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace
          WHERE s.nspname='clubunio' AND c.relkind IN ('r','p') AND c.relname<>'migrations' LOOP
   EXECUTE format('SELECT count(*) FROM %s',r.relation) INTO n;
   IF n<>0 THEN RAISE EXCEPTION 'Synthetic/source rows left in %: %',r.relation,n; END IF;
 END LOOP;
 IF (SELECT count(*) FROM clubunio.migrations)<>6 THEN RAISE EXCEPTION 'Committed DDL ledger was not preserved'; END IF;
 IF EXISTS (SELECT 1 FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_namespace s ON s.oid=c.relnamespace
            WHERE s.nspname='clubunio' AND t.tgisinternal AND t.tgenabled='D') THEN
   RAISE EXCEPTION 'Disabled internal QA constraint trigger found';
 END IF;
END $$;
TABLE clubunio.migrations;
COMMIT;
SQL
printf '\nPASS: native QA DDL/ledger committed; 12 synthetic FK/unique/check assertions rolled back.\n'
printf 'Retained database: %s (owner postgres; no PUBLIC CONNECT)\nEvidence: %s\n' "$qa_db" "$evidence"
printf 'NOT PROVEN: concurrent Laravel service requests, live grants under app login, browser/mobile flows.\n'
printf 'No DEV mutation, automatic cleanup, application bootstrap, worker or external sending was performed.\n'
