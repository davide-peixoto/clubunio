BEGIN;
SET LOCAL lock_timeout='3s';
DO $$ BEGIN
 IF current_database()<>'clubunio_prod' THEN RAISE EXCEPTION 'wrong database'; END IF;
END $$;
SET LOCAL ROLE userunio;
CREATE FUNCTION clubunio.erp_support_bound(actor_id bigint,club_id bigint,binding uuid)
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog,pg_temp AS $$
 SELECT EXISTS (SELECT 1 FROM clubunio.platform_admins p JOIN clubunio.accounts a ON a.id=p.account_id
 JOIN clubunio.erp_entitlements e ON e.tenant_id=club_id AND e.enabled AND e.site=binding
 WHERE p.account_id=actor_id AND actor_id=2 AND p.active AND a.active AND NOT a.api_only
 AND lower(a.username)='info@clubunio.com')
$$;
CREATE FUNCTION clubunio.erp_support_assign(actor_id bigint,club_id bigint,binding uuid,target_id bigint,selection text[])
RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,pg_temp AS $$
DECLARE e clubunio.erp_entitlements; m clubunio.tenant_accounts; sub text;
BEGIN
 SELECT * INTO e FROM clubunio.erp_entitlements WHERE tenant_id=club_id AND enabled AND site=binding FOR UPDATE;
 IF NOT FOUND OR actor_id=target_id OR NOT clubunio.erp_support_bound(actor_id,club_id,binding)
 THEN RAISE insufficient_privilege; END IF;
 IF selection IS NULL OR cardinality(selection)<>(SELECT count(DISTINCT v) FROM unnest(selection) v)
 THEN RAISE check_violation; END IF;
 SELECT t.* INTO STRICT m FROM clubunio.tenant_accounts t JOIN clubunio.accounts a ON a.id=t.account_id
 WHERE t.tenant_id=club_id AND t.account_id=target_id AND a.active AND NOT a.api_only FOR SHARE;
 IF 'erp_admin'=ANY(selection) AND m.role IS DISTINCT FROM 'admin' THEN RAISE insufficient_privilege; END IF;
 DELETE FROM clubunio.erp_memberships WHERE tenant_id=club_id AND account_id=target_id;
 IF cardinality(selection)>0 THEN
 SELECT subject INTO STRICT sub FROM clubunio.keycloak_account_links WHERE account_id=target_id
 AND issuer='https://auth.clubunio.com/realms/clubunio' FOR SHARE;
 INSERT INTO clubunio.erp_memberships(membership_id,tenant_id,account_id,generation,subject,modules,changed_by)
 VALUES(m.id,club_id,target_id,e.generation,sub,selection,actor_id);
 END IF;
 INSERT INTO clubunio.erp_permission_events(actor,tenant_id,account_id,site,enabled,modules)
 VALUES(actor_id,club_id,target_id,e.site,true,selection);
END $$;
REVOKE ALL ON FUNCTION clubunio.erp_support_bound(bigint,bigint,uuid),clubunio.erp_support_assign(bigint,bigint,uuid,bigint,text[]) FROM PUBLIC;
COMMIT;
