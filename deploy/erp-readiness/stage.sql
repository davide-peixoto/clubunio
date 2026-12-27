BEGIN;
SET LOCAL lock_timeout = '3s';
DO $$
BEGIN
    IF current_database() <> 'clubunio_stage'
        OR NOT EXISTS (SELECT 1 FROM clubunio.tenants WHERE id=253 AND slug='sv-sissach-erpnext-pilot')
        OR NOT EXISTS (SELECT 1 FROM clubunio.tenants t JOIN clubunio.platform_erp_setup s ON t.id=s.tenant_id
                      WHERE t.id=264 AND t.slug='fc-auenblick-stage' AND s.step>=5)
    THEN RAISE EXCEPTION 'Wrong Stage binding'; END IF;
END $$;
ALTER TABLE clubunio.erp_access DROP CONSTRAINT IF EXISTS erp_access_pilot_modules_v2;
ALTER TABLE clubunio.erp_access ADD CONSTRAINT erp_access_pilot_modules_v2
CHECK (module_roles IS NULL OR (tenant_id IN (253,264) AND profile <> 'none'
    AND module_roles <> '' AND string_to_array(module_roles, ',') <@
    ARRAY['office','bookkeeper','admin','sales','purchase','stock','projects','manufacturing','quality','assets','erp_admin']));
ALTER TABLE clubunio.erp_access DROP CONSTRAINT IF EXISTS erp_access_check;
COMMIT;
