REVOKE ALL ON clubunio.erp_entitlements,clubunio.erp_memberships,clubunio.erp_permission_events FROM clubunio_prod_app;
GRANT EXECUTE ON FUNCTION clubunio.erp_license(bigint,bigint,boolean,uuid),clubunio.erp_assign(bigint,bigint,bigint,text[]),clubunio.erp_authorize(bigint,uuid,text,text) TO clubunio_prod_app;
