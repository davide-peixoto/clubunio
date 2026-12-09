<?php

// Exact DEV runtime; synthetic records and audit are rolled back, no providers.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'dev') exit(2);
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\ContributionDecisionService;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};

$db = DB::connection('clubunio');
$who = $db->selectOne('SELECT current_database() AS db,current_user AS role');
if ($who->db !== 'clubunio_dev' || $who->role !== 'clubunio_dev_app'
    || config('app.url') !== 'https://dev.clubunio.ch' || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
config(['clubunio-contribution-adjustments.enabled' => false]);
$checks = [];
$assert = function (bool $condition, string $name) use (&$checks): void {
    if (! $condition) throw new LogicException($name);
    $checks[] = $name;
};
$reject = function (callable $run, string $class) use ($assert): void {
    try { $run(); } catch (Throwable $error) { $assert($error instanceof $class, 'rejected_'.$class); return; }
    throw new LogicException('Expected rejection');
};
$tag = 'automatic-qa-'.bin2hex(random_bytes(8));
$step = 'fixtures';
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='20s'");
    $db->statement("SET LOCAL lock_timeout='3s'");
    $tenantId = $db->table('clubunio.tenants')->insertGetId(['name' => 'Synthetic automatic planning QA', 'slug' => $tag]);
    $insert = fn (string $table, array $data) => $db->table('clubunio.'.$table)->insertGetId($data + ['tenant_id' => $tenantId]);
    $actorId = $db->table('clubunio.accounts')->insertGetId(['username' => $tag.'@example.invalid', 'display_name' => 'Synthetic QA',
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenantId, 'account_id' => $actorId, 'role' => 'admin']);
    $season = $insert('seasons', ['name' => 'Synthetic QA', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addYear()->toDateString()]);
    $sfvTeam = random_int(1000000000, 1900000000);
    $team = $insert('teams', ['name' => 'Synthetic team', 'sfv_team_id' => $sfvTeam]);
    $teamSeason = $insert('team_seasons', ['team_id' => $team, 'season_id' => $season, 'label' => 'Synthetic planning']);
    $tenant = Tenant::findOrFail($tenantId); $actor = Account::findOrFail($actorId);
    config(['automatic_planning.enabled' => true, 'automatic_planning.tenant_ids' => [$tenantId], 'automatic_planning.horizon_days' => 7, 'automatic_planning.batch_days' => 7]);
    $service = app(App\ClubUnio\Services\AutomaticTeamPlanningService::class);
    $key = (string) Illuminate\Support\Str::uuid();
    $state = $service->configure($actor, $tenant, $teamSeason, ['enabled' => true, 'revision' => 0, 'command_key' => $key]);
    $assert($state['automatic_planning_enabled'] && $state['automatic_planning_revision'] === 1, 'explicit_opt_in');
    $assert($service->configure($actor, $tenant, $teamSeason, ['enabled' => true, 'revision' => 0, 'command_key' => $key]) === $state, 'idempotent_configuration');
    $start = now('Europe/Zurich')->addDays(2)->setTime(18,0)->toIso8601String();
    $match = random_int(1000000000, 1900000000);
    $sourceId = $insert('sfv_schedule', ['match_id' => $match, 'season_id' => 2026, 'home' => true, 'team_a_id' => $sfvTeam, 'team_b_id' => $sfvTeam+1,
        'starts_at' => $start, 'state' => 'angesetzt', 'match_type' => 'Cup', 'title' => 'Synthetic QA match', 'location' => 'Synthetic ground']);
    foreach (['kind' => 'CUP', 'mode' => 'ABMELDEN', 'status' => 'AKTIV'] as $category => $code) $insert('planning_options', ['category' => $category, 'code' => $code, 'name' => 'Synthetic '.$code]);
    $step = 'native synchronization';
    $result = $service->run($tenant, $teamSeason);
    $assert($result['created'] === 1, 'real_sfv_source_creates_event');
    $assert($service->run($tenant, $teamSeason)['unchanged'] === 1, 'repeat_has_no_duplicate');
    $event = $db->table('clubunio.team_events')->where('tenant_id', $tenantId)->first();
    $db->table('clubunio.sfv_schedule')->where('id', $sourceId)->update(['starts_at' => now('Europe/Zurich')->addDays(3)->setTime(18,0)->toIso8601String(), 'revision' => 2]);
    $assert($service->run($tenant, $teamSeason)['updated'] === 1, 'source_shift_updates_existing_event');
    $assert($db->table('clubunio.team_events')->where('tenant_id', $tenantId)->value('id') === $event->id, 'stable_event_identity');
    $db->table('clubunio.team_events')->where('id', $event->id)->update(['title' => 'Synthetic manual override', 'revision' => 10]);
    $db->table('clubunio.sfv_schedule')->where('id', $sourceId)->update(['title' => 'Changed source', 'revision' => 3]);
    $assert($service->run($tenant, $teamSeason)['protected'] === 1, 'manual_override_preserved');
    $assert($db->table('clubunio.team_events')->where('id', $event->id)->value('title') === 'Synthetic manual override', 'manual_title_unchanged');
    $reject(fn () => $service->configure($actor, $tenant, $teamSeason, ['enabled' => false, 'revision' => 0, 'command_key' => (string) Illuminate\Support\Str::uuid()]), Illuminate\Validation\ValidationException::class);
    $service->configure($actor, $tenant, $teamSeason, ['enabled' => false, 'revision' => 1, 'command_key' => (string) Illuminate\Support\Str::uuid()]);
    $assert($service->run($tenant, $teamSeason)['disabled'] && $db->table('clubunio.team_events')->where('tenant_id', $tenantId)->count() === 1, 'disable_keeps_history');
    $db->table('clubunio.tenant_accounts')->where('account_id', $actorId)->update(['role' => 'member']);
    $reject(fn () => $service->configure($actor, $tenant, $teamSeason, ['enabled' => true, 'revision' => 2, 'command_key' => (string) Illuminate\Support\Str::uuid()]), Symfony\Component\HttpKernel\Exception\HttpException::class);
} catch (Throwable $error) {
    fwrite(STDERR, $step.': '.$error::class.' '.$error->getMessage().PHP_EOL); $failed = true;
} finally {
    while ($db->transactionLevel()) $db->rollBack();
}
$assert(! $db->table('clubunio.tenants')->where('slug', $tag)->exists(), 'fixtures_rolled_back');
if (isset($failed)) exit(1);
echo json_encode(['target' => 'dev', 'checks' => $checks, 'rollback' => true, 'provider_calls' => false]).PHP_EOL;
