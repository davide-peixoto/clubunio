<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubunio.platform_ai_tariffs (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id), revision integer NOT NULL,
 effective_month char(7) NOT NULL, currency char(3) NOT NULL CHECK(currency='CHF'),
 markup_bps integer NOT NULL CHECK(markup_bps BETWEEN 0 AND 100000),
 included_microusd bigint NOT NULL CHECK(included_microusd BETWEEN 0 AND 20000000000),
 fx_chf_per_usd_ppm integer NOT NULL CHECK(fx_chf_per_usd_ppm BETWEEN 1 AND 2000000),
 fx_source varchar(250) NOT NULL, actor_id bigint NOT NULL REFERENCES clubunio.accounts(id),
 reason varchar(500) NOT NULL, created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(tenant_id,revision), UNIQUE(tenant_id,effective_month)
);
CREATE TABLE clubunio.platform_ai_reconciliations (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id), month char(7) NOT NULL,
 provider_reference varchar(250) NOT NULL, evidence_sha256 char(64) NOT NULL,
 usage_microusd bigint NOT NULL CHECK(usage_microusd BETWEEN 0 AND 10000000000),
 storage_microusd bigint NOT NULL CHECK(storage_microusd BETWEEN 0 AND 10000000000),
 snapshot jsonb NOT NULL, fingerprint char(64) NOT NULL,
 actor_id bigint NOT NULL REFERENCES clubunio.accounts(id), reason varchar(500) NOT NULL,
 created_at timestamptz NOT NULL DEFAULT now(), UNIQUE(tenant_id,month)
);
CREATE TABLE clubunio.platform_ai_billing_previews (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id), month char(7) NOT NULL,
 tariff_id bigint NOT NULL REFERENCES clubunio.platform_ai_tariffs(id),
 reconciliation_id bigint NOT NULL REFERENCES clubunio.platform_ai_reconciliations(id),
 currency char(3) NOT NULL CHECK(currency='CHF'), total_minor bigint NOT NULL CHECK(total_minor>=0),
 snapshot jsonb NOT NULL, fingerprint char(64) NOT NULL,
 actor_id bigint NOT NULL REFERENCES clubunio.accounts(id), created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(tenant_id,month)
);
CREATE TABLE clubunio.platform_ai_invoice_deliveries (
 preview_id bigint PRIMARY KEY REFERENCES clubunio.platform_ai_billing_previews(id),
 tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id), origin varchar(250) NOT NULL,
 reference varchar(140) NOT NULL UNIQUE, customer_id varchar(140) NOT NULL,
 company varchar(140) NOT NULL, item_code varchar(140) NOT NULL,
 status varchar(20) NOT NULL CHECK(status IN ('sending','attention','drafted')),
 lease_id uuid, invoice_id varchar(140), actor_id bigint NOT NULL REFERENCES clubunio.accounts(id),
 created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
);
SQL;
    }

    public function up(): void
    {
        if (!in_array(DB::connection('clubunio')->getDatabaseName(), ['clubunio_dev','clubunio_stage','clubunio_prod'], true)) {
            throw new LogicException('Unexpected AI billing target');
        }
        DB::connection('clubunio')->unprepared($this->sql());
    }

    public function down(): void { throw new LogicException('Retain AI tariff, reconciliation and invoice history; reviewed restore required'); }
};
