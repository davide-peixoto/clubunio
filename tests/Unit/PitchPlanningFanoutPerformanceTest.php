<?php

namespace Tests\Unit;

use App\ClubUnio\Mobile\MobilePushOutbox;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\MemberAccessService;
use App\ClubUnio\Services\MessageLookupValue;
use App\ClubUnio\Services\MessageTemplateService;
use App\ClubUnio\Services\PitchPlanningNotificationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Isolated SQLite; actual templates, recipient selection, inbox and enqueue boundary. */
final class PitchPlanningFanoutPerformanceTest extends TestCase
{
    private $db;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'cache.default' => 'array',
            'database.default' => 'clubunio', 'database.connections' => ['clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']],
            'clubunio-mobile-push.enabled' => true, 'clubunio-mobile-push.delivery_enabled' => false,
            'clubunio-languages.enabled' => ['de' => 'Deutsch', 'en' => 'English'], 'clubunio-languages.default' => 'de']);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants' => 'id INTEGER PRIMARY KEY,name TEXT,default_locale TEXT',
            'tenant_settings' => 'tenant_id INTEGER,area TEXT,key TEXT,enabled BOOLEAN,encrypted_value TEXT',
            'accounts' => 'id INTEGER PRIMARY KEY,username TEXT,display_name TEXT,preferred_locale TEXT,active BOOLEAN,api_only BOOLEAN',
            'tenant_accounts' => 'tenant_id INTEGER,account_id INTEGER,role TEXT,portal_enabled BOOLEAN,UNIQUE(tenant_id,account_id)',
            'members' => 'id INTEGER PRIMARY KEY,tenant_id INTEGER,archived_at TEXT,exit_date TEXT,status_id INTEGER',
            'member_statuses' => 'id INTEGER PRIMARY KEY,tenant_id INTEGER,ends_membership BOOLEAN',
            'team_seasons' => 'id INTEGER PRIMARY KEY,tenant_id INTEGER,label TEXT',
            'team_staff' => 'tenant_id INTEGER,team_season_id INTEGER,member_id INTEGER,active BOOLEAN',
            'account_member_links' => 'tenant_id INTEGER,account_id INTEGER,member_id INTEGER,kind TEXT,state TEXT',
            'training_options' => 'id INTEGER PRIMARY KEY,tenant_id INTEGER,category TEXT,name TEXT',
            'lookup_translations' => 'id INTEGER PRIMARY KEY,tenant_id INTEGER,source_table TEXT,source_id TEXT,source_name TEXT,locale TEXT,label TEXT',
            'message_templates' => 'id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,event_key TEXT,channel TEXT,locale TEXT,title TEXT,body TEXT,active BOOLEAN,revision INTEGER,created_at TEXT,updated_at TEXT,UNIQUE(tenant_id,event_key,channel,locale)',
            'message_template_revisions' => 'id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,template_id INTEGER,revision INTEGER,title TEXT,body TEXT,active BOOLEAN,actor_id INTEGER,created_at TEXT',
            'pitch_planning_events' => 'id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,event_key TEXT,fingerprint TEXT,action TEXT,actor_id INTEGER,requester_account_id INTEGER,team_season_ids TEXT,source_key TEXT,source_date TEXT,payload TEXT,notifications_recorded_at TEXT,payload_encrypted TEXT,delivery_state TEXT,created_at TEXT,UNIQUE(tenant_id,event_key)',
            'notifications' => 'id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,account_id INTEGER,object_type TEXT,object_id INTEGER,title TEXT,body TEXT,created_at TEXT,read_at TEXT',
            'mobile_inbox' => 'id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,account_id INTEGER,kind TEXT,object_id INTEGER,event_key TEXT,created_at TEXT,UNIQUE(tenant_id,account_id,event_key)',
            'mobile_sessions' => 'id TEXT PRIMARY KEY,account_id INTEGER,revoked_at TEXT,expires_at TEXT',
            'mobile_push_devices' => 'id TEXT PRIMARY KEY,revision INTEGER,revoked_at TEXT,fixed_tenant_id INTEGER',
            'mobile_push_bindings' => 'id TEXT PRIMARY KEY,device_id TEXT,account_id INTEGER,session_id TEXT,revision INTEGER,revoked_at TEXT,created_at TEXT',
            'mobile_push_outbox' => "id TEXT PRIMARY KEY,binding_id TEXT,account_id INTEGER,device_id TEXT,tenant_id INTEGER,kind TEXT,object_id INTEGER,event_key TEXT,device_revision INTEGER,binding_revision INTEGER,created_at TEXT,state TEXT DEFAULT 'pending',UNIQUE(binding_id,tenant_id,event_key)",
            'synthetic_source' => 'id INTEGER PRIMARY KEY,revision INTEGER',
        ] as $table => $columns) {
            $this->db->statement('CREATE TABLE clubora.'.$table.'('.$columns.')');
        }
        $this->db->table('clubora.tenants')->insert(['id' => 1, 'name' => 'Synthetic club', 'default_locale' => 'de']);
        $this->tenant = Tenant::findOrFail(1);
        $this->db->table('clubora.team_seasons')->insert(['id' => 11, 'tenant_id' => 1, 'label' => 'Synthetic team']);
        foreach ([1 => 'Feld A', 2 => 'Feld B', 3 => 'Foreign field'] as $id => $name) {
            $this->db->table('clubora.training_options')->insert(['id' => $id, 'tenant_id' => $id === 3 ? 2 : 1, 'category' => 'field', 'name' => $name]);
        }
        foreach ([1 => 'Pitch A', 2 => 'Pitch B'] as $id => $label) {
            $this->db->table('clubora.lookup_translations')->insert([
                'id' => $id, 'tenant_id' => 1, 'source_table' => 'training_options', 'source_id' => (string) $id,
                'source_name' => 'Feld '.($id === 1 ? 'A' : 'B'), 'locale' => 'en', 'label' => $label]);
        }
        $this->partialMock(MemberAccessService::class, fn ($mock) => $mock->shouldReceive('canEnter')->andReturn(true));
        app(MessageTemplateService::class)->seed($this->tenant);
        $this->travelTo(Carbon::parse('2026-12-01 12:00', 'Europe/Zurich'));
        request()->setMethod('POST');
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        Http::assertNothingSent();
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function account(int $id, string $locale = 'de', string $role = 'trainer', array $overrides = [], bool $staff = true): Account
    {
        $this->db->table('clubora.accounts')->insert($overrides + ['id' => $id, 'username' => 'person'.$id.'@example.invalid',
            'display_name' => 'Synthetic '.$id, 'preferred_locale' => $locale, 'active' => true, 'api_only' => false]);
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => $id, 'role' => $role, 'portal_enabled' => true]);
        if ($staff) {
            $this->db->table('clubora.members')->insert(['id' => $id, 'tenant_id' => 1]);
            $this->db->table('clubora.team_staff')->insert(['tenant_id' => 1, 'team_season_id' => 11, 'member_id' => $id, 'active' => true]);
            $this->db->table('clubora.account_member_links')->insert(['tenant_id' => 1, 'account_id' => $id, 'member_id' => $id, 'kind' => 'self', 'state' => 'approved']);
        }

        return Account::findOrFail($id);
    }

    private function device(int $id): void
    {
        $this->db->table('clubora.mobile_sessions')->insert(['id' => 'session-'.$id, 'account_id' => $id, 'expires_at' => now()->addDay()->toIso8601String()]);
        $this->db->table('clubora.mobile_push_devices')->insert(['id' => 'device-'.$id, 'revision' => 1]);
        $this->db->table('clubora.mobile_push_bindings')->insert(['id' => 'binding-'.$id, 'device_id' => 'device-'.$id,
            'account_id' => $id, 'session_id' => 'session-'.$id, 'revision' => 1, 'created_at' => now()->subMinute()->toIso8601String()]);
    }

    private function event(string $action = 'cancelled', ?int $previous = 1, ?int $next = 2): array
    {
        $after = ['key' => 'training:40:2026-12-03', 'source' => 'training', 'source_id' => 40, 'original_date' => '2026-12-03',
            'date' => '2026-12-03', 'starts_at' => '18:00', 'ends_at' => '19:30', 'duration_minutes' => 90,
            'field_id' => $next, 'area_id' => null, 'revision' => '1:1', 'status' => $action === 'cancelled' ? 'cancelled' : 'approved'];

        return ['event_key' => $after['key'].':1:1:'.$action, 'action' => $action, 'actor_id' => 1, 'requester_account_id' => 3,
            'team_season_ids' => [11], 'before' => $previous === null ? null : array_replace($after, ['field_id' => $previous,
                'date' => '2026-12-02', 'starts_at' => '17:00', 'ends_at' => '18:30', 'revision' => '1:0']), 'after' => $after];
    }

    private function record(array $event): array
    {
        $this->db->flushQueryLog();
        $this->db->enableQueryLog();
        try {
            $this->db->transaction(fn () => app(PitchPlanningNotificationService::class)->record($this->tenant, $event));

            return $this->db->getQueryLog();
        } finally {
            $this->db->disableQueryLog();
        }
    }

    private function ids(string $table): array
    {
        return $this->db->table('clubora.'.$table)->orderBy('account_id')->pluck('account_id')->all();
    }

    private function selects(array $queries, string $table): array
    {
        return array_values(array_filter($queries, fn ($q) => str_starts_with(strtolower($q['query']), 'select ')
            && str_contains($q['query'], 'from "clubora"."'.$table.'"')));
    }

    public static function populations(): array
    {
        return ['two' => [2], 'eighty' => [80], 'one hundred sixty' => [160]];
    }

    #[DataProvider('populations')]
    public function test_account_template_and_field_reads_remain_bounded_for_mixed_language_fanout(int $count): void
    {
        foreach (range(1, $count) as $id) {
            $this->account($id, $id % 2 ? 'de' : 'en');
        }
        $queries = $this->record($this->event('moved'));
        self::assertSame(range(1, $count), $this->ids('notifications'));
        self::assertSame(range(1, $count), $this->ids('mobile_inbox'));
        $accountModels = array_filter($this->selects($queries, 'accounts'), fn ($q) => ! str_contains($q['query'], ' join '));
        self::assertLessThanOrEqual(1, count($accountModels), 'Account hydration must be at most one batch, not one lookup per recipient.');
        self::assertLessThanOrEqual(2, count($this->selects($queries, 'message_templates')), 'At most one push template per recipient language.');
        self::assertLessThanOrEqual(1, count($this->selects($queries, 'training_options')));
        $reads = array_filter($queries, fn ($q) => str_starts_with(strtolower($q['query']), 'select '));
        self::assertLessThanOrEqual($count + 12, count($reads), 'Only device-candidate reads may grow per recipient.');
        self::assertLessThanOrEqual($count, count($this->selects($queries, 'mobile_push_bindings')));
        self::assertSame([], $this->ids('mobile_push_outbox'));
        $this->assertSame('held', $this->db->table('clubora.pitch_planning_events')->value('delivery_state'));
    }

    public static function fieldPairs(): array
    {
        return ['same field' => [1, 1], 'different fields' => [1, 2], 'no previous' => [null, 2],
            'no field' => [null, null], 'foreign previous' => [3, 2], 'foreign new' => [1, 3]];
    }

    #[DataProvider('fieldPairs')]
    public function test_batched_fields_match_individual_recipient_template_rendering_in_both_languages(?int $previous, ?int $next): void
    {
        $this->account(1, 'de');
        $this->account(2, 'en');
        $this->device(1);
        $this->device(2);
        $event = $this->event('moved', $previous, $next);
        $queries = $this->record($event);
        $values = ['verein' => $this->tenant->name, 'mannschaft' => 'Synthetic team', 'datum' => '2026-12-03 18:00'];
        foreach (['previous' => $event['before'], 'new' => $event['after']] as $prefix => $entry) {
            $field = $this->db->table('clubora.training_options')->where('tenant_id', 1)->where('id', $entry['field_id'] ?? null)->first();
            $values[$prefix.'_field'] = $field ? new MessageLookupValue('training_options', (array) $field) : '';
            $values[$prefix.'_date'] = $entry['date'] ?? '';
            $values[$prefix.'_time'] = isset($entry['starts_at']) ? $entry['starts_at'].'-'.$entry['ends_at'] : '';
        }
        foreach ([1, 2] as $id) {
            $expected = app(MessageTemplateService::class)->renderForAccount($this->tenant, 'pitch.booking.moved', 'push', $values, $id);
            $actual = $this->db->table('clubora.notifications')->where('account_id', $id)->sole();
            self::assertSame($expected['title'], $actual->title);
            self::assertSame($expected['body'], $actual->body);
            self::assertStringNotContainsString('Foreign field', $actual->body);
        }
        self::assertLessThanOrEqual(1, count($this->selects($queries, 'training_options')));
        self::assertSame([1, 2], $this->ids('notifications'));
        self::assertSame([1, 2], $this->ids('mobile_inbox'));
        self::assertSame([1, 2], $this->ids('mobile_push_outbox'));
    }

    public function test_requested_email_deduplication_and_cross_account_language_resolution_are_unchanged(): void
    {
        $this->account(1, 'en', 'admin', ['username' => ' Shared@Example.invalid ']);
        $this->account(2, 'de', 'office', ['username' => 'shared@example.invalid']);
        $this->account(3, 'en', 'office', ['username' => 'only@example.invalid']);
        $this->account(4, 'en', 'office', ['username' => 'invalid-email']);
        $this->account(5, 'de', 'trainer', ['username' => 'ONLY@example.invalid'], false);
        $this->record($this->event('requested'));
        self::assertSame([1, 2, 3, 4], $this->ids('notifications'));
        $row = $this->db->table('clubora.pitch_planning_events')->sole();
        $mail = json_decode(Crypt::decryptString($row->payload_encrypted), true, flags: JSON_THROW_ON_ERROR)['deliveries'];
        self::assertSame(['shared@example.invalid', 'only@example.invalid'], array_column($mail, 'intended_to'));
        self::assertSame(['de-CH', 'de-CH'], array_column($mail, 'locale'));
        foreach ($mail as $delivery) {
            $expected = app(MessageTemplateService::class)->renderForEmail($this->tenant, 'pitch.friendly.requested',
                ['verein' => $this->tenant->name, 'mannschaft' => 'Synthetic team', 'datum' => '2026-12-03 18:00'], $delivery['intended_to']);
            self::assertSame($expected + ['intended_to' => $delivery['intended_to'], 'intended_cc' => []], $delivery);
        }
        self::assertSame('ready', $row->delivery_state);
    }

    public function test_explicitly_disabled_language_is_not_replaced_by_another_batch_variant(): void
    {
        $this->account(1, 'de');
        $this->account(2, 'en');
        $this->db->table('clubora.message_templates')->where('event_key', 'pitch.booking.cancelled')->where('locale', 'en-GB')->update(['active' => false]);
        $this->record($this->event());
        self::assertSame([1], $this->ids('notifications'));
        self::assertSame([1], $this->ids('mobile_inbox'));
    }

    public function test_batch_render_does_not_cache_recipient_rights_for_real_enqueue(): void
    {
        $this->account(1, 'de');
        $this->account(2, 'en');
        $this->device(1);
        $this->device(2);
        $templates = \Mockery::mock(MessageTemplateService::class)->makePartial();
        $templates->shouldReceive('renderForAccounts')->once()->andReturnUsing(function ($tenant, $event, $channel, $values, $ids) {
            $messages = (new MessageTemplateService)->renderForAccounts($tenant, $event, $channel, $values, $ids);
            $this->db->table('clubora.accounts')->where('id', 2)->update(['active' => false]);

            return $messages;
        });
        $this->app->instance(MessageTemplateService::class, $templates);
        $this->record($this->event());
        self::assertSame([1, 2], $this->ids('notifications'));
        self::assertSame([1, 2], $this->ids('mobile_inbox'));
        self::assertSame([1], $this->ids('mobile_push_outbox'));
    }

    public function test_fresh_staff_revocation_affects_next_fanout_and_historical_delivery_target(): void
    {
        $actor = $this->account(1);
        $this->device(1);
        $this->record($this->event());
        $id = $this->db->table('clubora.pitch_planning_events')->value('id');
        $this->db->table('clubora.team_staff')->where('member_id', 1)->update(['active' => false]);
        self::assertFalse(app(MobilePushOutbox::class)->targetAllowed($actor, $this->tenant, 'pitch_planning', $id));
        $this->record($this->event('moved'));
        self::assertSame([1], $this->ids('notifications'));
        self::assertSame([1], $this->ids('mobile_push_outbox'));
    }

    public function test_replay_does_not_reread_accounts_templates_or_fields_or_duplicate_inbox(): void
    {
        $this->account(1);
        $this->device(1);
        $event = $this->event();
        $this->record($event);
        $this->db->table('clubora.accounts')->where('id', 1)->update(['preferred_locale' => 'en']);
        app()->setLocale('en');
        $queries = $this->record($event);
        foreach (['accounts', 'message_templates', 'training_options'] as $table) {
            self::assertSame([], $this->selects($queries, $table));
        }
        self::assertSame([1], $this->ids('notifications'));
        self::assertSame([1], $this->ids('mobile_inbox'));
        self::assertSame([1], $this->ids('mobile_push_outbox'));
    }

    public function test_invalid_second_language_rolls_back_source_and_all_fanout_rows(): void
    {
        $this->account(1, 'de');
        $this->account(2, 'en');
        $this->db->table('clubora.message_templates')->where('event_key', 'pitch.booking.cancelled')->where('locale', 'en-GB')->update(['body' => '{{ forbidden }}']);
        try {
            $this->db->transaction(function () {
                $this->db->table('clubora.synthetic_source')->insert(['id' => 1, 'revision' => 2]);
                app(PitchPlanningNotificationService::class)->record($this->tenant, $this->event());
            });
            self::fail('Broken language variant accepted');
        } catch (ValidationException) {
            foreach (['synthetic_source', 'pitch_planning_events', 'notifications', 'mobile_inbox', 'mobile_push_outbox'] as $table) {
                self::assertSame(0, $this->db->table('clubora.'.$table)->count());
            }
        }
    }
}
