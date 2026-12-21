<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        DB::connection('clubunio')->unprepared(<<<'SQL'
CREATE TABLE clubora.expense_accounting_work (
    tenant_id bigint NOT NULL,
    expense_id bigint PRIMARY KEY,
    actor_id bigint NOT NULL REFERENCES clubora.accounts(id),
    source_revision integer NOT NULL,
    provider text NOT NULL CHECK (provider IN ('bexio', 'erpnext')),
    state text NOT NULL CHECK (state IN ('queued', 'sending', 'checking', 'attention', 'paid')),
    remote_id text,
    linked_at timestamptz,
    attachment_ids jsonb NOT NULL DEFAULT '[]',
    attempted_at timestamptz,
    FOREIGN KEY (tenant_id, expense_id) REFERENCES clubora.expenses(tenant_id, id)
);
CREATE INDEX expense_accounting_work_due ON clubora.expense_accounting_work (state, attempted_at, expense_id);
SQL);
    }

    public function down(): void
    {
        throw new LogicException('Reviewed restore required to preserve transfer records.');
    }
};
