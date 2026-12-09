<?php

use App\ClubUnio\Services\StageMigrationTarget;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if ($db->getDriverName() !== 'pgsql' || (! StageMigrationTarget::allows($db)
            && ! (PHP_SAPI === 'cli' && config('app.url') === 'https://dev.clubunio.ch' && $db->getDatabaseName() === 'clubunio_dev'))) {
            throw new LogicException('Reviewed ClubUnio PostgreSQL required');
        }
        $db->unprepared($this->sql());
    }

    public function sql(): string
    {
        return <<<'SQL'
ALTER TABLE clubora.clubhouse_request_events ADD CONSTRAINT clubhouse_request_events_tenant_identity UNIQUE(tenant_id,id);
CREATE TABLE clubora.clubhouse_notification_intents (
    tenant_id bigint NOT NULL, source_event_id bigint NOT NULL, request_id bigint NOT NULL,
    operation varchar(32) NOT NULL CHECK(operation IN ('created','claim','reply','request_information','confirm','reject','cancel')),
    owner_account_id bigint REFERENCES clubora.accounts(id),
    attempts integer NOT NULL DEFAULT 0 CHECK(attempts>=0), error_code varchar(40),
    created_at timestamptz NOT NULL DEFAULT now(), completed_at timestamptz, last_attempt_at timestamptz,
    PRIMARY KEY(tenant_id,source_event_id),
    FOREIGN KEY(tenant_id,source_event_id) REFERENCES clubora.clubhouse_request_events(tenant_id,id),
    FOREIGN KEY(tenant_id,request_id) REFERENCES clubora.clubhouse_requests(tenant_id,id)
);
CREATE INDEX clubhouse_notification_pending ON clubora.clubhouse_notification_intents(tenant_id,source_event_id) WHERE completed_at IS NULL;
CREATE TABLE clubora.clubhouse_notification_recipients (
    tenant_id bigint NOT NULL, source_event_id bigint NOT NULL, account_id bigint NOT NULL REFERENCES clubora.accounts(id),
    notification_id bigint NOT NULL REFERENCES clubora.notifications(id),
    PRIMARY KEY(tenant_id,source_event_id,account_id), UNIQUE(notification_id),
    FOREIGN KEY(tenant_id,source_event_id) REFERENCES clubora.clubhouse_notification_intents(tenant_id,source_event_id)
);
REVOKE ALL ON clubora.clubhouse_notification_intents, clubora.clubhouse_notification_recipients FROM PUBLIC;
CREATE TABLE clubora.clubhouse_push_capabilities (
    binding_id uuid PRIMARY KEY, account_id bigint NOT NULL, device_id uuid NOT NULL, session_id uuid NOT NULL,
    device_revision integer NOT NULL CHECK(device_revision>0), binding_revision integer NOT NULL CHECK(binding_revision>0),
    created_at timestamptz NOT NULL DEFAULT now(),
    FOREIGN KEY(binding_id,account_id,device_id) REFERENCES clubora.mobile_push_bindings(id,account_id,device_id),
    FOREIGN KEY(session_id,account_id) REFERENCES clubora.mobile_sessions(id,account_id)
);
REVOKE ALL ON clubora.clubhouse_push_capabilities FROM PUBLIC;
-- Extend installed enum checks rather than replacing them with an obsolete literal list.
DO $migration$
DECLARE target record; rule record; column_number smallint;
BEGIN
    FOR target IN SELECT * FROM (VALUES
        ('mobile_push_outbox','kind'), ('mobile_inbox','kind'), ('notifications','object_type')
    ) AS targets(table_name,column_name) LOOP
        SELECT attnum INTO STRICT column_number FROM pg_attribute
            WHERE attrelid=to_regclass('clubora.'||target.table_name) AND attname=target.column_name AND NOT attisdropped;
        FOR rule IN SELECT conname, conkey, pg_get_expr(conbin,conrelid) AS expression
            FROM pg_constraint WHERE conrelid=to_regclass('clubora.'||target.table_name) AND contype='c' AND column_number=ANY(conkey)
        LOOP
            IF rule.conkey <> ARRAY[column_number]::smallint[] THEN
                RAISE EXCEPTION 'Mixed kind check % requires reviewed extension', rule.conname;
            END IF;
            EXECUTE format('ALTER TABLE clubora.%I DROP CONSTRAINT %I',target.table_name,rule.conname);
            EXECUTE format('ALTER TABLE clubora.%I ADD CONSTRAINT %I CHECK ((%s) OR %I = %L)',
                target.table_name,rule.conname,rule.expression,target.column_name,'clubhouse_request');
        END LOOP;
    END LOOP;
END $migration$;
SQL;
    }

    public function down(): void
    {
        throw new LogicException('Preserve notification intent and delivery evidence; reviewed restore required');
    }
};
