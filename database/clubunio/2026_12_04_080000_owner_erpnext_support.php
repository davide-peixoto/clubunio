<?php

use App\ClubUnio\Services\StageMigrationTarget;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';
    public function up(): void
    {
        $db = DB::connection($this->connection);
        if (!StageMigrationTarget::allows($db)) throw new LogicException('Unreviewed database');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.platform_erpnext_customers (
 tenant_id bigint PRIMARY KEY REFERENCES clubora.tenants(id), origin text NOT NULL, reference text NOT NULL,
 customer_id text, status text NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','linked','attention')),
 actor_id bigint NOT NULL REFERENCES clubora.accounts(id), updated_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(origin,reference), UNIQUE(origin,customer_id)
);
CREATE TABLE clubora.support_erpnext_links (
 ticket_id uuid PRIMARY KEY REFERENCES clubora.support_tickets(id), tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),
 origin text NOT NULL, reference text NOT NULL, customer_id text NOT NULL, issue_id text,
 status text NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','linked','attention')),
 last_post_id bigint NOT NULL DEFAULT 0, lease_id uuid, busy_until timestamptz,
 last_sync_at timestamptz, last_attempt_at timestamptz, updated_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(origin,reference), UNIQUE(origin,issue_id)
);
CREATE TABLE clubora.support_erpnext_replies (
 id bigserial PRIMARY KEY, ticket_id uuid NOT NULL REFERENCES clubora.support_tickets(id),
 origin text NOT NULL, remote_id text NOT NULL, body text NOT NULL CHECK(length(body) BETWEEN 1 AND 10000),
 remote_author text NOT NULL, created_at timestamptz NOT NULL, imported_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(origin,remote_id)
);
CREATE INDEX support_erpnext_replies_ticket ON clubora.support_erpnext_replies(ticket_id,id);
SQL);
    }
};
