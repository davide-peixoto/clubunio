-- Main/Peirce: capture immediately before activation; never run by this agent.
-- Aggregate evidence only. Not a worker pause, queue drain or delivery approval.
BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL statement_timeout = '10s';
SET LOCAL lock_timeout = '3s';
DO $$
BEGIN
    IF current_database() <> 'clubunio_dev' THEN
        RAISE EXCEPTION 'Exact DEV database required';
    END IF;
END
$$;

SELECT current_database() AS database, 4 AS tenant_id,
       transaction_timestamp() AS observed_at,
       current_setting('transaction_read_only') AS read_only;

SELECT operation, state, count(*) AS work_items,
       count(*) FILTER (WHERE lease_until > transaction_timestamp()) AS live_leases
FROM clubunio.sync_work_items
WHERE tenant_id = 4
GROUP BY operation, state
ORDER BY operation, state;

SELECT state, count(*) AS contact_operations
FROM clubunio.bexio_contact_operations
WHERE tenant_id = 4
GROUP BY state
ORDER BY state;

SELECT state, count(*) AS dispatches
FROM clubunio.bexio_sandbox_dispatches
WHERE tenant_id = 4
GROUP BY state
ORDER BY state;

SELECT a.operation, a.state, count(*) AS invoice_actions
FROM clubunio.bexio_invoice_actions a
JOIN clubunio.bexio_sandbox_dispatches d ON d.id = a.dispatch_id
WHERE d.tenant_id = 4
GROUP BY a.operation, a.state
ORDER BY a.operation, a.state;

SELECT a.operation, a.state, count(*) AS financial_actions
FROM clubunio.bexio_financial_actions a
JOIN clubunio.bexio_sandbox_dispatches d ON d.id = a.dispatch_id
WHERE d.tenant_id = 4
GROUP BY a.operation, a.state
ORDER BY a.operation, a.state;

ROLLBACK;
