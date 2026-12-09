<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function sql(): string
    {
        return <<<'SQL'
ALTER TABLE clubora.club_events ADD COLUMN starts_at timestamptz,
 ADD COLUMN minimum_age smallint CHECK (minimum_age BETWEEN 0 AND 120),
 ADD COLUMN eligibility_configured boolean NOT NULL DEFAULT false,
 ADD COLUMN eligibility_audience text NOT NULL DEFAULT 'all'
 CHECK (eligibility_audience IN ('all','teams'));
CREATE TABLE clubora.event_eligibility_targets (
 tenant_id bigint NOT NULL, event_id bigint NOT NULL, team_season_id bigint NOT NULL,
 PRIMARY KEY(tenant_id,event_id,team_season_id),
 FOREIGN KEY(tenant_id,event_id) REFERENCES clubora.club_events(tenant_id,id),
 FOREIGN KEY(tenant_id,team_season_id) REFERENCES clubora.team_seasons(tenant_id,id)
);
REVOKE ALL ON clubora.event_eligibility_targets FROM PUBLIC;
SQL;
    }

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (! \App\ClubUnio\Services\CampaignMigrationTarget::allows($db)) {
            throw new LogicException('Reviewed event eligibility target required');
        }
        $db->unprepared($this->sql());
    }

    public function down(): void
    {
        throw new LogicException('Retain event eligibility and audit history; reviewed restore required');
    }
};
