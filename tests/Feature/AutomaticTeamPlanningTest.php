<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, TeamSeason, Tenant, TrainingOption};
use App\ClubUnio\Services\{ActiveTrainingPlan, AutomaticTeamPlanningService, AutomaticTeamPlanningSources, PitchPlanningProjection, SfvPlanningService, SignageService, TeamPlanningService};
use Illuminate\Support\Facades\{DB, Http, Mail};
use Illuminate\Support\Str;
use Tests\TestCase;

final class AutomaticTeamPlanningTest extends TestCase
{
    private $db;
    private Tenant $tenant;
    private Account $actor;
    private AutomaticTeamPlanningService $service;
    private array $candidates = [];
    private bool $allowed = true;
    private bool $cancelAllowed = true;
    private int $writes = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'automatic_planning.enabled' => true, 'automatic_planning.tenant_ids' => [1], 'automatic_planning.horizon_days' => 14, 'automatic_planning.batch_days' => 7]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared('CREATE TABLE clubora.tenants (id integer PRIMARY KEY, name text, slug text);
CREATE TABLE clubora.accounts (id integer PRIMARY KEY, active boolean, api_only boolean);
CREATE TABLE clubora.tenant_accounts (tenant_id integer, account_id integer, role text, access_profile_id integer);
CREATE TABLE clubora.teams (id integer PRIMARY KEY, tenant_id integer, name text, sfv_team_id integer, active boolean);
CREATE TABLE clubora.seasons (id integer PRIMARY KEY, tenant_id integer, name text, starts_on text, ends_on text, active boolean);
CREATE TABLE clubora.team_seasons (id integer PRIMARY KEY, tenant_id integer, team_id integer, season_id integer, label text, active boolean);
CREATE TABLE clubora.team_events (id integer PRIMARY KEY, tenant_id integer, team_season_id integer, title text, kind text, starts_at text, ends_at text, deadline_at text, location text, description text, mode text, status text, capacity integer, sfv_match_id integer, revision integer, deleted_at text, series_exception boolean DEFAULT false);
CREATE TABLE clubora.team_participations (event_id integer, member_id integer, attendance text, revision integer);
CREATE TABLE clubora.automatic_team_planning_settings (tenant_id integer, team_season_id integer, enabled boolean DEFAULT false, delegated_actor_id integer, revision integer, updated_at text, last_scanned_at text, PRIMARY KEY(tenant_id,team_season_id));
CREATE TABLE clubora.automatic_team_planning_sources (id integer PRIMARY KEY, tenant_id integer, team_season_id integer, source_key text, source_kind text, source_id integer, original_date text, event_id integer, managed boolean, source_hash text, event_hash text, event_revision integer, revision integer, updated_at text, UNIQUE(tenant_id,team_season_id,source_key));
CREATE TABLE clubora.automatic_team_planning_events (id integer PRIMARY KEY, tenant_id integer, team_season_id integer, actor_id integer, operation text, source_key text, command_key text, command_hash text, data text, UNIQUE(tenant_id,command_key));
CREATE TABLE clubora.training_options (id integer PRIMARY KEY, tenant_id integer, category text, code text, name text, active boolean);
CREATE TABLE clubora.training_slots (id integer PRIMARY KEY, tenant_id integer, team_season_id integer, period_id integer, weekday_id integer, field_id integer, area_id integer, hall text, starts_at text, ends_at text, active boolean, all_fields boolean DEFAULT false, without_main boolean DEFAULT false, synthetic_only boolean DEFAULT false, revision integer DEFAULT 1);
CREATE TABLE clubora.pitch_training_exceptions (id integer PRIMARY KEY, tenant_id integer, training_slot_id integer, original_date text, cancelled boolean, date text, starts_at text, duration_minutes integer, field_id integer, area_id integer, revision integer DEFAULT 1);
CREATE TABLE clubora.sfv_schedule (id integer PRIMARY KEY, tenant_id integer, match_id integer, team_a_id integer, team_b_id integer, starts_at text, state text, match_type text, title text, location text, revision integer);');
        $this->db->table('clubora.tenants')->insert(['id' => 1, 'name' => 'Fixture', 'slug' => 'fixture']);
        $this->db->table('clubora.accounts')->insert(['id' => 1, 'active' => true, 'api_only' => false]);
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 1, 'role' => 'office']);
        $this->db->table('clubora.teams')->insert(['id' => 10, 'tenant_id' => 1, 'name' => 'Fixture', 'sfv_team_id' => 100, 'active' => true]);
        $this->db->table('clubora.seasons')->insert(['id' => 20, 'tenant_id' => 1, 'name' => 'Fixture',
            'starts_on' => '2026-08-01', 'ends_on' => '2027-06-30', 'active' => true]);
        $this->db->table('clubora.team_seasons')->insert(['id' => 30, 'tenant_id' => 1, 'team_id' => 10, 'season_id' => 20, 'label' => 'Fixture / season', 'active' => true]);
        $this->tenant = Tenant::findOrFail(1); $this->actor = Account::findOrFail(1);
        $this->travelTo(\Carbon\Carbon::parse('2026-11-30 10:00', 'Europe/Zurich'));
        $planning = \Mockery::mock(TeamPlanningService::class)->makePartial();
        $planning->shouldReceive('authorizeOperation')->andReturnUsing(function ($actor, $tenant, $function) {
            abort_unless($this->allowed && ($function !== 'cancel' || $this->cancelAllowed), 403);
        });
        $planning->shouldReceive('teams')->andReturnUsing(fn () => DB::connection('clubunio')->table('clubora.team_seasons')->where('tenant_id', 1)->when(! $this->allowed, fn ($q) => $q->whereRaw('1=0')));
        $planning->shouldReceive('saveEvent')->andReturnUsing(fn ($actor, $tenant, $id, $input) => $this->save($tenant, $id, $input));
        $this->app->instance(TeamPlanningService::class, $planning);
        $sfv = \Mockery::mock(SfvPlanningService::class);
        $sfv->shouldReceive('import')->andReturnUsing(function ($actor, $tenant, $source, $input) {
            $id = $this->db->table('clubora.team_events')->where('tenant_id', $tenant->id)->where('team_season_id', $input['team_season_id'])->where('sfv_match_id', 800)->value('id');
            return $this->save($tenant, $id, $input + ['sfv_match_id' => 800]);
        });
        $this->app->instance(SfvPlanningService::class, $sfv);
        $sources = \Mockery::mock(AutomaticTeamPlanningSources::class);
        $sources->shouldReceive('candidates')->andReturnUsing(fn ($tenant, $team, $from, $to, $includeTraining = true) => array_values(array_filter($this->candidates,
            fn ($c) => ($includeTraining || $c['kind'] === 'sfv') && substr($c['input']['starts_at'], 0, 10) >= $from && substr($c['input']['starts_at'], 0, 10) <= $to)));
        $this->app->instance(AutomaticTeamPlanningSources::class, $sources);
        $this->service = app(AutomaticTeamPlanningService::class);
        Http::preventStrayRequests(); Mail::fake();
    }

    private function save(Tenant $tenant, ?int $id, array $input): int
    {
        $this->writes++;
        $data = array_intersect_key($input, array_flip(['team_season_id', 'title', 'kind', 'starts_at', 'ends_at', 'deadline_at', 'location', 'description', 'mode', 'status', 'capacity', 'sfv_match_id']));
        foreach (['starts_at', 'ends_at', 'deadline_at'] as $field) $data[$field] = \Carbon\CarbonImmutable::parse($data[$field], 'Europe/Zurich')->toIso8601String();
        $data += ['tenant_id' => $tenant->id, 'revision' => ($input['revision'] ?? 0) + 1];
        if ($id) $this->db->table('clubora.team_events')->where('id', $id)->update($data);
        else $id = $this->db->table('clubora.team_events')->insertGetId($data);
        return $id;
    }

    private function configure(bool $enabled = true, int $revision = 0, ?string $key = null): array
    {
        return $this->service->configure($this->actor, $this->tenant, 30,
            ['enabled' => $enabled, 'revision' => $revision, 'command_key' => $key ?? (string) Str::uuid()]);
    }

    private function candidate(string $key = 'training:40:2026-12-01', string $time = '18:00'): array
    {
        return ['key' => $key, 'kind' => 'training', 'source_id' => 40, 'original_date' => '2026-12-01',
            'input' => ['team_season_id' => 30, 'title' => 'Training', 'kind' => 'TRAINING',
                'starts_at' => '2026-12-01T'.$time, 'ends_at' => '2026-12-01T20:00', 'deadline_at' => '2026-12-01T'.$time,
                'location' => 'Hall A', 'description' => null, 'mode' => 'ABMELDEN', 'status' => 'AKTIV', 'capacity' => null]];
    }

    public function test_default_off_configure_revision_replay_and_disable_without_deletions(): void
    {
        self::assertFalse($this->service->state($this->actor, $this->tenant, 30)['automatic_planning_enabled']);
        $key = (string) Str::uuid();
        $state = $this->configure(key: $key);
        self::assertSame($state, $this->configure(key: $key));
        self::assertSame(1, $this->service->table($this->tenant, 'events')->count());
        $this->candidates = [$this->candidate()];
        self::assertSame(1, $this->service->run($this->tenant, 30)['created']);
        $this->configure(false, 1);
        self::assertTrue($this->service->run($this->tenant, 30)['disabled']);
        self::assertSame(1, $this->db->table('clubora.team_events')->count());
        self::assertSame(1, $this->writes);
    }

    public function test_source_replay_is_idempotent_and_move_preserves_event_and_attendance(): void
    {
        $this->configure(); $this->candidates = [$this->candidate()];
        $this->service->run($this->tenant, 30);
        $id = $this->db->table('clubora.team_events')->value('id');
        $this->db->table('clubora.team_participations')->insert(['event_id' => $id, 'member_id' => 7, 'attendance' => 'ANWESEND', 'revision' => 9]);
        self::assertSame(1, $this->service->run($this->tenant, 30)['unchanged']);
        self::assertSame(1, $this->writes);
        $this->candidates = [$this->candidate(time: '19:00')];
        $moved = $this->service->run($this->tenant, 30);
        self::assertSame(1, $moved['updated']);
        self::assertSame(0, $moved['review']);
        self::assertSame($id, $this->db->table('clubora.team_events')->value('id'));
        self::assertSame(9, $this->db->table('clubora.team_participations')->value('revision'));
        self::assertSame('ANWESEND', $this->db->table('clubora.team_participations')->value('attendance'));
        self::assertSame(2, $this->db->table('clubora.team_events')->value('revision'));
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_manual_override_even_without_revision_is_frozen_not_overwritten(): void
    {
        $this->configure(); $this->candidates = [$this->candidate()]; $this->service->run($this->tenant, 30);
        $this->db->table('clubora.team_events')->update(['location' => 'Manual hall']);
        $this->candidates = [$this->candidate(time: '19:00')];
        self::assertSame(1, $this->service->run($this->tenant, 30)['protected']);
        self::assertSame('Manual hall', $this->db->table('clubora.team_events')->value('location'));
        self::assertSame(1, $this->writes);
        self::assertSame(0, $this->service->table($this->tenant, 'sources')->value('managed'));
    }

    public function test_legacy_manual_training_and_sfv_import_are_not_duplicated_or_claimed(): void
    {
        $this->configure();
        $source = $this->candidate();
        $this->save($this->tenant, null, $source['input']);
        $match = $source; $match['key'] = 'sfv:800'; $match['kind'] = 'sfv'; $match['match_id'] = 800;
        $match['sfv_revision'] = 1; $match['input']['kind'] = 'MEISTERSCHAFT';
        $this->save($this->tenant, null, $match['input'] + ['sfv_match_id' => 800]);
        $this->candidates = [$source, $match];
        self::assertSame(2, $this->service->run($this->tenant, 30)['protected']);
        self::assertSame(2, $this->db->table('clubora.team_events')->count());
        self::assertSame(2, $this->writes);
    }

    public function test_season_wide_sfv_does_not_extend_training_horizon_and_preserves_identity_on_moves(): void
    {
        $this->configure();
        $source = $this->candidate();
        $source['kind'] = 'sfv'; $source['key'] = 'sfv:800'; $source['match_id'] = 800;
        $source['sfv_revision'] = 1; $source['input']['kind'] = 'MEISTERSCHAFT';
        foreach (['starts_at', 'ends_at', 'deadline_at'] as $field) $source['input'][$field] = str_replace('2026-12-01', '2027-02-06', $source['input'][$field]);
        $farTraining = $source; $farTraining['kind'] = 'training'; $farTraining['key'] = 'training:40:2027-02-06';
        $outside = $source; $outside['key'] = 'sfv:801';
        foreach (['starts_at', 'ends_at', 'deadline_at'] as $field) $outside['input'][$field] = str_replace('2027-02-06', '2027-07-06', $outside['input'][$field]);
        $this->candidates = [$source, $farTraining, $outside];
        foreach (['2027-02-06', '2027-07-06'] as $i => $day) $this->db->table('clubora.sfv_schedule')->insert([
            'id' => 900 + $i, 'tenant_id' => 1, 'match_id' => 800 + $i, 'team_a_id' => 100,
            'team_b_id' => 200, 'starts_at' => $day.'T18:00:00+01:00', 'state' => 'angesetzt']);
        self::assertSame(1, $this->service->run($this->tenant, 30)['created']);
        self::assertSame(1, $this->db->table('clubora.team_events')->count());
        $event = $this->db->table('clubora.team_events')->value('id');
        $this->db->table('clubora.team_participations')->insert(['event_id' => $event, 'member_id' => 42, 'attendance' => 'JA', 'revision' => 3]);
        self::assertSame(1, $this->service->run($this->tenant, 30)['unchanged']);
        foreach (['starts_at', 'ends_at', 'deadline_at'] as $field) $source['input'][$field] = str_replace('2027-02-06', '2027-05-06', $source['input'][$field]);
        $source['sfv_revision'] = 2; $this->candidates = [$source];
        $this->db->table('clubora.sfv_schedule')->where('id', 900)->update(['starts_at' => '2027-05-06T18:00:00+02:00']);
        $moved = $this->service->run($this->tenant, 30);
        self::assertSame(1, $moved['updated']);
        self::assertSame(0, $moved['review']);
        self::assertSame($event, $this->db->table('clubora.team_events')->value('id'));
        self::assertSame('JA', $this->db->table('clubora.team_participations')->value('attendance'));
        $this->db->table('clubora.team_events')->where('id', $event)->update(['title' => 'Manual override']);
        self::assertSame(1, $this->service->run($this->tenant, 30)['protected']);
        self::assertSame('Manual override', $this->db->table('clubora.team_events')->value('title'));
        Http::assertNothingSent();
    }

    public function test_sfv_only_source_batches_do_not_project_training_and_reject_other_teams(): void
    {
        $active = \Mockery::mock(ActiveTrainingPlan::class);
        $active->shouldNotReceive('period'); $this->app->instance(ActiveTrainingPlan::class, $active);
        foreach ([[900, 1, 100], [901, 1, 999], [902, 2, 100]] as [$id, $tenant, $team]) {
            $this->db->table('clubora.sfv_schedule')->insert(['id' => $id, 'tenant_id' => $tenant, 'match_id' => $id,
                'team_a_id' => $team, 'title' => 'Synthetic match', 'starts_at' => '2027-02-06T18:00:00+01:00', 'state' => 'noch nicht ausgetragen', 'revision' => 1]);
        }
        $rows = (new AutomaticTeamPlanningSources)->candidates($this->tenant, TeamSeason::with(['team', 'season'])->findOrFail(30), '2027-02-01', '2027-02-14', false);
        self::assertSame(['sfv:900'], array_column($rows, 'key'));
        Http::assertNothingSent();
    }

    public function test_mobile_status_is_scoped_and_never_reports_a_successful_job_from_enabled_setting(): void
    {
        $this->db->statement('ALTER TABLE clubora.sfv_schedule ADD COLUMN host_name text');
        $this->db->statement('ALTER TABLE clubora.sfv_schedule ADD COLUMN guest_name text');
        $this->db->table('clubora.sfv_schedule')->insert(['id' => 900, 'tenant_id' => 1, 'match_id' => 800,
            'team_a_id' => 100, 'starts_at' => '2027-02-06T18:00:00+01:00', 'state' => 'angesetzt', 'revision' => 1]);
        $api = app(\App\ClubUnio\Mobile\MobilePlanningFederationData::class);
        $read = fn () => $api->index(new \Illuminate\Http\Request, $this->actor, $this->tenant)['Verbandsspiele'][0];
        self::assertSame('manual', $read()['PlanningState']);
        self::assertTrue($read()['CanAccept']);
        $this->configure();
        self::assertSame('pending', $read()['PlanningState']);
        self::assertTrue($read()['AutomaticPlanningEnabled']);
        self::assertFalse($read()['CanAccept']);
        $this->db->table('clubora.sfv_schedule')->where('id', 900)->update(['state' => 'abgesagt']);
        self::assertSame('review', $read()['PlanningState']);
        self::assertFalse($read()['CanAccept']);
        $event = $this->save($this->tenant, null, $this->candidate()['input'] + ['sfv_match_id' => 800]);
        self::assertSame('accepted', $read()['PlanningState']);
        self::assertTrue($read()['Accepted']);
        $this->db->table('clubora.team_events')->where('id', $event)->update(['deleted_at' => now()->toIso8601String()]);
        self::assertSame('removed', $read()['PlanningState']);
        self::assertTrue($read()['Removed']);
        self::assertFalse($read()['CanAccept']);
        config(['automatic_planning.tenant_ids' => [2]]);
        self::assertFalse($read()['AutomaticPlanningEnabled']);
        Http::assertNothingSent();
    }

    public function test_season_fact_bound_fails_instead_of_silently_truncating_far_future_matches(): void
    {
        $this->configure();
        config(['automatic_planning.max_candidates' => 1]);
        foreach ([900, 901] as $id) $this->db->table('clubora.sfv_schedule')->insert([
            'id' => $id, 'tenant_id' => 1, 'match_id' => $id, 'team_a_id' => 100,
            'starts_at' => '2027-02-06T18:00:00+01:00']);
        try {
            $this->service->run($this->tenant, 30);
            self::fail('An oversized season must not silently omit matches.');
        } catch (\Illuminate\Validation\ValidationException) {
            self::assertSame(0, $this->db->table('clubora.team_events')->count());
        }
    }

    public function test_next_season_does_not_receive_season_wide_import_before_it_starts(): void
    {
        $this->configure();
        $this->db->table('clubora.seasons')->where('id', 20)->update(['starts_on' => '2027-08-01', 'ends_on' => '2028-06-30']);
        $this->db->table('clubora.sfv_schedule')->insert(['id' => 900, 'tenant_id' => 1, 'match_id' => 800,
            'team_a_id' => 100, 'starts_at' => '2027-08-06T18:00:00+02:00']);
        $source = $this->candidate(); $source['kind'] = 'sfv'; $source['key'] = 'sfv:800';
        foreach (['starts_at', 'ends_at', 'deadline_at'] as $field) $source['input'][$field] = str_replace('2026-12-01', '2027-08-06', $source['input'][$field]);
        $this->candidates = [$source];
        self::assertSame(0, $this->service->run($this->tenant, 30)['created']);
        self::assertSame(0, $this->writes);
        Http::assertNothingSent();
    }

    public function test_sfv_stable_match_key_reuses_the_existing_import_service(): void
    {
        $this->configure(); $source = $this->candidate();
        $source['kind'] = 'sfv'; $source['key'] = 'sfv:800'; $source['match_id'] = 800;
        $source['sfv_revision'] = 1; $source['input']['kind'] = 'MEISTERSCHAFT';
        $this->candidates = [$source];
        self::assertSame(1, $this->service->run($this->tenant, 30)['created']);
        self::assertSame(1, $this->service->run($this->tenant, 30)['unchanged']);
        self::assertSame(800, $this->db->table('clubora.team_events')->value('sfv_match_id'));
    }

    public function test_revoked_delegation_blocks_without_selecting_another_admin(): void
    {
        $this->configure(); $this->allowed = false; $this->candidates = [$this->candidate()];
        try { $this->service->run($this->tenant, 30); self::fail('Revoked identity must fail'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { self::assertSame(403, $error->getStatusCode()); }
        self::assertSame(0, $this->writes);
    }

    public function test_foreign_team_and_stale_configuration_are_rejected(): void
    {
        $this->configure();
        try { $this->configure(false, 0); self::fail('Stale revision must fail'); }
        catch (\Illuminate\Validation\ValidationException) { self::assertTrue(true); }
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->service->configure($this->actor, $this->tenant, 999,
            ['enabled' => false, 'revision' => 0, 'command_key' => (string) Str::uuid()]);
    }

    public function test_training_sources_include_indoor_regular_slots_and_dated_moves_but_not_other_periods(): void
    {
        $this->db->table('clubora.training_options')->insert([
            ['id' => 1, 'tenant_id' => 1, 'category' => 'period', 'code' => 'W', 'name' => 'Winter', 'active' => true],
            ['id' => 2, 'tenant_id' => 1, 'category' => 'weekday', 'code' => '3', 'name' => 'Tuesday', 'active' => true],
        ]);
        $active = \Mockery::mock(ActiveTrainingPlan::class);
        $active->shouldReceive('period')->andReturn(TrainingOption::findOrFail(1));
        $this->app->instance(ActiveTrainingPlan::class, $active);
        $projection = \Mockery::mock(PitchPlanningProjection::class)->makePartial();
        $projection->shouldReceive('ready')->andReturn(true);
        $projection->shouldReceive('entries')->andReturn([]);
        $this->app->instance(PitchPlanningProjection::class, $projection);
        $signage = \Mockery::mock(SignageService::class);
        $signage->shouldReceive('trainingVariant')->andReturn('all_fields');
        $this->app->instance(SignageService::class, $signage);
        foreach ([40 => 1, 41 => 2] as $id => $period) $this->db->table('clubora.training_slots')->insert([
            'id' => $id, 'tenant_id' => 1, 'team_season_id' => 30, 'period_id' => $period, 'weekday_id' => 2,
            'hall' => 'Hall A', 'starts_at' => '18:00', 'ends_at' => '19:30', 'active' => true]);
        $source = new AutomaticTeamPlanningSources;
        $team = TeamSeason::with(['team', 'season'])->findOrFail(30);
        $first = $source->candidates($this->tenant, $team, '2026-12-01', '2026-12-07');
        self::assertCount(1, $first);
        self::assertSame('training:40:2026-12-01', $first[0]['key']);
        self::assertSame('Hall A', $first[0]['input']['location']);
        $this->db->table('clubora.pitch_training_exceptions')->insert(['tenant_id' => 1, 'training_slot_id' => 40,
            'original_date' => '2026-12-01', 'date' => '2026-12-02', 'starts_at' => '19:00', 'duration_minutes' => 60, 'cancelled' => false]);
        $moved = $source->candidates($this->tenant, $team, '2026-12-02', '2026-12-07');
        self::assertSame($first[0]['key'], $moved[0]['key']);
        self::assertSame('2026-12-02T19:00', $moved[0]['input']['starts_at']);
        self::assertSame('2026-12-02T20:00', $moved[0]['input']['ends_at']);
        $this->db->table('clubora.pitch_training_exceptions')->update(['cancelled' => true]);
        self::assertSame([], $source->candidates($this->tenant, $team, '2026-12-01', '2026-12-07'));
    }

    public function test_owner_migration_is_additive_scoped_and_has_no_seeded_enablement(): void
    {
        $migration = require database_path('clubunio/2026_11_30_020060_automatic_team_planning.php');
        $sql = $migration->sql();
        self::assertStringContainsString('enabled boolean NOT NULL DEFAULT false', $sql);
        self::assertStringContainsString('UNIQUE (tenant_id,team_season_id,source_key)', $sql);
        self::assertStringContainsString('REFERENCES clubora.tenant_accounts(tenant_id,account_id)', $sql);
        self::assertStringContainsString('REVOKE ALL', $sql);
        self::assertStringNotContainsString('INSERT INTO', $sql);
        self::assertStringNotContainsString('DROP ', $sql);
    }

    public function test_global_gate_does_not_write_and_resource_preserves_all_relations(): void
    {
        self::assertFalse((require config_path('automatic_planning.php'))['enabled']);
        self::assertContains(\App\ClubUnio\Resources\Relations\TeamMaterialRelationManager::class,
            \App\ClubUnio\Resources\TeamSeasonResource::getRelations());
        self::assertContains(\App\ClubUnio\Resources\Relations\ExpensesRelationManager::class,
            \App\ClubUnio\Resources\TeamSeasonResource::getRelations());
        config(['automatic_planning.enabled' => false]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->service->run($this->tenant, 30);
    }

    public function test_assignment_wrapper_rolls_back_ordinary_mutation_if_opt_in_conflicts(): void
    {
        $this->configure();
        $assignment = \Mockery::mock(\App\ClubUnio\Services\TeamAssignmentService::class);
        $assignment->shouldReceive('save')->andReturnUsing(function ($actor, $tenant, $class, $id, $data) {
            self::assertArrayNotHasKey('automatic_planning_enabled', $data);
            $this->db->table('clubora.team_seasons')->where('id', 30)->update(['label' => 'Would change']);
            return TeamSeason::findOrFail(30);
        });
        $this->app->instance(\App\ClubUnio\Services\TeamAssignmentService::class, $assignment);
        try {
            $this->service->saveAssignment($this->actor, $this->tenant, 30, ['active' => true,
                'automatic_planning_enabled' => false, 'automatic_planning_revision' => 0,
                'automatic_planning_command_key' => (string) Str::uuid()]);
            self::fail('Stale configuration must roll back assignment');
        } catch (\Illuminate\Validation\ValidationException) { self::assertTrue(true); }
        self::assertSame('Fixture / season', $this->db->table('clubora.team_seasons')->value('label'));
    }

    public function test_no_period_or_missing_pitch_schema_still_produces_sfv_match_candidates(): void
    {
        $this->db->table('clubora.sfv_schedule')->insert(['id' => 900, 'tenant_id' => 1, 'match_id' => 800,
            'team_a_id' => 100, 'team_b_id' => 200, 'starts_at' => '2026-12-01T18:00:00+01:00',
            'state' => 'angesetzt', 'match_type' => 'Cup', 'title' => 'Fixture match', 'location' => 'Fixture ground', 'revision' => 2]);
        $team = TeamSeason::with(['team', 'season'])->findOrFail(30);
        foreach ([null, (new TrainingOption)->forceFill(['id' => 1])] as $period) {
            $active = \Mockery::mock(ActiveTrainingPlan::class);
            $active->shouldReceive('period')->andReturn($period);
            $this->app->instance(ActiveTrainingPlan::class, $active);
            $projection = \Mockery::mock(PitchPlanningProjection::class)->makePartial();
            $projection->shouldReceive('ready')->andReturn(false);
            $projection->shouldNotReceive('entries');
            $this->app->instance(PitchPlanningProjection::class, $projection);
            $candidates = (new AutomaticTeamPlanningSources)->candidates($this->tenant, $team, '2026-12-01', '2026-12-07');
            self::assertCount(1, $candidates);
            self::assertSame('sfv:800', $candidates[0]['key']);
            self::assertSame('CUP', $candidates[0]['input']['kind']);
        }
        Http::assertNothingSent();
    }

    public function test_gate_rejects_enabling_but_ordinary_off_save_and_disable_need_no_sync(): void
    {
        $this->allowed = false;
        $assignment = \Mockery::mock(\App\ClubUnio\Services\TeamAssignmentService::class);
        $assignment->shouldReceive('save')->andReturnUsing(fn () => TeamSeason::findOrFail(30));
        $this->app->instance(\App\ClubUnio\Services\TeamAssignmentService::class, $assignment);
        config(['automatic_planning.enabled' => false]);
        $this->service->saveAssignment($this->actor, $this->tenant, 30, ['active' => true,
            'automatic_planning_enabled' => false, 'automatic_planning_revision' => 0,
            'automatic_planning_command_key' => (string) Str::uuid()]);
        self::assertSame(0, $this->service->table($this->tenant, 'settings')->count());
        try { $this->configure(); self::fail('Global gate must reject opt-in'); }
        catch (\Illuminate\Validation\ValidationException) { self::assertTrue(true); }
        config(['automatic_planning.enabled' => true, 'automatic_planning.tenant_ids' => []]);
        try { $this->configure(); self::fail('Empty tenant gate must reject opt-in'); }
        catch (\Illuminate\Validation\ValidationException) { self::assertTrue(true); }
        self::assertSame(0, $this->service->runEnabled()['processed']);
        config(['automatic_planning.tenant_ids' => [1]]); $this->allowed = true; $this->configure();
        $this->allowed = false; config(['automatic_planning.enabled' => false]);
        self::assertFalse($this->configure(false, 1)['automatic_planning_enabled']);
        self::assertSame(0, $this->writes);
    }

    public function test_scheduler_dispatch_uses_stored_delegation_and_continues_safely_on_revocation(): void
    {
        $this->configure(); $this->candidates = [$this->candidate()];
        self::assertSame(1, $this->service->runEnabled()['created']);
        $this->allowed = false;
        self::assertSame(1, $this->service->runEnabled()['failed']);
        self::assertSame(1, $this->writes);
        $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => false]);
        self::assertSame(1, $this->service->runEnabled()['failed']);
    }

    private function useLocalSources(): AutomaticTeamPlanningSources
    {
        $active = \Mockery::mock(ActiveTrainingPlan::class);
        $active->shouldReceive('period')->andReturn(null);
        $this->app->instance(ActiveTrainingPlan::class, $active);
        $source = new AutomaticTeamPlanningSources;
        $this->app->instance(AutomaticTeamPlanningSources::class, $source);
        return $source;
    }

    public function test_positive_training_cancellation_rechecks_cancel_right_and_preserves_attendance(): void
    {
        $this->configure(); $this->candidates = [$this->candidate()]; $this->service->run($this->tenant, 30);
        $id = $this->db->table('clubora.team_events')->value('id');
        $this->db->table('clubora.team_participations')->insert(['event_id' => $id, 'member_id' => 7, 'attendance' => 'ANWESEND', 'revision' => 8]);
        $this->db->table('clubora.pitch_training_exceptions')->insert(['tenant_id' => 1, 'training_slot_id' => 40,
            'original_date' => '2026-12-01', 'date' => '2026-12-01', 'cancelled' => true]);
        $this->useLocalSources(); $this->cancelAllowed = false;
        try { $this->service->run($this->tenant, 30); self::fail('Cancellation grant must be current'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { self::assertSame(403, $error->getStatusCode()); }
        self::assertSame('AKTIV', $this->db->table('clubora.team_events')->value('status'));
        $this->cancelAllowed = true;
        self::assertSame(1, $this->service->run($this->tenant, 30)['updated']);
        self::assertSame('ABGESAGT', $this->db->table('clubora.team_events')->value('status'));
        self::assertSame(8, $this->db->table('clubora.team_participations')->value('revision'));
        self::assertSame(1, $this->service->run($this->tenant, 30)['unchanged']);
        self::assertSame(2, $this->writes);
    }

    public function test_positive_sfv_cancel_uses_known_link_and_never_cancels_manual_override_or_absence(): void
    {
        $this->configure(); $source = $this->candidate(); $source['kind'] = 'sfv'; $source['key'] = 'sfv:800';
        $source['source_id'] = 900; $source['match_id'] = 800; $source['sfv_revision'] = 1;
        $source['input']['kind'] = 'MEISTERSCHAFT'; $this->candidates = [$source];
        $this->service->run($this->tenant, 30);
        $this->useLocalSources();
        self::assertSame(0, $this->service->run($this->tenant, 30)['updated']);
        self::assertSame(1, $this->service->run($this->tenant, 30)['review']);
        self::assertSame('AKTIV', $this->db->table('clubora.team_events')->value('status'));
        $this->db->table('clubora.sfv_schedule')->insert(['id' => 900, 'tenant_id' => 1, 'match_id' => 800,
            'team_a_id' => 100, 'team_b_id' => 200, 'state' => 'verschoben', 'revision' => 2]);
        self::assertSame(0, $this->service->run($this->tenant, 30)['updated']);
        $this->db->table('clubora.sfv_schedule')->update(['state' => 'abgesagt']);
        self::assertSame(1, $this->service->run($this->tenant, 30)['updated']);
        self::assertSame('ABGESAGT', $this->db->table('clubora.team_events')->value('status'));
        // A new training source modified manually must not be cancelled by an exception.
        $this->candidates = [$this->candidate()];
        $mock = \Mockery::mock(AutomaticTeamPlanningSources::class);
        $mock->shouldReceive('candidates')->andReturnUsing(fn ($t, $ts, $from, $to) => $from <= '2026-12-01' && $to >= '2026-12-01' ? $this->candidates : []);
        $this->app->instance(AutomaticTeamPlanningSources::class, $mock);
        $this->service->run($this->tenant, 30);
        $this->db->table('clubora.team_events')->where('kind', 'TRAINING')->update(['location' => 'Manual hall']);
        $this->db->table('clubora.pitch_training_exceptions')->insert(['tenant_id' => 1, 'training_slot_id' => 40,
            'original_date' => '2026-12-01', 'date' => '2026-12-01', 'cancelled' => true]);
        $this->useLocalSources();
        self::assertSame(1, $this->service->run($this->tenant, 30)['protected']);
        self::assertSame('AKTIV', $this->db->table('clubora.team_events')->where('kind', 'TRAINING')->value('status'));
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_scan_is_bounded_fair_sanitized_and_skips_inactive_or_expired_teams(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        for ($id = 30; $id <= 132; $id++) {
            if ($id !== 30) $this->db->table('clubora.team_seasons')->insert(['id' => $id, 'tenant_id' => 1, 'team_id' => 10,
                'season_id' => $id === 132 ? 21 : 20, 'active' => $id !== 131]);
            $this->db->table('clubora.automatic_team_planning_settings')->insert(['tenant_id' => 1, 'team_season_id' => $id,
                'enabled' => true, 'delegated_actor_id' => 1, 'revision' => 1]);
        }
        $this->db->table('clubora.seasons')->insert(['id' => 21, 'tenant_id' => 1, 'name' => 'Past', 'active' => true,
            'starts_on' => '2025-01-01', 'ends_on' => '2026-11-29']);
        $probe = new class extends AutomaticTeamPlanningService {
            public array $seen = [];
            public function run(Tenant $tenant, int $team): array {
                $this->seen[] = $team;
                if ($team === 30) throw new \RuntimeException('Sensitive fixture must never appear');
                return ['created' => 0, 'updated' => 0, 'unchanged' => 1, 'protected' => 0];
            }
        };
        $first = $probe->runEnabled();
        self::assertSame(100, count($probe->seen));
        self::assertSame(1, $first['failed']);
        self::assertCount(1, $first['failures']);
        $failure = $first['failures'][0];
        self::assertSame(['tenant_id', 'team_season_id', 'status', 'failure_id'], array_keys($failure));
        self::assertSame(1, $failure['tenant_id']);
        self::assertSame(30, $failure['team_season_id']);
        self::assertSame(500, $failure['status']);
        self::assertTrue(Str::isUuid($failure['failure_id']));
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->with('automatic_planning.failed', [
            'failure_id' => $failure['failure_id'], 'tenant_id' => 1, 'team_season_id' => 30,
            'status' => 500, 'exception_class' => \RuntimeException::class,
        ]);
        self::assertStringNotContainsString('Sensitive', json_encode($first));
        $probe->runEnabled();
        self::assertContains(130, $probe->seen);
        self::assertNotContains(131, $probe->seen); self::assertNotContains(132, $probe->seen);
        self::assertCount(200, $probe->seen);
    }

    public function test_command_requires_explicit_target_or_all_and_reports_failure_exit(): void
    {
        $this->artisan('clubunio:automatic-team-planning')->assertExitCode(2);
        $this->configure(); $this->allowed = false;
        $this->artisan('clubunio:automatic-team-planning', ['--all' => true])->assertExitCode(1);
    }

    public function test_sources_reject_unbounded_horizon_before_reading_any_plan(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        (new AutomaticTeamPlanningSources)->candidates($this->tenant, TeamSeason::findOrFail(30), '2026-12-01', '2027-02-01');
    }

    public function test_source_work_is_own_team_only_without_calendar_entries_or_unrelated_pitch_tables(): void
    {
        $this->db->table('clubora.training_options')->insert([
            ['id' => 1, 'tenant_id' => 1, 'category' => 'period', 'code' => 'W', 'name' => 'Winter', 'active' => true],
            ['id' => 2, 'tenant_id' => 1, 'category' => 'weekday', 'code' => '3', 'name' => 'Tuesday', 'active' => true],
            ['id' => 3, 'tenant_id' => 1, 'category' => 'field', 'code' => 'H', 'name' => 'Own field', 'active' => true],
        ]);
        $active = \Mockery::mock(ActiveTrainingPlan::class);
        $active->shouldReceive('period')->andReturn(TrainingOption::findOrFail(1));
        $this->app->instance(ActiveTrainingPlan::class, $active);
        $projection = \Mockery::mock(PitchPlanningProjection::class)->makePartial();
        $projection->shouldNotReceive('entries'); $projection->shouldNotReceive('ready');
        $this->app->instance(PitchPlanningProjection::class, $projection);
        $slots = [];
        for ($id = 40; $id <= 241; $id++) $slots[] = ['id' => $id, 'tenant_id' => 1,
            'team_season_id' => $id <= 41 ? 30 : 999, 'period_id' => $id === 41 ? 9 : 1,
            'weekday_id' => 2, 'field_id' => $id === 40 ? 3 : null, 'hall' => null,
            'starts_at' => '18:00', 'ends_at' => '19:00', 'active' => true];
        $this->db->table('clubora.training_slots')->insert($slots);
        $this->db->enableQueryLog();
        $candidates = (new AutomaticTeamPlanningSources)->candidates($this->tenant,
            TeamSeason::with(['team', 'season'])->findOrFail(30), '2026-12-01', '2026-12-14');
        self::assertCount(2, $candidates);
        self::assertSame(['training:40:2026-12-01', 'training:40:2026-12-08'], array_column($candidates, 'key'));
        $queries = collect($this->db->getQueryLog());
        $slotQueries = $queries->filter(fn ($q) => str_contains($q['query'], '"clubora"."training_slots"'));
        self::assertCount(1, $slotQueries);
        self::assertContains(30, $slotQueries->first()['bindings']);
        self::assertFalse($queries->contains(fn ($q) => str_contains($q['query'], 'competitions')));
        self::assertFalse($queries->contains(fn ($q) => str_contains($q['query'], 'field_availabilities')));
        $this->db->disableQueryLog();
    }

    public function test_configure_rejects_revoked_profile_inside_stale_render_context_and_restores_it(): void
    {
        $this->db->unprepared('CREATE TABLE clubora.account_roles (code text, active boolean);
CREATE TABLE clubora.access_profiles (id integer PRIMARY KEY, tenant_id integer, active boolean, permissions text);');
        $this->db->table('clubora.account_roles')->insert(['code' => 'profile', 'active' => true]);
        $this->db->table('clubora.access_profiles')->insert(['id' => 50, 'tenant_id' => 1, 'active' => true, 'permissions' => '[]']);
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['role' => 'profile', 'access_profile_id' => 50]);
        $request = \Illuminate\Http\Request::create('/livewire/update', 'POST');
        $snapshot = ['account' => 1, 'tenants' => collect([$this->tenant]), 'permissionCache' => ['permissions:1' => ['teams.view', 'teams.update']]];
        $key = \App\ClubUnio\Services\BackofficeReadContext::class;
        $request->attributes->set($key, $snapshot); $request->attributes->set('unrelated', 'preserved');
        $this->app->instance('request', $request);
        self::assertTrue(app(\App\ClubUnio\Services\ModulePermissionService::class)->allows($this->actor, $this->tenant, 'teams', 'update'));
        try { $this->configure(); self::fail('Stale render permissions must not authorize configure'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { self::assertSame(403, $error->getStatusCode()); }
        self::assertSame($snapshot, request()->attributes->get($key));
        self::assertSame('preserved', request()->attributes->get('unrelated'));
        self::assertSame(0, $this->service->table($this->tenant, 'settings')->count());
    }
}
