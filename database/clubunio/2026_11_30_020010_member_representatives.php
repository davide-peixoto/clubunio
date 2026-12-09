<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        $expected = ['https://dev.clubunio.ch' => 'clubunio_dev', 'https://stage.clubunio.com' => 'clubunio_stage', 'https://app.clubunio.com' => 'clubunio_prod'][config('app.url')] ?? null;
        if (PHP_SAPI !== 'cli' || ! $expected || $db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== $expected) {
            throw new LogicException('Reviewed representatives target required');
        }
        $db->unprepared($this->sql());
    }

    public function sql(): string
    {
        return <<<'SQL'
CREATE TABLE clubora.representative_relation_types (
 id bigserial PRIMARY KEY, tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),
 code varchar(64) NOT NULL, name_de varchar(255) NOT NULL, name_en varchar(255) NOT NULL,
 active boolean NOT NULL DEFAULT true, revision integer NOT NULL DEFAULT 1 CHECK(revision>0),
 created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(tenant_id,code), UNIQUE(tenant_id,id)
);
INSERT INTO clubora.representative_relation_types(tenant_id,code,name_de,name_en)
 SELECT t.id,v.code,v.de,v.en FROM clubora.tenants t CROSS JOIN (VALUES
 ('mother','Mutter','Mother'),('father','Vater','Father'),
 ('grandmother','Grossmutter','Grandmother'),('grandfather','Grossvater','Grandfather'),
 ('foster_family','Pflegefamilie','Foster family'),('organisation','Organisation/Heim','Organisation/home'),
 ('authorized_contact','Weitere berechtigte Kontaktperson','Other authorised contact')
 ) AS v(code,de,en);
CREATE TABLE clubora.canonical_contacts (
 id bigserial PRIMARY KEY, tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),
 kind varchar(16) NOT NULL CHECK(kind IN ('person','organisation')),
 name varchar(255) NOT NULL CHECK(btrim(name)<>''), contact_name varchar(255),
 email varchar(254), login_email varchar(254), mobile varchar(50),
 revision integer NOT NULL DEFAULT 1 CHECK(revision>0),
 created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(tenant_id,id), CHECK(kind='person' OR nullif(btrim(contact_name),'') IS NOT NULL),
 CHECK(login_email IS NULL OR login_email=lower(btrim(login_email))),
 CHECK(kind='person' OR login_email IS NULL OR email IS NULL OR login_email<>email)
);
CREATE INDEX canonical_contacts_login_email ON clubora.canonical_contacts(login_email,tenant_id);
CREATE TABLE clubora.member_representatives (
 id bigserial PRIMARY KEY, tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),
 member_id bigint NOT NULL, contact_id bigint NOT NULL,
 relation_type_id bigint NOT NULL, is_legal boolean NOT NULL DEFAULT false,
 right_view boolean NOT NULL DEFAULT true, right_schedule boolean NOT NULL DEFAULT false,
 right_documents boolean NOT NULL DEFAULT false, right_billing boolean NOT NULL DEFAULT false,
 right_update boolean NOT NULL DEFAULT false,
 valid_from date, valid_until date, login_enabled boolean NOT NULL DEFAULT false,
 state varchar(16) NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','approved','revoked')),
 revision integer NOT NULL DEFAULT 1 CHECK(revision>0),
 approved_by bigint, approved_at timestamptz,
 registration_id bigint,
 created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(tenant_id,id), UNIQUE(tenant_id,member_id,id),
 FOREIGN KEY(tenant_id,member_id) REFERENCES clubora.members(tenant_id,id),
 FOREIGN KEY(tenant_id,registration_id) REFERENCES clubora.registrations(tenant_id,id),
 FOREIGN KEY(tenant_id,approved_by) REFERENCES clubora.tenant_accounts(tenant_id,account_id),
 FOREIGN KEY(tenant_id,contact_id) REFERENCES clubora.canonical_contacts(tenant_id,id),
 FOREIGN KEY(tenant_id,relation_type_id) REFERENCES clubora.representative_relation_types(tenant_id,id),
 CHECK(valid_until IS NULL OR valid_from IS NULL OR valid_until>=valid_from),
 CHECK(state<>'approved' OR (approved_by IS NOT NULL AND approved_at IS NOT NULL))
);
CREATE INDEX member_representatives_member ON clubora.member_representatives(tenant_id,member_id,state);
ALTER TABLE clubora.account_member_links ADD COLUMN representative_id bigint,
 ADD CONSTRAINT account_member_links_representative_fk FOREIGN KEY(tenant_id,member_id,representative_id)
 REFERENCES clubora.member_representatives(tenant_id,member_id,id),
 ADD CONSTRAINT account_member_links_representative_kind CHECK(representative_id IS NULL OR kind='parent');
CREATE INDEX account_member_links_representative ON clubora.account_member_links(representative_id) WHERE representative_id IS NOT NULL;
REVOKE ALL ON clubora.canonical_contacts,clubora.member_representatives,clubora.representative_relation_types FROM PUBLIC;
SQL;
    }

    public function down(): void { throw new LogicException('Representatives require a reviewed additive rollback.'); }
};
