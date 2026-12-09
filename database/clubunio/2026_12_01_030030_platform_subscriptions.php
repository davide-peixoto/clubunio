<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubora.platform_subscriptions (
 tenant_id bigint PRIMARY KEY REFERENCES clubora.tenants(id),
 revision integer NOT NULL DEFAULT 1 CHECK(revision > 0),
 status varchar(20) NOT NULL CHECK(status IN ('draft','active','cancelled')),
 starts_on date NOT NULL, renews_on date NOT NULL, cancellation_on date,
 terms jsonb NOT NULL, updated_at timestamptz NOT NULL DEFAULT now(),
 CHECK(renews_on > starts_on),
 CHECK(cancellation_on IS NULL OR cancellation_on >= starts_on),
 CHECK(status <> 'cancelled' OR cancellation_on IS NOT NULL)
);
CREATE TABLE clubora.platform_subscription_versions (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 tenant_id bigint NOT NULL REFERENCES clubora.platform_subscriptions(tenant_id),
 revision integer NOT NULL, actor_id bigint NOT NULL REFERENCES clubora.accounts(id),
 snapshot jsonb NOT NULL, reason varchar(500) NOT NULL, created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(tenant_id,revision)
);
CREATE TABLE clubora.platform_billing_previews (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 tenant_id bigint NOT NULL REFERENCES clubora.platform_subscriptions(tenant_id),
 subscription_revision integer NOT NULL, period_start date NOT NULL, period_end date NOT NULL,
 currency char(3) NOT NULL CHECK(currency IN ('CHF','EUR','USD')),
 total_minor bigint NOT NULL CHECK(total_minor >= 0), snapshot jsonb NOT NULL,
 payment_status varchar(20) NOT NULL DEFAULT 'unpaid' CHECK(payment_status IN ('unpaid','paid','void')),
 actor_id bigint NOT NULL REFERENCES clubora.accounts(id), created_at timestamptz NOT NULL DEFAULT now(),
 FOREIGN KEY(tenant_id,subscription_revision) REFERENCES clubora.platform_subscription_versions(tenant_id,revision),
 UNIQUE(tenant_id,period_start,period_end), CHECK(period_end >= period_start)
);
CREATE INDEX platform_billing_previews_tenant ON clubora.platform_billing_previews(tenant_id,id DESC);
SQL;
    }

    public function up(): void
    {
        $db=DB::connection('clubunio');
        if (!in_array($db->getDatabaseName(),['clubunio_dev','clubunio_stage','clubunio_prod'],true)
            && !\App\ClubUnio\Services\StageMigrationTarget::allows($db)) {
            throw new LogicException('Unreviewed platform subscriptions target');
        }
        $db->unprepared($this->sql());
    }
    public function down(): void { throw new LogicException('Retain subscription and billing history; reviewed restore required'); }
};
