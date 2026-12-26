BEGIN;
SET LOCAL lock_timeout='3s';
DO $$ BEGIN
 IF current_database()<>'clubunio_prod' THEN RAISE EXCEPTION 'wrong database'; END IF;
 IF EXISTS(SELECT 1 FROM clubunio.erp_memberships) THEN RAISE EXCEPTION 'unexpected grants'; END IF;
END $$;
SET LOCAL ROLE userunio;
ALTER TABLE clubunio.erp_memberships ADD COLUMN revision bigint GENERATED ALWAYS AS IDENTITY;
CREATE FUNCTION clubunio.erp_session(club_id bigint,binding uuid,issuer_url text,sub text)
RETURNS TABLE(account_id bigint,modules text[],revision bigint) LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog,pg_temp AS $$
 SELECT g.account_id,g.modules,m.revision FROM clubunio.erp_authorize(club_id,binding,issuer_url,sub) g
 JOIN clubunio.erp_memberships m ON m.tenant_id=club_id AND m.account_id=g.account_id
$$;
REVOKE ALL ON FUNCTION clubunio.erp_session(bigint,uuid,text,text) FROM PUBLIC;
COMMIT;
