-- psql -X -v ON_ERROR_STOP=1 -v apply=0 (rehearse) or apply=1 on the test VPS.
BEGIN;
SET LOCAL lock_timeout = '3s';
DO $guard$
BEGIN
    IF current_database() NOT IN ('clubunio_dev','clubunio_stage')
        OR to_regclass('clubunio.support_wiki_releases') IS NOT NULL
        OR NOT EXISTS (SELECT 1 FROM clubunio.platform_erpnext_customers WHERE status='linked')
    THEN RAISE EXCEPTION 'Unexpected pilot state'; END IF;
END $guard$;
SELECT pg_get_userbyid(relowner) AS relation_owner FROM pg_class WHERE oid='clubunio.support_articles'::regclass \gset
SELECT current_database() || '_app' AS runtime_role \gset
SET LOCAL ROLE :"relation_owner";
CREATE TABLE clubunio.support_wiki_releases (
    tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id),
    locale text NOT NULL CHECK (locale IN ('de','en')),
    version text NOT NULL CHECK (version ~ '^[0-9a-f]{64}$'),
    title varchar(160) NOT NULL,
    body text NOT NULL CHECK (length(body) BETWEEN 1 AND 10000),
    submitted_by bigint NOT NULL REFERENCES clubunio.accounts(id),
    approved_by bigint REFERENCES clubunio.accounts(id),
    state text NOT NULL CHECK (state IN ('pending','approved','published','withdrawn')),
    changed_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (tenant_id,locale,version),
    CHECK (submitted_by <> approved_by),
    CHECK (state NOT IN ('approved','published') OR approved_by IS NOT NULL)
);
CREATE UNIQUE INDEX support_wiki_one_live ON clubunio.support_wiki_releases (tenant_id,locale) WHERE state='published';
REVOKE ALL ON clubunio.support_wiki_releases FROM PUBLIC, :"runtime_role";
GRANT SELECT, INSERT, UPDATE ON clubunio.support_wiki_releases TO :"runtime_role";
RESET ROLE;
SET LOCAL ROLE :"runtime_role";
SELECT current_database(), count(*) FROM clubunio.support_wiki_releases;
\if :apply
COMMIT;
\else
ROLLBACK;
\endif
