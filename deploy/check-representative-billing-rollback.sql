-- QA_DATABASE: clubunio_billing_qa_20261130
-- Parent-reviewed native DDL tests only. No application/worker/provider execution.
-- Execute ONLY through the new QA helper with a pinned SHA-256, after unchanged 020070.
-- Every fixture has an explicit ID: no synthetic identity-sequence advances survive rollback.
-- The single committed migration-ledger row is NOT a copied DEV row.
BEGIN;
SET LOCAL statement_timeout='45s';
SET LOCAL lock_timeout='5s';
SET CONSTRAINTS ALL IMMEDIATE;

DO $$
DECLARE r record; n bigint;
BEGIN
 IF current_database()<>'clubunio_billing_qa_20261130' OR current_user<>'postgres' THEN
   RAISE EXCEPTION 'Exact isolated billing QA owner required';
 END IF;
 IF current_setting('session_replication_role')<>'origin' THEN RAISE EXCEPTION 'Native constraints must remain effective'; END IF;
 FOR r IN SELECT c.oid::regclass AS rel FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace
          WHERE s.nspname='clubunio' AND c.relkind IN ('r','p') AND c.relname<>'migrations' LOOP
   EXECUTE format('SELECT count(*) FROM %s',r.rel) INTO n;
   IF n<>0 THEN RAISE EXCEPTION 'Expected empty synthetic QA, rows found in %',r.rel; END IF;
 END LOOP;
 IF (SELECT count(*) FROM clubunio.migrations)<>1 OR NOT EXISTS(
   SELECT 1 FROM clubunio.migrations WHERE migration='2026_11_30_020070_representative_billing' AND batch>0
 ) THEN RAISE EXCEPTION 'Expected only the seventh migration ledger'; END IF;
 IF NOT EXISTS(SELECT 1 FROM pg_class WHERE oid='clubunio.representative_billing_migrations'::regclass
               AND relowner=(SELECT oid FROM pg_roles WHERE rolname='postgres')) THEN RAISE EXCEPTION 'Billing table owner mismatch'; END IF;
 IF EXISTS(SELECT 1 FROM pg_constraint WHERE conrelid IN ('clubunio.members'::regclass,'clubunio.representative_billing_migrations'::regclass)
           AND NOT convalidated) THEN RAISE EXCEPTION 'Unvalidated billing constraints'; END IF;
 -- Inspect the actual column mapping, not merely the number of FK columns.
 SELECT count(*) INTO n FROM pg_constraint f
 WHERE f.conrelid='clubunio.members'::regclass AND f.confrelid='clubunio.member_representatives'::regclass AND f.contype='f'
 AND ARRAY(SELECT a.attname::text FROM unnest(f.conkey) WITH ORDINALITY k(num,pos) JOIN pg_attribute a ON a.attrelid=f.conrelid AND a.attnum=k.num ORDER BY k.pos)
     = ARRAY['tenant_id','id','billing_representative_id']
 AND ARRAY(SELECT a.attname::text FROM unnest(f.confkey) WITH ORDINALITY k(num,pos) JOIN pg_attribute a ON a.attrelid=f.confrelid AND a.attnum=k.num ORDER BY k.pos)
     = ARRAY['tenant_id','member_id','id'];
 IF n<>1 THEN RAISE EXCEPTION 'Same-tenant/same-member nomination FK missing'; END IF;
 SELECT count(*) INTO n FROM pg_constraint f
 WHERE f.conrelid='clubunio.representative_billing_migrations'::regclass AND f.confrelid='clubunio.member_representatives'::regclass AND f.contype='f'
 AND ARRAY(SELECT a.attname::text FROM unnest(f.conkey) WITH ORDINALITY k(num,pos) JOIN pg_attribute a ON a.attrelid=f.conrelid AND a.attnum=k.num ORDER BY k.pos)
     = ARRAY['tenant_id','member_id','selected_representative_id']
 AND ARRAY(SELECT a.attname::text FROM unnest(f.confkey) WITH ORDINALITY k(num,pos) JOIN pg_attribute a ON a.attrelid=f.confrelid AND a.attnum=k.num ORDER BY k.pos)
     = ARRAY['tenant_id','member_id','id'];
 IF n<>1 THEN RAISE EXCEPTION 'Same-tenant/same-member ledger FK missing'; END IF;
 -- Isolate synthetic DML from USER triggers, never disable internal FK triggers.
 FOR r IN SELECT c.oid::regclass AS rel FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace
          WHERE s.nspname='clubunio' AND c.relname IN ('account_roles','tenants','accounts','tenant_accounts','members',
            'representative_relation_types','canonical_contacts','member_representatives','representative_billing_migrations') LOOP
   EXECUTE format('ALTER TABLE %s DISABLE TRIGGER USER',r.rel);
 END LOOP;
 IF EXISTS(SELECT 1 FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_namespace s ON s.oid=c.relnamespace
           WHERE s.nspname='clubunio' AND t.tgisinternal AND t.tgenabled='D') THEN RAISE EXCEPTION 'Disabled internal FK trigger'; END IF;
