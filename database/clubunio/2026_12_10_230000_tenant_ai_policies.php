<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';
    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubunio.tenant_ai_policies (
 tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id), feature varchar(60) NOT NULL,
 enabled boolean NOT NULL DEFAULT true, audience varchar(12) NOT NULL DEFAULT 'legacy' CHECK(audience IN ('legacy','all','roles')),
 roles jsonb NOT NULL DEFAULT '[]'::jsonb CHECK(jsonb_typeof(roles)='array'), revision integer NOT NULL DEFAULT 1,
 updated_at timestamptz NOT NULL DEFAULT now(), PRIMARY KEY(tenant_id,feature)
);
CREATE TABLE clubunio.platform_ai_policies (
 feature varchar(60) PRIMARY KEY, enabled boolean NOT NULL DEFAULT false, privacy_reviewed boolean NOT NULL DEFAULT false,
 revision integer NOT NULL DEFAULT 1, actor_id bigint, updated_at timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE clubunio.tenant_ai_usage ADD COLUMN feature varchar(60), ADD COLUMN actor_id bigint;
SQL;
    }
    public function up(): void
    {
        if (!in_array(DB::connection('clubunio')->getDatabaseName(), ['clubunio_dev','clubunio_stage','clubunio_prod'], true)) throw new LogicException('Unexpected AI policy target');
        DB::connection('clubunio')->unprepared($this->sql());
    }
    public function down(): void { throw new LogicException('Retain usage and policy history; reviewed restore required'); }
};
