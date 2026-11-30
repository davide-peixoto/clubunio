<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubora.platform_operation_records (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 tenant_id bigint REFERENCES clubora.tenants(id), actor_id bigint NOT NULL REFERENCES clubora.accounts(id),
 environment varchar(5) NOT NULL CHECK(environment IN ('dev','stage','prod')),
 kind varchar(30) NOT NULL CHECK(kind IN ('availability','backup','restore','certificate','release','queue','storage','cost')),
 status varchar(12) NOT NULL CHECK(status IN ('ok','attention','failed','unknown')),
 title varchar(160) NOT NULL, evidence text NOT NULL,
 observed_at timestamptz NOT NULL, valid_until timestamptz NOT NULL,
 amount_minor bigint CHECK(amount_minor BETWEEN 0 AND 100000000000), currency char(3),
 period_month date, created_at timestamptz NOT NULL DEFAULT now(),
 CHECK(valid_until > observed_at),
 CHECK((kind = 'cost' AND amount_minor IS NOT NULL AND currency IS NOT NULL AND currency IN ('CHF','EUR','USD') AND period_month IS NOT NULL AND extract(day FROM period_month) = 1)
   OR (kind <> 'cost' AND amount_minor IS NULL AND currency IS NULL AND period_month IS NULL))
);
CREATE INDEX platform_operation_recent ON clubora.platform_operation_records(environment,kind,id DESC);
CREATE INDEX platform_operation_tenant ON clubora.platform_operation_records(tenant_id,id DESC);
SQL;
    }

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (!in_array($db->getDatabaseName(), ['clubunio_dev','clubunio_stage','clubunio_prod'], true)
            && !\App\ClubUnio\Services\StageMigrationTarget::allows($db)) {
            throw new LogicException('Unreviewed platform operations target');
        }
        $db->unprepared($this->sql());
    }

    public function down(): void
    {
        throw new LogicException('Preserve operational evidence and audit; reviewed restore required.');
    }
};
