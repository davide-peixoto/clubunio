<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');

        foreach (['erpnext_invoice_transfers', 'erpnext_expense_transfers'] as $table) {
            $db->statement("ALTER TABLE clubora.$table
                ADD COLUMN balance_observed_at timestamptz,
                ADD COLUMN balance_state varchar(24),
                ADD COLUMN balance_due_on date,
                ADD COLUMN balance_remaining_cents bigint,
                ADD CONSTRAINT {$table}_balance_amount
                    CHECK (balance_remaining_cents >= 0 AND balance_remaining_cents <= total_cents),
                ADD CONSTRAINT {$table}_balance_observation
                    CHECK ((balance_observed_at IS NULL AND balance_state IS NULL
                        AND balance_due_on IS NULL AND balance_remaining_cents IS NULL)
                        OR (balance_observed_at IS NOT NULL AND balance_state IS NOT NULL
                        AND balance_state IN ('draft','open','part_paid','paid','cancelled')))");
        }
    }

    public function down(): void
    {
        $db = DB::connection('clubunio');

        foreach (['erpnext_invoice_transfers', 'erpnext_expense_transfers'] as $table) {
            $db->statement("ALTER TABLE clubora.$table
                DROP CONSTRAINT {$table}_balance_observation,
                DROP CONSTRAINT {$table}_balance_amount,
                DROP COLUMN balance_remaining_cents,
                DROP COLUMN balance_due_on,
                DROP COLUMN balance_state,
                DROP COLUMN balance_observed_at");
        }
    }
};
