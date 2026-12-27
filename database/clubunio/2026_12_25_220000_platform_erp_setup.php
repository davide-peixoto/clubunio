<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\ClubUnio\Services\StageMigrationTarget;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (!StageMigrationTarget::isStage($db)) throw new LogicException('Stage only');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.platform_erp_setup (
 tenant_id bigint PRIMARY KEY REFERENCES clubora.tenants(id),
 request_id uuid UNIQUE NOT NULL, revision integer NOT NULL,
 provider varchar(16) NOT NULL, step smallint NOT NULL CHECK (step BETWEEN 1 AND 11),
 payload text NOT NULL, site uuid UNIQUE, evidence jsonb NOT NULL,
 updated_by bigint NOT NULL REFERENCES clubora.accounts(id), updated_at timestamp NOT NULL
);
REVOKE ALL ON clubora.platform_erp_setup FROM PUBLIC;
SQL);
    }
};
