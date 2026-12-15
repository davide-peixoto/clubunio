<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        DB::connection('clubunio')->statement("CREATE TABLE clubora.erpnext_invoice_smtp_attempts (
            tenant_id bigint NOT NULL,
            invoice_id bigint NOT NULL,
            attempt smallint NOT NULL CHECK (attempt BETWEEN 0 AND 3),
            message_id uuid NOT NULL UNIQUE,
            recipient_hash char(64) NOT NULL,
            pdf_sha256 char(64) NOT NULL,
            state varchar(9) NOT NULL CHECK (state IN ('sending', 'accepted', 'uncertain')),
            claimed_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
            accepted_at timestamptz,
            CHECK ((state = 'accepted') = (accepted_at IS NOT NULL)),
            PRIMARY KEY (tenant_id, invoice_id, attempt),
            FOREIGN KEY (tenant_id, invoice_id) REFERENCES clubora.invoices(tenant_id, id)
        )");
    }

    public function down(): void
    {
        DB::connection('clubunio')->statement('DROP TABLE clubora.erpnext_invoice_smtp_attempts');
    }
};
