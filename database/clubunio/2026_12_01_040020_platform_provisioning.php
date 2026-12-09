<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubora.platform_domain_plans (
 id uuid PRIMARY KEY, tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),
 host varchar(253) NOT NULL UNIQUE, revision integer NOT NULL DEFAULT 1 CHECK(revision>0),
 state varchar(24) NOT NULL DEFAULT 'ownership_pending' CHECK(state IN ('ownership_pending','ready','active','attention','rolled_back')),
 challenge varchar(128) NOT NULL, challenge_expires_at timestamptz NOT NULL,
 config_hash char(64) NOT NULL, checks jsonb NOT NULL DEFAULT '{}', resources jsonb NOT NULL DEFAULT '{}',
 actor_id bigint NOT NULL REFERENCES clubora.accounts(id), created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(tenant_id,id)
);
CREATE TABLE clubora.platform_domain_jobs (
 id uuid PRIMARY KEY, tenant_id bigint NOT NULL, plan_id uuid NOT NULL,
 idempotency_key uuid NOT NULL, action varchar(32) NOT NULL,
 state varchar(16) NOT NULL CHECK(state IN ('running','pass','fail','attention','unconfigured')),
 code varchar(64) NOT NULL, config_hash char(64) NOT NULL, metadata jsonb NOT NULL DEFAULT '{}',
 actor_id bigint NOT NULL REFERENCES clubora.accounts(id), created_at timestamptz NOT NULL DEFAULT now(), completed_at timestamptz,
 FOREIGN KEY(tenant_id,plan_id) REFERENCES clubora.platform_domain_plans(tenant_id,id), UNIQUE(tenant_id,idempotency_key)
);
CREATE INDEX platform_domain_jobs_history ON clubora.platform_domain_jobs(plan_id,created_at DESC);
CREATE UNIQUE INDEX platform_domain_one_running ON clubora.platform_domain_jobs(plan_id) WHERE state='running';
CREATE TABLE clubora.platform_provider_checks (
 tenant_id bigint NOT NULL REFERENCES clubora.tenants(id), kind varchar(12) NOT NULL CHECK(kind IN ('smtp','openai','domain')),
 revision integer NOT NULL DEFAULT 1, configuration_revision varchar(128) NOT NULL,
 state varchar(16) NOT NULL CHECK(state IN ('unconfigured','pending','pass','fail')),
 code varchar(64) NOT NULL, metadata jsonb NOT NULL DEFAULT '{}', actor_id bigint NOT NULL REFERENCES clubora.accounts(id),
 checked_at timestamptz, valid_until timestamptz, updated_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(tenant_id,kind)
);
REVOKE ALL ON clubora.platform_domain_plans,clubora.platform_domain_jobs,clubora.platform_provider_checks FROM PUBLIC;
SQL;
    }

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (! in_array($db->getDatabaseName(), ['clubunio_dev','clubunio_stage','clubunio_prod'], true)
            && ! \App\ClubUnio\Services\StageMigrationTarget::allows($db)) throw new LogicException('Reviewed ClubUnio target required');
        $db->unprepared($this->sql());
    }

    public function down(): void { throw new LogicException('Preserve domain ownership, jobs and provider evidence'); }
};
