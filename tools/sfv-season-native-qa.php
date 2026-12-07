<?php

// Synthetic native service contract, always rolled back, with no outbound delivery.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev', 'stage', 'prod'], true)) exit(2);
$root = realpath($argv[1] ?? ''); $environment = $argv[2];
$expected = $environment === 'dev' ? realpath('/var/www/svs-laravel/current') : '/home/runcloud/webapps/ClubUnio'.ucfirst($environment);
if (! $root || $root !== $expected) { fwrite(STDERR, "QA root identity rejected\n"); exit(2); }
require $root.'/vendor/autoload.php';
$overlay = $argv[3] ?? null;
if ($overlay) {
    if (! preg_match('/^clubunio_sfv_qa_[a-f0-9]{8}$/', getenv('CLUBUNIO_SFV_COPY_QA') ?: '')) { fwrite(STDERR, "QA copy identity rejected\n"); exit(2); }
    $classes = ['App\\ClubUnio\\Services\\AutomaticTeamPlanningService', 'App\\ClubUnio\\Services\\AutomaticTeamPlanningSources', 'App\\ClubUnio\\Mobile\\MobilePlanningFederationData'];
    spl_autoload_register(function ($class) use ($classes, $overlay) {
        if (in_array($class, $classes, true)) require $overlay.'/'.str_replace('\\', '/', lcfirst($class)).'.php';
    }, true, true);
}
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{AutomaticTeamPlanningService, TeamPlanningService};
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Notification, Queue};
use Illuminate\Support\Str;

$db = DB::connection('clubunio');
$expectedDb = $overlay ? getenv('CLUBUNIO_SFV_COPY_QA') : 'clubunio_'.$environment;
if ($overlay && getenv('CLUBUNIO_SFV_COPY_ROLE') === '1') {
    $connection = $db->selectOne('SELECT current_database() AS db, current_user AS name');
    if (posix_geteuid() !== 0 || $connection->db !== $expectedDb || $connection->name !== 'userunio') exit(2);
    // Copy-only transport. All service SQL below runs as the real restricted app role.
    $db->unprepared('SET ROLE clubunio_prod_app');
}
$native = $db->selectOne('SELECT current_database() AS db, current_user AS name');
$identity = ['driver' => $db->getDriverName() === 'pgsql', 'database' => $db->getDatabaseName() === $expectedDb && $native->db === $expectedDb,
    'role' => $native->name === 'clubunio_'.$environment.'_app',
    'table' => (new Tenant)->getTable() === 'clubunio.tenants'];
