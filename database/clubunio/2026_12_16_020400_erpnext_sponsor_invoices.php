<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        DB::connection('clubunio')->statement("ALTER TABLE clubora.sponsor_run_invoices
            ADD COLUMN erp_site_id uuid,
            ADD COLUMN erp_remote_id varchar(140),
            ADD COLUMN erp_remaining_cents bigint,
            ADD CONSTRAINT sponsor_erpnext_document CHECK ((erp_site_id IS NULL AND erp_remote_id IS NULL AND erp_remaining_cents IS NULL)
                OR (erp_site_id IS NOT NULL AND remote_id IS NULL AND contact_id IS NULL)),
            ADD CONSTRAINT sponsor_erpnext_balance CHECK (erp_remaining_cents BETWEEN 0 AND total_cents),
            ADD CONSTRAINT sponsor_erpnext_binding UNIQUE (erp_site_id, erp_remote_id),
            ADD CONSTRAINT sponsor_erpnext_site_fk FOREIGN KEY (tenant_id, erp_site_id) REFERENCES clubora.erpnext_sites(tenant_id, id)");
    }

    public function down(): void
    {
        throw new LogicException('Preserve sponsor invoice bindings and audit evidence.');
    }
};
