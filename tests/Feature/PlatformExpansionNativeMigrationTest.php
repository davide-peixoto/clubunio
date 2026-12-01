<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{PlatformMonitoring,StageMigrationTarget};
use Illuminate\Database\{Connection,QueryException};
use Illuminate\Support\Facades\{DB,Http,Mail,Route};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Disposable opt-in PostgreSQL only; every schema, row and DDL rolls back. */
final class PlatformExpansionNativeMigrationTest extends TestCase
{
    private ?Connection $ownerDb=null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('CLUBUNIO_OWNER_NATIVE_TEST')!=='1') $this->markTestSkipped('Explicit disposable PostgreSQL owner test opt-in required.');
        $database=getenv('OWNER_TEST_PG_DATABASE')?:'';
        $this->assertSame('clubunio_owner_stage',$database,'Only the dedicated disposable owner test database is allowed.');
        $this->assertContains('pgsql',\PDO::getAvailableDrivers(),'Native CI test requires pdo_pgsql.');
        config(['database.connections.clubunio'=>[
            'driver'=>'pgsql','host'=>getenv('OWNER_TEST_PG_HOST')?:'127.0.0.1',
            'port'=>getenv('OWNER_TEST_PG_PORT')?:5432,'database'=>$database,
            'username'=>getenv('OWNER_TEST_PG_USERNAME')?:'postgres','password'=>getenv('OWNER_TEST_PG_PASSWORD')?:'',
            'charset'=>'utf8','prefix'=>'','search_path'=>'public','sslmode'=>'prefer',
        ],'clubunio-monitoring.enabled'=>true,'clubunio-monitoring.sources.dev-public.enabled'=>true,
            'clubunio-monitoring.sources.dev-public.secret'=>str_repeat('n',40),
            'clubunio-platform-oidc.enabled'=>false,'clubunio-support.enabled'=>false]);
        DB::purge('clubunio');
        $this->ownerDb=DB::connection('clubunio');
        $this->assertSame($database,$this->ownerDb->selectOne('SELECT current_database() AS name')->name);
        $this->assertFalse((bool)$this->ownerDb->selectOne("SELECT EXISTS(SELECT 1 FROM pg_namespace WHERE nspname='clubora') AS present")->present,'Disposable database must contain no existing ClubUnio schema.');
        StageMigrationTarget::authorize($this->ownerDb,$database);
        Http::preventStrayRequests(); Mail::fake();
        $this->ownerDb->beginTransaction();
        $this->ownerDb->unprepared(<<<'SQL'
CREATE SCHEMA clubora;
CREATE TABLE clubora.accounts (id bigint PRIMARY KEY,username text,display_name text,active boolean NOT NULL DEFAULT true,api_only boolean NOT NULL DEFAULT false);
CREATE TABLE clubora.tenants (id bigint PRIMARY KEY,name text,slug text);
CREATE TABLE clubora.platform_admins (account_id bigint PRIMARY KEY REFERENCES clubora.accounts(id),active boolean NOT NULL DEFAULT true);
CREATE TABLE clubora.platform_changes (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,actor_id bigint NOT NULL REFERENCES clubora.accounts(id),tenant_id bigint REFERENCES clubora.tenants(id),action varchar(60) NOT NULL,details jsonb NOT NULL,created_at timestamptz NOT NULL DEFAULT now());
INSERT INTO clubora.accounts(id,username,display_name) VALUES(1,'owner@example.test','Synthetic owner'),(2,'member@example.test','Synthetic member');
INSERT INTO clubora.tenants(id,name,slug) VALUES(10,'One','one'),(20,'Two','two');
INSERT INTO clubora.platform_admins(account_id) VALUES(1);
SQL);
        foreach (['2026_12_01_040010_platform_monitoring.php','2026_12_01_040020_platform_provisioning.php'] as $file) {
            $migration=require base_path('database/clubunio/'.$file);
            $this->ownerDb->unprepared($migration->sql());
        }
        Route::prefix('api')->group(base_path('routes/clubunio-platform-monitoring-ingest.php'));
        Route::middleware('web')->group(base_path('routes/clubunio-platform-monitoring.php'));
        app('router')->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        if ($this->ownerDb) {
            while ($this->ownerDb->transactionLevel()>0) $this->ownerDb->rollBack();
            $this->assertFalse((bool)$this->ownerDb->selectOne("SELECT EXISTS(SELECT 1 FROM pg_namespace WHERE nspname='clubora') AS present")->present,'All expansion schema and fixtures must roll back.');
            DB::purge('clubunio');
        }
        parent::tearDown();
    }

    private function rejected(callable $operation,string $state): void
    {
        try { $this->ownerDb->transaction($operation); $this->fail('Native constraint accepted invalid expansion data.'); }
        catch (QueryException $e) { $this->assertSame($state,$e->errorInfo[0]??null); }
    }

    public function test_both_migrations_use_native_types_and_grant_no_public_access(): void
    {
        $tables=['platform_monitor_batches','platform_monitor_samples','platform_monitor_alerts','platform_monitor_states','platform_monitor_notifications',
            'platform_domain_plans','platform_domain_jobs','platform_provider_checks'];
        foreach ($tables as $table) $this->assertTrue($this->ownerDb->getSchemaBuilder()->hasTable('clubora.'.$table));
        $types=$this->ownerDb->table('information_schema.columns')->where('table_schema','clubora')
            ->whereIn('table_name',$tables)->get(['table_name','column_name','udt_name'])->mapWithKeys(fn($row)=>[$row->table_name.'.'.$row->column_name=>$row->udt_name]);
        $this->assertSame('uuid',$types['platform_monitor_batches.id']);
        $this->assertSame('timestamptz',$types['platform_monitor_batches.observed_at']);
        $this->assertSame('float8',$types['platform_monitor_samples.value']);
        $this->assertSame('uuid',$types['platform_domain_plans.id']);
        $this->assertSame('jsonb',$types['platform_domain_plans.checks']);
        $this->assertSame('jsonb',$types['platform_domain_jobs.metadata']);
        $public=$this->ownerDb->selectOne(<<<'SQL'
SELECT count(*) AS total FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace
CROSS JOIN LATERAL aclexplode(coalesce(c.relacl,acldefault('r',c.relowner))) a
WHERE n.nspname='clubora' AND c.relname IN ('platform_monitor_batches','platform_monitor_samples','platform_monitor_alerts','platform_monitor_states','platform_monitor_notifications','platform_domain_plans','platform_domain_jobs','platform_provider_checks') AND a.grantee=0
SQL);
        $this->assertSame(0,(int)$public->total);
    }

    public function test_monitoring_native_uuid_foreign_keys_status_checks_and_single_incident_index(): void
    {
        $db=$this->ownerDb;
        $batch=['id'=>(string)Str::uuid(),'source'=>'dev-local','environment'=>'dev','observed_at'=>now(),'fingerprint'=>str_repeat('a',64)];
        $db->table('clubora.platform_monitor_batches')->insert($batch);
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_batches')->insert($batch),'23505');
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_batches')->insert([...$batch,'id'=>'not-a-uuid']),'22P02');
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_batches')->insert([...$batch,'id'=>(string)Str::uuid(),'environment'=>'other']),'23514');
        $sample=['batch_id'=>$batch['id'],'source'=>'dev-local','environment'=>'dev','metric'=>'cpu_percent','value'=>12.75,'state'=>'ok','observed_at'=>now()];
        $db->table('clubora.platform_monitor_samples')->insert($sample);
        $this->assertSame(12.75,(float)$db->table('clubora.platform_monitor_samples')->value('value'));
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_samples')->insert($sample),'23505');
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_samples')->insert([...$sample,'batch_id'=>(string)Str::uuid()]),'23503');
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_states')->insert(['environment'=>'dev','source'=>'dev-local','metric'=>'cpu_percent','bad_count'=>-1]),'23514');
        $alert=['source'=>'dev-local','environment'=>'dev','metric'=>'cpu_percent','state'=>'active','value'=>95,'threshold'=>90,'opened_at'=>now()];
        $id=$db->table('clubora.platform_monitor_alerts')->insertGetId($alert);
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_alerts')->insert($alert),'23505');
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_alerts')->insert([...$alert,'metric'=>'memory_percent','state'=>'resolved']),'23514');
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_alerts')->where('id',$id)->update(['acknowledged_by'=>999]),'23503');
        $db->table('clubora.platform_monitor_notifications')->insert(['alert_id'=>$id,'kind'=>'opened']);
        $this->rejected(fn()=>$db->table('clubora.platform_monitor_notifications')->insert(['alert_id'=>$id,'kind'=>'opened']),'23505');
    }

    public function test_domain_plan_tenant_bound_jobs_json_and_idempotency_are_native_constraints(): void
    {
        $db=$this->ownerDb;
        $one=['id'=>(string)Str::uuid(),'tenant_id'=>10,'host'=>'one.example.test','challenge'=>'Synthetic-private-challenge',
            'challenge_expires_at'=>now()->addHour(),'config_hash'=>str_repeat('b',64),'actor_id'=>1];
        $two=[...$one,'id'=>(string)Str::uuid(),'tenant_id'=>20,'host'=>'two.example.test'];
        $db->table('clubora.platform_domain_plans')->insert([$one,$two]);
        $this->assertSame([],(array)json_decode($db->table('clubora.platform_domain_plans')->where('id',$one['id'])->value('checks'),true));
        $this->rejected(fn()=>$db->table('clubora.platform_domain_plans')->insert([...$one,'id'=>(string)Str::uuid()]),'23505');
        $this->rejected(fn()=>$db->table('clubora.platform_domain_plans')->insert([...$one,'id'=>(string)Str::uuid(),'host'=>'bad.example.test','revision'=>0]),'23514');
        $this->rejected(fn()=>$db->table('clubora.platform_domain_plans')->insert([...$one,'id'=>(string)Str::uuid(),'host'=>'bad.example.test','actor_id'=>999]),'23503');
        $job=['id'=>(string)Str::uuid(),'tenant_id'=>10,'plan_id'=>$one['id'],'idempotency_key'=>(string)Str::uuid(),
            'action'=>'verify_dns','state'=>'running','code'=>'SYNTHETIC','config_hash'=>str_repeat('b',64),'actor_id'=>1];
        $db->table('clubora.platform_domain_jobs')->insert($job);
        $this->rejected(fn()=>$db->table('clubora.platform_domain_jobs')->insert([...$job,'id'=>(string)Str::uuid(),'tenant_id'=>20,'state'=>'pass']),'23503');
        $this->rejected(fn()=>$db->table('clubora.platform_domain_jobs')->insert([...$job,'id'=>(string)Str::uuid(),'state'=>'pass']),'23505');
        $this->rejected(fn()=>$db->table('clubora.platform_domain_jobs')->insert([...$job,'id'=>(string)Str::uuid(),'idempotency_key'=>(string)Str::uuid()]),'23505');
        $db->table('clubora.platform_domain_jobs')->where('id',$job['id'])->update(['state'=>'pass','completed_at'=>now()]);
        $db->table('clubora.platform_domain_jobs')->insert([...$job,'id'=>(string)Str::uuid(),'idempotency_key'=>(string)Str::uuid()]);
        $this->assertSame(2,$db->table('clubora.platform_domain_jobs')->count());
        $this->rejected(fn()=>$db->table('clubora.platform_provider_checks')->insert(['tenant_id'=>10,'kind'=>'unknown','configuration_revision'=>'1','state'=>'pass','code'=>'TEST','actor_id'=>1]),'23514');
        $this->rejected(fn()=>$db->table('clubora.platform_provider_checks')->insert(['tenant_id'=>10,'kind'=>'smtp','configuration_revision'=>'1','state'=>'pass','code'=>'TEST','metadata'=>'invalid json','actor_id'=>1]),'22P02');
    }

    public function test_monitor_service_debounce_and_acknowledgement_work_with_postgres_timestamps(): void
    {
        $service=app(PlatformMonitoring::class); $start=now()->subMinutes(6);
        $last=null;
        foreach ([95,96,97] as $offset=>$value) {
            $last=['id'=>(string)Str::uuid(),'observed_at'=>$start->copy()->addMinutes($offset)->toIso8601String(),'metrics'=>['cpu_percent'=>$value]];
            $service->record('dev-local',$last);
        }
        $this->assertFalse($service->record('dev-local',$last));
        $db=$this->ownerDb;
        $this->assertSame(1,$db->table('clubora.platform_monitor_alerts')->count());
        $id=(int)$db->table('clubora.platform_monitor_alerts')->value('id');
        $service->acknowledge(Account::findOrFail(1),$id);
        $this->assertSame(1,(int)$db->table('clubora.platform_monitor_alerts')->value('acknowledged_by'));
        $this->assertSame('monitoring.ack',$db->table('clubora.platform_changes')->value('action'));
        foreach ([3,2] as $minutes) $service->record('dev-local',['id'=>(string)Str::uuid(),'observed_at'=>now()->subMinutes($minutes)->toIso8601String(),'metrics'=>['cpu_percent'=>20]]);
        $this->assertSame('resolved',$db->table('clubora.platform_monitor_alerts')->where('id',$id)->value('state'));
        $this->assertSame(2,$db->table('clubora.platform_monitor_notifications')->count());
        $service->evaluateStale();
        $snapshot=$service->snapshot('dev',24);
        $this->assertSame(20.0,collect($snapshot['latest'])->firstWhere('metric','cpu_percent')['value']);
        $this->assertNull($snapshot['availability']['availability_percent']);
        $service->record('dev-public',['id'=>(string)Str::uuid(),'observed_at'=>now()->subMinutes(5)->toIso8601String(),'metrics'=>['https_available'=>1]]);
        $service->evaluateStale();
        $this->assertSame(1,$db->table('clubora.platform_monitor_alerts')->where('source','dev-public')->where('metric','source_stale')->where('state','active')->count());
        $this->assertTrue(collect($service->snapshot('dev',24)['latest'])->firstWhere('metric','https_available')['stale']);
        Mail::assertNothingSent(); Http::assertNothingSent();
    }

    public function test_native_signed_ingest_and_owner_negative_paths_do_not_become_postgres_500s(): void
    {
        $raw=json_encode(['id'=>(string)Str::uuid(),'observed_at'=>now()->subMinute()->toIso8601String(),'metrics'=>['https_available'=>1,'https_latency_ms'=>25.5]],JSON_THROW_ON_ERROR);
        $timestamp=(string)time();
        $server=['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json','HTTP_X_CLUBUNIO_COLLECTOR'=>'dev-public',
            'HTTP_X_CLUBUNIO_TIMESTAMP'=>$timestamp,'HTTP_X_CLUBUNIO_SIGNATURE'=>str_repeat('0',64)];
        $this->call('POST','/api/platform-monitoring/ingest',[],[],[],$server,$raw)->assertUnauthorized();
        $server['HTTP_X_CLUBUNIO_SIGNATURE']=hash_hmac('sha256',$timestamp."\n".$raw,str_repeat('n',40));
        $this->call('POST','/api/platform-monitoring/ingest',[],[],[],$server,$raw)->assertOk()->assertJson(['accepted'=>true,'inserted'=>true]);
        $this->call('POST','/api/platform-monitoring/ingest',[],[],[],$server,$raw)->assertOk()->assertJson(['inserted'=>false]);
        $this->actingAs(Account::findOrFail(2),'clubunio')->getJson('/platform/monitoring/data')->assertForbidden();
        $this->actingAs(Account::findOrFail(1),'clubunio')->getJson('/platform/monitoring/data')->assertOk()->assertJsonPath('availability.successful',1);
        $this->ownerDb->table('clubora.platform_admins')->update(['active'=>false]);
        $this->getJson('/platform/monitoring/data')->assertForbidden();
    }
}
