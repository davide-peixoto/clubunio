REVOKE ALL ON clubunio.erp_master_jobs FROM clubunio_prod_app;
GRANT EXECUTE ON FUNCTION clubunio.erp_master_state(bigint,bigint),clubunio.erp_master_request(bigint,bigint,jsonb) TO clubunio_prod_app;
