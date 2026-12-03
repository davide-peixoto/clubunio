<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';
    public function up(): void
    {
        $db = DB::connection('clubunio');
        $expected = ['https://dev.clubunio.ch'=>'clubunio_dev','https://stage.clubunio.com'=>'clubunio_stage','https://app.clubunio.com'=>'clubunio_prod'][config('app.url')] ?? null;
        if (PHP_SAPI !== 'cli' || !$expected || $db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== $expected) throw new LogicException('Reviewed privacy target required');
        $db->unprepared($this->sql());
    }
    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubora.account_deletion_requests (
 id uuid PRIMARY KEY, tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),
 account_id bigint NOT NULL REFERENCES clubora.accounts(id),
 ticket_id uuid NOT NULL UNIQUE REFERENCES clubora.support_tickets(id),
 created_at timestamptz NOT NULL DEFAULT now(), UNIQUE(tenant_id,account_id)
);
CREATE TABLE clubora.chat_parental_consents (
 tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),
 member_id bigint NOT NULL, parent_link_id bigint NOT NULL REFERENCES clubora.account_member_links(id),
 parent_link_revision integer NOT NULL, allowed boolean NOT NULL,
 revision integer NOT NULL DEFAULT 1 CHECK(revision>0),
 decided_by bigint NOT NULL REFERENCES clubora.accounts(id), decided_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(tenant_id,member_id),
 FOREIGN KEY(tenant_id,member_id) REFERENCES clubora.members(tenant_id,id)
);
REVOKE ALL ON clubora.account_deletion_requests, clubora.chat_parental_consents FROM PUBLIC;
SQL;
    }
    public function down(): void { throw new LogicException('Privacy decisions require a reviewed rollback'); }
};