if (in_array(false, $identity, true)) {
    fwrite(STDERR, json_encode(['identity' => $identity, 'expected' => $expectedDb, 'configured' => $db->getDatabaseName(),
        'actual' => $native->db, 'cache_path' => $app->getCachedConfigPath()]).PHP_EOL); exit(2);
}
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
config(['cache.default' => 'array']);
app()->instance(TeamPlanningService::class, new class extends TeamPlanningService {
    public function message(Tenant $tenant, object $event, string $key): bool { return false; }
});
$checks = []; $failed = false; $tag = 'sfv-season-qa-'.bin2hex(random_bytes(8));
$assert = function ($ok, $name) use (&$checks) { if (! $ok) throw new LogicException($name); $checks[] = $name; };
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='20s'");
    $db->statement("SET LOCAL lock_timeout='3s'");
    $tenantId = $db->table('clubunio.tenants')->insertGetId(['name' => 'Synthetic season planning QA', 'slug' => $tag]);
    $insert = fn ($table, $data) => $db->table('clubunio.'.$table)->insertGetId($data + ['tenant_id' => $tenantId]);
    $actorId = $db->table('clubunio.accounts')->insertGetId(['username' => $tag.'@example.invalid', 'display_name' => 'Synthetic QA',
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenantId, 'account_id' => $actorId, 'role' => 'admin', 'portal_enabled' => true]);
    $season = $insert('seasons', ['name' => 'Synthetic season', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addMonths(6)->toDateString()]);
    $sfvTeam = random_int(1000000000, 1900000000);
    $teamId = $insert('teams', ['name' => 'Synthetic team', 'sfv_team_id' => $sfvTeam]);
    $team = $insert('team_seasons', ['team_id' => $teamId, 'season_id' => $season, 'label' => 'Synthetic team season']);
    $tenant = Tenant::findOrFail($tenantId); $actor = Account::findOrFail($actorId);
    TeamPlanningService::seedOptions($tenantId);
    config(['automatic_planning.enabled' => true, 'automatic_planning.tenant_ids' => [$tenantId],
        'automatic_planning.horizon_days' => 7, 'automatic_planning.batch_days' => 7]);
    $near = now('Europe/Zurich')->addDays(2)->setTime(18, 0);
    $far = $near->copy()->addWeeks(12);
    $period = $insert('training_options', ['category' => 'period', 'code' => 'W', 'name' => 'Synthetic winter']);
    $weekday = $insert('training_options', ['category' => 'weekday', 'code' => (string) ($near->dayOfWeek + 1), 'name' => 'Synthetic day']);
    $insert('tenant_settings', ['area' => 'general', 'key' => 'SIGNAGE_PERIOD_ID', 'label' => 'Synthetic plan',
        'value_type' => 'string', 'encrypted_value' => Crypt::encryptString((string) $period), 'enabled' => true, 'is_secret' => false]);
    $insert('training_slots', ['team_season_id' => $team, 'period_id' => $period, 'weekday_id' => $weekday,
        'hall' => 'Synthetic hall', 'starts_at' => '18:00', 'ends_at' => '19:30']);
    $match = random_int(1000000000, 1900000000);
    $source = $insert('sfv_schedule', ['match_id' => $match, 'season_id' => (int) $far->year, 'home' => true,
        'team_a_id' => $sfvTeam, 'team_b_id' => $sfvTeam + 1, 'starts_at' => $far->toIso8601String(),
        'state' => 'noch nicht ausgetragen', 'match_type' => 'Cup', 'title' => 'Synthetic home - Synthetic guest',
        'host_name' => 'Synthetic home', 'guest_name' => 'Synthetic guest', 'location' => 'Synthetic ground']);
    $insert('sfv_schedule', ['match_id' => $match + 1, 'season_id' => (int) $far->year, 'home' => true,
        'team_a_id' => $sfvTeam, 'team_b_id' => $sfvTeam + 1, 'starts_at' => $far->copy()->addYear()->toIso8601String(),
        'state' => 'angesetzt', 'match_type' => 'Cup', 'title' => 'Synthetic outside season']);
    $service = app(AutomaticTeamPlanningService::class);
    $service->configure($actor, $tenant, $team, ['enabled' => true, 'revision' => 0, 'command_key' => (string) Str::uuid()]);
    $api = app(App\ClubUnio\Mobile\MobilePlanningFederationData::class);
    $page = fn () => $api->index(Illuminate\Http\Request::create('/native-check', 'GET', ['TeamSaisonID' => $team]), $actor, $tenant);
    $pending = collect($page()['Verbandsspiele'])->firstWhere('matchId', $match);
    $assert($pending['AutomaticPlanningEnabled'] && $pending['PlanningState'] === 'pending' && ! $pending['CanAccept'], 'mobile_automatic_pending');
    $run = $service->run($tenant, $team);
    $assert($run['created'] === 2, 'near_training_and_far_sfv_created');
    $events = fn () => $db->table('clubunio.team_events')->where('tenant_id', $tenantId);
    $assert($events()->where('kind', 'TRAINING')->count() === 1, 'training_horizon_not_extended');
    $assert($events()->where('sfv_match_id', $match + 1)->count() === 0, 'outside_season_not_imported');
    $event = $events()->where('sfv_match_id', $match)->sole();
    $member = $insert('members', ['first_name' => 'Synthetic', 'last_name' => 'Attendance QA']);
    $insert('team_participations', ['event_id' => $event->id, 'member_id' => $member, 'status' => 'DABEI', 'attendance' => 'ANWESEND']);
    $before = $db->table('clubunio.team_participations')->where('tenant_id', $tenantId)->where('event_id', $event->id)->first();
    app()->setLocale('en');
    $repeat = $service->run($tenant, $team);
    $assert($repeat['created'] === 0 && $repeat['updated'] === 0 && $events()->count() === 2, 'repeat_is_idempotent_de_en');
    $moved = $far->copy()->addWeeks(4);
    $db->table('clubunio.sfv_schedule')->where('id', $source)->update(['starts_at' => $moved->toIso8601String(), 'revision' => 2]);
    $shift = $service->run($tenant, $team);
    $assert($shift['updated'] === 1 && $shift['review'] === 0, 'far_future_move_not_false_missing');
    $assert($events()->where('sfv_match_id', $match)->value('id') === $event->id, 'move_keeps_event_identity');
    $assert((array) $db->table('clubunio.team_participations')->where('id', $before->id)->first() === (array) $before, 'attendance_unchanged');
    $accepted = collect($page()['Verbandsspiele'])->firstWhere('matchId', $match);
    $assert($accepted['PlanningState'] === 'accepted' && $accepted['Accepted'], 'mobile_accepted_status');
    $events()->where('id', $event->id)->update(['title' => 'Synthetic manual override', 'revision' => 10]);
    $assert($service->run($tenant, $team)['protected'] === 1, 'manual_override_protected');
    $assert($events()->where('id', $event->id)->value('title') === 'Synthetic manual override', 'manual_title_retained');
    $events()->where('id', $event->id)->update(['deleted_at' => now()->toIso8601String()]);
    $removed = collect($page()['Verbandsspiele'])->firstWhere('matchId', $match);
    $assert($removed['PlanningState'] === 'removed' && $removed['Removed'] && ! $removed['CanAccept'], 'mobile_removed_blocked');
    $db->table('clubunio.tenant_accounts')->where('tenant_id', $tenantId)->where('account_id', $actorId)->update(['role' => 'member']);
    try { $service->run($tenant, $team); $assert(false, 'revoked_delegation_denied'); }
    catch (Symfony\Component\HttpKernel\Exception\HttpException $error) { $assert($error->getStatusCode() === 403, 'revoked_delegation_denied'); }
    $assert(Http::recorded()->isEmpty(), 'no_provider_calls');
    foreach (['team_planning_messages', 'notifications', 'mobile_inbox', 'mobile_push_outbox'] as $table) {
        $assert($db->table('clubunio.'.$table)->where('tenant_id', $tenantId)->count() === 0, 'no_delivery_'.$table);
    }
    $assert($db->selectOne('SELECT current_user AS name')->name === 'clubunio_'.$environment.'_app', 'runtime_role_retained');
} catch (Throwable $error) {
    fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL); $failed = true;
} finally {
    while ($db->transactionLevel()) $db->rollBack();
}
$assert(! $db->table('clubunio.tenants')->where('slug', $tag)->exists(), 'fixtures_rolled_back');
echo json_encode(['target' => $environment, 'copy' => (bool) $overlay, 'database' => $expectedDb, 'checks' => $checks,
    'failed' => (int) $failed, 'rollback' => true, 'provider_calls' => 0, 'outbound_delivery' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed ? 1 : 0);
