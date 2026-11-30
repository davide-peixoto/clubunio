-- Prepare only. Main runs before AND after against the exact same approved IDs.
-- psql -X -v phase=before -v status_id=<approved-id> -v company_ids='[<32 IDs>]'
--      -f /root/check-billing-remediation-source-proof.sql <reviewed DEV connection>
-- No rows/PII exported. Compare the named invariant hashes across both results.
\set ON_ERROR_STOP on
\if :{?phase}
\else
\echo Missing phase
\quit 1
\endif
\if :{?status_id}
\else
\echo Missing approved status_id
\quit 1
\endif
\if :{?company_ids}
\else
\echo Missing approved company_ids
\quit 1
\endif

BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL statement_timeout = '15s';
SET LOCAL lock_timeout = '3s';

-- A failed guard raises division-by-zero and psql exits without a successful proof.
WITH ids AS (
    SELECT value, (value #>> '{}')::bigint AS id
    FROM jsonb_array_elements(:'company_ids'::jsonb)
)
SELECT 1 / ((current_database() = 'clubunio_dev'
    AND :'phase' IN ('before', 'after')
    AND :'status_id'::bigint > 0
    AND count(*) = 32 AND count(DISTINCT id) = 32 AND min(id) > 0
    AND bool_and(jsonb_typeof(value) = 'number')
    AND (SELECT count(*) FROM clubunio.member_statuses s
         WHERE s.tenant_id = 4 AND s.id = :'status_id'::bigint
           AND s.legacy_id = 4 AND s.code = 'legacy_4' AND s.name = 'Verstorben'
           AND s.active AND NOT s.restores_membership) = 1)::integer) AS input_guard
FROM ids;

WITH
params AS (
    SELECT :'status_id'::bigint AS status_id,
           (CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Zurich')::date AS evaluated_on
),
ids AS (
    SELECT (value #>> '{}')::bigint AS id
    FROM jsonb_array_elements(:'company_ids'::jsonb)
),
members AS MATERIALIZED (
    SELECT m.*, EXISTS (SELECT 1 FROM ids WHERE ids.id = m.id) AS proof_target
    FROM clubunio.members m WHERE m.tenant_id = 4
),
current_members AS MATERIALIZED (
    SELECT m.* FROM members m CROSS JOIN params p
    WHERE m.archived_at IS NULL AND (m.exit_date IS NULL OR m.exit_date > p.evaluated_on)
      AND NOT EXISTS (SELECT 1 FROM clubunio.member_statuses s
                      WHERE s.tenant_id = 4 AND s.id = m.status_id AND s.ends_membership)
),
ledger AS MATERIALIZED (
    SELECT l.* FROM clubunio.representative_billing_migrations l WHERE l.tenant_id = 4
),
facts AS (
    SELECT
      (SELECT count(*) FROM members WHERE proof_target) AS companies,
      (SELECT count(*) FROM members WHERE proof_target AND billing_recipient_mode = 'self'
         AND billing_representative_id IS NULL) AS company_self,
      (SELECT count(*) FROM members WHERE proof_target AND billing_recipient_mode = 'legacy') AS company_legacy,
      (SELECT count(*) FROM members m CROSS JOIN params p WHERE m.proof_target AND m.status_id = p.status_id) AS companies_deceased,
      (SELECT count(*) FROM ledger WHERE state = 'review') AS original_ledger_review,
      (SELECT count(*) FROM members WHERE billing_recipient_mode = 'legacy') AS mode_legacy,
      (SELECT count(*) FROM current_members) AS current_all,
      (SELECT count(*) FROM current_members m JOIN ledger l ON l.member_id = m.id WHERE l.state = 'review') AS current_review_cohort,
      (SELECT count(*) FROM current_members m JOIN ledger l ON l.member_id = m.id
         WHERE l.state = 'review' AND m.billing_recipient_mode = 'legacy') AS current_review_open,
      (SELECT count(*) FROM current_members m JOIN ledger l ON l.member_id = m.id
         WHERE l.state = 'review' AND m.proof_target AND m.billing_recipient_mode = 'self') AS current_review_resolved,
      (SELECT count(*) FROM members m CROSS JOIN params p WHERE m.status_id = p.status_id) AS deceased_total,
      (SELECT count(*) FROM members m CROSS JOIN params p WHERE m.status_id = p.status_id
         AND m.archived_at IS NULL AND (m.exit_date IS NULL OR m.exit_date > p.evaluated_on)) AS deceased_without_status_filter,
      (SELECT count(*) FROM current_members m CROSS JOIN params p WHERE m.status_id = p.status_id) AS deceased_current
),
sources AS (
    -- Remove our synthetic marker, then ONLY the three permitted billing columns.
    SELECT 'members_except_3_billing' AS scope, id,
      to_jsonb(m) - ARRAY['proof_target', 'billing_recipient_mode', 'billing_representative_id', 'billing_recipient_revision']::text[] AS body
    FROM members m
    UNION ALL
    SELECT 'members_non_targets_full', id, to_jsonb(m) - 'proof_target'
    FROM members m WHERE NOT proof_target
    UNION ALL
    SELECT 'company_target_set', id, jsonb_build_object('id', id)
    FROM members WHERE proof_target
    UNION ALL
    SELECT 'company_billing_actual', id,
      jsonb_build_object('id', id, 'mode', billing_recipient_mode, 'rep', billing_representative_id,
                         'revision', billing_recipient_revision)
    FROM members WHERE proof_target
    UNION ALL
    SELECT 'company_billing_expected_after', id,
      jsonb_build_object('id', id, 'mode', 'self', 'rep', NULL,
                         'revision', billing_recipient_revision + CASE WHEN billing_recipient_mode = 'legacy' THEN 1 ELSE 0 END)
    FROM members WHERE proof_target
    UNION ALL
    SELECT 'statuses_except_allowed', s.id,
      CASE WHEN s.id = p.status_id THEN to_jsonb(s) - ARRAY['ends_membership', 'updated_at']::text[] ELSE to_jsonb(s) END
    FROM clubunio.member_statuses s CROSS JOIN params p WHERE s.tenant_id = 4
    UNION ALL
    SELECT 'original_ledger_full', id, to_jsonb(l) FROM ledger l
    UNION ALL
    SELECT 'contacts_full', id, to_jsonb(c) FROM clubunio.canonical_contacts c WHERE tenant_id = 4
    UNION ALL
    SELECT 'representatives_full', id, to_jsonb(r) FROM clubunio.member_representatives r WHERE tenant_id = 4
    UNION ALL
    SELECT 'account_member_links_full', id, to_jsonb(l) FROM clubunio.account_member_links l WHERE tenant_id = 4
    UNION ALL
    SELECT 'invoices_full', id, to_jsonb(i) FROM clubunio.invoices i WHERE tenant_id = 4
    UNION ALL
    SELECT 'invoice_lines_full', id, to_jsonb(i) FROM clubunio.invoice_lines i WHERE tenant_id = 4
    UNION ALL
    SELECT 'sync_work_full', id, to_jsonb(w) FROM clubunio.sync_work_items w WHERE tenant_id = 4
    UNION ALL
    SELECT 'contact_operations_full', id, to_jsonb(o) FROM clubunio.bexio_contact_operations o WHERE tenant_id = 4
    UNION ALL
    SELECT 'mobile_inbox_full', id, to_jsonb(i) FROM clubunio.mobile_inbox i WHERE tenant_id = 4
    UNION ALL
    SELECT 'mobile_push_outbox_full', row_number() OVER (ORDER BY id), to_jsonb(o)
    FROM clubunio.mobile_push_outbox o WHERE tenant_id = 4
),
hashes AS (
    SELECT scope, count(*) AS row_count,
      encode(sha256(convert_to(string_agg(encode(sha256(convert_to(body::text, 'UTF8')), 'hex'), '' ORDER BY id), 'UTF8')), 'hex') AS sha256
    FROM sources GROUP BY scope
)
SELECT jsonb_build_object(
  'format_version', 1, 'phase', :'phase', 'database', current_database(), 'tenant_id', 4,
  'evaluated_on', p.evaluated_on, 'read_only', current_setting('transaction_read_only'),
  'counts', to_jsonb(f),
  'post_counts_match', CASE WHEN :'phase' = 'after' THEN
      f.companies = 32 AND f.company_self = 32 AND f.companies_deceased = 0
      AND f.original_ledger_review = 1071 AND f.mode_legacy = 1039
      AND f.current_review_cohort = 251 AND f.current_review_resolved = 32 AND f.current_review_open = 219
      AND f.current_all = 982 AND f.deceased_total = 30 AND f.deceased_without_status_filter = 6 AND f.deceased_current = 0
      AND (SELECT ends_membership FROM clubunio.member_statuses WHERE tenant_id = 4 AND id = p.status_id)
    ELSE NULL END,
  'hashes', (SELECT jsonb_object_agg(scope, jsonb_build_object('count', row_count, 'sha256', sha256)) FROM hashes),
  'external_delivery_approved', false
) AS aggregate_proof
FROM facts f CROSS JOIN params p;

ROLLBACK;

-- Main must compare BEFORE/AFTER named invariant hashes, including row counts.
-- Require identical evaluated_on and company_target_set hashes in both results.
-- company_billing_actual AFTER must equal company_billing_expected_after BEFORE.
-- All other hash scopes must match BEFORE/AFTER (including expected_after).
-- Before: companies=32, company_legacy=32, companies_deceased=0, deceased_total=30,
--         deceased_without_status_filter=6, deceased_current=6.
-- After: post_counts_match must be true. SQL completion alone is NOT a pass.
-- Queue hash changes with independently running workers are ambiguous: pause/
-- coordinate workers first or retain the mismatch as unresolved, never ignore it.
-- Then check fresh identity + invoiceSnapshot for only these 32 approved IDs,
-- and a bounded explicit sample of still-legacy reviews must reject both.
-- No all-member application loop, resolve(), build(), remember(), worker or sends.
