<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        DB::connection('clubunio')->statement("ALTER TABLE clubora.erpnext_expense_transfers
            ADD COLUMN credit_requested_on date,
            ADD COLUMN credit_remote_id varchar(140),
            DROP CONSTRAINT erpnext_expense_transfers_state_check,
            DROP CONSTRAINT erpnext_expense_transfers_balance_observation,
            ADD CONSTRAINT erpnext_expense_transfers_state_check
                CHECK (state IN ('pending','draft','open','part_paid','paid','cancelled','credited')),
            ADD CONSTRAINT erpnext_expense_transfers_balance_observation
                CHECK ((balance_observed_at IS NULL AND balance_state IS NULL
                        AND balance_due_on IS NULL AND balance_remaining_cents IS NULL)
                    OR (balance_observed_at IS NOT NULL AND balance_state IS NOT NULL
                        AND balance_state IN ('draft','open','part_paid','paid','cancelled','credited'))),
            ADD CONSTRAINT erpnext_expense_transfers_credit_identity
                CHECK ((credit_remote_id IS NOT NULL) = (state = 'credited')
                    AND (credit_remote_id IS NULL OR credit_requested_on IS NOT NULL))");
    }

    public function down(): void
    {
        $db = DB::connection('clubunio');
        if ($db->table('clubora.erpnext_expense_transfers')->whereNotNull('credit_requested_on')->exists()) {
            throw new LogicException('Resolve the existing ERPNext supplier credit requests before removing their bindings.');
        }
        $db->statement("ALTER TABLE clubora.erpnext_expense_transfers
            DROP CONSTRAINT erpnext_expense_transfers_credit_identity,
            DROP CONSTRAINT erpnext_expense_transfers_state_check,
            DROP CONSTRAINT erpnext_expense_transfers_balance_observation,
            DROP COLUMN credit_remote_id,
            DROP COLUMN credit_requested_on,
            ADD CONSTRAINT erpnext_expense_transfers_state_check
                CHECK (state IN ('pending','draft','open','part_paid','paid','cancelled')),
            ADD CONSTRAINT erpnext_expense_transfers_balance_observation
                CHECK ((balance_observed_at IS NULL AND balance_state IS NULL
                        AND balance_due_on IS NULL AND balance_remaining_cents IS NULL)
                    OR (balance_observed_at IS NOT NULL AND balance_state IS NOT NULL
                        AND balance_state IN ('draft','open','part_paid','paid','cancelled')))");
    }
};
