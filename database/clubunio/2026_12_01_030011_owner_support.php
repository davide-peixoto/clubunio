<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubora.owner_support_sessions (
 id uuid PRIMARY KEY,
 tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),
 actor_id bigint NOT NULL REFERENCES clubora.accounts(id),
 target_id bigint REFERENCES clubora.accounts(id),
 reason varchar(500) NOT NULL CHECK(length(trim(reason)) BETWEEN 10 AND 500),
 auth_guard varchar(20) NOT NULL CHECK(auth_guard IN ('platform','clubunio')),
 created_at timestamptz NOT NULL DEFAULT now(),
 ended_at timestamptz,
 UNIQUE(tenant_id,actor_id,id)
);
CREATE INDEX owner_support_sessions_actor ON clubora.owner_support_sessions(actor_id) WHERE ended_at IS NULL;
REVOKE ALL ON clubora.owner_support_sessions FROM PUBLIC;

-- Attribution is separate from membership: this table grants NO application access.
CREATE TABLE clubora.tenant_audit_actors (
 tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),
 account_id bigint NOT NULL REFERENCES clubora.accounts(id),
 origin varchar(20) NOT NULL CHECK(origin IN ('membership','owner_support')),
 first_support_session uuid,
 created_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(tenant_id,account_id),
 FOREIGN KEY(tenant_id,account_id,first_support_session)
   REFERENCES clubora.owner_support_sessions(tenant_id,actor_id,id),
 CHECK((origin='membership' AND first_support_session IS NULL)
   OR (origin='owner_support' AND first_support_session IS NOT NULL))
);
LOCK TABLE clubora.tenant_accounts IN SHARE ROW EXCLUSIVE MODE;
INSERT INTO clubora.tenant_audit_actors(tenant_id,account_id,origin)
 SELECT tenant_id,account_id,'membership' FROM clubora.tenant_accounts;
REVOKE ALL ON clubora.tenant_audit_actors FROM PUBLIC;

CREATE FUNCTION clubora.register_member_audit_actor() RETURNS trigger
 LANGUAGE plpgsql SET search_path=pg_catalog,clubora AS $body$
BEGIN
 INSERT INTO clubora.tenant_audit_actors(tenant_id,account_id,origin)
 VALUES(NEW.tenant_id,NEW.account_id,'membership') ON CONFLICT(tenant_id,account_id) DO NOTHING;
 RETURN NEW;
END
$body$;
CREATE TRIGGER tenant_accounts_audit_actor AFTER INSERT OR UPDATE OF tenant_id,account_id
 ON clubora.tenant_accounts FOR EACH ROW EXECUTE FUNCTION clubora.register_member_audit_actor();

CREATE FUNCTION clubora.register_owner_audit_actor() RETURNS trigger
 LANGUAGE plpgsql SET search_path=pg_catalog,clubora AS $body$
BEGIN
 IF NOT EXISTS (SELECT 1 FROM clubora.platform_admins p JOIN clubora.accounts a ON a.id=p.account_id
   WHERE p.account_id=NEW.actor_id AND p.active AND a.active AND NOT a.api_only) THEN
   RAISE EXCEPTION 'Active personal platform administrator required for support attribution';
 END IF;
 IF NEW.target_id IS NULL THEN
   INSERT INTO clubora.tenant_audit_actors(tenant_id,account_id,origin,first_support_session)
   VALUES(NEW.tenant_id,NEW.actor_id,'owner_support',NEW.id) ON CONFLICT(tenant_id,account_id) DO NOTHING;
 END IF;
 RETURN NEW;
END
$body$;
CREATE TRIGGER owner_support_audit_actor AFTER INSERT ON clubora.owner_support_sessions
 FOR EACH ROW EXECUTE FUNCTION clubora.register_owner_audit_actor();
REVOKE ALL ON FUNCTION clubora.register_member_audit_actor(),clubora.register_owner_audit_actor() FROM PUBLIC;

-- Preserve each constraint name, validation, deferrability and ON UPDATE/DELETE
-- policy. Only attribution columns move; recipient/owner membership FKs stay.
DO $body$
DECLARE ref record; definition text;
BEGIN
 FOR ref IN
   SELECT c.oid,c.conname,c.conrelid,src.attname AS actor_column,
     pg_get_constraintdef(c.oid,true) AS definition
   FROM pg_constraint c
   JOIN pg_class t ON t.oid=c.conrelid
   JOIN pg_namespace ns ON ns.oid=t.relnamespace
   JOIN pg_attribute ten ON ten.attrelid=c.conrelid AND ten.attnum=c.conkey[1]
   JOIN pg_attribute src ON src.attrelid=c.conrelid AND src.attnum=c.conkey[2]
   JOIN pg_attribute rten ON rten.attrelid=c.confrelid AND rten.attnum=c.confkey[1]
   JOIN pg_attribute ractor ON ractor.attrelid=c.confrelid AND ractor.attnum=c.confkey[2]
   WHERE c.contype='f' AND c.confrelid='clubora.tenant_accounts'::regclass
     AND ns.nspname IN ('clubora','clubunio') AND cardinality(c.conkey)=2
     AND ten.attname='tenant_id' AND rten.attname='tenant_id' AND ractor.attname='account_id'
     AND (src.attname IN ('actor_id','created_by','updated_by','reviewed_by','requested_by',
       'published_by','preview_by','issued_by','confirmed_by','cancelled_by','imported_by',
       'signed_by','shared_by','reset_by','verified_by','response_reviewed_by','connected_by',
       'recorded_by','approved_by')
       OR (t.relname='guided_commands' AND src.attname='account_id'))
 LOOP
   definition := regexp_replace(ref.definition,'REFERENCES [^ (]+','REFERENCES clubora.tenant_audit_actors');
   EXECUTE format('ALTER TABLE %s DROP CONSTRAINT %I',ref.conrelid::regclass,ref.conname);
   EXECUTE format('ALTER TABLE %s ADD CONSTRAINT %I %s',ref.conrelid::regclass,ref.conname,definition);
 END LOOP;
END
$body$;
SQL;
    }

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (! in_array($db->getDatabaseName(), ['clubunio_dev','clubunio_stage','clubunio_prod'], true)
            && ! \App\ClubUnio\Services\StageMigrationTarget::allows($db)) throw new LogicException('Reviewed ClubUnio database required');
        $db->unprepared($this->sql());
    }

    public function down(): void
    {
        throw new LogicException('Preserve support session history');
    }
};
