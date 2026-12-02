<?php
/** Read-only isolation/readiness check; never prints passwords, tokens or subjects. */
if (PHP_SAPI !== 'cli') exit(1);
$root = $argv[1] ?? '';
if (realpath($root) !== '/home/runcloud/webapps/ClubUnioStage') throw new RuntimeException('Stage root required');
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.clubunio.database') !== 'clubunio_stage') throw new RuntimeException('Stage database required');
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\TenantDocumentStorage;
use Illuminate\Support\Facades\DB;
$db = DB::connection('clubunio');
$manifest = json_decode(file_get_contents('/root/clubunio-review/stage/credentials.json'), true, 512, JSON_THROW_ON_ERROR);
$tenant = Tenant::where('slug', 'clubunio-store-review')->where('name', 'ClubUnio DEMO · Store Review')->firstOrFail();
if ((int) $tenant->id !== $manifest['tenant_id'] || count($manifest['accounts']) !== 2) throw new RuntimeException('Fixture identity mismatch');
$pending = $manifest['login_state'] === 'pending_keycloak';
foreach ($manifest['accounts'] as $item) {
    $account = Account::whereKey($item['account_id'])->where('username', $item['username'])->firstOrFail();
    if ($db->table('clubora.platform_admins')->where('account_id', $account->id)->exists()) throw new RuntimeException('Reviewer must not hold platform administration');
    $memberships = $db->table('clubora.tenant_accounts')->where('account_id', $account->id)->get();
    if ($memberships->count() !== 1 || (int) $memberships[0]->tenant_id !== (int) $tenant->id
        || $memberships[0]->role !== 'trainer' || ! $memberships[0]->portal_enabled
        || $account->api_only || ($pending && $account->active)) throw new RuntimeException('Reviewer isolation or activation mismatch');
    if (! $db->table('clubora.account_member_links')->where('tenant_id', $tenant->id)->where('account_id', $account->id)
        ->where('member_id', $item['member_id'])->where('kind', 'self')->where('state', 'approved')->exists()) throw new RuntimeException('Reviewer self link missing');
}
$counts = [];
foreach (['members'=>6, 'teams'=>1, 'team_staff'=>2, 'team_players'=>4, 'team_events'=>4] as $table=>$expected) {
    $counts[$table] = $db->table('clubora.'.$table)->where('tenant_id', $tenant->id)->count();
    if ($counts[$table] !== $expected) throw new RuntimeException('Fixture count mismatch: '.$table);
}
$storage = app(TenantDocumentStorage::class);
$profile = $storage->active($tenant);
if (! $profile || $profile->provider !== 'managed' || ! $storage->canUpload($tenant)) throw new RuntimeException('Private managed destination missing');
echo json_encode(['passed'=>true, 'read_only'=>true, 'tenant_id'=>(int)$tenant->id, 'synthetic_counts'=>$counts,
    'isolated_reviewer_accounts'=>2, 'login_state'=>$manifest['login_state'], 'private_managed_storage'=>true,
    'device_login_tested'=>false, 'stores_changed'=>false], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
