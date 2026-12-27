BEGIN;
SET LOCAL plpgsql.check_asserts=on;
INSERT INTO clubunio.account_roles(code,name,description) VALUES('admin','Admin','Test'),('member','Member','Test');
INSERT INTO clubunio.tenants(id,slug,name) OVERRIDING SYSTEM VALUE VALUES(1,'test-one','One'),(2,'test-two','Two');
INSERT INTO clubunio.accounts(id,username,display_name,password,active,api_only) OVERRIDING SYSTEM VALUE
 SELECT n,'test'||n,'Test'||n,'!',true,false FROM generate_series(1,4) n;
INSERT INTO clubunio.tenant_accounts(id,tenant_id,account_id,role) OVERRIDING SYSTEM VALUE VALUES
 (1,1,2,'admin'),(2,1,3,'member'),(3,2,4,'admin'),(4,2,3,'member');
INSERT INTO clubunio.platform_admins(account_id,active) VALUES(1,true);
INSERT INTO clubunio.keycloak_account_links(issuer,subject,account_id)
 SELECT 'https://auth.clubunio.com/realms/clubunio', 'subject'||n,n FROM generate_series(1,4) n;

UPDATE clubunio.accounts SET username='info@clubunio.com' WHERE id=2;
INSERT INTO clubunio.platform_admins(account_id,active) VALUES(2,true);
SET LOCAL ROLE clubunio_prod_app;
DO $$
DECLARE x uuid:=gen_random_uuid(); y uuid:=gen_random_uuid();
BEGIN
 PERFORM clubunio.erp_license(1,2,true,x);
 ASSERT clubunio.erp_support_bound(2,2,x);
 ASSERT NOT clubunio.erp_support_bound(1,2,x);
 ASSERT NOT clubunio.erp_support_bound(2,1,x);
 ASSERT NOT clubunio.erp_support_bound(2,2,y);
 BEGIN PERFORM clubunio.erp_support_assign(1,2,x,3,ARRAY['sales']); RAISE EXCEPTION 'owner'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
 BEGIN PERFORM clubunio.erp_support_assign(2,2,x,3,ARRAY['erp_admin']); RAISE EXCEPTION 'admin'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
 BEGIN PERFORM clubunio.erp_support_assign(2,2,y,4,ARRAY['erp_admin']); RAISE EXCEPTION 'site'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
 PERFORM clubunio.erp_support_assign(2,2,x,3,ARRAY['sales','purchase']);
 PERFORM clubunio.erp_support_assign(2,2,x,4,ARRAY['erp_admin']);
 PERFORM clubunio.erp_support_assign(2,2,x,3,ARRAY[]::text[]);
 PERFORM clubunio.erp_license(1,2,false,NULL);
 ASSERT NOT clubunio.erp_support_bound(2,2,x);
END $$;
ROLLBACK;
