<?php

// Emit a rollback-only PostgreSQL fixture for a fresh isolated test database.
putenv('APP_ENV=testing');
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.connections.clubunio' => [
    'driver' => 'pgsql', 'database' => 'erp_schema_fixture', 'prefix' => '', 'search_path' => 'public',
]]);
\Illuminate\Support\Facades\DB::purge('clubunio');
$db = \Illuminate\Support\Facades\DB::connection('clubunio');
echo <<<'SQL'
BEGIN;
CREATE SCHEMA clubora;
CREATE TABLE clubora.tenants (id bigint PRIMARY KEY);
CREATE TABLE clubora.accounts (id bigint PRIMARY KEY);
CREATE TABLE clubora.members (tenant_id bigint NOT NULL, id bigint NOT NULL, PRIMARY KEY (tenant_id, id));
CREATE TABLE clubora.erpnext_invoice_transfers (total_cents bigint NOT NULL);
CREATE TABLE clubora.erpnext_expense_transfers (total_cents bigint NOT NULL);
INSERT INTO clubora.tenants VALUES (1), (2);
INSERT INTO clubora.accounts VALUES (1);
INSERT INTO clubora.members VALUES (1, 100), (2, 200);
INSERT INTO clubora.erpnext_invoice_transfers VALUES (1250);
SQL;
echo PHP_EOL;
$paths = [
    '2026_12_13_010000_erpnext_confirmed_balances',
    '2026_12_13_100000_create_erpnext_sites',
    '2026_12_13_100001_create_erpnext_member_links',
    '2026_12_13_110000_create_erpnext_site_requests',
];
foreach ($paths as $path) {
    $migration = require dirname(__DIR__)."/database/clubunio/$path.php";
    foreach ($db->pretend(fn () => $migration->up()) as $statement) {
        if ($statement['bindings'] !== []) {
            throw new RuntimeException('Unexpected bound parameter in generated migration schema');
        }
        echo $statement['query'].';'.PHP_EOL;
    }
}
echo <<<'SQL'
INSERT INTO clubora.erpnext_sites (id, tenant_id, company, origin, template_version, authorization_hash)
VALUES ('88d50d42-d9c1-4c62-9905-314e0c3f4675', 1, 'DEV club', 'https://example.invalid', 'ch-club-v1', repeat('0', 64));
INSERT INTO clubora.erpnext_member_links (site_id, tenant_id, member_id, kind, remote_id, attempted_at)
VALUES ('88d50d42-d9c1-4c62-9905-314e0c3f4675', 1, 100, 'Customer', 'CUST-0001', now());
INSERT INTO clubora.erpnext_site_requests (id, tenant_id, admin_id, payload, state, available_at)
VALUES ('88d50d42-d9c1-4c62-9905-314e0c3f4675', 1, 1, '{}', 'queued', now());
UPDATE clubora.erpnext_invoice_transfers
SET balance_observed_at = now(), balance_state = 'part_paid', balance_remaining_cents = 350;
DO $fixture$
BEGIN
    BEGIN
        INSERT INTO clubora.erpnext_site_requests (id, tenant_id, admin_id, payload, state, available_at)
        VALUES ('b1b21d2c-48e0-4dda-ac71-cac6bbbaaef1', 1, 1, '{}', 'queued', now());
        RAISE EXCEPTION 'Unexpected second queue entry for the same club';
    EXCEPTION WHEN unique_violation THEN NULL;
    END;
    BEGIN
        INSERT INTO clubora.erpnext_member_links (site_id, tenant_id, member_id, kind, remote_id, attempted_at)
        VALUES ('88d50d42-d9c1-4c62-9905-314e0c3f4675', 2, 200, 'Customer', 'CUST-0002', now());
        RAISE EXCEPTION 'Unexpected cross-tenant link';
    EXCEPTION WHEN foreign_key_violation THEN NULL;
    END;
    BEGIN
        UPDATE clubora.erpnext_invoice_transfers SET balance_remaining_cents = 1251;
        RAISE EXCEPTION 'Unexpected out-of-range balance';
    EXCEPTION WHEN check_violation THEN NULL;
    END;
    IF (SELECT balance_remaining_cents FROM clubora.erpnext_invoice_transfers) <> 350 THEN
        RAISE EXCEPTION 'Expected original balance to survive failed write';
    END IF;
END $fixture$;
ROLLBACK;
SQL;
echo PHP_EOL;
