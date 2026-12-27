BEGIN;
SET LOCAL plpgsql.check_asserts=on;
INSERT INTO clubunio.tenants(id,slug,name) OVERRIDING SYSTEM VALUE VALUES(960126,'test-morgenrot','Testverein Morgenrot'),(960127,'test-birch','Test Club Birch');
INSERT INTO clubunio.accounts(id,username,display_name,password,active,api_only) OVERRIDING SYSTEM VALUE
 SELECT n,'test'||n,'Test'||n,'!',true,false FROM generate_series(1,3) n;
INSERT INTO clubunio.platform_admins(account_id,active) VALUES(1,true);
SET LOCAL ROLE clubunio_stage_app;
DO $test$
DECLARE profile jsonb:='{"language":"de","company_abbr":"TVMR","tax_profile":"non_vat","fiscal_year_start":"2026-01-01","fiscal_year_end":"2026-12-31","address":{"street":"Testweg","house_number":"1","city":"Basel","postal_code":"4000"}}';
BEGIN
 ASSERT NOT EXISTS(SELECT FROM clubunio.erp_master_state(2,960126));
 BEGIN PERFORM clubunio.erp_master_request(1,960126,profile); RAISE EXCEPTION 'unlicensed'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
 PERFORM clubunio.erp_license(1,960126,true,NULL);
 BEGIN PERFORM clubunio.erp_master_request(2,960126,profile); RAISE EXCEPTION 'club'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
 BEGIN PERFORM clubunio.erp_master_request(1,960126,profile||'{"tax_profile":"unknown"}'); RAISE EXCEPTION 'unchecked tax'; EXCEPTION WHEN check_violation THEN NULL; END;
 PERFORM clubunio.erp_master_request(1,960126,profile);
 ASSERT EXISTS(SELECT FROM clubunio.erp_master_state(1,960126) WHERE licensed AND phase='queued');
 BEGIN PERFORM clubunio.erp_master_request(1,960126,profile); RAISE EXCEPTION 'duplicate'; EXCEPTION WHEN unique_violation THEN NULL; END;
 PERFORM clubunio.erp_license(1,960127,true,NULL);
 PERFORM clubunio.erp_master_request(1,960127,profile||'{"company_abbr":"TCBI","language":"en"}');
 PERFORM clubunio.erp_license(1,960126,false,NULL);
 ASSERT EXISTS(SELECT FROM clubunio.erp_master_state(1,960126) WHERE NOT licensed AND phase='suspended');
END $test$;
RESET ROLE;
@@CLAIM@@
DO $$ BEGIN
 ASSERT EXISTS(SELECT FROM clubunio.erp_master_jobs WHERE tenant_id=960127 AND phase='building');
 ASSERT NOT EXISTS(SELECT FROM clubunio.erp_master_jobs WHERE tenant_id=960126 AND phase='building');
END $$;
ROLLBACK;
