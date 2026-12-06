<?php
// Read-only native contract checks; no provider calls or dossier changes.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection('clubunio');
$db->beginTransaction();
$db->statement('SET TRANSACTION READ ONLY');
$checks = 0;
$check = function ($value) use (&$checks) { $checks++; if (! $value) throw new RuntimeException('Registration completion contract failed at check '.$checks); };
try {
    $link = $db->table('clubora.tenant_accounts as ta')->join('clubora.accounts as a', 'a.id', '=', 'ta.account_id')
        ->whereIn('ta.role', ['admin', 'office'])->where('ta.portal_enabled', true)->where('a.active', true)->where('a.api_only', false)
        ->orderBy('ta.tenant_id')->first(['ta.tenant_id', 'ta.account_id']);
    $check($link !== null);
    $actor = App\ClubUnio\Models\Account::findOrFail($link->account_id);
    $tenant = App\ClubUnio\Models\Tenant::findOrFail($link->tenant_id);
    $service = app(App\ClubUnio\Mobile\MobileRegistrationData::class);
    $base = app(App\ClubUnio\Services\RegistrationReviewService::class)->visible($actor, $tenant);
    $closed = $db->table('clubora.registration_statuses')->where('tenant_id', $tenant->id)->whereIn('workflow_key', ['accepted', 'rejected'])->pluck('id')->all();
    $closedCount = (clone $base)->whereIn('status_id', $closed)->count();
    $all = $service->index(Illuminate\Http\Request::create('/native-check', 'GET', ['include_completed' => 1, 'recperpage' => 2]), $actor, $tenant);
    $open = $service->index(Illuminate\Http\Request::create('/native-check', 'GET', ['recperpage' => 2]), $actor, $tenant);
    $check($all['totalRecordCount'] === (clone $base)->count());
    $check($open['totalRecordCount'] === $all['totalRecordCount'] - $closedCount);
    $check(count($open['Registrations']) <= 2);
    $check(!array_intersect($closed, array_keys((array) $open['statusCounts'])));
    $check(!array_filter($open['Registrations'], fn ($r) => in_array($r['WorkflowKey'], ['accepted', 'rejected'], true)));
    foreach ($closed as $id) {
        $page = $service->index(Illuminate\Http\Request::create('/native-check', 'GET', ['status' => $id]), $actor, $tenant);
        $check($page['totalRecordCount'] === 0);
        $page = $service->index(Illuminate\Http\Request::create('/native-check', 'GET', ['include_completed' => 1, 'status' => $id, 'q' => 'nonexistent-completion-qa-f54d81']), $actor, $tenant);
        $check($page['totalRecordCount'] === 0);
    }
} finally { $db->rollBack(); }
echo json_encode(['checks' => $checks, 'failed' => 0, 'read_only' => true, 'provider_calls' => 0, 'rollback' => $db->transactionLevel() === 0], JSON_THROW_ON_ERROR).PHP_EOL;
