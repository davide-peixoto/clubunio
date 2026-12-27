BEGIN;
DO $$
BEGIN
    IF current_database() <> 'clubunio_stage' OR NOT EXISTS (
        SELECT 1 FROM clubunio.tenants WHERE id=253 AND slug='sv-sissach-erpnext-pilot'
    ) THEN RAISE EXCEPTION 'Wrong Stage binding'; END IF;
END $$;
ALTER TABLE clubunio.erp_access ADD COLUMN module_roles text
CHECK (module_roles IS NULL OR (tenant_id=253 AND profile <> 'none'
    AND module_roles <> '' AND string_to_array(module_roles, ',') <@
    ARRAY['office','bookkeeper','admin','sales','purchase','stock','projects','manufacturing','quality','assets','erp_admin']));
COMMIT;
