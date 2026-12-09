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
if (config('clubunio-contribution-adjustments.enabled') === true) {
    fwrite(STDERR, "Refused: remote adjustment feature must remain disabled.\n");
    exit(2);
}
$checks = [];
$assert = function (bool $condition, string $name) use (&$checks): void {
    if (! $condition) throw new LogicException($name);
    $checks[] = $name;
};
$reject = function (callable $run, string $class) use ($assert): void {
    try { $run(); } catch (Throwable $error) { $assert($error instanceof $class, 'rejected_'.$class); return; }
    throw new LogicException('Expected rejection');
};
$tag = 'contribution-qa-'.bin2hex(random_bytes(8));
$step = 'fixtures';
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='20s'");
    $db->statement("SET LOCAL lock_timeout='3s'");
    $tenantId = $db->table('clubunio.tenants')->insertGetId(['name' => 'Synthetic contribution QA', 'slug' => $tag]);
    $insert = fn (string $table, array $data) => $db->table('clubunio.'.$table)->insertGetId($data + ['tenant_id' => $tenantId]);
    $actorId = $db->table('clubunio.accounts')->insertGetId(['username' => $tag.'@example.invalid', 'display_name' => 'Synthetic QA',
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenantId, 'account_id' => $actorId, 'role' => 'admin']);
    $status = $insert('member_statuses', ['code' => 'qa', 'name' => 'Synthetic', 'ends_membership' => false]);
    $member = $insert('members', ['first_name' => 'Synthetic', 'last_name' => 'Contribution', 'status_id' => $status]);
    $season = $insert('seasons', ['name' => 'Synthetic QA', 'starts_on' => '2026-01-01', 'ends_on' => '2027-12-31']);
    $teams = [];
    foreach ([250, 400] as $index => $amount) {
        $team = $insert('teams', ['name' => 'Synthetic '.($index + 1)]);
        $teams[] = $teamSeason = $insert('team_seasons', ['team_id' => $team, 'season_id' => $season, 'label' => 'Synthetic '.($index + 1)]);
        $insert('team_players', ['member_id' => $member, 'team_season_id' => $teamSeason]);
        $price = $insert('contribution_prices', ['name' => 'Synthetic tariff '.($index + 1), 'amount' => $amount]);
        $insert('contribution_team_rates', ['season_id' => $season, 'team_season_id' => $teamSeason, 'price_id' => $price]);
    }
    $insert('contribution_policies', ['season_id' => $season, 'basis' => 'team', 'multiple_teams' => 'highest_contribution']);
    $tenant = Tenant::findOrFail($tenantId); $actor = Account::findOrFail($actorId);
    $service = app(ContributionDecisionService::class);
    $step = 'preview';
    $choice = $service->preview($actor, $tenant, $member, $season);
    $assert(count($choice['teams']) === 2 && $choice['primary_team_id'] === null && $choice['allowed_choices'] === [], 'two_teams_require_selection');
    $choice = $service->preview($actor, $tenant, $member, $season, $teams[0]);
    $assert($choice['calculation']['net_cents'] === 25000 && $choice['allowed_choices'] === ['create'], 'explicit_team_tariff');
    $assert(! $db->table('clubunio.contribution_primary_teams')->where('tenant_id', $tenantId)->exists(), 'preview_does_not_save_team');
    $choice2 = $service->preview($actor, $tenant, $member, $season, $teams[1]);
    $assert($choice2['calculation']['net_cents'] === 40000 && $choice2['fingerprint'] !== $choice['fingerprint'], 'selection_changes_signed_context');
    $step = 'existing local draft';
    $workflow = $insert('invoice_workflow_statuses', ['code' => 'draft', 'name' => 'Synthetic draft']);
    $invoice = $insert('invoices', ['member_id' => $member, 'season_id' => $season, 'workflow_status_id' => $workflow]);
    $line = $insert('invoice_lines', ['invoice_id' => $invoice, 'description' => 'Synthetic contribution', 'gross_amount' => 200,
        'discount' => 0, 'net_amount' => 200, 'contribution' => true]);
    $choice = $service->preview($actor, $tenant, $member, $season, $teams[0]);
    $assert($choice['delta_cents'] === 5000 && in_array('keep', $choice['allowed_choices'], true), 'existing_comparison_and_keep');
    $before = (array) $db->table('clubunio.invoice_lines')->where('id', $line)->first();
    $service->apply($actor, $tenant, $member, $season, $teams[0], 'keep', $choice['fingerprint']);
    $assert($before === (array) $db->table('clubunio.invoice_lines')->where('id', $line)->first(), 'keep_preserves_invoice_line');
    $choice = $service->preview($actor, $tenant, $member, $season, $teams[0]);
    $db->table('clubunio.contribution_prices')->where('tenant_id', $tenantId)->increment('revision');
    $reject(fn () => $service->apply($actor, $tenant, $member, $season, $teams[0], 'keep', $choice['fingerprint']), Illuminate\Validation\ValidationException::class);
    foreach (['de', 'en'] as $locale) {
        app()->setLocale($locale);
        Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('clubunio'));
        Filament\Facades\Filament::auth()->setUser($actor);
        Filament\Facades\Filament::setTenant($tenant, isQuiet: true);
        view()->share('errors', new Illuminate\Support\ViewErrorBag);
        $html = (string) Livewire\Livewire::mount(App\ClubUnio\Pages\ContributionPreview::class, [
            'decision' => $service->preview($actor, $tenant, $member, $season, $teams[0]),
            'decisionContext' => ['member_id' => $member, 'season_id' => $season, 'tenant_id' => $tenantId, 'actor_id' => $actorId],
        ]);
        $assert(strlen($html) > 500, 'dialog_render_'.$locale);
    }
    $assert(! $db->table('clubunio.contribution_bexio_adjustments')->where('tenant_id', $tenantId)->exists(), 'no_remote_intents');
    $assert(config('clubunio-contribution-adjustments.enabled') !== true, 'remote_feature_disabled');
    $step = 'native journal constraints';
    $hash = hash('sha256', $tag);
    $dispatch = $insert('bexio_sandbox_dispatches', ['actor_id' => $actorId, 'invoice_id' => $invoice, 'kind' => 'invoice',
        'reference' => (string) Illuminate\Support\Str::uuid(), 'connection_hash' => $hash, 'snapshot_hash' => $hash, 'payload' => '{}']);
    $intent = ['actor_id' => $actorId, 'invoice_id' => $invoice, 'invoice_line_id' => $line, 'dispatch_id' => $dispatch,
        'remote_invoice_id' => '999999999', 'remote_position_id' => '999999998', 'connection_hash' => $hash,
        'binding_hash' => $hash, 'local_hash' => $hash, 'decision_fingerprint' => $hash, 'idempotency_hash' => $hash,
        'calculation' => '{}', 'mapping_payload' => '{}', 'after_position' => '{}', 'remote_before' => '{}'];
    $operation = $insert('contribution_bexio_adjustments', $intent);
    $assert($db->selectOne('SELECT jsonb_typeof(calculation) AS kind FROM clubunio.contribution_bexio_adjustments WHERE id=?', [$operation])->kind === 'object', 'native_jsonb');
    foreach ([['invoice_line_id' => -1], ['remote_invoice_id' => 'invalid'], ['state' => 'accepted']] as $change) {
        $reject(fn () => $db->transaction(fn () => $db->table('clubunio.contribution_bexio_adjustments')->where('id', $operation)->update($change)), Illuminate\Database\QueryException::class);
    }
    $reject(fn () => $db->transaction(fn () => $insert('contribution_bexio_adjustments', array_replace($intent,
        ['idempotency_hash' => hash('sha256', $tag.'duplicate')]))), Illuminate\Database\QueryException::class);
    $event = $insert('contribution_bexio_adjustment_events', ['actor_id' => $actorId, 'adjustment_id' => $operation, 'state' => 'pending']);
    $reject(fn () => $db->transaction(fn () => $db->table('clubunio.contribution_bexio_adjustment_events')->where('id', $event)->update(['reason' => 'forbidden'])), Illuminate\Database\QueryException::class);
    $assert(! $db->selectOne("SELECT has_table_privilege(current_user,'clubunio.contribution_bexio_adjustments','DELETE') AS allowed")->allowed, 'runtime_no_intent_delete');
    $assert(! $db->selectOne("SELECT has_schema_privilege(current_user,'clubunio','CREATE') AS allowed")->allowed, 'runtime_no_ddl');
    $db->table('clubunio.tenant_accounts')->where('account_id', $actorId)->delete();
    $reject(fn () => $service->preview($actor, $tenant, $member, $season), Symfony\Component\HttpKernel\Exception\HttpException::class);
} catch (Throwable $error) {
    fwrite(STDERR, $step.': '.$error::class.' '.$error->getMessage().PHP_EOL); $failed = true;
} finally {
    while ($db->transactionLevel()) $db->rollBack();
}
$assert(! $db->table('clubunio.tenants')->where('slug', $tag)->exists(), 'fixtures_rolled_back');
if (isset($failed)) exit(1);
echo json_encode(['target' => 'dev', 'checks' => $checks, 'rollback' => true, 'provider_calls' => false]).PHP_EOL;
