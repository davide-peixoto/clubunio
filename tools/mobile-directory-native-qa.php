<?php
// Native contract checks. Copy-only writes are always rolled back; live mode is read-only.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Mail::fake();
$write = ($argv[2] ?? 'readonly') === 'rollback';
$db = Illuminate\Support\Facades\DB::connection('clubunio');
$db->beginTransaction();
if (!$write) $db->statement('SET TRANSACTION READ ONLY');
$checks = 0;
$check = function (bool $ok) use (&$checks) { $checks++; if (!$ok) throw new RuntimeException('Mobile directory check failed: '.$checks); };
try {
    $expectedDatabase = $argv[3] ?? '';
    $check($db->selectOne('select current_database() as name')->name === $expectedDatabase);
    $check(!$write || preg_match('/^clubunio_mobile_directory_[a-f0-9]{12}$/D', $expectedDatabase) === 1);
    $link = $db->table('clubora.tenant_accounts as ta')->join('clubora.accounts as a', 'a.id', '=', 'ta.account_id')
        ->whereIn('ta.role', ['admin', 'office'])->where('ta.portal_enabled', true)
        ->where('a.active', true)->where('a.api_only', false)->orderBy('ta.tenant_id')->first(['ta.tenant_id', 'ta.account_id']);
    $check($link !== null);
    $actor = App\ClubUnio\Models\Account::findOrFail($link->account_id);
    $tenant = App\ClubUnio\Models\Tenant::findOrFail($link->tenant_id);
    $order = app(App\ClubUnio\Services\TeamOrderSettings::class);
    $snapshot = $order->snapshot($tenant);
    $check($order->canManage($actor, $tenant));
    $check(strlen($snapshot['version']) === 64);
    $check(count($snapshot['teams']) === $db->table('clubora.teams')->where('tenant_id', $tenant->id)->where('active', true)->count());
    foreach (['de' => 'Teamreihenfolge in der App', 'en' => 'Team order in the app'] as $locale => $label) {
        app()->setLocale($locale);
        $check(App\ClubUnio\Resources\TeamOrderAction::make()->getLabel() === $label);
    }
    $staff = [['TeamStaffID' => 1, 'IsTrainer' => true, 'StaffDisplayPriority' => 1],
        ['TeamStaffID' => 2, 'IsTrainer' => true, 'StaffDisplayPriority' => 0]];
    usort($staff, [App\ClubUnio\Services\TeamPresentationOrder::class, 'compareStaff']);
    $check(array_column($staff, 'TeamStaffID') === [2, 1] && $staff[1]['IsTrainer']);
    $summary = app(App\ClubUnio\Mobile\MobileTeamsData::class)->summaries(
        Illuminate\Http\Request::create('/native-check', 'GET', ['recperpage' => 2]), $actor, $tenant);
    $check(is_int($summary['totalRecordCount']));
    foreach ($summary['Teams'] as $team) {
        $check(is_bool($team['IsOwnTeam']) && is_int($team['DisplayOrder']));
    }
    $directory = app(App\ClubUnio\Mobile\MobileMemberDirectoryData::class)->index(
        Illuminate\Http\Request::create('/native-check', 'GET', ['recperpage' => 2]), $actor, $tenant);
    $check(app(App\ClubUnio\Mobile\MobileMemberData::class)->canEditClassification($actor, $tenant));
    foreach ($directory['Members'] as $member) {
        $check(array_key_exists('StatusText', $member) && array_key_exists('MitgliederartText', $member));
    }
    $nonAdmin = $db->table('clubora.tenant_accounts as ta')->join('clubora.accounts as a', 'a.id', '=', 'ta.account_id')
        ->where('ta.tenant_id', $tenant->id)->whereNotIn('ta.role', ['admin', 'office'])
        ->where('a.active', true)->where('a.api_only', false)->first(['ta.account_id']);
    if ($nonAdmin) {
        $other = App\ClubUnio\Models\Account::findOrFail($nonAdmin->account_id);
        $check(!$order->canManage($other, $tenant));
        $check(!app(App\ClubUnio\Mobile\MobileMemberData::class)->canEditClassification($other, $tenant));
    }
    if ($write && $snapshot['teams']) {
        $ids = array_reverse(array_column($snapshot['teams'], 'id'));
        $order->save($actor, $tenant, ['version' => $snapshot['version'], 'automatic' => false, 'ids' => $ids]);
        $updated = $order->snapshot($tenant);
        $check(array_column($updated['teams'], 'id') === $ids);
        $count = $db->table('clubora.setting_changes')->count();
        $order->save($actor, $tenant, ['version' => $updated['version'], 'automatic' => false, 'ids' => $ids]);
        $check($db->table('clubora.setting_changes')->count() === $count);
        $setting = $db->table('clubora.tenant_settings')->where('tenant_id', $tenant->id)->where('key', App\ClubUnio\Services\TeamOrderSettings::KEY)->first();
        try { app(App\ClubUnio\Services\SettingsService::class)->update($actor, $tenant, $setting->id, '[99999999]'); $check(false); }
        catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { $check($e->getStatusCode() === 403); }
        $order->save($actor, $tenant, ['version' => $updated['version'], 'automatic' => true, 'ids' => []]);
        $check($order->snapshot($tenant)['automatic']);
    }
} finally { $db->rollBack(); }
echo json_encode(['checks' => $checks, 'failed' => 0, 'rollback' => $db->transactionLevel() === 0,
    'read_only' => !$write, 'provider_calls' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
