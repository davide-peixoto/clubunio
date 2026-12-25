-- Only these two Stage fixtures have been authorised. No tariffs or providers change.
BEGIN;
SET LOCAL lock_timeout = '3s';
DO $$
BEGIN
    IF current_database() <> 'clubunio_stage'
       OR NOT EXISTS (SELECT 1 FROM clubunio.tenants WHERE id=253 AND slug='sv-sissach-erpnext-pilot')
       OR NOT EXISTS (SELECT 1 FROM clubunio.tenants WHERE id=264 AND slug='fc-auenblick-stage')
    THEN RAISE EXCEPTION 'Stage identity mismatch'; END IF;
END $$;
ALTER TABLE clubunio.tenants ADD COLUMN erp_module_enabled boolean NOT NULL DEFAULT false;
UPDATE clubunio.tenants SET erp_module_enabled=true, platform_revision=platform_revision+1
WHERE id IN (253,264);
COMMIT;
