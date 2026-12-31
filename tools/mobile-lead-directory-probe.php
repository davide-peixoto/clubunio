<?php

// Existing tenant, read-only transaction. Print only aggregate counts.
use App\ClubUnio\Mobile\{MobileAccess, MobileMemberData, MobileMemberDirectoryData, MobileTeamsData};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{MemberAccessService, MemberTeamAccessService, ModulePermissionService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = DB::connection('clubunio');
$db->beginTransaction();
$db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
function checkDirectory(bool $ok, string $reason): void
{
    if (!$ok) throw new RuntimeException($reason);
}
try {
    $tenant = Tenant::where('slug', $argv[1] ?? 'sv-sissach')->firstOrFail();
    request()->attributes->set('mobile.season_scope', true);
    $access = app(MemberAccessService::class);
    $checks = [];
    foreach (['technical_lead', 'trainer'] as $role) {
        $accounts = $db->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)
            ->where('role', $role)->select('account_id');
        foreach (Account::whereIn('id', $accounts)->where('active', true)->orderBy('id')->get() as $actor) {
            if (!app(MobileAccess::class)->canEnter($actor, $tenant)
                || $access->membership($actor, $tenant)?->role !== $role
                || app(ModulePermissionService::class)->allows($actor, $tenant, 'members', 'view')) continue;
            $personal = $access->represented($actor, $tenant, false, 'view')->pluck('id');
            $expected = $personal;
            $teams = app(MobileTeamsData::class)->teams($actor, $tenant)
                ->whereIn('ts.id', $access->responsibleTeams($actor, $tenant))->get();
            if ($teams->isEmpty()) continue;
            if ($role === 'technical_lead') {
                foreach ($teams as $team) {
                    $expected = $expected->merge(app(MemberTeamAccessService::class)
                        ->roster($tenant, $team->id)->pluck('id'));
                }
            }
            $expected = $expected->unique()->sort()->values();
            $page = fn (int $start, string $q = '') => app(MobileMemberDirectoryData::class)->index(
                Request::create('/', 'GET', ['q'=>$q, 'start'=>$start, 'recperpage'=>50]), $actor, $tenant);
            $rows = collect();
            for ($offset = 0; $offset < max(1, $expected->count()); $offset += 50) {
                $result = $page($offset);
                checkDirectory($result['totalRecordCount'] === $expected->count(), 'directory count');
                $rows = $rows->merge($result['Members']);
            }
            checkDirectory($rows->pluck('MitgliederID')->sort()->values()->all() === $expected->all(), 'membership or duplicates');
            $added = $rows->whereNotIn('MitgliederID', $personal);
            foreach ($added as $row) {
                checkDirectory(count($row) === 4 && $row['CanOpenDossier'], 'excess fields');
            }
            if ($role === 'technical_lead') {
                $types = [];
                foreach ($added as $row) {
                    $id = $row['MitgliederID'];
                    $kind = app(MobileAccess::class)->leadPlayer($actor, $tenant, $id) ? 'player' : 'staff';
                    if (isset($types[$kind])) continue;
                    $detail = app(MobileMemberData::class)->details($actor, $tenant, $id);
                    checkDirectory(!$detail['CanEdit'] && $detail['CanReadInvoices'] === ($kind === 'player'), 'dossier permissions');
                    foreach ([$row['Vorname'].' '.$row['Nachname'], $row['Nachname'].' '.$row['Vorname']] as $search) {
                        checkDirectory(in_array($id, array_column($page(0, $search)['Members'], 'MitgliederID'), true), 'name search');
                    }
                    $types[$kind] = true;
                    if (count($types) === 2) break;
                }
                checkDirectory(count($types) === 2, 'player and staff required');
                checkDirectory($page(0, '%_')['totalRecordCount'] === 0, 'literal wildcard');
            }
            $checks[$role][] = ['teams'=>$teams->count(), 'additional'=>$added->count(), 'total'=>$rows->count()];
            if ($role === 'trainer') break;
        }
    }
    checkDirectory(isset($checks['technical_lead'], $checks['trainer']), 'missing role sample');
    echo json_encode(['status'=>'ok', 'checks'=>$checks]);
} finally {
    $db->rollBack();
}
