BEGIN;
DO $$ BEGIN
 IF current_database()<>'clubunio_stage' OR NOT EXISTS(SELECT 1 FROM clubunio.tenants WHERE id=253 AND slug='sv-sissach-erpnext-pilot') THEN
 RAISE EXCEPTION 'Stage pilot required';
 END IF;
END $$;
CREATE TABLE IF NOT EXISTS clubunio.erp_access(
 tenant_id bigint NOT NULL, account_id bigint NOT NULL, membership_id bigint NOT NULL,
 subject text NOT NULL, profile text NOT NULL CHECK(profile IN ('admin','office','bookkeeper','none')),
 version bigint NOT NULL, erp_state text NOT NULL, kc_state text NOT NULL, updated_at timestamptz NOT NULL,
 PRIMARY KEY(tenant_id,account_id), UNIQUE (tenant_id,subject));
CREATE TABLE IF NOT EXISTS clubunio.erp_access_history(
 tenant_id bigint NOT NULL,account_id bigint NOT NULL,actor_id bigint NOT NULL,
 before_role text NOT NULL,after_role text NOT NULL,version bigint NOT NULL,created_at timestamptz NOT NULL,
 PRIMARY KEY(tenant_id,account_id,version));
GRANT SELECT,INSERT,UPDATE ON clubunio.erp_access TO clubunio_stage_app;
GRANT SELECT,INSERT ON clubunio.erp_access_history TO clubunio_stage_app;
COMMIT;
