<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection='clubunio';
    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubora.platform_tenant_smtp (
 tenant_id bigint PRIMARY KEY REFERENCES clubora.tenants(id),
 revision integer NOT NULL DEFAULT 1 CHECK(revision>0),
 enabled boolean NOT NULL DEFAULT false,
 encrypted_config text NOT NULL, actor_id bigint NOT NULL REFERENCES clubora.accounts(id),
 updated_at timestamptz NOT NULL DEFAULT now()
);
SQL;
    }
    public function up(): void
    {
        $db=DB::connection('clubunio');
        if (!in_array($db->getDatabaseName(),['clubunio_dev','clubunio_stage','clubunio_prod'],true)
            && !\App\ClubUnio\Services\StageMigrationTarget::allows($db)) throw new LogicException('Unreviewed tenant SMTP target');
        $db->unprepared($this->sql());
    }
    public function down(): void { throw new LogicException('Preserve encrypted configuration and audit; reviewed restore required'); }
};