END $$;

CREATE FUNCTION pg_temp.expect_sqlstate(label text, command text, wanted text) RETURNS void LANGUAGE plpgsql AS $$
DECLARE actual text;
BEGIN
 BEGIN
   EXECUTE command;
 EXCEPTION WHEN OTHERS THEN
   GET STACKED DIAGNOSTICS actual=RETURNED_SQLSTATE;
   IF actual=wanted THEN RAISE NOTICE 'PASS % SQLSTATE=%',label,actual; RETURN; END IF;
   RAISE EXCEPTION '%: expected SQLSTATE %, got %',label,wanted,actual;
 END;
 RAISE EXCEPTION '% unexpectedly succeeded; expected SQLSTATE %',label,wanted;
END $$;

INSERT INTO clubunio.tenants(id,slug,name) VALUES
 (941000001,'qa-billing-a-20261130','Synthetic billing A'),(941000002,'qa-billing-b-20261130','Synthetic billing B');
INSERT INTO clubunio.account_roles(code,name,description) VALUES ('office','Synthetic office','QA only, rollback');
INSERT INTO clubunio.accounts(id,username,display_name,password,active) VALUES
 (941000001,'qa-billing-a@example.invalid','Synthetic actor A','not-a-login-password',false),
 (941000002,'qa-billing-b@example.invalid','Synthetic actor B','not-a-login-password',false);
INSERT INTO clubunio.tenant_accounts(id,tenant_id,account_id,role) VALUES
 (941000001,941000001,941000001,'office'),(941000002,941000002,941000002,'office');
INSERT INTO clubunio.members(id,tenant_id,legacy_id,first_name,last_name) VALUES
 (941000011,941000001,941000011,'Synthetic','A1'),(941000012,941000001,941000012,'Synthetic','A2'),
 (941000013,941000001,941000013,'Synthetic','Legacy'),(941000021,941000002,941000021,'Synthetic','B1');
INSERT INTO clubunio.representative_relation_types(id,tenant_id,code,name_de,name_en) VALUES
 (941000041,941000001,'qa_guardian','Synthetisch','Synthetic'),(941000042,941000002,'qa_guardian','Synthetisch','Synthetic');
INSERT INTO clubunio.canonical_contacts(id,tenant_id,kind,name) VALUES
 (941000031,941000001,'person','Synthetic guardian A1'),(941000032,941000001,'person','Synthetic guardian A2'),
 (941000033,941000002,'person','Synthetic guardian B1');
INSERT INTO clubunio.member_representatives(id,tenant_id,member_id,contact_id,relation_type_id,state,approved_by,approved_at) VALUES
 (941000051,941000001,941000011,941000031,941000041,'approved',941000001,CURRENT_TIMESTAMP),
 (941000052,941000001,941000012,941000032,941000041,'approved',941000001,CURRENT_TIMESTAMP),
 (941000053,941000002,941000021,941000033,941000042,'approved',941000002,CURRENT_TIMESTAMP);

DO $$ BEGIN
 IF EXISTS(SELECT 1 FROM clubunio.members WHERE billing_recipient_mode<>'legacy' OR billing_representative_id IS NOT NULL OR billing_recipient_revision<>1) THEN
   RAISE EXCEPTION 'New member default must remain legacy/no selection/revision 1';
 END IF;
END $$;

UPDATE clubunio.members SET billing_recipient_mode='representative',billing_representative_id=941000051 WHERE id=941000011;
INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,selected_representative_id,actor_id)
 VALUES(941000060,941000001,941000011,repeat('a',64),'migrated','synthetic',941000051,941000001);

SELECT pg_temp.expect_sqlstate('member wrong representative member, same tenant', $dml$
 UPDATE clubunio.members SET billing_recipient_mode='representative',billing_representative_id=941000051 WHERE id=941000012 $dml$, '23503');
SELECT pg_temp.expect_sqlstate('member foreign tenant representative', $dml$
 UPDATE clubunio.members SET billing_representative_id=941000053 WHERE id=941000011 $dml$, '23503');
SELECT pg_temp.expect_sqlstate('member invalid mode', $dml$
 UPDATE clubunio.members SET billing_recipient_mode='invalid' WHERE id=941000013 $dml$, '23514');
SELECT pg_temp.expect_sqlstate('representative mode requires selection', $dml$
 UPDATE clubunio.members SET billing_recipient_mode='representative' WHERE id=941000013 $dml$, '23514');
