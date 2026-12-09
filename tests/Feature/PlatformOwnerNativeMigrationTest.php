<?php

namespace Tests\Feature;

use App\ClubUnio\Services\StageMigrationTarget;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Opt-in, disposable PostgreSQL only. All DDL and fixtures roll back together. */
class PlatformOwnerNativeMigrationTest extends TestCase
{
    private ?Connection $ownerDb = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('CLUBUNIO_OWNER_NATIVE_TEST') !== '1') $this->markTestSkipped('Set explicit disposable PostgreSQL owner test opt-in.');
        $database = getenv('OWNER_TEST_PG_DATABASE') ?: '';
        $this->assertSame('clubunio_owner_stage',$database,'Only the dedicated disposable owner test database is allowed.');
        $this->assertContains('pgsql',\PDO::getAvailableDrivers(),'Native CI test requires pdo_pgsql.');
        config(['database.connections.clubunio'=>[
            'driver'=>'pgsql','host'=>getenv('OWNER_TEST_PG_HOST') ?: '127.0.0.1',
            'port'=>getenv('OWNER_TEST_PG_PORT') ?: 5432,'database'=>$database,
            'username'=>getenv('OWNER_TEST_PG_USERNAME') ?: 'postgres','password'=>getenv('OWNER_TEST_PG_PASSWORD') ?: '',
            'charset'=>'utf8','prefix'=>'','search_path'=>'public','sslmode'=>'prefer',
        ]]);
        DB::purge('clubunio');
        $this->ownerDb = DB::connection('clubunio');
        $this->assertSame($database,$this->ownerDb->selectOne('SELECT current_database() AS name')->name);
        $this->assertFalse((bool)$this->ownerDb->selectOne("SELECT EXISTS(SELECT 1 FROM pg_namespace WHERE nspname='clubora') AS present")->present,'Disposable database must have no existing ClubUnio schema.');
        StageMigrationTarget::authorize($this->ownerDb,$database);
        $this->ownerDb->beginTransaction();
        $this->ownerDb->unprepared(<<<'SQL'
CREATE SCHEMA clubora;
CREATE TABLE clubora.accounts (id bigint PRIMARY KEY, username text, display_name text, active boolean NOT NULL DEFAULT true, api_only boolean NOT NULL DEFAULT false);
CREATE TABLE clubora.tenants (id bigint PRIMARY KEY, name text, slug text);
CREATE TABLE clubora.tenant_accounts (tenant_id bigint NOT NULL REFERENCES clubora.tenants(id), account_id bigint NOT NULL REFERENCES clubora.accounts(id), role text NOT NULL, PRIMARY KEY(tenant_id,account_id));
CREATE TABLE clubora.platform_admins (account_id bigint PRIMARY KEY REFERENCES clubora.accounts(id), active boolean NOT NULL DEFAULT true);
CREATE TABLE clubora.platform_changes (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, actor_id bigint NOT NULL REFERENCES clubora.accounts(id), tenant_id bigint REFERENCES clubora.tenants(id), action varchar(60) NOT NULL, details jsonb NOT NULL, created_at timestamptz NOT NULL DEFAULT now());
CREATE TABLE clubora.tenant_settings (id bigint PRIMARY KEY, tenant_id bigint NOT NULL REFERENCES clubora.tenants(id), UNIQUE(tenant_id,id));
CREATE TABLE clubora.object_changes (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, tenant_id bigint NOT NULL, actor_id bigint NOT NULL, object_type text NOT NULL, object_id bigint NOT NULL, before_value jsonb, after_value jsonb, FOREIGN KEY(tenant_id,actor_id) REFERENCES clubora.tenant_accounts(tenant_id,account_id));
CREATE TABLE clubora.setting_changes (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, tenant_id bigint NOT NULL, actor_id bigint NOT NULL, setting_id bigint NOT NULL, FOREIGN KEY(tenant_id,setting_id) REFERENCES clubora.tenant_settings(tenant_id,id), FOREIGN KEY(tenant_id,actor_id) REFERENCES clubora.tenant_accounts(tenant_id,account_id));
CREATE TABLE clubora.membership_owned_records (tenant_id bigint NOT NULL, owner_id bigint NOT NULL, FOREIGN KEY(tenant_id,owner_id) REFERENCES clubora.tenant_accounts(tenant_id,account_id));
INSERT INTO clubora.accounts(id,username,display_name) VALUES (1,'owner@example.test','Owner'),(2,'member@example.test','Member'),(3,'other@example.test','Other');
INSERT INTO clubora.tenants(id,name,slug) VALUES(10,'One','one'),(20,'Two','two');
INSERT INTO clubora.tenant_accounts(tenant_id,account_id,role) VALUES(10,2,'admin');
INSERT INTO clubora.platform_admins(account_id) VALUES(1);
SQL);
        foreach ([
            '2026_12_01_030010_platform_operations.php',
            '2026_12_01_030011_owner_support.php',
            '2026_12_01_030020_platform_onboarding.php',
            '2026_12_01_030030_platform_subscriptions.php',
            '2026_12_01_030040_platform_tenant_smtp.php',
        ] as $file) (require base_path('database/clubunio/'.$file))->up();
    }

    protected function tearDown(): void
    {
        if ($this->ownerDb) {
            while ($this->ownerDb->transactionLevel()>0) $this->ownerDb->rollBack();
            $this->assertFalse((bool)$this->ownerDb->selectOne("SELECT EXISTS(SELECT 1 FROM pg_namespace WHERE nspname='clubora') AS present")->present,'All schema and fixtures must roll back.');
            DB::purge('clubunio');
        }
        parent::tearDown();
    }

    public function test_owner_package_migrations_execute_with_native_constraints(): void
    {
        $db = $this->ownerDb;
        $this->assertTrue($db->getSchemaBuilder()->hasTable('clubora.platform_onboarding'));
        $this->assertTrue($db->getSchemaBuilder()->hasTable('clubora.owner_support_sessions'));
        $db->table('clubora.owner_support_sessions')->insert(['id'=>'00000000-0000-4000-8000-000000000001','tenant_id'=>10,'actor_id'=>1,'reason'=>'Synthetic support test','auth_guard'=>'platform']);
        $this->rejected(fn()=> $db->table('clubora.owner_support_sessions')->insert(['id'=>'00000000-0000-4000-8000-000000000002','tenant_id'=>20,'actor_id'=>1,'reason'=>'short','auth_guard'=>'platform']),'23514');
        $this->rejected(fn()=> $db->table('clubora.platform_onboarding')->insert(['tenant_id'=>999,'updated_by'=>1]),'23503');
        $db->table('clubora.platform_imports')->insert(['id'=>'00000000-0000-4000-8000-000000000010','tenant_id'=>10,'actor_id'=>1,'kind'=>'teams','fingerprint'=>str_repeat('a',64),'status'=>'preview','payload'=>'encrypted-test-fixture','mapping'=>'{}']);
        $this->rejected(fn()=> $db->table('clubora.platform_imports')->insert(['id'=>'00000000-0000-4000-8000-000000000011','tenant_id'=>10,'actor_id'=>1,'kind'=>'teams','fingerprint'=>str_repeat('a',64),'status'=>'preview','payload'=>'fixture','mapping'=>'{}']),'23505');
        $this->rejected(fn()=> $db->table('clubora.platform_tenant_smtp')->insert(['tenant_id'=>10,'revision'=>0,'encrypted_config'=>'fixture','actor_id'=>1]),'23514');
        $this->rejected(fn()=> $db->table('clubora.platform_operation_records')->insert(['actor_id'=>1,'environment'=>'prod','kind'=>'cost','status'=>'ok','title'=>'Cost','evidence'=>'Synthetic','observed_at'=>now(),'valid_until'=>now()->addDay(),'amount_minor'=>10,'currency'=>'CHF','period_month'=>'2026-12-02']),'23514');
        $this->rejected(fn()=> $db->table('clubora.platform_subscriptions')->insert(['tenant_id'=>10,'status'=>'active','starts_on'=>'2026-12-01','renews_on'=>'2026-12-01','terms'=>'{}']),'23514');
        $db->table('clubora.platform_subscriptions')->insert(['tenant_id'=>10,'status'=>'active','starts_on'=>'2026-12-01','renews_on'=>'2027-01-01','terms'=>'{}']);
        $db->table('clubora.platform_subscription_versions')->insert(['tenant_id'=>10,'revision'=>1,'actor_id'=>1,'snapshot'=>'{}','reason'=>'Synthetic contract']);
        $this->rejected(fn()=> $db->table('clubora.platform_billing_previews')->insert(['tenant_id'=>10,'subscription_revision'=>2,'period_start'=>'2026-12-01','period_end'=>'2026-12-31','currency'=>'CHF','total_minor'=>10,'snapshot'=>'{}','actor_id'=>1]),'23503');
        $this->assertSame(1,$db->table('clubora.owner_support_sessions')->count());
        $this->assertSame(0,$db->table('clubora.tenant_accounts')->where('account_id',1)->count());
    }

    public function test_attribution_registry_preserves_membership_security_and_native_audit_writes(): void
    {
        $db = $this->ownerDb;
        $this->assertSame('membership',$db->table('clubora.tenant_audit_actors')->where('tenant_id',10)->where('account_id',2)->value('origin'));
        $db->table('clubora.tenant_accounts')->insert(['tenant_id'=>20,'account_id'=>3,'role'=>'admin']);
        $this->assertSame('membership',$db->table('clubora.tenant_audit_actors')->where('tenant_id',20)->where('account_id',3)->value('origin'));
        $session = '00000000-0000-4000-8000-000000000020';
        $db->table('clubora.owner_support_sessions')->insert(['id'=>$session,'tenant_id'=>10,'actor_id'=>1,'reason'=>'Native attribution test','auth_guard'=>'platform']);
        $this->assertSame('owner_support',$db->table('clubora.tenant_audit_actors')->where('tenant_id',10)->where('account_id',1)->value('origin'));
        $db->table('clubora.object_changes')->insert(['tenant_id'=>10,'actor_id'=>1,'object_type'=>'members','object_id'=>100,'after_value'=>'{"first_name":"Synthetic"}']);
        $db->table('clubora.tenant_settings')->insert([['id'=>100,'tenant_id'=>10],['id'=>200,'tenant_id'=>20]]);
        $db->table('clubora.setting_changes')->insert(['tenant_id'=>10,'actor_id'=>1,'setting_id'=>100]);
        $this->assertSame(1,$db->table('clubora.object_changes')->count());
        $this->assertSame(0,$db->table('clubora.tenant_accounts')->where('account_id',1)->count());
        // Attribution can name the owner only for the registered club; unrelated
        // setting ownership and recipient/membership constraints remain untouched.
        $this->rejected(fn()=> $db->table('clubora.object_changes')->insert(['tenant_id'=>20,'actor_id'=>1,'object_type'=>'members','object_id'=>101]),'23503');
        $this->rejected(fn()=> $db->table('clubora.setting_changes')->insert(['tenant_id'=>10,'actor_id'=>1,'setting_id'=>200]),'23503');
        $this->rejected(fn()=> $db->table('clubora.membership_owned_records')->insert(['tenant_id'=>10,'owner_id'=>1]),'23503');
        $owner = \App\ClubUnio\Models\Account::findOrFail(1);
        $tenant = \App\ClubUnio\Models\Tenant::findOrFail(10);
        $support = app(\App\ClubUnio\Services\OwnerSupport::class);
        $this->assertFalse($owner->canAccessTenant($tenant),'An attribution row alone must never grant access.');
        request()->attributes->set($support::CONTEXT,$db->table('clubora.owner_support_sessions')->where('id',$session)->first());
        $this->assertTrue($owner->canAccessTenant($tenant));
        $this->assertFalse($owner->canAccessTenant(\App\ClubUnio\Models\Tenant::findOrFail(20)));
        $db->table('clubora.owner_support_sessions')->where('id',$session)->update(['ended_at'=>now()]);
        $this->assertFalse($owner->canAccessTenant($tenant),'Ended support cannot reuse persistent attribution.');
        request()->attributes->remove($support::CONTEXT);
        $this->assertFalse($owner->canAccessTenant($tenant));
        $this->assertSame('owner_support',$db->table('clubora.tenant_audit_actors')->where('tenant_id',10)->where('account_id',1)->value('origin'),'Historical attribution remains after support ends.');
    }

    public function test_member_import_uses_real_member_service_and_owner_audit_without_membership(): void
    {
        config(['clubunio-representatives.enabled'=>false,'clubunio-bexio-contacts.enabled'=>false]);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Mail::fake();
        $db = $this->ownerDb;
        $columns = [];
        foreach (\App\ClubUnio\Services\MemberService::FIELDS as $field) {
            $type = in_array($field,['birth_date','exit_date'],true) ? 'date' : (str_ends_with($field,'_id') ? 'bigint' : (in_array($field,['honorary','free_membership','supporter','sponsor','spots'],true) ? 'boolean' : 'text'));
            $columns[] = '"'.$field.'" '.$type;
        }
        $db->statement('CREATE TABLE clubora.members (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),member_number bigint,legacy_id bigint,archived_at timestamptz,created_at timestamptz,updated_at timestamptz,'.implode(',',$columns).',UNIQUE(tenant_id,id),UNIQUE(tenant_id,member_number))');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.member_statuses (id bigint PRIMARY KEY,tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),active boolean NOT NULL,restores_membership boolean NOT NULL DEFAULT false,ends_membership boolean NOT NULL DEFAULT false);
