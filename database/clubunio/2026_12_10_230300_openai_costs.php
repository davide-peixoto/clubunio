<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';
    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubunio.platform_openai_costs_connection (
 id smallint PRIMARY KEY CHECK(id=1), encrypted_key text, key_hash char(64), enabled boolean NOT NULL DEFAULT false,
 revision integer NOT NULL DEFAULT 1, actor_id bigint NOT NULL REFERENCES clubunio.accounts(id), updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE clubunio.platform_openai_cost_statements (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id),
 month char(7) NOT NULL, project_id varchar(100) NOT NULL, currency char(3) NOT NULL CHECK(currency='USD'),
 total_usd varchar(100) NOT NULL, total_microusd bigint NOT NULL, has_credits boolean NOT NULL DEFAULT false,
 fingerprint char(64) NOT NULL, snapshot jsonb NOT NULL, actor_id bigint NOT NULL REFERENCES clubunio.accounts(id),
 created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX platform_openai_cost_statements_lookup ON clubunio.platform_openai_cost_statements(tenant_id,month,project_id,id DESC);
SQL;
    }
    public function up(): void
    {
        if (!in_array(DB::connection('clubunio')->getDatabaseName(), ['clubunio_dev','clubunio_stage','clubunio_prod'], true)) throw new LogicException('Unexpected OpenAI costs target');
        DB::connection('clubunio')->unprepared($this->sql());
    }
    public function down(): void { throw new LogicException('Retain provider statements and credential history; reviewed restore required'); }
};
