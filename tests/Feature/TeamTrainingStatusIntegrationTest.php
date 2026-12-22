<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PitchPlanningNotificationService;
use App\ClubUnio\Services\PitchPlanningService;
use App\ClubUnio\Services\PlanningChangeSignal;
use App\ClubUnio\Services\PlanningSeriesService;
use App\ClubUnio\Services\TeamPlanningService;
use App\ClubUnio\Services\TeamTrainingOccurrenceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Exercise the real shared save/remove/series boundary without provider or instance access. */
class TeamTrainingStatusIntegrationTest extends TestCase
{
    private TeamPlanningService $planning;

    private Tenant $tenant;

    private Account $actor;

    private array $calls = [];

    private bool $allow = true;

    private ?int $failAt = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'cache.default' => 'array']);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared('CREATE TABLE clubora.tenants(id integer PRIMARY KEY);
            CREATE TABLE clubora.team_seasons(id integer PRIMARY KEY, tenant_id integer, active boolean);
            CREATE TABLE clubora.team_events(id integer PRIMARY KEY, tenant_id integer, team_season_id integer, title text, kind text,
                mode text, status text, starts_at text, ends_at text, deadline_at text, location text, description text, capacity integer,
                revision integer, series_key text, series_exception boolean DEFAULT false, deleted_at text, updated_at text);
            CREATE TABLE clubora.planning_options(tenant_id integer, category text, code text, active boolean);
            CREATE TABLE clubora.object_changes(id integer PRIMARY KEY, tenant_id integer, actor_id integer, object_type text,
                object_id integer, before_value text, after_value text);
            CREATE TABLE clubora.team_planning_messages(tenant_id integer, event_id integer, event_key text);
            CREATE TABLE clubora.release_probe(event_id integer);');
        $db->table('clubora.tenants')->insert(['id' => 1]);
        $db->table('clubora.team_seasons')->insert(['id' => 10, 'tenant_id' => 1, 'active' => true]);
        foreach (['kind' => ['TRAINING'], 'mode' => ['ABMELDEN'], 'status' => ['AKTIV', 'ABGESAGT']] as $category => $codes) {
            foreach ($codes as $code) {
                $db->table('clubora.planning_options')->insert(compact('category', 'code') + ['tenant_id' => 1, 'active' => true]);
            }
        }
        $this->tenant = (new Tenant)->forceFill(['id' => 1]);
        $this->actor = (new Account)->forceFill(['id' => 3]);
        $this->travelTo(Carbon::parse('2026-12-01 08:00', 'Europe/Zurich'));
        $this->planning = \Mockery::mock(TeamPlanningService::class)->makePartial();
        $this->planning->shouldReceive('authorizeOperation')->andReturnUsing(fn () => abort_unless($this->allow, 403));
        $this->planning->shouldReceive('teams')->andReturnUsing(fn () => $db->table('clubora.team_seasons')->where('tenant_id', 1));
        $this->planning->shouldReceive('event')->andReturnUsing(fn ($actor, $tenant, $id) => $db->table('clubora.team_events')
            ->where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail());
        $this->planning->shouldReceive('reconcile')->andReturnNull();
        $this->planning->shouldReceive('message')->andReturnUsing(function ($tenant, $event, $key) use ($db) {
            $db->table('clubora.team_planning_messages')->insert(['tenant_id' => $tenant->id, 'event_id' => $event->id, 'event_key' => $key]);

            return true;
        });
        $this->app->instance(TeamPlanningService::class, $this->planning);
        $this->mock(TeamTrainingOccurrenceService::class)->shouldReceive('synchronize')->andReturnUsing(function ($actor, $tenant, $before, $after) use ($db) {
            self::assertGreaterThan(0, $db->transactionLevel());
            self::assertSame($before->id, $after->id);
            self::assertSame((int) $tenant->id, (int) $after->tenant_id);
            $this->calls[] = [$before, $after];
            $db->table('clubora.release_probe')->insert(['event_id' => $before->id]);
            if ($this->failAt === (int) $before->id) {
                throw ValidationException::withMessages(['status' => trans('team_training_occurrences.restore_conflict')]);
            }
        });
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function event(int $id = 1, array $extra = []): void
    {
        DB::connection('clubunio')->table('clubora.team_events')->insert($extra + ['id' => $id, 'tenant_id' => 1, 'team_season_id' => 10,
            'title' => 'Synthetic training', 'kind' => 'TRAINING', 'mode' => 'ABMELDEN', 'status' => 'AKTIV',
            'starts_at' => '2026-12-02T17:00:00+00:00', 'ends_at' => '2026-12-02T18:30:00+00:00',
            'deadline_at' => '2026-12-02T17:00:00+00:00', 'revision' => 1]);
    }

    private function input(array $extra = []): array
    {
        return $extra + ['team_season_id' => 10, 'title' => 'Synthetic training', 'kind' => 'TRAINING', 'mode' => 'ABMELDEN',
            'status' => 'ABGESAGT', 'starts_at' => '2026-12-02T18:00', 'ends_at' => '2026-12-02T19:30',
            'deadline_at' => '2026-12-02T18:00', 'revision' => 1];
    }

    public function test_shared_web_and_mobile_save_boundary_runs_release_before_notifications(): void
    {
        $this->event();
        $this->planning->saveEvent($this->actor, $this->tenant, 1, $this->input());
        self::assertCount(1, $this->calls);
        self::assertSame('AKTIV', $this->calls[0][0]->status);
        self::assertSame('ABGESAGT', $this->calls[0][1]->status);
        self::assertSame(2, $this->calls[0][1]->revision);
        self::assertSame('team.cancelled', DB::connection('clubunio')->table('clubora.team_planning_messages')->value('event_key'));
        self::assertSame(1, DB::connection('clubunio')->table('clubora.object_changes')->count());
    }

    public function test_editing_an_already_cancelled_training_does_not_publish_another_cancellation(): void
    {
        $this->event(extra: ['status' => 'ABGESAGT']);
        $this->planning->saveEvent($this->actor, $this->tenant, 1, $this->input(['title' => 'Updated cancelled training']));
        $db = DB::connection('clubunio');
        self::assertSame('Updated cancelled training', $db->table('clubora.team_events')->value('title'));
        self::assertSame(0, $db->table('clubora.team_planning_messages')->count());
    }

    public function test_restore_conflict_rolls_back_event_revision_release_audit_and_message(): void
    {
        $this->event(extra: ['status' => 'ABGESAGT']);
        $this->failAt = 1;
        try {
            $this->planning->saveEvent($this->actor, $this->tenant, 1, $this->input(['status' => 'AKTIV']));
            self::fail('Expected a booking conflict.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('status', $e->errors());
        }
        $db = DB::connection('clubunio');
        self::assertSame('ABGESAGT', $db->table('clubora.team_events')->value('status'));
        self::assertSame(1, $db->table('clubora.team_events')->value('revision'));
        foreach (['release_probe', 'object_changes', 'team_planning_messages'] as $table) {
            self::assertSame(0, $db->table('clubora.'.$table)->count());
        }
    }

    public function test_series_cancellation_rolls_back_every_occurrence_if_one_release_fails(): void
    {
        $this->event(extra: ['series_key' => 'synthetic-series']);
        $this->event(2, ['series_key' => 'synthetic-series', 'starts_at' => '2026-12-09T17:00:00+00:00',
            'ends_at' => '2026-12-09T18:30:00+00:00', 'deadline_at' => '2026-12-09T17:00:00+00:00']);
        $series = app(PlanningSeriesService::class);
        $data = ['from' => '2026-12-01', 'shift_minutes' => 0, 'cancel' => true];
        $preview = $series->preview($this->actor, $this->tenant, 1, $data);
        $this->failAt = 2;
        try {
            $series->apply($this->actor, $this->tenant, 1, $data, $preview['fingerprint']);
            self::fail('Expected the second occurrence to fail.');
        } catch (ValidationException) {
            self::assertCount(2, $this->calls);
        }
        $db = DB::connection('clubunio');
        self::assertSame(['AKTIV', 'AKTIV'], $db->table('clubora.team_events')->orderBy('id')->pluck('status')->all());
        self::assertSame(0, $db->table('clubora.release_probe')->count());
        self::assertSame(0, $db->table('clubora.team_planning_messages')->count());
    }

    public function test_removal_releases_dated_occurrence_and_invalidates_readers_in_same_transaction(): void
    {
        $this->event();
        $version = app(PlanningChangeSignal::class)->version($this->tenant);
        self::assertSame([1], $this->planning->removeEvent($this->actor, $this->tenant, 1, ['revision' => 1, 'scope' => 'single']));
        self::assertNotEmpty($this->calls[0][1]->deleted_at);
        self::assertSame(1, DB::connection('clubunio')->table('clubora.release_probe')->count());
        self::assertNotSame($version, app(PlanningChangeSignal::class)->version($this->tenant));
    }

    public function test_stale_revision_never_invokes_capacity_hook(): void
    {
        $this->event();
        try {
            $this->planning->saveEvent($this->actor, $this->tenant, 1, $this->input(['revision' => 7]));
            self::fail('Expected stale revision.');
        } catch (ValidationException) {
            self::assertSame([], $this->calls);
        }
    }

    public function test_revoked_permission_never_invokes_capacity_hook(): void
    {
        $this->event();
        $this->allow = false;
        try {
            $this->planning->saveEvent($this->actor, $this->tenant, 1, $this->input());
            self::fail('Expected a permission denial.');
        } catch (HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
            self::assertSame([], $this->calls);
        }
    }

    public function test_linked_pitch_audit_uses_existing_transactional_notification_boundary(): void
    {
        $before = ['key' => 'training:40:2026-12-02', 'source' => 'training', 'source_id' => 40,
            'team_season_ids' => [10], 'revision' => '1:0', 'status' => 'approved'];
        $after = array_replace($before, ['revision' => '1:1', 'status' => 'cancelled']);
        $this->mock(PitchPlanningNotificationService::class)->shouldReceive('record')->once()
            ->withArgs(function ($tenant, $event) {
                self::assertSame(1, (int) $tenant->id);
                self::assertSame('cancelled', $event['action']);
                self::assertSame([10], $event['team_season_ids']);
                self::assertGreaterThan(0, DB::connection('clubunio')->transactionLevel());

                return true;
            });
        DB::connection('clubunio')->transaction(fn () => app(PitchPlanningService::class)
            ->recordLinkedTrainingChange($this->actor, $this->tenant, $before, $after, 'cancelled'));
        $audit = DB::connection('clubunio')->table('clubora.object_changes')->first();
        self::assertSame('pitch_planning', $audit->object_type);
        self::assertSame('training:40:2026-12-02:1:1:cancelled', json_decode($audit->after_value, true)['event_key']);
    }

    public function test_pitch_notification_failure_rolls_back_audit_instead_of_silent_partial_save(): void
    {
        $entry = ['key' => 'training:40:2026-12-02', 'source' => 'training', 'source_id' => 40,
            'team_season_ids' => [10], 'revision' => '1:1', 'status' => 'cancelled'];
        $this->mock(PitchPlanningNotificationService::class)->shouldReceive('record')->once()
            ->andThrow(new \RuntimeException('Synthetic outbox failure'));
        try {
            DB::connection('clubunio')->transaction(fn () => app(PitchPlanningService::class)
                ->recordLinkedTrainingChange($this->actor, $this->tenant, $entry, $entry, 'cancelled'));
            self::fail('Expected outbox failure.');
        } catch (\RuntimeException $e) {
            self::assertSame('Synthetic outbox failure', $e->getMessage());
        }
        self::assertSame(0, DB::connection('clubunio')->table('clubora.object_changes')->count());
    }
}