CREATE TABLE clubora.member_types (id bigint PRIMARY KEY,tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),active boolean NOT NULL);
CREATE TABLE clubora.billing_recipients (id bigint PRIMARY KEY,tenant_id bigint NOT NULL REFERENCES clubora.tenants(id),active boolean NOT NULL,email_field text NOT NULL);
INSERT INTO clubora.member_statuses(id,tenant_id,active) VALUES(101,10,true);
INSERT INTO clubora.member_types(id,tenant_id,active) VALUES(102,10,true);
INSERT INTO clubora.billing_recipients(id,tenant_id,active,email_field) VALUES(103,10,true,'email');
SQL);
        $owner = \App\ClubUnio\Models\Account::findOrFail(1);
        $tenant = \App\ClubUnio\Models\Tenant::findOrFail(10);
        $session = '00000000-0000-4000-8000-000000000030';
        $db->table('clubora.owner_support_sessions')->insert(['id'=>$session,'tenant_id'=>10,'actor_id'=>1,'reason'=>'Native member import','auth_guard'=>'platform']);
        request()->attributes->set(\App\ClubUnio\Services\OwnerSupport::CONTEXT,$db->table('clubora.owner_support_sessions')->where('id',$session)->first());
        try {
            $service = app(\App\ClubUnio\Services\PlatformOnboarding::class);
            $id = $service->stage($owner,$tenant,'members',[
                ['external_id','first_name','last_name','company','email','status_id','type_id','billing_recipient_id'],
                ['member-native-1','Synthetic','Native member','','synthetic@example.test','101','102','103'],
            ],[]);
            $this->assertSame([],$service->preview($tenant,$id)['rows'][0]['errors']);
            $service->apply($owner,$tenant,$id);
            $service->apply($owner,$tenant,$id);
            $this->assertSame(1,$db->table('clubora.members')->where('tenant_id',10)->count());
            $this->assertSame('Synthetic',$db->table('clubora.members')->where('tenant_id',10)->value('first_name'));
            $this->assertSame(1,(int)$db->table('clubora.object_changes')->where('tenant_id',10)->where('object_type','members')->value('actor_id'));
            $this->assertSame(0,$db->table('clubora.tenant_accounts')->where('account_id',1)->count());
            $this->assertSame('applied',$db->table('clubora.platform_imports')->where('id',$id)->value('status'));
        } finally { request()->attributes->remove(\App\ClubUnio\Services\OwnerSupport::CONTEXT); }
    }

    private function rejected(callable $operation,string $state): void
    {
        try { $this->ownerDb->transaction($operation); $this->fail('Native constraint did not reject invalid data.'); }
        catch (QueryException $e) { $this->assertSame($state,$e->errorInfo[0] ?? null); }
    }
}
