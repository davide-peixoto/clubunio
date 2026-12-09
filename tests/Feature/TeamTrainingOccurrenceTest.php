<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Models\TrainingOption;
use App\ClubUnio\Services\ActiveTrainingPlan;
use App\ClubUnio\Services\PitchPlanningProjection;
use App\ClubUnio\Services\PitchPlanningService;
use App\ClubUnio\Services\SignageService;
use App\ClubUnio\Services\TeamTrainingOccurrenceService;
use Carbon\CarbonImmutable as Time;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Synthetic SQLite only; real dated projection and geometry, captured planner audit boundary. */
final class TeamTrainingOccurrenceTest extends TestCase
{
    private $db;

    private Tenant $tenant;

    private Account $actor;

    private TeamTrainingOccurrenceService $service;

    private PitchPlanningProjection $projection;

    private array $changes = [];

    private bool $failAudit = false;

    private int $period = 1;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'cache.default' => 'array', 'session.driver' => 'array',
            'database.default' => 'clubunio', 'database.connections' => [
                'clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            ]]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->setQueryGrammar(new class($this->db) extends SQLiteGrammar
        {
            public function wrap($value, $prefixAlias = false)
            {
                return preg_replace('/"clubora"\."([^"]+)"\.\*/', '"$1".*', parent::wrap($value, $prefixAlias));
            }
        });
        foreach ([
            'tenants' => 'slug TEXT,name TEXT',
            'accounts' => 'username TEXT,api_only INTEGER DEFAULT 0',
            'teams' => 'name TEXT', 'seasons' => 'name TEXT,starts_on TEXT,ends_on TEXT',
            'team_seasons' => 'team_id INTEGER,season_id INTEGER,label TEXT',
            'training_options' => 'category TEXT,code TEXT,name TEXT',
            'training_slots' => 'team_season_id INTEGER,period_id INTEGER,weekday_id INTEGER,field_id INTEGER,area_id INTEGER,hall TEXT,starts_at TEXT,ends_at TEXT,all_fields INTEGER DEFAULT 1,without_main INTEGER DEFAULT 0,synthetic_only INTEGER DEFAULT 0',
            'pitch_areas' => 'field_id INTEGER,name_de TEXT,name_en TEXT,x NUMERIC,y NUMERIC,width NUMERIC,height NUMERIC',
            'facility_statuses' => 'code TEXT,name TEXT,blocks_training INTEGER DEFAULT 0',
            'field_availabilities' => 'field_id INTEGER,status_id INTEGER',
            'pitch_training_exceptions' => 'training_slot_id INTEGER,original_date TEXT,date TEXT,starts_at TEXT,duration_minutes INTEGER,field_id INTEGER,area_id INTEGER,cancelled INTEGER DEFAULT 0',
            'automatic_team_planning_sources' => 'team_season_id INTEGER,event_id INTEGER,source_kind TEXT,source_key TEXT,source_id INTEGER,original_date TEXT,managed INTEGER DEFAULT 0',
            'automatic_team_planning_events' => 'team_season_id INTEGER,actor_id INTEGER,operation TEXT,source_key TEXT,data TEXT',
            'team_events' => 'team_season_id INTEGER,title TEXT,kind TEXT,status TEXT,starts_at TEXT,ends_at TEXT,deadline_at TEXT,location TEXT,description TEXT,mode TEXT,capacity INTEGER,series_key TEXT,series_exception INTEGER DEFAULT 0,deleted_at TEXT',
            'object_changes' => 'actor_id INTEGER,object_type TEXT,object_id INTEGER,before_value TEXT,after_value TEXT',
            'competitions' => 'plays_on TEXT,starts_at TEXT,field_id INTEGER,host_name TEXT,guest_name TEXT',
            'pitch_requests' => 'date TEXT,starts_at TEXT,duration_minutes INTEGER,field_id INTEGER,area_id INTEGER,status TEXT,team_season_id INTEGER,opponent TEXT,requester_account_id INTEGER',
            'pitch_blocks' => 'date TEXT,starts_at TEXT,duration_minutes INTEGER,field_id INTEGER,area_id INTEGER,status TEXT,reason TEXT',
            'pitch_competition_settings' => 'competition_id INTEGER,area_id INTEGER,duration_minutes INTEGER,withdrawn INTEGER',
            'pitch_competition_teams' => 'competition_id INTEGER,team_season_id INTEGER',
            'pitch_planning_events' => 'event_key TEXT',
        ] as $table => $fields) {
            $this->db->statement('CREATE TABLE clubora.'.$table.'(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,
                active INTEGER DEFAULT 1,revision INTEGER DEFAULT 1,created_at TEXT,updated_at TEXT,'.$fields.')');
        }
        $this->insert('tenants', ['id' => 1, 'name' => 'Synthetic club', 'slug' => 'fixture']);
        $this->insert('tenants', ['id' => 2, 'tenant_id' => 2, 'name' => 'Other club', 'slug' => 'foreign']);
        $this->insert('accounts', ['id' => 1, 'username' => 'synthetic']);
        $this->insert('teams', ['id' => 10, 'name' => 'Synthetic team']);
        $this->insert('seasons', ['id' => 20, 'name' => 'Synthetic season', 'starts_on' => '2026-08-01', 'ends_on' => '2027-06-30']);
        $this->insert('team_seasons', ['id' => 30, 'team_id' => 10, 'season_id' => 20, 'label' => 'Synthetic']);
        foreach ([1 => ['period', 'W'], 2 => ['weekday', '3'], 3 => ['field', 'P'], 4 => ['field', 'Q'], 5 => ['period', 'S']] as $id => [$category, $code]) {
            $this->insert('training_options', ['id' => $id, 'category' => $category, 'code' => $code, 'name' => 'Synthetic '.$id]);
        }
        foreach ([11 => [3, 0], 12 => [3, .5], 13 => [4, 0]] as $id => [$field, $x]) {
            $this->insert('pitch_areas', ['id' => $id, 'field_id' => $field, 'name_de' => 'Teil '.$id, 'name_en' => 'Area '.$id,
                'x' => $x, 'y' => 0, 'width' => .5, 'height' => 1]);
        }
        $this->insert('facility_statuses', ['id' => 1, 'code' => 'OPEN', 'name' => 'Open']);
        $this->insert('facility_statuses', ['id' => 2, 'code' => 'CLOSED', 'name' => 'Closed', 'blocks_training' => 1]);
        foreach ([3, 4] as $field) {
            $this->insert('field_availabilities', ['field_id' => $field, 'status_id' => 1]);
        }
        $this->insert('training_slots', ['id' => 40, 'team_season_id' => 30, 'period_id' => 1, 'weekday_id' => 2,
            'field_id' => 3, 'area_id' => 11, 'starts_at' => '18:00', 'ends_at' => '19:30']);
        $this->insert('team_events', ['id' => 50, 'team_season_id' => 30, 'title' => 'Synthetic training', 'kind' => 'TRAINING',
            'status' => 'AKTIV', 'starts_at' => '2026-12-01T18:00:00+01:00', 'ends_at' => '2026-12-01T19:30:00+01:00',
            'deadline_at' => '2026-12-01T18:00:00+01:00', 'mode' => 'ABMELDEN']);
        $this->link();
        $this->tenant = Tenant::findOrFail(1);
        $this->actor = Account::findOrFail(1);
        $this->travelTo(Time::parse('2026-11-30 12:00', 'Europe/Zurich'));
        $plan = \Mockery::mock(ActiveTrainingPlan::class);
        $plan->shouldReceive('period')->andReturnUsing(fn () => TrainingOption::findOrFail($this->period));
        $this->app->instance(ActiveTrainingPlan::class, $plan);
        $signage = \Mockery::mock(SignageService::class);
        $signage->shouldReceive('trainingVariant')->andReturn('all_fields');
        $this->app->instance(SignageService::class, $signage);
        $this->projection = new PitchPlanningProjection;
        $this->app->instance(PitchPlanningProjection::class, $this->projection);
        $planner = \Mockery::mock(PitchPlanningService::class, [$this->projection])->makePartial();
        $planner->shouldReceive('recordLinkedTrainingChange')->andReturnUsing(function ($actor, $tenant, $before, $after, $action) {
            self::assertGreaterThan(0, $this->db->transactionLevel());
            self::assertSame(1, $actor->id);
            self::assertSame(1, $tenant->id);
            $this->changes[] = compact('before', 'after', 'action');
            if ($this->failAudit) {
                throw new \RuntimeException('Synthetic audit failure');
            }
        });
        $this->app->instance(PitchPlanningService::class, $planner);
        $this->service = app(TeamTrainingOccurrenceService::class);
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

