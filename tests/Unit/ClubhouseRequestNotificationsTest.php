<?php

namespace Tests\Unit;

use App\ClubUnio\Mobile\{MobilePushEnvelope, MobilePushOutbox, MobilePushPresentation, MobilePushFcm, MobilePushDevices, MobilePushRegistry, MobileSessions};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{ClubhouseRequestNotifications, MemberAccessService, ModulePermissionService};
use Illuminate\Support\Facades\{DB, Http, Mail};
use Illuminate\Http\Request;
use Tests\TestCase;

/** All identities, sessions and records exist only in an isolated in-memory database. */
class ClubhouseRequestNotificationsTest extends TestCase
{
    public function test_legacy_inbox_excludes_unknown_kind_and_new_client_opt_in_does_not_require_push(): void
    {
        $actor = $this->account(1, 'update', 1, false);
        $this->event();
        app(ClubhouseRequestNotifications::class)->replay(1);
        $this->db->table('clubora.mobile_inbox')->insert(['tenant_id' => 1, 'account_id' => 1,
            'kind' => 'expense', 'object_id' => 10, 'event_key' => 'synthetic-legacy', 'created_at' => now()]);
        $rows = new \ReflectionMethod(\App\ClubUnio\Mobile\MobileNotificationService::class, 'rows');
        $service = app(\App\ClubUnio\Mobile\MobileNotificationService::class);
        $kinds = fn () => $rows->invoke($service, $actor, $this->tenant)->pluck('kind')->all();
        $this->assertSame(['expense'], $kinds());
        request()->query->set('inbox_kinds', 'clubhouse_request');
        $this->assertEqualsCanonicalizing(['expense', 'clubhouse_request'], $kinds());
        $this->assertSame(0, $this->db->table('clubora.mobile_push_outbox')->count());
        request()->query->set('inbox_kinds', ['clubhouse_request']);
        $this->assertSame(['expense'], $kinds());
        request()->query->remove('inbox_kinds');
    }
    private $db;
    private Tenant $tenant;
    private object $provider;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-mobile-push.enabled' => true, 'clubunio-mobile-push.delivery_enabled' => false,
            'clubunio-mobile.module_releases_enabled' => false]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants' => 'id integer primary key, name text, slug text',
            'accounts' => 'id integer primary key, username text, preferred_locale text, active boolean, api_only boolean',
            'tenant_accounts' => 'tenant_id integer, account_id integer, role text, portal_enabled boolean, mobile_profile_id integer, access_profile_id integer',
            'clubhouse_grants' => 'tenant_id integer, account_id integer, active boolean, requests_write boolean, requests_approve boolean',
            'permissions' => 'tenant_id integer, account_id integer, ability text',
            'clubhouse_requests' => 'id integer primary key, tenant_id integer, owner_account_id integer, revision integer',
            'clubhouse_request_events' => 'id integer primary key, tenant_id integer, request_id integer, operation text, actor_id integer, revision integer, created_at text',
            'clubhouse_notification_intents' => 'tenant_id integer, source_event_id integer, request_id integer, operation text, owner_account_id integer, created_at text, completed_at text, last_attempt_at text, attempts integer default 0, error_code text, primary key(tenant_id,source_event_id)',
            'clubhouse_notification_recipients' => 'tenant_id integer, source_event_id integer, account_id integer, notification_id integer, primary key(tenant_id,source_event_id,account_id)',
            'notifications' => 'id integer primary key autoincrement, tenant_id integer, account_id integer, object_type text, object_id integer, title text, body text, created_at text, read_at text',
            'mobile_inbox' => 'id integer primary key autoincrement, tenant_id integer, account_id integer, kind text, object_id integer, event_key text, created_at text, read_at text, unique(tenant_id,account_id,event_key)',
            'mobile_preferences' => 'account_id integer, language text',
            'mobile_module_options' => 'tenant_id integer, key text, name text, active boolean, sort_order integer',
            'mobile_sessions' => 'id text primary key, account_id integer, expires_at text, revoked_at text',
            'clubhouse_push_capabilities' => 'binding_id text primary key, account_id integer, device_id text, session_id text, device_revision integer, binding_revision integer, created_at text',
            'mobile_push_devices' => 'id text primary key, revision integer, revoked_at text, fixed_tenant_id integer, proof_hash text, app_id text, platform text, origin text, token_cipher text, token_hash text, created_at text, updated_at text',
            'mobile_push_bindings' => 'id text primary key, device_id text, account_id integer, session_id text, revision integer, revoked_at text, created_at text, updated_at text',
            'mobile_push_outbox' => "id text primary key, binding_id text, account_id integer, device_id text, tenant_id integer, kind text, object_id integer, event_key text, device_revision integer, binding_revision integer, created_at text, state text default 'pending', lease_until text, outcome_code text, finished_at text, provider_reference text, unique(binding_id,tenant_id,event_key)",
        ] as $table => $columns) $this->db->statement("CREATE TABLE clubora.$table ($columns)");
        $this->db->table('clubora.tenants')->insert([['id' => 1, 'name' => 'Synthetic', 'slug' => 'synthetic'], ['id' => 2, 'name' => 'Other', 'slug' => 'other']]);
        $this->tenant = Tenant::findOrFail(1);
        $this->db->table('clubora.clubhouse_requests')->insert(['id' => 7, 'tenant_id' => 1, 'owner_account_id' => 3, 'revision' => 1]);
        $this->db->table('clubora.mobile_module_options')->insert(['tenant_id' => 1, 'key' => 'Clubhaus', 'name' => 'Clubhaus', 'active' => true, 'sort_order' => 1]);
        // Domain permissions use DB-backed synthetic facts; no real role/profile assignments are touched.
        app()->instance(ModulePermissionService::class, new class {
            public function allows($actor, $tenant, $module, $ability): bool
            {
                return $module === 'clubhouse_requests' && DB::connection('clubunio')->table('clubora.permissions')
                    ->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->where('ability', $ability)->exists();
            }
        });
        $this->partialMock(MemberAccessService::class, fn ($mock) => $mock->shouldReceive('canEnter')->andReturn(true));
        Http::preventStrayRequests(); Http::fake(); Mail::fake();
        $this->provider = new class {
            public int $calls = 0;
            public function send(...$args): array { $this->calls++; return ['state' => 'attention', 'code' => 'synthetic_forbidden_call']; }
        };
        app()->instance(MobilePushFcm::class, $this->provider);
    }

    protected function tearDown(): void
    {
        if (isset($this->provider)) $this->assertSame(0, $this->provider->calls, 'No FCM provider call permitted');
        while ($this->db && $this->db->transactionLevel()) $this->db->rollBack();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function account(int $id, ?string $permission = null, int $tenantId = 1, bool $capable = true): Account
    {
        $this->db->table('clubora.accounts')->insert(['id' => $id, 'username' => "synthetic-$id@example.invalid", 'preferred_locale' => 'en', 'active' => true, 'api_only' => false]);
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => $tenantId, 'account_id' => $id, 'role' => 'trainer', 'portal_enabled' => true]);
        if ($permission) $this->db->table('clubora.permissions')->insert(['tenant_id' => $tenantId, 'account_id' => $id, 'ability' => $permission]);
        $this->db->table('clubora.mobile_sessions')->insert(['id' => "session-$id", 'account_id' => $id, 'expires_at' => now()->addDay()->toIso8601String()]);
        $this->db->table('clubora.mobile_push_devices')->insert(['id' => "device-$id", 'revision' => 1]);
        $this->db->table('clubora.mobile_push_bindings')->insert(['id' => "binding-$id", 'account_id' => $id, 'session_id' => "session-$id", 'device_id' => "device-$id", 'revision' => 1, 'created_at' => now()->subHour()->toIso8601String()]);
        $actor = Account::findOrFail($id);
        if ($capable) $this->register($actor, ['clubhouse_request']);
        return $actor;
    }

    private function register(Account $actor, array $kinds): void
    {
        $session = $this->db->table('clubora.mobile_sessions')->where('account_id', $actor->id)->firstOrFail();
        $this->db->transaction(fn () => app(ClubhouseRequestNotifications::class)->registerCapabilities($actor, $session, 'binding-'.$actor->id, $kinds));
    }

    private function event(string $operation = 'created', int $id = 1, ?int $actor = 1): void
    {
        $this->db->transaction(function () use ($operation, $id, $actor) {
            $this->db->table('clubora.clubhouse_request_events')->insert(['id' => $id, 'tenant_id' => 1, 'request_id' => 7,
                'operation' => $operation, 'actor_id' => $actor, 'revision' => $id, 'created_at' => now()->toIso8601String()]);
            app(ClubhouseRequestNotifications::class)->recordInTransaction(1, 7, $operation, $actor, $id);
        });
    }

    private function deviceRequest(Account $actor, array $changes = [], ?string $sessionId = null): Request
    {
        $this->db->getPdo()->sqliteCreateFunction('hashtextextended', fn ($value, $seed) => 1, 2);
        $this->db->getPdo()->sqliteCreateFunction('pg_advisory_xact_lock', fn ($value) => 1, 1);
        app()->instance(MobilePushRegistry::class, new class {
            public function request(...$args): array { return ['fixed_tenant_id' => null]; }
        });
        app()->instance(MobileSessions::class, new class($actor, $sessionId ?? 'session-'.$actor->id) {
            public function __construct(private Account $actor, private string $sessionId) {}
            public function authenticate(Request $request): Account
            {
                $session = DB::connection('clubunio')->table('clubora.mobile_sessions')->where('id', $this->sessionId)->firstOrFail();
                $request->attributes->set('mobile.session', $session);
                return $this->actor;
            }
        });
        $data = array_replace(['installation_id' => '00000000-0000-4000-8000-000000000099', 'installation_secret' => str_repeat('a', 64),
            'app_id' => 'synthetic.app', 'platform' => 'android', 'token' => str_repeat('synthetic-token', 3), 'revision' => 0,
            'supported_kinds' => ['clubhouse_request']], $changes);
        $request = Request::create('https://synthetic.example/push/devices', 'PUT', $data);
        app()->instance('request', $request);
        return $request;
    }

    public function test_real_registration_hook_updates_and_clears_capabilities_even_without_rotation(): void
    {
        $actor = $this->account(1, 'update', 1, false);
        $this->assertSame(1, app(MobilePushDevices::class)->register($this->deviceRequest($actor))['revision']);
        $proof = $this->db->table('clubora.clubhouse_push_capabilities')->firstOrFail();
        $this->assertSame('session-1', $proof->session_id);
        $request = $this->deviceRequest($actor, ['revision' => 1]);
        $request->request->remove('supported_kinds');
        app(MobilePushDevices::class)->register($request);
        $this->assertSame(0, $this->db->table('clubora.clubhouse_push_capabilities')->count());
        app(MobilePushDevices::class)->register($this->deviceRequest($actor, ['revision' => 1]));
        $this->assertSame(1, $this->db->table('clubora.clubhouse_push_capabilities')->count());
        app(MobilePushDevices::class)->revoke($this->deviceRequest($actor, ['revision' => 1]));
        $this->event(); app(ClubhouseRequestNotifications::class)->replay(1);
        $this->assertSame(0, $this->db->table('clubora.mobile_push_outbox')->count());
    }

    public function test_real_registration_rebinds_proof_and_device_rotation_rejects_stale_revisions(): void
    {
        $actor = $this->account(1, 'update', 1, false);
        app(MobilePushDevices::class)->register($this->deviceRequest($actor));
        $old = $this->db->table('clubora.clubhouse_push_capabilities')->firstOrFail();
        $this->db->table('clubora.mobile_sessions')->insert(['id' => 'replacement', 'account_id' => 1, 'expires_at' => now()->addDay()->toIso8601String()]);
        app(MobilePushDevices::class)->register($this->deviceRequest($actor, ['revision' => 1], 'replacement'));
        $service = app(ClubhouseRequestNotifications::class);
        $oldSession = (object) ['id' => 'session-1', 'account_id' => 1];
        $newSession = (object) ['id' => 'replacement', 'account_id' => 1];
        $this->assertFalse($service->clientSupports($oldSession, $old->binding_id, 1, 1));
        $this->assertTrue($service->clientSupports($newSession, $old->binding_id, 2, 1));
        app(MobilePushDevices::class)->register($this->deviceRequest($actor, ['revision' => 1, 'token' => str_repeat('rotated-token', 3)], 'replacement'));
        $this->assertFalse($service->clientSupports($newSession, $old->binding_id, 2, 1));
        $this->assertTrue($service->clientSupports($newSession, $old->binding_id, 2, 2));
    }

    public function test_registration_validator_rejects_unaccepted_or_nonlist_capability_before_db_writes(): void
    {
        $actor = $this->account(1, null, 1, false);
        foreach ([['all'], ['clubhouse_request', 'clubhouse_request'], ['kind' => 'clubhouse_request'], [['clubhouse_request']], null] as $value) {
            try { app(MobilePushDevices::class)->register($this->deviceRequest($actor, ['supported_kinds' => $value])); $this->fail('Invalid capability accepted'); }
            catch (\Illuminate\Validation\ValidationException) { $this->assertSame(0, $this->db->table('clubora.clubhouse_push_capabilities')->count()); }
        }
    }

    public function test_global_replay_shares_event_budget_and_rotates_busy_tenants(): void
    {
        $this->event('created', 1, null); $this->event('reply', 2, null);
        $this->db->table('clubora.clubhouse_request_events')->where('tenant_id', 1)->update(['created_at' => now()->subHours(2)->toIso8601String()]);
        $this->db->table('clubora.clubhouse_requests')->insert(['id' => 8, 'tenant_id' => 2, 'revision' => 1]);
        $this->db->table('clubora.clubhouse_request_events')->insert(['id' => 3, 'tenant_id' => 2, 'request_id' => 8,
            'operation' => 'created', 'revision' => 1, 'created_at' => now()->subHour()->toIso8601String()]);
        $service = app(ClubhouseRequestNotifications::class);
        $this->assertSame(['completed' => 1, 'failed' => 0, 'tenants' => 1], $service->replayAll(1, 1));
        $this->assertSame(['completed' => 1, 'failed' => 0, 'tenants' => 1], $service->replayAll(1, 1));
        $this->assertSame(2, $this->db->table('clubora.clubhouse_notification_intents')->whereNotNull('completed_at')->count());
        $this->assertNotNull($this->db->table('clubora.clubhouse_notification_intents')->where('tenant_id', 1)->whereNotNull('completed_at')->first());
        $this->assertNotNull($this->db->table('clubora.clubhouse_notification_intents')->where('tenant_id', 2)->whereNotNull('completed_at')->first());
    }

    public function test_scheduler_is_exact_dev_stage_only_and_registration_has_no_db_queries(): void
    {
        $this->db->enableQueryLog(); $this->db->flushQueryLog();
        \Illuminate\Support\Facades\Artisan::all();
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($entry) => str_contains($entry->command ?? '', 'clubunio:clubhouse-notifications'));
        $this->assertNotNull($event);
        $this->assertSame([], $this->db->getQueryLog());
        $this->assertSame('* * * * *', $event->expression);
        $this->assertStringContainsString('--limit=20 --tenants=20', $event->command);
        $this->assertTrue($event->withoutOverlapping);
        foreach (['clubunio_prod' => false, 'clubunio_dev' => true, 'clubunio_stage' => true, 'fake_stage' => false] as $name => $allowed) {
            config(['database.connections.clubunio.driver' => 'pgsql', 'database.connections.clubunio.database' => $name]);
            $this->assertSame($allowed, $event->filtersPass(app()));
        }
        $this->assertSame([], $this->db->getQueryLog());
    }

    public function test_only_writers_approvers_and_active_explicit_grants_receive_staff_notifications(): void
    {
        $this->account(1, 'update'); $this->account(2, 'view'); $this->account(3); $this->account(4, 'approve');
        $this->account(5); $this->account(6); $this->account(8, 'update', 2);
        $this->db->table('clubora.clubhouse_grants')->insert([
            ['tenant_id' => 1, 'account_id' => 5, 'active' => true, 'requests_write' => true],
            ['tenant_id' => 1, 'account_id' => 6, 'active' => false, 'requests_write' => true],
        ]);
        $this->event();
        $this->assertSame(['completed' => 1, 'failed' => 0], app(ClubhouseRequestNotifications::class)->replay(1));
        $this->assertSame([1, 4, 5], $this->db->table('clubora.notifications')->orderBy('account_id')->pluck('account_id')->all());
        $this->assertSame(3, $this->db->table('clubora.mobile_push_outbox')->count());
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_owner_status_reply_public_and_duplicate_identity(): void
    {
        $this->account(1, 'update'); $this->account(3);
        $this->event('reply');
        $service = app(ClubhouseRequestNotifications::class);
        $service->changed(1, 7, 'reply', 1); $service->changed(1, 7, 'reply', 1);
        $this->assertSame(0, $this->db->table('clubora.notifications')->count());
        $service->replay(1);
        $this->assertSame([1, 3], $this->db->table('clubora.notifications')->orderBy('account_id')->pluck('account_id')->all());
        $this->assertSame(2, $this->db->table('clubora.mobile_push_outbox')->count());
        $this->db->table('clubora.clubhouse_requests')->where('id', 7)->update(['owner_account_id' => null]);
        $this->event('created', 2, null); $service->changed(1, 7, 'created', null); $service->replay(1);
        $this->assertSame(3, $this->db->table('clubora.notifications')->count());
        $this->assertSame(2, $this->db->table('clubora.accounts')->count());
    }

    public function test_intent_survives_callback_crash_and_fanout_failure_and_replays_without_loss(): void
    {
        $this->account(1, 'update'); $this->event();
        $this->assertSame(0, $this->db->table('clubora.notifications')->count());
        app()->instance(MobilePushOutbox::class, new class {
            public function enqueue(...$args): int { throw new \RuntimeException('Synthetic queue unavailable'); }
        });
        $this->assertSame(['completed' => 0, 'failed' => 1], app(ClubhouseRequestNotifications::class)->replay(1));
        $this->assertSame(0, $this->db->table('clubora.notifications')->count());
        $this->assertSame(0, $this->db->table('clubora.mobile_inbox')->count());
        $this->assertSame('fanout_failed', $this->db->table('clubora.clubhouse_notification_intents')->value('error_code'));
        $this->assertSame(1, $this->db->table('clubora.clubhouse_notification_intents')->value('attempts'));
        app()->instance(MobilePushOutbox::class, new MobilePushOutbox());
        $this->assertTrue(app(ClubhouseRequestNotifications::class)->processNext(1));
        $this->assertFalse(app(ClubhouseRequestNotifications::class)->processNext(1));
        $this->assertSame(1, $this->db->table('clubora.notifications')->count());
        $this->assertSame(1, $this->db->table('clubora.mobile_push_outbox')->count());
        Http::assertNothingSent();
    }

    public function test_rights_revoked_before_enqueue_and_delivery_are_fresh(): void
    {
        $actor = $this->account(1, 'update'); $this->event();
        $this->db->table('clubora.permissions')->delete();
        app(ClubhouseRequestNotifications::class)->replay(1);
        $this->assertSame(0, $this->db->table('clubora.notifications')->count());
        $this->db->table('clubora.permissions')->insert(['tenant_id' => 1, 'account_id' => 1, 'ability' => 'approve']);
        $this->event('confirm', 2); app(ClubhouseRequestNotifications::class)->replay(1);
        $this->assertTrue(app(MobilePushOutbox::class)->targetAllowed($actor, $this->tenant, 'clubhouse_request', 7));
        $this->db->table('clubora.permissions')->delete();
        $this->assertFalse(app(MobilePushOutbox::class)->targetAllowed($actor, $this->tenant, 'clubhouse_request', 7));
        config(['clubunio-mobile-push.delivery_enabled' => true]);
        $this->assertTrue(app(MobilePushOutbox::class)->deliverOne());
        $this->assertSame('authorization_changed', $this->db->table('clubora.mobile_push_outbox')->value('outcome_code'));
        Http::assertNothingSent();
    }

    public function test_foreign_tenant_module_optout_and_legacy_client_are_closed(): void
    {
        $actor = $this->account(1, 'update', 1, false); $this->event(); app(ClubhouseRequestNotifications::class)->replay(1);
        $this->assertSame(1, $this->db->table('clubora.mobile_inbox')->count());
        $this->assertSame(0, $this->db->table('clubora.mobile_push_outbox')->count());
        $this->assertFalse(app(MobilePushOutbox::class)->targetAllowed($actor, Tenant::findOrFail(2), 'clubhouse_request', 7));
        $this->db->table('clubora.mobile_module_options')->update(['active' => false]);
        $this->assertFalse(app(MobilePushOutbox::class)->targetAllowed($actor, $this->tenant, 'clubhouse_request', 7));
        $this->assertSame(['request_id' => 7], app(ClubhouseRequestNotifications::class)->target($actor, $this->tenant, 7, false));
    }

    public function test_device_optout_session_revocation_and_uncertain_delivery_never_call_fcm(): void
    {
        $this->account(1, 'update'); $this->event(); app(ClubhouseRequestNotifications::class)->replay(1);
        $this->db->table('clubora.mobile_push_bindings')->update(['revoked_at' => now()->toIso8601String()]);
        $this->event('reply', 2); app(ClubhouseRequestNotifications::class)->replay(1);
        $this->assertSame(1, $this->db->table('clubora.mobile_push_outbox')->count());
        config(['clubunio-mobile-push.delivery_enabled' => true]);
        app(MobilePushOutbox::class)->deliverOne();
        $this->assertSame('discarded', $this->db->table('clubora.mobile_push_outbox')->value('state'));
        $this->db->table('clubora.mobile_push_outbox')->update(['state' => 'sending', 'lease_until' => now()->subMinute()->toIso8601String()]);
        $this->assertFalse(app(MobilePushOutbox::class)->deliverOne());
        $this->assertSame('attention', $this->db->table('clubora.mobile_push_outbox')->value('state'));
        $this->assertSame('delivery_uncertain', $this->db->table('clubora.mobile_push_outbox')->value('outcome_code'));
        Http::assertNothingSent();
    }

    public function test_ids_only_envelope_and_fixed_localized_presentation(): void
    {
        $data = (new MobilePushEnvelope(1, 1, 'clubhouse_request', 7, '00000000-0000-4000-8000-000000000001'))->data();
        $this->assertSame(['v', 'account_id', 'tenant_id', 'kind', 'object_id', 'delivery_id'], array_keys($data));
        $this->assertSame('Clubhouse request', app(MobilePushPresentation::class)->clubhouse('en')['title']);
        $this->assertSame('Clubhaus-Anfrage', app(MobilePushPresentation::class)->clubhouse('de')['title']);
        $this->assertFalse(app(ClubhouseRequestNotifications::class)->clientSupports((object) []));
        $de = require base_path('lang/de/clubhouse_notifications.php');
        $en = require base_path('lang/en/clubhouse_notifications.php');
        $this->assertSame(array_keys($de), array_keys($en));
        foreach ($en as $key => $value) {
            preg_match_all('/:[a-z_]+/', $value, $expected);
            preg_match_all('/:[a-z_]+/', $de[$key], $actual);
            $this->assertSame($expected[0], $actual[0]);
        }
    }

    public function test_business_rollback_erases_source_and_intent_together(): void
    {
        $this->db->beginTransaction(); $this->event(); $this->db->rollBack();
        $this->assertSame(0, $this->db->table('clubora.clubhouse_request_events')->count());
        $this->assertSame(0, $this->db->table('clubora.clubhouse_notification_intents')->count());
    }

    public function test_source_reconciliation_covers_missing_callback_and_missing_intent(): void
    {
        $this->account(1, 'update'); $this->event();
        $this->db->table('clubora.clubhouse_notification_intents')->delete();
        $this->assertTrue(app(ClubhouseRequestNotifications::class)->processNext(1));
        $this->assertSame(1, $this->db->table('clubora.notifications')->count());
        $this->assertSame(1, $this->db->table('clubora.clubhouse_notification_intents')->count());
    }

    public function test_capability_removal_on_legacy_registration_discards_pending_push(): void
    {
        $actor = $this->account(1, 'update'); $this->event(); app(ClubhouseRequestNotifications::class)->replay(1);
        $this->register($actor, []);
        $this->assertSame(0, $this->db->table('clubora.clubhouse_push_capabilities')->count());
        config(['clubunio-mobile-push.delivery_enabled' => true]);
        $this->assertTrue(app(MobilePushOutbox::class)->deliverOne());
        $this->assertSame('client_kind_unsupported', $this->db->table('clubora.mobile_push_outbox')->value('outcome_code'));
    }

    public function test_capability_is_bound_to_account_session_and_both_revisions_not_json(): void
    {
        $actor = $this->account(1);
        $service = app(ClubhouseRequestNotifications::class);
        $session = $this->db->table('clubora.mobile_sessions')->firstOrFail();
        $this->assertTrue($service->clientSupports($session, 'binding-1', 1, 1));
        $this->assertFalse($service->clientSupports($session, 'binding-1', 2, 1));
        $this->assertFalse($service->clientSupports($session, 'binding-1', 1, 2));
        $this->assertFalse($service->clientSupports((object) ['id' => 'different', 'account_id' => 1], 'binding-1', 1, 1));
        $this->assertFalse($service->clientSupports((object) ['id' => $session->id, 'account_id' => 2], 'binding-1', 1, 1));
        $this->register($actor, []);
        $session->push_kinds = ['clubhouse_request'];
        $this->assertFalse($service->clientSupports($session, 'binding-1', 1, 1));
    }

    public function test_capability_rejects_unknown_values_without_changing_existing_proof(): void
    {
        $actor = $this->account(1);
        try { $this->register($actor, ['all']); $this->fail('Unknown capability accepted'); }
        catch (\InvalidArgumentException) { $this->assertSame(1, $this->db->table('clubora.clubhouse_push_capabilities')->count()); }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $session = (object) ['id' => 'foreign-session', 'account_id' => 1];
        $this->db->transaction(fn () => app(ClubhouseRequestNotifications::class)->registerCapabilities($actor, $session, 'binding-1', ['clubhouse_request']));
    }

    public function test_session_account_swap_is_discarded_before_provider(): void
    {
        $this->account(1, 'update'); $this->event(); app(ClubhouseRequestNotifications::class)->replay(1);
        $this->db->table('clubora.mobile_sessions')->update(['account_id' => 999]);
        config(['clubunio-mobile-push.delivery_enabled' => true]);
        $this->assertTrue(app(MobilePushOutbox::class)->deliverOne());
        $this->assertSame('authorization_changed', $this->db->table('clubora.mobile_push_outbox')->value('outcome_code'));
    }

    public function test_offline_migration_extends_actual_constraints_without_fixed_enum_replacement(): void
    {
        $migration = require base_path('database/clubunio/2026_12_01_010030_clubhouse_request_notifications.php');
        $sql = $migration->sql();
        $this->assertStringContainsString('pg_get_expr(conbin,conrelid)', $sql);
        $this->assertStringContainsString("('mobile_inbox','kind')", $sql);
        $this->assertStringContainsString('clubhouse_request', $sql);
        $this->assertStringContainsString('Mixed kind check', $sql);
    }
}
