<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        DB::connection('clubunio')->statement("ALTER TABLE clubora.erpnext_invoice_transfers
            ADD COLUMN credit_original_open_cents bigint,
            ADD COLUMN credit_receipt_sha256 varchar(64),
            DROP CONSTRAINT erpnext_invoice_transfers_credit_identity,
            ADD CONSTRAINT erpnext_invoice_transfers_credit_identity
                CHECK ((credit_remote_id IS NOT NULL) = (state IN ('credited','part_credited'))
                    AND (credit_remote_id IS NULL OR credit_requested_on IS NOT NULL)
                    AND ((credit_amount_cents IS NULL AND credit_settlement_mode IS NULL)
                        OR (credit_requested_on IS NOT NULL AND credit_amount_cents IS NOT NULL
                            AND credit_amount_cents > 0 AND credit_amount_cents <= total_cents
                            AND credit_settlement_mode IS NOT NULL AND credit_settlement_mode IN ('invoice','customer','mixed')))
                    AND (CASE WHEN credit_settlement_mode = 'mixed'
                        THEN credit_original_open_cents IS NOT NULL AND credit_original_open_cents > 0
                            AND credit_original_open_cents < total_cents AND credit_receipt_sha256 IS NOT NULL
                            AND credit_receipt_sha256 ~ '^[0-9a-f]{64}$'
                        ELSE credit_original_open_cents IS NULL AND credit_receipt_sha256 IS NULL END))");
    }

    public function down(): void
    {
        $db = DB::connection('clubunio');
        if ($db->table('clubora.erpnext_invoice_transfers')->where('credit_settlement_mode', 'mixed')->exists()) {
            throw new LogicException('Resolve partially settled ERPNext credit bindings before removing them.');
        }
        $db->statement("ALTER TABLE clubora.erpnext_invoice_transfers
            DROP CONSTRAINT erpnext_invoice_transfers_credit_identity,
            DROP COLUMN credit_original_open_cents,
            DROP COLUMN credit_receipt_sha256,
            ADD CONSTRAINT erpnext_invoice_transfers_credit_identity
                CHECK ((credit_remote_id IS NOT NULL) = (state IN ('credited','part_credited'))
                    AND (credit_remote_id IS NULL OR credit_requested_on IS NOT NULL)
                    AND ((credit_amount_cents IS NULL AND credit_settlement_mode IS NULL)
                        OR (credit_requested_on IS NOT NULL AND credit_amount_cents IS NOT NULL
                            AND credit_amount_cents > 0 AND credit_amount_cents <= total_cents
                            AND credit_settlement_mode IS NOT NULL AND credit_settlement_mode IN ('invoice','customer'))))");
    }
};