SELECT pg_temp.expect_sqlstate('legacy mode rejects selection', $dml$
 UPDATE clubunio.members SET billing_recipient_mode='legacy' WHERE id=941000011 $dml$, '23514');
SELECT pg_temp.expect_sqlstate('self mode rejects selection', $dml$
 UPDATE clubunio.members SET billing_recipient_mode='self' WHERE id=941000011 $dml$, '23514');
SELECT pg_temp.expect_sqlstate('member revision negative', $dml$
 UPDATE clubunio.members SET billing_recipient_revision=-1 WHERE id=941000013 $dml$, '23514');
SELECT pg_temp.expect_sqlstate('member revision zero', $dml$
 UPDATE clubunio.members SET billing_recipient_revision=0 WHERE id=941000013 $dml$, '23514');
SELECT pg_temp.expect_sqlstate('member revision null', $dml$
 UPDATE clubunio.members SET billing_recipient_revision=NULL WHERE id=941000013 $dml$, '23502');

SELECT pg_temp.expect_sqlstate('ledger duplicate tenant/member', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,selected_representative_id,actor_id)
 VALUES(941000061,941000001,941000011,repeat('b',64),'migrated','synthetic',941000051,941000001) $dml$, '23505');
SELECT pg_temp.expect_sqlstate('ledger wrong representative member, same tenant', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,selected_representative_id,actor_id)
 VALUES(941000061,941000001,941000012,repeat('b',64),'migrated','synthetic',941000051,941000001) $dml$, '23503');
SELECT pg_temp.expect_sqlstate('ledger foreign tenant representative', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,selected_representative_id,actor_id)
 VALUES(941000061,941000001,941000012,repeat('b',64),'migrated','synthetic',941000053,941000001) $dml$, '23503');
SELECT pg_temp.expect_sqlstate('ledger foreign tenant member', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id)
 VALUES(941000061,941000001,941000021,repeat('b',64),'review','synthetic',941000001) $dml$, '23503');
SELECT pg_temp.expect_sqlstate('ledger foreign tenant actor', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id)
 VALUES(941000061,941000001,941000012,repeat('b',64),'review','synthetic',941000002) $dml$, '23503');
SELECT pg_temp.expect_sqlstate('ledger invalid state', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id)
 VALUES(941000061,941000001,941000012,repeat('b',64),'invalid','synthetic',941000001) $dml$, '23514');
SELECT pg_temp.expect_sqlstate('ledger SHA wrong length', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id)
 VALUES(941000061,941000001,941000012,repeat('a',63),'review','synthetic',941000001) $dml$, '23514');
SELECT pg_temp.expect_sqlstate('ledger SHA nonhex', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id)
 VALUES(941000061,941000001,941000012,repeat('g',64),'review','synthetic',941000001) $dml$, '23514');
SELECT pg_temp.expect_sqlstate('ledger SHA uppercase', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id)
 VALUES(941000061,941000001,941000012,repeat('A',64),'review','synthetic',941000001) $dml$, '23514');
SELECT pg_temp.expect_sqlstate('ledger revision negative', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id,revision)
 VALUES(941000061,941000001,941000012,repeat('b',64),'review','synthetic',941000001,-1) $dml$, '23514');
SELECT pg_temp.expect_sqlstate('ledger revision zero', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id,revision)
 VALUES(941000061,941000001,941000012,repeat('b',64),'review','synthetic',941000001,0) $dml$, '23514');
SELECT pg_temp.expect_sqlstate('ledger SHA null', $dml$
 INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id)
 VALUES(941000061,941000001,941000012,NULL,'review','synthetic',941000001) $dml$, '23502');

-- Positive self/review choices remain legal; DDL must not infer a representative.
UPDATE clubunio.members SET billing_recipient_mode='self' WHERE id=941000012;
INSERT INTO clubunio.representative_billing_migrations(id,tenant_id,member_id,source_hash,state,reason,actor_id)
 VALUES(941000061,941000001,941000012,repeat('b',64),'review','synthetic',941000001);
DO $$ BEGIN
 IF (SELECT count(*) FROM clubunio.representative_billing_migrations)<>2
 OR EXISTS(SELECT 1 FROM clubunio.representative_billing_migrations WHERE revision<>1)
 OR NOT EXISTS(SELECT 1 FROM clubunio.members WHERE id=941000013 AND billing_recipient_mode='legacy' AND billing_representative_id IS NULL)
 OR NOT EXISTS(SELECT 1 FROM clubunio.members WHERE id=941000012 AND billing_recipient_mode='self' AND billing_representative_id IS NULL)
 THEN RAISE EXCEPTION 'Positive/default cases changed unexpectedly'; END IF;
 RAISE NOTICE 'PASS: 21 negative SQLSTATE cases and positive legacy/self/representative/review defaults';
END $$;
ROLLBACK;
