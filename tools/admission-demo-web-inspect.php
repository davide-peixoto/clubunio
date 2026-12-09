<?php
// Read-only acceptance receipt for the fixed, synthetic DEV browser cases.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--inspect') exit(2);
$root = '/var/www/svs-laravel/current';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Registration, Tenant};
use App\ClubUnio\Services\RegistrationDataService;
use Illuminate\Support\Facades\DB;

try {
    $db = DB::connection('clubunio');
    abort_unless($db->getDatabaseName() === 'clubunio_dev' && (new Tenant)->getTable() === 'clubunio.tenants', 403);
    Tenant::whereKey(19490)->where('slug', 'fc-horizon-demo')->firstOrFail();
    $rows = Registration::where('tenant_id', 19490)->where('last_name', 'Admission-Web-QA-20261203')
        ->whereIn('id', [887, 888, 891])->with('process')->get()->keyBy('id');
    abort_unless($rows->count() === 3, 409);
    $adult = $rows[887]; $p = $adult->process;
    $minor = $rows[891]; $mp = $minor->process;
    $terms = $db->table('clubunio.admission_contribution_terms')->where('tenant_id', 19490)->where('process_id', $p->id)->first();
    $members = $db->table('clubunio.members')->where('tenant_id', 19490)->where('first_name', 'DEMO Attended')->where('last_name', 'Admission-Web-QA-20261203')->count();
    $assignments = $db->table('clubunio.team_players')->where('tenant_id', 19490)->where('member_id', $p->member_id)->where('team_season_id', $adult->team_season_id)->count();
    $invoices = $db->table('clubunio.invoices')->where('tenant_id', 19490)->where('member_id', $p->member_id)->count();
    $legal = collect(app(RegistrationDataService::class)->values($minor)['representatives'] ?? [])
        ->where('is_legal', true)->pluck('client_key')->contains($mp->consent_representative_key);
    $checks = [
        'adult_accepted' => $p->stage === 'accepted' && $adult->accepted_at !== null && (int) $adult->member_id === (int) $p->member_id,
        'one_demo_member' => $members === 1,
        'one_team_assignment' => $assignments === 1,
        'adult_consent' => $p->applicant_consent === 'confirmed' && $p->consent_source === 'applicant',
        'entry_preserved' => $p->agreed_entry_on?->toDateString() === '2026-12-01',
        'synthetic_licence' => $p->license_state === 'confirmed' && $p->license_reference === 'DEMO-LICENSE-20261203-887',
        'explicit_half_contribution' => $terms?->mode === 'percentage' && (int) $terms?->percentage === 50 && (int) $terms?->approved_by === 24511,
        'no_automatic_invoice' => $invoices === 0,
        'minor_consent_from_legal_representative' => $mp->applicant_consent === 'confirmed' && $mp->consent_source === 'representative' && $legal,
        'minor_not_prematurely_accepted' => $mp->stage === 'trial' && $minor->member_id === null && $minor->accepted_at === null,
        'waiting_list_without_member' => in_array($rows[888]->process->stage, ['pool', 'sport_review'], true) && $rows[888]->member_id === null,
    ];
    echo json_encode(['tenant_id' => 19490, 'checks' => $checks, 'passed' => ! in_array(false, $checks, true), 'writes' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(in_array(false, $checks, true) ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['failed' => true, 'type' => $error::class, 'line' => $error->getLine(), 'code' => $error->getCode()]).PHP_EOL);
    exit(1);
}
