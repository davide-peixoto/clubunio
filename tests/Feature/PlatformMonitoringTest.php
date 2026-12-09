<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{PlatformMonitoring,PlatformTelemetryCollector};
use Illuminate\Support\Facades\{DB,Http,Mail,Route};
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
use Tests\TestCase;

final class PlatformMonitoringTest extends TestCase
{
    private PlatformMonitoring $monitor;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-monitoring.enabled'=>true,'clubunio-monitoring.sources.dev-public.enabled'=>true,
            'clubunio-monitoring.sources.dev-public.secret'=>str_repeat('s',40),
            'clubunio-platform-oidc.enabled'=>false,'clubunio-support.enabled'=>false]);
        DB::purge('clubunio'); Http::preventStrayRequests(); Mail::fake();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
CREATE TABLE clubora.platform_monitor_batches(id text PRIMARY KEY,source text,environment text,observed_at text,received_at text,fingerprint text);
CREATE TABLE clubora.platform_monitor_samples(id integer PRIMARY KEY,batch_id text,source text,environment text,metric text,value real,state text,observed_at text,UNIQUE(batch_id,metric));
CREATE TABLE clubora.platform_monitor_alerts(id integer PRIMARY KEY,source text,environment text,metric text,state text,value real,threshold real,opened_at text,resolved_at text,acknowledged_at text,acknowledged_by integer);
CREATE TABLE clubora.platform_monitor_states(environment text,source text,metric text,last_seen text,last_value real,registered_at text,bad_count integer,good_count integer,active_alert_id integer,PRIMARY KEY(environment,source,metric));
CREATE TABLE clubora.platform_monitor_notifications(id integer PRIMARY KEY,alert_id integer,kind text,created_at text,UNIQUE(alert_id,kind));
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Member');
INSERT INTO clubora.platform_admins VALUES(1,1);
SQL);
        Route::middleware('web')->group(base_path('routes/clubunio-platform-monitoring.php'));
        Route::prefix('api')->group(base_path('routes/clubunio-platform-monitoring-ingest.php'));
        app('router')->getRoutes()->refreshNameLookups();
        $this->monitor=app(PlatformMonitoring::class);
    }
    protected function tearDown(): void { CarbonImmutable::setTestNow(); \Illuminate\Support\Carbon::setTestNow(); DB::purge('clubunio'); parent::tearDown(); }
    private function point(array $metrics,string $source='dev-local',?string $at=null): array
    {
        $batch=['id'=>(string)Str::uuid(),'observed_at'=>$at??now()->toIso8601String(),'metrics'=>$metrics];
        $this->monitor->record($source,$batch); return $batch;
    }
    public function test_cpu_measurement_counts_idle_and_excludes_double_counted_guest_time(): void
    {
        $this->assertSame(['total'=>185,'idle'=>110],app(PlatformTelemetryCollector::class)->cpuCounters("cpu  50 5 10 100 10 5 3 2 20 10\ncpu0 1 2 3 4"));
        $this->assertNull(app(PlatformTelemetryCollector::class)->cpuCounters('unavailable'));
    }
    public function test_missing_samples_never_claim_full_availability_and_metric_limits_reject_load_as_percentage(): void
    {
        $snapshot=$this->monitor->snapshot('dev');
        $this->assertNull($snapshot['availability']['availability_percent']);
        $this->assertSame(0,$snapshot['availability']['observed']);
        $this->point(['load_1m'=>120,'cpu_percent'=>null]);
        $latest=collect($this->monitor->snapshot('dev')['latest'])->keyBy('metric');
        $this->assertSame(120.0,$latest['load_1m']['value']);
        $this->assertSame('unknown',$latest['cpu_percent']['state']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->point(['cpu_percent'=>101]);
    }
    public function test_debounced_alerts_recovery_and_persistent_owner_notifications(): void
    {
        $time=now()->subMinutes(5)->startOfMinute();
        foreach ([95,96] as $offset=>$value) $this->point(['cpu_percent'=>$value],'dev-local',$time->copy()->addMinutes($offset)->toIso8601String());
        $db=DB::connection('clubunio'); $this->assertSame(0,$db->table('clubora.platform_monitor_alerts')->count());
        $batch=$this->point(['cpu_percent'=>97],'dev-local',$time->copy()->addMinutes(2)->toIso8601String());
        $this->assertFalse($this->monitor->record('dev-local',$batch));
        $this->assertSame(1,$db->table('clubora.platform_monitor_alerts')->count());
        $this->point(['cpu_percent'=>20],'dev-local',$time->copy()->addMinutes(3)->toIso8601String());
        $this->assertSame('active',$db->table('clubora.platform_monitor_alerts')->value('state'));
        $this->point(['cpu_percent'=>20],'dev-local',$time->copy()->addMinutes(4)->toIso8601String());
        $this->assertSame('resolved',$db->table('clubora.platform_monitor_alerts')->value('state'));
        $this->assertSame(['opened','resolved'],$db->table('clubora.platform_monitor_notifications')->orderBy('id')->pluck('kind')->all());
        Mail::assertNothingSent(); Http::assertNothingSent();
    }
    public function test_stale_collector_alert_is_distinct_from_public_outage_and_clears_after_two_fresh_batches(): void
    {
        $this->point(['cpu_percent'=>20],'dev-local',now()->subMinutes(5)->toIso8601String());
        $this->monitor->evaluateStale(); $this->monitor->evaluateStale();
        $db=DB::connection('clubunio');
        $this->assertSame(1,$db->table('clubora.platform_monitor_alerts')->count());
        $this->assertSame('source_stale',$db->table('clubora.platform_monitor_alerts')->value('metric'));
        $this->assertNull($this->monitor->snapshot('dev')['availability']['availability_percent']);
        $this->point(['cpu_percent'=>20],'dev-local',now()->subMinute()->toIso8601String());
        $this->point(['cpu_percent'=>20]);
        $this->assertSame('resolved',$db->table('clubora.platform_monitor_alerts')->value('state'));
    }
    private function ingest(array $body,?string $signature=null,?int $timestamp=null)
    {
        $raw=json_encode($body,JSON_THROW_ON_ERROR); $timestamp??=time();
        return $this->call('POST','/api/platform-monitoring/ingest',[],[],[],['CONTENT_TYPE'=>'application/json',
            'HTTP_X_CLUBUNIO_COLLECTOR'=>'dev-public','HTTP_X_CLUBUNIO_TIMESTAMP'=>(string)$timestamp,
            'HTTP_X_CLUBUNIO_SIGNATURE'=>$signature??hash_hmac('sha256',$timestamp."\n".$raw,str_repeat('s',40))],$raw);
    }
    public function test_signed_external_ingest_rejects_forgery_and_old_signature_accepts_spooled_observation_and_deduplicates(): void
    {
        $body=['id'=>(string)Str::uuid(),'observed_at'=>now()->subHour()->toIso8601String(),'metrics'=>['https_available'=>0,'https_latency_ms'=>null]];
        $this->ingest($body,str_repeat('0',64))->assertUnauthorized();
        $this->ingest($body,null,time()-121)->assertUnauthorized();
        $this->ingest($body)->assertOk()->assertJson(['accepted'=>true,'inserted'=>true]);
        $this->ingest($body)->assertOk()->assertJson(['inserted'=>false]);
        $availability=$this->monitor->availability('dev',24);
        $this->assertSame(1,$availability['failed']); $this->assertSame(0.0,$availability['availability_percent']);
        $this->assertLessThan(1,$availability['coverage_percent']);
        $body['id']=(string)Str::uuid(); $body['metrics']=['cpu_percent'=>10];
        $this->ingest($body)->assertStatus(422);
    }
    public function test_owner_json_and_ack_require_current_platform_rights_and_do_not_leak_secrets(): void
    {
        $this->get('/platform/monitoring/data')->assertRedirect();
        $this->actingAs(Account::findOrFail(2),'clubunio')->get('/platform/monitoring/data')->assertForbidden();
        $this->actingAs(Account::findOrFail(1),'clubunio')->get('/platform/monitoring/data')->assertOk()->assertJsonStructure(['latest','series','availability','alerts'])->assertDontSee(str_repeat('s',40));
        foreach ([3,2,1] as $minutes) $this->point(['db_available'=>0],'dev-local',now()->subMinutes($minutes)->toIso8601String());
        $id=(int)DB::connection('clubunio')->table('clubora.platform_monitor_alerts')->value('id');
        $this->postJson('/platform/monitoring/alerts/'.$id.'/ack')->assertOk()->assertJson(['acknowledged'=>true]);
        $this->assertSame(1,(int)DB::connection('clubunio')->table('clubora.platform_monitor_alerts')->value('acknowledged_by'));
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>false]);
        $this->postJson('/platform/monitoring/alerts/'.$id.'/ack')->assertForbidden();
    }
    public function test_history_does_not_override_newer_current_state_and_invalid_future_time_is_rejected(): void
    {
        $this->point(['memory_percent'=>20]);
        $this->point(['memory_percent'=>99],'dev-local',now()->subHour()->toIso8601String());
        $this->assertSame(20.0,collect($this->monitor->snapshot('dev')['latest'])->firstWhere('metric','memory_percent')['value']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->point(['memory_percent'=>20],'dev-local',now()->addMinutes(2)->toIso8601String());
    }
    public function test_monitor_view_renders_bilingual_props_and_fallback_without_fake_health(): void
    {
        foreach (['de','en'] as $locale) $this->actingAs(Account::findOrFail(1),'clubunio')->withSession(['clubunio.locale'=>$locale])->get('/platform/monitoring')
            ->assertOk()->assertSee('data-platform-monitoring',false)->assertSee('data-platform-monitoring-fallback',false)
            ->assertSee(trans('platform_monitoring.no_samples',[],$locale))->assertDontSee(str_repeat('s',40));
    }

    public function test_real_collector_uses_fixed_fpm_status_and_database_queue_counts_without_sending(): void
    {
        DB::connection('clubunio')->unprepared("CREATE TABLE clubora.support_jobs(id integer PRIMARY KEY); INSERT INTO clubora.support_jobs VALUES(1),(2); CREATE TABLE clubora.mobile_push_outbox(id integer PRIMARY KEY,state text); INSERT INTO clubora.mobile_push_outbox VALUES(1,'pending'),(2,'accepted');");
        config(['clubunio-monitoring.fpm_status_url'=>'http://127.0.0.1:8099/fpm-status?json']);
        Http::fake(['http://127.0.0.1:8099/fpm-status?json'=>Http::response(['pool'=>'dev','active processes'=>2,'listen queue'=>3])]);
        $metrics=app(PlatformTelemetryCollector::class)->collect();
        $this->assertSame(1,$metrics['db_available']);
        $this->assertGreaterThanOrEqual(0,$metrics['db_latency_ms']);
        $this->assertSame(2,$metrics['queue_support_depth']);
        $this->assertSame(1,$metrics['queue_push_depth']);
        $this->assertSame(1,$metrics['fpm_available']);
        $this->assertSame(2,$metrics['fpm_active_processes']);
        $this->assertSame(3,$metrics['fpm_listen_queue']);
        Http::assertSentCount(1);
    }

    public function test_newly_enabled_missing_collector_grace_period_and_sample_retention(): void
    {
        $this->monitor->evaluateStale();
        $db=DB::connection('clubunio');
        $this->assertSame(0,$db->table('clubora.platform_monitor_alerts')->count());
        $db->table('clubora.platform_monitor_states')->update(['registered_at'=>now()->subMinutes(4)]);
        $this->monitor->evaluateStale();
        $this->assertSame(2,$db->table('clubora.platform_monitor_alerts')->where('metric','source_stale')->count());
        $this->assertNull($this->monitor->availability('dev',24)['availability_percent']);
        $this->point(['cpu_percent'=>10]);
        $db->table('clubora.platform_monitor_batches')->update(['observed_at'=>now()->subDays(31)]);
        $db->table('clubora.platform_monitor_samples')->update(['observed_at'=>now()->subDays(31)]);
        $this->assertSame(1,$this->monitor->prune());
        $this->assertSame(0,$db->table('clubora.platform_monitor_batches')->count());
        $this->assertSame(2,$db->table('clubora.platform_monitor_alerts')->count());
    }

    public function test_external_collector_cannot_change_same_uuid_content_or_submit_future_observations(): void
    {
        $body=['id'=>(string)Str::uuid(),'observed_at'=>now()->toIso8601String(),'metrics'=>['https_available'=>1,'https_latency_ms'=>25]];
        $this->ingest($body)->assertOk();
        $body['metrics']['https_available']=0;
        $this->ingest($body)->assertStatus(409);
        $body['id']=(string)Str::uuid(); $body['observed_at']=now()->addMinutes(2)->toIso8601String();
        $this->ingest($body)->assertStatus(422);
    }

    public function test_chart_buckets_preserve_resource_spikes_and_public_failures(): void
    {
        $start=CarbonImmutable::createFromTimestamp((int)floor(now()->timestamp/720)*720-720,'UTC');
        foreach ([20,99,30] as $offset=>$value) {
            $time=$start->addSeconds($offset*60)->toIso8601String();
            $this->point(['cpu_percent'=>$value],'dev-local',$time);
            $this->point(['https_available'=>$offset===1?0:1],'dev-public',$time);
        }
        $series=collect($this->monitor->snapshot('dev',48)['series'])->keyBy('metric');
        $this->assertSame('max',$series['cpu_percent']['aggregation']);
        $this->assertSame(720,$series['cpu_percent']['resolution_seconds']);
        $this->assertSame(99.0,$series['cpu_percent']['points'][0]['value']);
        $this->assertSame('min',$series['https_available']['aggregation']);
        $this->assertSame(0.0,$series['https_available']['points'][0]['value']);
    }
}
