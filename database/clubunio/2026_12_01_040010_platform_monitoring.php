<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection='clubunio';
    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubora.platform_monitor_batches (
 id uuid PRIMARY KEY, source varchar(50) NOT NULL, environment varchar(5) NOT NULL CHECK(environment IN ('dev','stage','prod')),
 observed_at timestamptz NOT NULL, received_at timestamptz NOT NULL DEFAULT now(), fingerprint char(64) NOT NULL
);
CREATE INDEX platform_monitor_batch_time ON clubora.platform_monitor_batches(environment,source,observed_at DESC);
CREATE TABLE clubora.platform_monitor_samples (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, batch_id uuid NOT NULL REFERENCES clubora.platform_monitor_batches(id),
 source varchar(50) NOT NULL, environment varchar(5) NOT NULL CHECK(environment IN ('dev','stage','prod')),
 metric varchar(50) NOT NULL, value double precision, state varchar(12) NOT NULL CHECK(state IN ('ok','failed','unknown')),
 observed_at timestamptz NOT NULL, UNIQUE(batch_id,metric)
);
CREATE INDEX platform_monitor_sample_time ON clubora.platform_monitor_samples(environment,source,metric,observed_at DESC);
CREATE TABLE clubora.platform_monitor_alerts (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, source varchar(50) NOT NULL,
 environment varchar(5) NOT NULL CHECK(environment IN ('dev','stage','prod')), metric varchar(50) NOT NULL,
 state varchar(12) NOT NULL CHECK(state IN ('active','resolved')), value double precision, threshold double precision,
 opened_at timestamptz NOT NULL, resolved_at timestamptz,
 acknowledged_at timestamptz, acknowledged_by bigint REFERENCES clubora.accounts(id),
 CHECK((state='active' AND resolved_at IS NULL) OR (state='resolved' AND resolved_at IS NOT NULL))
);
CREATE UNIQUE INDEX platform_monitor_one_active ON clubora.platform_monitor_alerts(environment,source,metric) WHERE state='active';
CREATE TABLE clubora.platform_monitor_states (
 environment varchar(5) NOT NULL CHECK(environment IN ('dev','stage','prod')), source varchar(50) NOT NULL,
 metric varchar(50) NOT NULL, last_seen timestamptz, last_value double precision, registered_at timestamptz NOT NULL DEFAULT now(),
 bad_count integer NOT NULL DEFAULT 0 CHECK(bad_count>=0), good_count integer NOT NULL DEFAULT 0 CHECK(good_count>=0),
 active_alert_id bigint REFERENCES clubora.platform_monitor_alerts(id), PRIMARY KEY(environment,source,metric)
);
CREATE TABLE clubora.platform_monitor_notifications (
 id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, alert_id bigint NOT NULL REFERENCES clubora.platform_monitor_alerts(id),
 kind varchar(12) NOT NULL CHECK(kind IN ('opened','resolved')), created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(alert_id,kind)
);
REVOKE ALL ON clubora.platform_monitor_batches,clubora.platform_monitor_samples,clubora.platform_monitor_states,
 clubora.platform_monitor_alerts,clubora.platform_monitor_notifications FROM PUBLIC;
SQL;
    }
    public function up(): void
    {
        $db=DB::connection('clubunio');
        if (!in_array($db->getDatabaseName(),['clubunio_dev','clubunio_stage','clubunio_prod'],true)
            && !\App\ClubUnio\Services\StageMigrationTarget::allows($db)) throw new LogicException('Unreviewed monitoring target');
        $db->unprepared($this->sql());
    }
    public function down(): void { throw new LogicException('Retain monitoring incidents and audit; reviewed restore required'); }
};
