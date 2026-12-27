BEGIN;
INSERT INTO clubunio.account_roles(code,name,description) VALUES('admin','Admin','Test'),('member','Member','Test');
SET LOCAL plpgsql.check_asserts=on;
INSERT INTO clubunio.tenants(id,slug,name) OVERRIDING SYSTEM VALUE VALUES(1,'test-one','One'),(2,'test-two','Two');
INSERT INTO clubunio.accounts(id,username,display_name,password,active,api_only) OVERRIDING SYSTEM VALUE
 SELECT n,'test'||n,'Test'||n,'!',true,false FROM generate_series(1,4) n;
INSERT INTO clubunio.tenant_accounts(id,tenant_id,account_id,role) OVERRIDING SYSTEM VALUE VALUES
 (1,1,2,'admin'),(2,1,3,'member'),(3,2,4,'admin'),(4,2,3,'member');
INSERT INTO clubunio.platform_admins(account_id,active) VALUES(1,true);
INSERT INTO clubunio.keycloak_account_links(issuer,subject,account_id)
 SELECT 'https://auth.clubunio.com/realms/clubunio', 'subject'||n,n FROM generate_series(1,4) n;
SET LOCAL ROLE clubunio_prod_app;
DO $$
DECLARE x uuid:=gen_random_uuid(); y uuid:=gen_random_uuid(); i text:='https://auth.clubunio.com/realms/clubunio';
 roles text[]:=ARRAY['office','bookkeeper','admin','sales','purchase','stock','projects','manufacturing','quality','assets']; r text; v bigint:=0;
BEGIN
 BEGIN PERFORM clubunio.erp_license(2,1,true,x); RAISE EXCEPTION 'negative test 0'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
 BEGIN PERFORM clubunio.erp_assign(2,1,3,roles); RAISE EXCEPTION 'negative test 1'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
 PERFORM clubunio.erp_license(1,1,true,x);
 BEGIN PERFORM clubunio.erp_license(1,1,true,y); RAISE EXCEPTION 'negative test 3'; EXCEPTION WHEN check_violation THEN NULL; END;
 BEGIN PERFORM clubunio.erp_license(1,2,true,x); RAISE EXCEPTION 'negative test 4'; EXCEPTION WHEN unique_violation THEN NULL; END;
 PERFORM clubunio.erp_license(1,2,true,y);
 BEGIN PERFORM clubunio.erp_assign(2,1,3,ARRAY['erp_admin']); RAISE EXCEPTION 'negative test 6'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
 BEGIN PERFORM clubunio.erp_assign(4,1,3,roles); RAISE EXCEPTION 'negative test 7'; EXCEPTION WHEN insufficient_privilege THEN NULL; END;
 BEGIN PERFORM clubunio.erp_assign(2,1,4,roles); RAISE EXCEPTION 'negative test 8'; EXCEPTION WHEN no_data_found THEN NULL; END;
 BEGIN PERFORM clubunio.erp_assign(2,1,3,ARRAY['unknown']); RAISE EXCEPTION 'negative test 9'; EXCEPTION WHEN check_violation THEN NULL; END;
 FOREACH r IN ARRAY roles LOOP
 PERFORM clubunio.erp_assign(2,1,3,ARRAY[r]);
 ASSERT EXISTS(SELECT FROM clubunio.erp_session(1,x,i,'subject3') WHERE modules=ARRAY[r]);
 ASSERT (SELECT revision FROM clubunio.erp_session(1,x,i,'subject3'))>v;
 SELECT revision INTO v FROM clubunio.erp_session(1,x,i,'subject3');
 END LOOP;
 PERFORM clubunio.erp_assign(2,1,2,ARRAY['erp_admin']);
 ASSERT EXISTS(SELECT FROM clubunio.erp_session(1,x,i,'subject2') WHERE modules=ARRAY['erp_admin']);
 PERFORM clubunio.erp_assign(2,1,3,roles);
 PERFORM clubunio.erp_assign(4,2,3,ARRAY['sales']);
 ASSERT EXISTS(SELECT FROM clubunio.erp_session(1,x,i,'subject3') WHERE modules=roles);
 ASSERT NOT EXISTS(SELECT FROM clubunio.erp_session(1,y,i,'subject3'));
 ASSERT NOT EXISTS(SELECT FROM clubunio.erp_session(2,x,i,'subject3'));
 ASSERT NOT EXISTS(SELECT FROM clubunio.erp_session(1,x,'wrong','subject3'));
 ASSERT NOT EXISTS(SELECT FROM clubunio.erp_session(1,x,i,'subject4'));
 PERFORM clubunio.erp_license(1,1,false,NULL);
 ASSERT NOT EXISTS(SELECT FROM clubunio.erp_session(1,x,i,'subject3'));
 PERFORM clubunio.erp_license(1,1,true,x);
 ASSERT NOT EXISTS(SELECT FROM clubunio.erp_session(1,x,i,'subject3'));
 ASSERT EXISTS(SELECT FROM clubunio.erp_session(2,y,i,'subject3') WHERE modules=ARRAY['sales']);
 PERFORM clubunio.erp_assign(4,2,3,ARRAY[]::text[]);
 ASSERT NOT EXISTS(SELECT FROM clubunio.erp_session(2,y,i,'subject3'));
END $$;
ROLLBACK;
