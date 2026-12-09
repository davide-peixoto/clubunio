<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';
    public function up(): void
    {
        if (!\App\ClubUnio\Services\StageMigrationTarget::allows(DB::connection('clubunio'))) throw new LogicException('Reviewed ClubUnio database required');
        DB::connection('clubunio')->unprepared(<<<'SQL'
CREATE TABLE clubora.platform_onboarding (
 tenant_id bigint PRIMARY KEY REFERENCES clubora.tenants(id), revision integer NOT NULL DEFAULT 0,
 checklist jsonb NOT NULL DEFAULT '{}', contact_name varchar(200), contact_email varchar(254),
 updated_by bigint NOT NULL REFERENCES clubora.accounts(id), updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE clubora.platform_imports (
 id uuid PRIMARY KEY, tenant_id bigint NOT NULL REFERENCES clubora.tenants(id), actor_id bigint NOT NULL REFERENCES clubora.accounts(id),
 kind varchar(40) NOT NULL, fingerprint varchar(64) NOT NULL, status varchar(20) NOT NULL CHECK(status IN ('preview','applied')),
 payload text NOT NULL, mapping jsonb NOT NULL, result jsonb, created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
 applied_at timestamp, UNIQUE(tenant_id,kind,fingerprint)
);
CREATE INDEX platform_imports_tenant_recent ON clubora.platform_imports(tenant_id,created_at DESC);
REVOKE ALL ON clubora.platform_onboarding,clubora.platform_imports FROM PUBLIC;
SQL);
    }
    public function down(): void { throw new LogicException('Reviewed restore required; preserve import provenance.'); }
};
