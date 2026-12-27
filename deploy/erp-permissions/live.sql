BEGIN;
SET LOCAL lock_timeout='3s';
DO $$ BEGIN
 IF current_database()<>'clubunio_prod' THEN RAISE EXCEPTION 'wrong database'; END IF;
END $$;
SET LOCAL ROLE userunio;

CREATE TABLE clubunio.erp_entitlements (
 tenant_id bigint PRIMARY KEY REFERENCES clubunio.tenants(id),
 enabled boolean NOT NULL DEFAULT false,
 site uuid UNIQUE,
 generation uuid NOT NULL DEFAULT gen_random_uuid(),
 changed_by bigint NOT NULL REFERENCES clubunio.accounts(id),
 changed_at timestamptz NOT NULL DEFAULT now(),
 CHECK(site IS NULL OR site <> '00000000-0000-0000-0000-000000000000')
);
CREATE TABLE clubunio.erp_memberships (
 membership_id bigint PRIMARY KEY REFERENCES clubunio.tenant_accounts(id) ON DELETE CASCADE,
 tenant_id bigint NOT NULL REFERENCES clubunio.erp_entitlements(tenant_id),
 account_id bigint NOT NULL REFERENCES clubunio.accounts(id),
 generation uuid NOT NULL,
 subject text NOT NULL CHECK(length(subject)>0),
 modules text[] NOT NULL CHECK(cardinality(modules) BETWEEN 1 AND 11 AND array_ndims(modules)=1 AND
 modules <@ ARRAY['office','bookkeeper','admin','sales','purchase','stock','projects','manufacturing','quality','assets','erp_admin']),
 changed_by bigint NOT NULL REFERENCES clubunio.accounts(id),
 changed_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(tenant_id,account_id), UNIQUE(tenant_id,subject)
);
CREATE TABLE clubunio.erp_permission_events (
 event_id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
 changed_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 actor bigint NOT NULL, tenant_id bigint NOT NULL, account_id bigint, site uuid,
 enabled boolean NOT NULL, modules text[]
);
REVOKE ALL ON clubunio.erp_entitlements,clubunio.erp_memberships,clubunio.erp_permission_events FROM PUBLIC;

CREATE FUNCTION clubunio.erp_license(actor_id bigint,club_id bigint,enable boolean,binding uuid)
RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,pg_temp AS $$
DECLARE oldrow clubunio.erp_entitlements;
BEGIN
 PERFORM 1 FROM clubunio.platform_admins p JOIN clubunio.accounts a ON a.id=p.account_id
 WHERE p.account_id=actor_id AND p.active AND a.active AND NOT a.api_only FOR SHARE;
 IF NOT FOUND THEN RAISE insufficient_privilege; END IF;
 PERFORM 1 FROM clubunio.tenants WHERE id=club_id FOR UPDATE;
 IF NOT FOUND THEN RAISE foreign_key_violation; END IF;
 SELECT * INTO oldrow FROM clubunio.erp_entitlements WHERE tenant_id=club_id FOR UPDATE;
 IF binding IS NOT NULL AND (NOT enable OR (oldrow.site IS NOT NULL AND oldrow.site<>binding))
 THEN RAISE check_violation; END IF;
 INSERT INTO clubunio.erp_entitlements AS e(tenant_id,enabled,site,changed_by)
 VALUES(club_id,enable,binding,actor_id)
 ON CONFLICT(tenant_id) DO UPDATE SET enabled=enable,site=coalesce(e.site,binding),
 generation=CASE WHEN enable=e.enabled THEN e.generation ELSE gen_random_uuid() END,
 changed_by=actor_id,changed_at=now();
 IF NOT enable THEN DELETE FROM clubunio.erp_memberships WHERE tenant_id=club_id; END IF;
 INSERT INTO clubunio.erp_permission_events(actor,tenant_id,site,enabled)
 VALUES(actor_id,club_id,coalesce(oldrow.site,binding),enable);
END $$;

CREATE FUNCTION clubunio.erp_assign(actor_id bigint,club_id bigint,target_id bigint,selection text[])
RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,pg_temp AS $$
DECLARE e clubunio.erp_entitlements; m clubunio.tenant_accounts; sub text;
BEGIN
 SELECT * INTO e FROM clubunio.erp_entitlements WHERE tenant_id=club_id AND enabled AND site IS NOT NULL FOR UPDATE;
 IF NOT FOUND THEN RAISE insufficient_privilege; END IF;
 PERFORM 1 FROM clubunio.tenant_accounts t JOIN clubunio.accounts a ON a.id=t.account_id
 WHERE t.tenant_id=club_id AND t.account_id=actor_id AND t.role='admin' AND a.active AND NOT a.api_only FOR SHARE;
 IF NOT FOUND THEN RAISE insufficient_privilege; END IF;
 IF selection IS NULL OR cardinality(selection)<>(SELECT count(DISTINCT v) FROM unnest(selection) v)
 THEN RAISE check_violation; END IF;
 DELETE FROM clubunio.erp_memberships WHERE tenant_id=club_id AND account_id=target_id;
 IF cardinality(selection)>0 THEN
 SELECT t.* INTO STRICT m FROM clubunio.tenant_accounts t JOIN clubunio.accounts a ON a.id=t.account_id
 WHERE t.tenant_id=club_id AND t.account_id=target_id AND a.active AND NOT a.api_only FOR SHARE;
 IF 'erp_admin'=ANY(selection) AND m.role IS DISTINCT FROM 'admin' THEN RAISE insufficient_privilege; END IF;
 SELECT subject INTO STRICT sub FROM clubunio.keycloak_account_links WHERE account_id=target_id
 AND issuer='https://auth.clubunio.com/realms/clubunio' FOR SHARE;
 INSERT INTO clubunio.erp_memberships(membership_id,tenant_id,account_id,generation,subject,modules,changed_by)
 VALUES(m.id,club_id,target_id,e.generation,sub,selection,actor_id);
 END IF;
 INSERT INTO clubunio.erp_permission_events(actor,tenant_id,account_id,site,enabled,modules)
 VALUES(actor_id,club_id,target_id,e.site,true,selection);
END $$;

CREATE FUNCTION clubunio.erp_authorize(club_id bigint,binding uuid,issuer_url text,sub text)
RETURNS TABLE(account_id bigint,modules text[]) LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog,pg_temp AS $$
 SELECT g.account_id,g.modules FROM clubunio.erp_memberships g
 JOIN clubunio.erp_entitlements e ON e.tenant_id=g.tenant_id AND e.generation=g.generation
 JOIN clubunio.tenant_accounts t ON t.id=g.membership_id AND t.account_id=g.account_id AND t.tenant_id=g.tenant_id
 JOIN clubunio.accounts a ON a.id=g.account_id AND a.active AND NOT a.api_only
 JOIN clubunio.keycloak_account_links k ON k.account_id=g.account_id AND k.subject=g.subject
 WHERE e.enabled AND e.site=binding AND e.tenant_id=club_id AND g.subject=sub
 AND k.issuer=issuer_url AND issuer_url='https://auth.clubunio.com/realms/clubunio'
 AND (t.role='admin' OR NOT ('erp_admin'=ANY(g.modules)))
 AND 1=(SELECT count(*) FROM clubunio.keycloak_account_links l WHERE l.issuer=issuer_url AND (l.account_id=g.account_id OR l.subject=sub))
$$;
REVOKE ALL ON FUNCTION clubunio.erp_license(bigint,bigint,boolean,uuid),clubunio.erp_assign(bigint,bigint,bigint,text[]),clubunio.erp_authorize(bigint,uuid,text,text) FROM PUBLIC;
COMMIT;
