<?php

// Closed DEV-only browser fixture: real automatic source, no people and no recipients.
if (PHP_SAPI !== 'cli' || count($argv) !== 3 || $argv[1] !== 'dev'
    || ! in_array($argv[2], ['prepare', 'verify', 'retire'], true)) exit(2);
$root = realpath('/var/www/svs-laravel/current');
if ($root !== '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1') exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Mobile\MobileSeasonScope;
use App\ClubUnio\Services\{ActiveTrainingPlan, AutomaticTeamPlanningService, PitchPlanningProjection, TeamPlanningService};
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};
use Illuminate\Support\Str;

$db = DB::connection('clubunio');
$identity = $db->selectOne('select current_database() as db,current_user as role');
if (config('app.url') !== 'https://dev.clubunio.ch' || $identity->db !== 'clubunio_dev'
    || $identity->role !== 'clubunio_dev_app' || $db->transactionLevel() !== 0
    || is_file($root.'/storage/framework/down')) exit(2);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
config(['automatic_planning.horizon_days' => 2, 'automatic_planning.batch_days' => 2]);
request()->setMethod('POST');
$tag = 'TEST-TRAINING-20261201';
$actor = Account::where('username', 'davide.peixoto@svsissach.ch')->where('active', true)->where('api_only', false)->sole();
$tenant = Tenant::where('slug', 'sv-sissach')->where('id', 4)->sole();
$planning = app(TeamPlanningService::class);
$automatic = app(AutomaticTeamPlanningService::class);
$projection = app(PitchPlanningProjection::class);
$require = function (bool $value, string $key): void { if (! $value) throw new LogicException($key); };
$step = 'authorize';
try {
    foreach (['create', 'update', 'cancel', 'restore'] as $permission) $planning->authorizeOperation($actor, $tenant, $permission);
    $result = $db->transaction(function () use ($db, $argv, $actor, $tenant, $tag, $planning, $automatic, $projection, $require, &$step) {
        $db->statement("SET LOCAL lock_timeout='3s'");
        $db->statement("SET LOCAL statement_timeout='20s'");
        $planning->lock($tenant);
        $table = fn (string $name) => $db->table('clubunio.'.$name)->where('tenant_id', $tenant->id);
        $insert = fn (string $name, array $data) => $db->table('clubunio.'.$name)->insertGetId($data + ['tenant_id' => $tenant->id]);
        $teams = $table('teams')->where('name', $tag)->get();
        $require($teams->count() <= 1, 'fixture_identity_ambiguous');
        if ($teams->isEmpty()) {
            $require($argv[2] === 'prepare', 'fixture_missing');
            $step = 'prepare';
            $require($automatic->enabledForTenant($tenant), 'automatic_planning_not_enabled');
            $season = app(MobileSeasonScope::class)->current($tenant);
            $period = app(ActiveTrainingPlan::class)->period($tenant);
            $day = Time::now('Europe/Zurich')->addDay()->startOfDay();
            $require($season && $season->active && $period && $season->starts_on <= $day->toDateString()
                && $season->ends_on >= $day->toDateString(), 'active_season_or_period_missing');
            $weekday = $table('training_options')->where('category', 'weekday')->where('code', (string) ($day->dayOfWeek + 1))->where('active', true)->sole();
            $status = $table('facility_statuses')->where('active', true)->where('blocks_training', false)->orderBy('id')->first();
            $require($status !== null, 'open_status_missing');
            $teamId = $insert('teams', ['name' => $tag]);
            $teamSeasonId = $insert('team_seasons', ['team_id' => $teamId, 'season_id' => $season->id, 'label' => $tag]);
            $fieldId = $insert('training_options', ['category' => 'field', 'code' => $tag, 'name' => $tag]);
            $insert('field_availabilities', ['field_id' => $fieldId, 'status_id' => $status->id]);
            $areaId = $insert('pitch_areas', ['field_id' => $fieldId, 'name_de' => 'TEST Haelfte A', 'name_en' => 'TEST Half A',
                'x' => 0, 'y' => 0, 'width' => 0.5, 'height' => 1]);
            $slotId = $insert('training_slots', ['team_season_id' => $teamSeasonId, 'period_id' => $period->id,
                'weekday_id' => $weekday->id, 'field_id' => $fieldId, 'area_id' => $areaId,
                'starts_at' => '18:00', 'ends_at' => '19:30', 'all_fields' => true, 'without_main' => true, 'synthetic_only' => true]);
            $automatic->configure($actor, $tenant, $teamSeasonId, ['enabled' => true, 'revision' => 0, 'command_key' => (string) Str::uuid()]);
            $outcome = $automatic->run($tenant, $teamSeasonId);
            $require($outcome['created'] === 1 && $outcome['updated'] === 0, 'one_automatic_training_required');
            $state = $automatic->state($actor, $tenant, $teamSeasonId);
            $automatic->configure($actor, $tenant, $teamSeasonId, ['enabled' => false,
                'revision' => $state['automatic_planning_revision'], 'command_key' => (string) Str::uuid()]);
            $require($table('automatic_team_planning_sources')->where('team_season_id', $teamSeasonId)
                ->where('source_id', $slotId)->where('source_kind', 'training')->where('managed', true)->count() === 1, 'real_automatic_source_required');
            $teams = $table('teams')->where('id', $teamId)->get();
        }
        $team = $teams->sole();
        $teamSeason = $table('team_seasons')->where('team_id', $team->id)->where('label', $tag)->sole();
        $slot = $table('training_slots')->where('team_season_id', $teamSeason->id)->sole();
        $field = $table('training_options')->where('id', $slot->field_id)->where('category', 'field')->where('code', $tag)->sole();
        $link = $table('automatic_team_planning_sources')->where('team_season_id', $teamSeason->id)
            ->where('source_kind', 'training')->where('source_id', $slot->id)->sole();
        $event = $table('team_events')->where('team_season_id', $teamSeason->id)->where('id', $link->event_id)->sole();
        foreach (['team_staff', 'team_players', 'technical_leads'] as $name) {
            $require(! $table($name)->where('team_season_id', $teamSeason->id)->exists(), 'fixture_has_people');
        }
        $require(! $table('team_invitations')->where('event_id', $event->id)->exists(), 'fixture_has_invitations');
        $pitchIds = $table('pitch_planning_events')->where('source_key', $link->source_key)->pluck('id');
        $notifications = $table('notifications')->where(fn ($q) => $q
            ->where(fn ($n) => $n->where('object_type', 'team_event')->where('object_id', $event->id))
            ->orWhere(fn ($n) => $n->where('object_type', 'pitch_planning')->whereIn('object_id', $pitchIds)))->count();
        $pushCount = $table('mobile_push_outbox')->where(fn ($q) => $q
            ->where(fn ($p) => $p->where('kind', 'planning')->where('object_id', $event->id))
            ->orWhere(fn ($p) => $p->where('kind', 'pitch_planning')->whereIn('object_id', $pitchIds)))->count();
        $require($notifications === 0 && $pushCount === 0, 'fixture_must_not_notify_anyone');
        if ($argv[2] === 'retire' && $team->active) {
            $step = 'retire';
            if (! $event->deleted_at) $planning->removeEvent($actor, $tenant, (int) $event->id, ['revision' => $event->revision, 'scope' => 'single']);
            $table('training_slots')->where('id', $slot->id)->update(['active' => false]);
            $table('field_availabilities')->where('field_id', $field->id)->update(['active' => false]);
            $table('training_options')->where('id', $field->id)->update(['active' => false]);
            $table('team_seasons')->where('id', $teamSeason->id)->update(['active' => false]);
            $table('teams')->where('id', $team->id)->update(['active' => false]);
            $event = $table('team_events')->where('id', $event->id)->sole();
        }
        $exception = $table('pitch_training_exceptions')->where('training_slot_id', $slot->id)->where('original_date', $link->original_date)->first();
        $visible = collect($projection->entries($tenant, $link->original_date, $link->original_date))->where('key', $link->source_key)->count();
        return ['target' => 'dev', 'mode' => $argv[2], 'fixture' => $tag, 'event_id' => (int) $event->id,
            'team_season_id' => (int) $teamSeason->id, 'slot_id' => (int) $slot->id, 'field_id' => (int) $field->id,
            'date' => $link->original_date, 'source_key' => $link->source_key, 'status' => $event->status,
            'revision' => (int) $event->revision, 'deleted' => $event->deleted_at !== null,
            'exception_cancelled' => $exception ? (bool) $exception->cancelled : null, 'projection_count' => $visible,
            'occurrence_audit_count' => $table('object_changes')->where('object_type', 'team_training_occurrence')->where('object_id', $event->id)->count(),
            'notifications' => $notifications, 'push_intents' => $pushCount,
            'automatic_enabled' => (bool) $table('automatic_team_planning_settings')->where('team_season_id', $teamSeason->id)->value('enabled'),
            'weekly_slot_active' => (bool) $table('training_slots')->where('id', $slot->id)->value('active')];
    });
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['step' => $step, 'error_type' => class_basename($error),
        'sql_state' => $error instanceof Illuminate\Database\QueryException ? ($error->errorInfo[0] ?? null) : null,
        'guard' => $error instanceof LogicException ? $error->getMessage() : null], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}