    private function insert(string $table, array $data): int
    {
        return $this->db->table('clubora.'.$table)->insertGetId($data + ['tenant_id' => 1]);
    }

    private function link(array $extra = []): int
    {
        return $this->insert('automatic_team_planning_sources', $extra + ['team_season_id' => 30, 'event_id' => 50,
            'source_kind' => 'training', 'source_key' => 'training:40:2026-12-01', 'source_id' => 40, 'original_date' => '2026-12-01', 'managed' => true]);
    }

    private function transition(string $status, array $extra = []): void
    {
        $this->db->transaction(function () use ($status, $extra) {
            $this->db->table('clubora.tenants')->where('id', 1)->lockForUpdate()->firstOrFail();
            $before = $this->db->table('clubora.team_events')->where('id', 50)->firstOrFail();
            $this->db->table('clubora.team_events')->where('id', 50)->update($extra + ['status' => $status, 'revision' => $before->revision + 1]);
            $after = $this->db->table('clubora.team_events')->where('id', 50)->firstOrFail();
            $this->service->synchronize($this->actor, $this->tenant, $before, $after);
        });
    }

    private function snapshot(): array
    {
        $state = [];
        foreach (['team_events', 'training_slots', 'pitch_training_exceptions', 'automatic_team_planning_sources', 'automatic_team_planning_events', 'object_changes'] as $table) {
            $state[$table] = $this->db->table('clubora.'.$table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $state;
    }

    private function exception(): object
    {
        return $this->db->table('clubora.pitch_training_exceptions')->where('tenant_id', 1)->where('training_slot_id', 40)->sole();
    }

    private function proof(): array
    {
        return json_decode($this->db->table('clubora.object_changes')->where('object_type', 'team_training_occurrence')->orderByDesc('id')->value('after_value'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function blocked(callable $action, ?string $messageKey = null): void
    {
        $before = $this->snapshot();
        $count = count($this->changes);
        try {
            $action();
            self::fail('Unsafe occurrence transition accepted');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('status', $error->errors());
            if ($messageKey !== null) {
                self::assertSame([trans('team_training_occurrences.'.$messageKey)], $error->errors()['status']);
            }
        }
        self::assertSame($before, $this->snapshot());
        self::assertCount($count, $this->changes);
    }

    public function test_cancellation_owns_only_the_dated_occurrence_and_preserves_weekly_slot_and_future_week(): void
    {
        $before = $this->snapshot();
        $future = $this->projection->entries($this->tenant, '2026-12-08', '2026-12-08');
        self::assertCount(1, $this->projection->entries($this->tenant, '2026-12-01', '2026-12-01'));
        $this->transition('ABGESAGT');
        $exception = $this->exception();
        $proof = $this->proof();
        self::assertSame(1, $exception->cancelled);
        self::assertSame('2026-12-01', $exception->original_date);
        self::assertSame('2026-12-01', $exception->date);
        self::assertSame('18:00', $exception->starts_at);
        self::assertSame(90, $exception->duration_minutes);
        self::assertSame(3, $exception->field_id);
        self::assertSame(11, $exception->area_id);
        self::assertSame(['source_key', 'exception_id', 'exception_revision', 'slot_revision', 'cancelled', 'exception_hash',
            'trusted_origin', 'link_id', 'event_placement_hash'], array_keys($proof));
        self::assertSame('training:40:2026-12-01', $proof['source_key']);
        self::assertSame($exception->id, $proof['exception_id']);
        self::assertSame(1, $proof['exception_revision']);
        self::assertSame(1, $proof['slot_revision']);
        self::assertTrue($proof['cancelled']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $proof['exception_hash']);
        self::assertTrue($proof['trusted_origin']);
        self::assertSame($before['automatic_team_planning_sources'][0]['id'], $proof['link_id']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $proof['event_placement_hash']);
        $journal = $this->db->table('clubora.object_changes')->sole();
        self::assertSame(1, $journal->tenant_id);
        self::assertSame(1, $journal->actor_id);
        self::assertSame(50, $journal->object_id);
        self::assertSame($before['training_slots'], $this->snapshot()['training_slots']);
        self::assertSame($before['automatic_team_planning_sources'], $this->snapshot()['automatic_team_planning_sources']);
        self::assertSame([], $this->projection->entries($this->tenant, '2026-12-01', '2026-12-01'));
        self::assertSame($future, $this->projection->entries($this->tenant, '2026-12-08', '2026-12-08'));
        self::assertSame('cancelled', $this->changes[0]['action']);
        self::assertSame('approved', $this->changes[0]['before']['status']);
        self::assertSame('cancelled', $this->changes[0]['after']['status']);
    }

    public function test_repeated_cancelled_state_never_rewrites_exception_proof_or_planner_audit(): void
    {
        $this->transition('ABGESAGT');
        $before = $this->snapshot();
        $this->transition('ABGESAGT');
        $after = $this->snapshot();
        unset($before['team_events'], $after['team_events']);
        self::assertSame($before, $after);
        self::assertCount(1, $this->changes);
    }

    public function test_owned_cancellation_restores_with_new_proof_and_projected_booking(): void
    {
        $this->transition('ABGESAGT');
        $id = $this->exception()->id;
        $this->transition('AKTIV');
        self::assertSame($id, $this->exception()->id);
        self::assertSame(0, $this->exception()->cancelled);
        self::assertSame(2, $this->exception()->revision);
        self::assertFalse($this->proof()['cancelled']);
        self::assertSame(2, $this->proof()['exception_revision']);
        self::assertCount(1, $this->projection->entries($this->tenant, '2026-12-01', '2026-12-01'));
        self::assertSame(['cancelled', 'created'], array_column($this->changes, 'action'));
    }

    public function test_moved_exception_keeps_original_source_date_and_effective_time_field_and_area_through_cancel_restore(): void
    {
        $this->insert('pitch_training_exceptions', ['id' => 70, 'training_slot_id' => 40, 'original_date' => '2026-12-01',
            'date' => '2026-12-02', 'starts_at' => '20:00', 'duration_minutes' => 60, 'field_id' => 4, 'area_id' => 13, 'revision' => 7]);
        $this->db->table('clubora.team_events')->where('id', 50)->update(['starts_at' => '2026-12-02T20:00:00+01:00', 'ends_at' => '2026-12-02T21:00:00+01:00']);
        $before = $this->snapshot();
        $this->transition('ABGESAGT');
        self::assertSame(8, $this->exception()->revision);
        $this->transition('AKTIV');
        $exception = (array) $this->exception();
        foreach (['id', 'training_slot_id', 'original_date', 'date', 'starts_at', 'duration_minutes', 'field_id', 'area_id'] as $key) {
            self::assertSame($before['pitch_training_exceptions'][0][$key], $exception[$key]);
        }
        self::assertSame(9, $exception['revision']);
        self::assertSame('training:40:2026-12-01', $this->proof()['source_key']);
        self::assertSame($before['training_slots'], $this->snapshot()['training_slots']);
        self::assertSame([], $this->projection->entries($this->tenant, '2026-12-01', '2026-12-01'));
        self::assertCount(1, $this->projection->entries($this->tenant, '2026-12-02', '2026-12-02'));
    }

    public function test_planner_owned_cancellation_is_not_claimed_even_if_its_move_changed_event_timing(): void
    {
        $this->insert('pitch_training_exceptions', ['training_slot_id' => 40, 'original_date' => '2026-12-01',
            'date' => '2026-12-02', 'starts_at' => '20:00', 'duration_minutes' => 60, 'field_id' => 4, 'area_id' => 13, 'cancelled' => 1, 'revision' => 7]);
        $before = $this->snapshot();
        $this->transition('ABGESAGT');
        $after = $this->snapshot();
        unset($before['team_events'], $after['team_events']);
        self::assertSame($before, $after);
        self::assertSame([], $this->changes);
        $this->blocked(fn () => $this->transition('AKTIV', ['starts_at' => '2026-12-02T20:00:00+01:00', 'ends_at' => '2026-12-02T21:00:00+01:00']));
    }

    public static function unlinkedCases(): array
    {
        return ['no link' => ['none'], 'foreign tenant link' => ['foreign'], 'different event' => ['event'], 'nontraining source' => ['sfv']];
    }

    #[DataProvider('unlinkedCases')]
    public function test_unlinked_and_foreign_sources_are_untouched_without_fuzzy_matching(string $case): void
    {
        $query = $this->db->table('clubora.automatic_team_planning_sources');
        if ($case === 'none') {
            $query->delete();
        } else {
            $query->update(match ($case) {
                'foreign' => ['tenant_id' => 2], 'event' => ['event_id' => 999], 'sfv' => ['source_kind' => 'sfv']
            });
        }
        $before = $this->snapshot();
        $this->transition('ABGESAGT');
        $this->transition('AKTIV');
        $after = $this->snapshot();
        unset($before['team_events'], $after['team_events']);
        self::assertSame($before, $after);
        self::assertSame([], $this->changes);
    }

    public function test_indoor_fieldless_training_never_creates_spatial_exception_or_ownership(): void
    {
        $this->db->table('clubora.training_slots')->where('id', 40)->update(['field_id' => null, 'area_id' => null, 'hall' => 'Synthetic hall']);
        $this->transition('ABGESAGT');
        $this->transition('AKTIV');
        self::assertSame([], $this->snapshot()['pitch_training_exceptions']);
        self::assertSame([], $this->snapshot()['object_changes']);
        self::assertSame([], $this->changes);
    }

    public static function invalidOrigins(): array
    {
        return ['no origin' => [null], 'guessed protect link' => [['operation' => 'protect']],
            'foreign tenant' => [['tenant_id' => 2]], 'other team' => [['team_season_id' => 99]],
            'other source' => [['source_key' => 'training:40:2026-12-08']],
            'other event' => [['data' => '{"event_id":51}']], 'malformed data' => [['data' => 'not-json']]];
    }

    #[DataProvider('invalidOrigins')]
    public function test_unmanaged_legacy_link_without_exact_automatic_origin_cannot_claim_capacity(?array $audit): void
    {
        $this->db->table('clubora.automatic_team_planning_sources')->update(['managed' => false]);
        if ($audit !== null) {
            $this->insert('automatic_team_planning_events', $audit + ['team_season_id' => 30, 'actor_id' => 1,
                'operation' => 'create', 'source_key' => 'training:40:2026-12-01', 'data' => '{"event_id":50,"revision":1}']);
        }
        $this->blocked(fn () => $this->transition('ABGESAGT'), 'untrusted_source');
    }

    public function test_manually_edited_unmanaged_automatic_event_retains_origin_from_exact_creation_audit(): void
    {
        $this->db->table('clubora.automatic_team_planning_sources')->update(['managed' => false]);
        $this->db->table('clubora.team_events')->where('id', 50)->update(['title' => 'Explicit manual title', 'revision' => 4]);
        $this->insert('automatic_team_planning_events', ['team_season_id' => 30, 'actor_id' => 1, 'operation' => 'create',
            'source_key' => 'training:40:2026-12-01', 'data' => '{"event_id":50,"revision":1}']);
        $origin = $this->snapshot()['automatic_team_planning_events'];
        $this->transition('ABGESAGT');
        $this->transition('AKTIV');
        self::assertSame(0, $this->exception()->cancelled);
        self::assertCount(2, $this->changes);
        self::assertSame($origin, $this->snapshot()['automatic_team_planning_events']);
        self::assertSame(0, $this->db->table('clubora.automatic_team_planning_sources')->value('managed'));
    }

    public function test_unmanaged_link_rejects_ambiguous_creation_origin_even_when_both_audits_match(): void
    {
        $this->db->table('clubora.automatic_team_planning_sources')->update(['managed' => false]);
        foreach ([1, 2] as $id) {
            $this->insert('automatic_team_planning_events', ['id' => $id, 'team_season_id' => 30, 'actor_id' => 1,
                'operation' => 'create', 'source_key' => 'training:40:2026-12-01', 'data' => '{"event_id":50,"revision":1}']);
        }
        $this->blocked(fn () => $this->transition('ABGESAGT'), 'untrusted_source');
    }

    public function test_own_occurrence_journal_preserves_origin_when_automatic_link_becomes_unmanaged(): void
    {
        $this->transition('ABGESAGT');
        $this->db->table('clubora.automatic_team_planning_sources')->update(['managed' => false]);
        $this->db->table('clubora.team_events')->where('id', 50)->update(['title' => 'Explicit manual title']);
        self::assertSame([], $this->snapshot()['automatic_team_planning_events']);
        $this->transition('AKTIV');
        self::assertSame(0, $this->exception()->cancelled);
        self::assertCount(2, $this->changes);
        self::assertSame(0, $this->db->table('clubora.automatic_team_planning_sources')->value('managed'));
    }

    public static function locationChanges(): array
    {
        return ['stored after cancellation' => [true], 'submitted with restore' => [false]];
    }

    #[DataProvider('locationChanges')]
    public function test_location_change_after_cancellation_cannot_restore_old_spatial_booking(bool $stored): void
    {
        $this->db->table('clubora.team_events')->where('id', 50)->update(['location' => 'Original synthetic pitch']);
        $this->transition('ABGESAGT');
        $proof = $this->proof();
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $proof['event_placement_hash']);
        $extra = ['location' => 'Different synthetic pitch'];
        if ($stored) {
            $this->db->table('clubora.team_events')->where('id', 50)->update($extra);
        }
        $this->blocked(fn () => $this->transition('AKTIV', $stored ? [] : $extra), 'restore_changed');
        self::assertSame($proof, $this->proof());
    }

    public static function brokenLinks(): array
    {
        return ['wrong key' => [['source_key' => 'training:41:2026-12-01']], 'wrong slot' => [['source_id' => 999, 'source_key' => 'training:999:2026-12-01']],
            'wrong team' => [['team_season_id' => 99]], 'wrong date' => [['original_date' => '2026-12-02', 'source_key' => 'training:40:2026-12-02']]];
    }

    #[DataProvider('brokenLinks')]
    public function test_known_but_tampered_links_block_and_rollback_event_status(array $extra): void
    {
        $this->db->table('clubora.automatic_team_planning_sources')->update($extra);
        $this->blocked(fn () => $this->transition('ABGESAGT'));
    }

    public function test_ambiguous_known_links_cannot_release_capacity(): void
    {
        $this->link(['source_id' => 41, 'source_key' => 'training:41:2026-12-01']);
        $this->blocked(fn () => $this->transition('ABGESAGT'));
    }

    public static function changedOwnership(): array
    {
        return array_map(fn ($case) => [$case], array_combine(['exception_revision', 'exception_hash', 'slot_revision', 'proof_source', 'proof_event', 'proof_tenant', 'no_proof'],
            ['exception_revision', 'exception_hash', 'slot_revision', 'proof_source', 'proof_event', 'proof_tenant', 'no_proof']));
    }

    #[DataProvider('changedOwnership')]
    public function test_restore_requires_last_own_unchanged_exception_and_slot_proof(string $case): void
    {
        $this->transition('ABGESAGT');
        match ($case) {
            'exception_revision' => $this->db->table('clubora.pitch_training_exceptions')->update(['revision' => 9]),
            'exception_hash' => $this->db->table('clubora.pitch_training_exceptions')->update(['area_id' => 12]),
            'slot_revision' => $this->db->table('clubora.training_slots')->update(['revision' => 9]),
            'proof_source' => $this->db->table('clubora.object_changes')->update(['after_value' => json_encode(array_replace($this->proof(), ['source_key' => 'training:40:2026-12-08']))]),
            'proof_event' => $this->db->table('clubora.object_changes')->update(['object_id' => 999]),
            'proof_tenant' => $this->db->table('clubora.object_changes')->update(['tenant_id' => 2]),
            'no_proof' => $this->db->table('clubora.object_changes')->delete(),
        };
        $this->blocked(fn () => $this->transition('AKTIV'));
    }

    private function occupancy(?int $area, string $source = 'request', string $status = 'approved', int $tenant = 1): void
    {
        $this->insert($source === 'request' ? 'pitch_requests' : 'pitch_blocks', ['tenant_id' => $tenant, 'date' => '2026-12-01',
            'starts_at' => '18:30', 'duration_minutes' => 30, 'field_id' => 3, 'area_id' => $area, 'status' => $status]
            + ($source === 'request' ? ['team_season_id' => 30, 'opponent' => 'Synthetic', 'requester_account_id' => 1] : ['reason' => 'Synthetic block']));
    }

    public function test_other_half_can_be_occupied_while_restoring_own_half(): void
    {
        $this->transition('ABGESAGT');
        $this->occupancy(12);
        $this->transition('AKTIV');
        self::assertSame(0, $this->exception()->cancelled);
        self::assertCount(2, $this->projection->entries($this->tenant, '2026-12-01', '2026-12-01'));
    }

    public static function conflicts(): array
    {
        return ['own half' => [11, 'request'], 'whole field' => [null, 'request'], 'whole field block' => [null, 'block'], 'own half block' => [11, 'block']];
    }

    #[DataProvider('conflicts')]
    public function test_restore_conflicts_preserve_cancellation_and_rollback_status(?int $area, string $source): void
    {
        $this->transition('ABGESAGT');
        $this->occupancy($area, $source);
        $this->blocked(fn () => $this->transition('AKTIV'));
    }

    public static function unavailableCases(): array
    {
        return array_map(fn ($case) => [$case], array_combine(['closed', 'inactive_field', 'inactive_status', 'missing_availability', 'foreign_area'],
            ['closed', 'inactive_field', 'inactive_status', 'missing_availability', 'foreign_area']));
    }

    #[DataProvider('unavailableCases')]
    public function test_restore_requires_active_tenant_field_area_and_current_availability(string $case): void
    {
        $this->transition('ABGESAGT');
        match ($case) {
            'closed' => $this->db->table('clubora.field_availabilities')->where('field_id', 3)->update(['status_id' => 2]),
            'inactive_field' => $this->db->table('clubora.training_options')->where('id', 3)->update(['active' => 0]),
            'inactive_status' => $this->db->table('clubora.facility_statuses')->where('id', 1)->update(['active' => 0]),
            'missing_availability' => $this->db->table('clubora.field_availabilities')->where('field_id', 3)->delete(),
            'foreign_area' => $this->db->table('clubora.pitch_areas')->where('id', 11)->update(['tenant_id' => 2]),
        };
        $this->blocked(fn () => $this->transition('AKTIV'));
    }

    public function test_foreign_or_pending_occupancy_does_not_block_restore(): void
    {
        $this->transition('ABGESAGT');
        $this->occupancy(null, tenant: 2);
        $this->occupancy(null, status: 'pending');
        $this->transition('AKTIV');
        self::assertSame(0, $this->exception()->cancelled);
    }

    public function test_restore_rejects_changed_event_timing_and_past_occurrence(): void
    {
        $this->transition('ABGESAGT');
        $this->blocked(fn () => $this->transition('AKTIV', ['ends_at' => '2026-12-01T20:00:00+01:00']));
        $this->travelTo(Time::parse('2026-12-01 18:00', 'Europe/Zurich'));
        $this->blocked(fn () => $this->transition('AKTIV'));
    }

    public static function hiddenProjectionCases(): array
    {
        return ['period' => ['period'], 'scenario' => ['scenario']];
    }

    #[DataProvider('hiddenProjectionCases')]
    public function test_restore_rolls_back_when_current_projection_would_hide_booking(string $case): void
    {
        $this->transition('ABGESAGT');
        if ($case === 'period') {
            $this->period = 5;
        } else {
            $this->db->table('clubora.training_slots')->where('id', 40)->update(['all_fields' => 0]);
        }
        $this->blocked(fn () => $this->transition('AKTIV'));
    }

    public static function sharedSourceTransitions(): array
    {
        return ['cancel' => ['ABGESAGT'], 'restore' => ['AKTIV']];
    }

    #[DataProvider('sharedSourceTransitions')]
    public function test_other_active_event_bound_to_same_occurrence_blocks_transition(string $status): void
    {
        if ($status === 'AKTIV') {
            $this->transition('ABGESAGT');
        }
        $this->insert('team_events', ['id' => 51, 'team_season_id' => 30, 'kind' => 'TRAINING', 'status' => 'AKTIV']);
        $this->link(['event_id' => 51]);
        $this->blocked(fn () => $this->transition($status));
    }

    public function test_planner_audit_failure_rolls_back_event_exception_and_ownership_proof(): void
    {
        $before = $this->snapshot();
        $this->failAudit = true;
        try {
            $this->transition('ABGESAGT');
            self::fail('Audit failure swallowed');
        } catch (\RuntimeException $error) {
            self::assertSame('Synthetic audit failure', $error->getMessage());
        }
        self::assertSame($before, $this->snapshot());
        self::assertSame(0, $this->db->transactionLevel());
    }

    public function test_linked_transition_requires_callers_transaction(): void
    {
        $before = $this->db->table('clubora.team_events')->where('id', 50)->firstOrFail();
        $after = clone $before;
        $after->status = 'ABGESAGT';
        $snapshot = $this->snapshot();
        try {
            $this->service->synchronize($this->actor, $this->tenant, $before, $after);
            self::fail('Missing transaction accepted');
        } catch (\LogicException) {
            self::assertSame($snapshot, $this->snapshot());
        }
    }

    #[DataProvider('sharedSourceTransitions')]
    public function test_simulation_cannot_cancel_or_restore_linked_occurrence(string $status): void
    {
        if ($status === 'AKTIV') {
            $this->transition('ABGESAGT');
        }
        $before = $this->snapshot();
        $count = count($this->changes);
        request()->attributes->set('clubunio_impersonation', true);
        try {
            $this->transition($status);
            self::fail('Simulation changed linked training capacity');
        } catch (HttpException $error) {
            self::assertSame(403, $error->getStatusCode());
        } finally {
            request()->attributes->remove('clubunio_impersonation');
        }
        self::assertSame($before, $this->snapshot());
        self::assertCount($count, $this->changes);
        self::assertSame(0, $this->db->transactionLevel());
    }

    public static function changedKinds(): array
    {
        $cases = [];
        foreach (['cancel' => 'ABGESAGT', 'restore' => 'AKTIV'] as $transition => $status) {
            foreach (['away' => ['TRAINING', 'ANLASS'], 'back' => ['ANLASS', 'TRAINING'], 'nontraining' => ['ANLASS', 'ANLASS']] as $label => [$before, $after]) {
                $cases[$transition.' '.$label] = [$status, $before, $after];
            }
        }

        return $cases;
    }

    #[DataProvider('changedKinds')]
    public function test_status_transition_cannot_bypass_training_binding_by_changing_event_kind(string $status, string $beforeKind, string $afterKind): void
    {
        if ($status === 'AKTIV') {
            $this->transition('ABGESAGT');
        }
        $this->db->table('clubora.team_events')->where('id', 50)->update(['kind' => $beforeKind]);
        $this->blocked(fn () => $this->transition($status, ['kind' => $afterKind]), 'source_changed');
        self::assertSame(0, $this->db->transactionLevel());
    }
}
