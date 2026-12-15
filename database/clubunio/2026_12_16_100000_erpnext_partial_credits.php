<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        DB::connection('clubunio')->statement("ALTER TABLE clubora.erpnext_invoice_transfers
            ADD COLUMN credit_amount_cents bigint,
            ADD COLUMN credit_settlement_mode varchar(8),
            DROP CONSTRAINT erpnext_invoice_transfers_state_check,
            DROP CONSTRAINT erpnext_invoice_transfers_balance_observation,
            DROP CONSTRAINT erpnext_invoice_transfers_credit_identity,
            ADD CONSTRAINT erpnext_invoice_transfers_state_check
                CHECK (state IN ('pending','draft','open','part_paid','paid','cancelled','credited','part_credited')),
            ADD CONSTRAINT erpnext_invoice_transfers_balance_observation
                CHECK ((balance_observed_at IS NULL AND balance_state IS NULL
                        AND balance_due_on IS NULL AND balance_remaining_cents IS NULL)
                    OR (balance_observed_at IS NOT NULL AND balance_state IS NOT NULL
                        AND balance_state IN ('draft','open','part_paid','paid','cancelled','credited','part_credited'))),
            ADD CONSTRAINT erpnext_invoice_transfers_credit_identity
                CHECK ((credit_remote_id IS NOT NULL) = (state IN ('credited','part_credited'))
                    AND (credit_remote_id IS NULL OR credit_requested_on IS NOT NULL)
                    AND ((credit_amount_cents IS NULL AND credit_settlement_mode IS NULL)
                        OR (credit_requested_on IS NOT NULL AND credit_amount_cents IS NOT NULL
                            AND credit_amount_cents > 0 AND credit_amount_cents <= total_cents
                            AND credit_settlement_mode IS NOT NULL AND credit_settlement_mode IN ('invoice','customer'))))");
    }

    public function down(): void
    {
        $db = DB::connection('clubunio');
        if ($db->table('clubora.erpnext_invoice_transfers')->whereNotNull('credit_amount_cents')->exists()) {
            throw new LogicException('Resolve existing ERPNext partial or customer credits before removing their bindings.');
        }
        $db->statement("ALTER TABLE clubora.erpnext_invoice_transfers
            DROP CONSTRAINT erpnext_invoice_transfers_state_check,
            DROP CONSTRAINT erpnext_invoice_transfers_balance_observation,
            DROP CONSTRAINT erpnext_invoice_transfers_credit_identity,
            DROP COLUMN credit_amount_cents,
            DROP COLUMN credit_settlement_mode,
            ADD CONSTRAINT erpnext_invoice_transfers_state_check
                CHECK (state IN ('pending','draft','open','part_paid','paid','cancelled','credited')),
            ADD CONSTRAINT erpnext_invoice_transfers_balance_observation
                CHECK ((balance_observed_at IS NULL AND balance_state IS NULL
                        AND balance_due_on IS NULL AND balance_remaining_cents IS NULL)
                    OR (balance_observed_at IS NOT NULL AND balance_state IS NOT NULL
                        AND balance_state IN ('draft','open','part_paid','paid','cancelled','credited'))),
            ADD CONSTRAINT erpnext_invoice_transfers_credit_identity
                CHECK ((credit_remote_id IS NOT NULL) = (state = 'credited')
                    AND (credit_remote_id IS NULL OR credit_requested_on IS NOT NULL))");
    }
};
