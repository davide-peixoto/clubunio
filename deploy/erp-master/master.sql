BEGIN;
SET LOCAL lock_timeout='3s';
DO $$ BEGIN
 IF current_database()<>'clubunio_prod' THEN RAISE EXCEPTION 'wrong database'; END IF;
END $$;
SET LOCAL ROLE userunio;
CREATE TABLE clubunio.erp_master_jobs (
 tenant_id bigint PRIMARY KEY REFERENCES clubunio.erp_entitlements(tenant_id),
 site uuid UNIQUE NOT NULL DEFAULT gen_random_uuid(),
 generation uuid NOT NULL, actor bigint NOT NULL REFERENCES clubunio.accounts(id),
 phase text NOT NULL DEFAULT 'queued' CHECK(phase IN ('queued','building','private','failed','ready')),
 config jsonb NOT NULL, requested_at timestamptz NOT NULL DEFAULT now(),
 updated_at timestamptz NOT NULL DEFAULT now()
);
REVOKE ALL ON clubunio.erp_master_jobs FROM PUBLIC;
CREATE FUNCTION clubunio.erp_master_state(actor_id bigint,club_id bigint)
RETURNS TABLE(licensed boolean,phase text,requested_at timestamptz) LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog,pg_temp AS $$
 SELECT coalesce(e.enabled,false),case when j.generation<>e.generation then 'suspended' else coalesce(j.phase,'none') end,j.requested_at
 FROM clubunio.platform_admins p JOIN clubunio.accounts a ON a.id=p.account_id
 LEFT JOIN clubunio.erp_entitlements e ON e.tenant_id=club_id
 LEFT JOIN clubunio.erp_master_jobs j ON j.tenant_id=e.tenant_id
 WHERE p.account_id=actor_id AND p.active AND a.active AND NOT a.api_only
$$;
CREATE FUNCTION clubunio.erp_master_request(actor_id bigint,club_id bigint,profile jsonb)
RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,pg_temp AS $$
DECLARE e clubunio.erp_entitlements; club_name text;
BEGIN
 PERFORM 1 FROM clubunio.platform_admins p JOIN clubunio.accounts a ON a.id=p.account_id
 WHERE p.account_id=actor_id AND p.active AND a.active AND NOT a.api_only FOR SHARE;
 IF NOT FOUND OR club_id=253 THEN RAISE insufficient_privilege; END IF;
 SELECT name INTO STRICT club_name FROM clubunio.tenants WHERE id=club_id FOR SHARE;
 SELECT * INTO e FROM clubunio.erp_entitlements WHERE tenant_id=club_id AND enabled AND site IS NULL FOR UPDATE;
 IF NOT FOUND THEN RAISE insufficient_privilege; END IF;
 IF (profile->>'tax_profile'='non_vat' AND profile->>'language' IN ('de','en')
    AND profile->>'company_abbr' ~ '^[A-Z]{2,5}$' AND length(profile::text)<=3000
    AND profile->'address'->>'postal_code' ~ '^[1-9][0-9]{3}$'
    AND (profile->>'fiscal_year_end')::date-(profile->>'fiscal_year_start')::date BETWEEN 1 AND 366) IS NOT TRUE
 THEN RAISE check_violation; END IF;
 INSERT INTO clubunio.erp_master_jobs(tenant_id,generation,actor,config)
 VALUES(club_id,e.generation,actor_id,profile||jsonb_build_object('legal_name',club_name,'template_version','ch-club-v1'));
END $$;
REVOKE ALL ON FUNCTION clubunio.erp_master_state(bigint,bigint),clubunio.erp_master_request(bigint,bigint,jsonb) FROM PUBLIC;
COMMIT;
