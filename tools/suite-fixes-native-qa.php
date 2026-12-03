<?php
// Synthetic edit/display regression; every database write is rolled back.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev', 'stage', 'prod'], true)) exit(2);
$root = realpath($argv[1] ?? '');if (! $root || ! is_file($root.'/bootstrap/app.php')) exit(2);
require $root.'/vendor/autoload.php';$app = require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account, Member, Tenant};
use App\ClubUnio\Resources\{MemberResource, MemberResource\Pages\ViewMember};
use App\ClubUnio\Services\MemberService;
use Filament\Facades\Filament;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};
$target = $argv[2];$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_'.$target
    || $db->selectOne('SELECT current_user AS role')->role !== 'clubunio_'.$target.'_app') exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();config(['cache.default' => 'array']);
$checks = [];$failed = false;$ok = function ($yes, $name) use (&$checks) { if (! $yes) throw new LogicException($name);$checks[] = $name; };
$db->beginTransaction();
try {
    $tenant = Tenant::create(['slug' => 'suite-fix-'.bin2hex(random_bytes(6)), 'name' => 'Synthetic suite check']);
    $actor = new Account;$actor->forceFill(['username' => bin2hex(random_bytes(8)).'@example.invalid', 'display_name' => 'Synthetic admin',
        'password' => bcrypt(bin2hex(random_bytes(20))), 'active' => true, 'api_only' => false])->save();
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenant->id, 'account_id' => $actor->id, 'role' => 'admin', 'portal_enabled' => true]);
    config(['clubunio-mobile.module_releases_enabled' => false, 'clubunio-chat-groups.enabled' => false, 'clubunio-mobile-push.enabled' => false]);
    $request = \Illuminate\Http\Request::create('/api/mobile/v1/clubs/'.$tenant->id.'/chats', 'GET');$app->instance('request', $request);
    $insert = fn ($table, $values) => $db->table('clubunio.'.$table)->insertGetId($values + ['tenant_id' => $tenant->id]);
    $season = $insert('seasons', ['name' => 'Synthetic current']);
    $insert('tenant_settings', ['area' => 'general', 'key' => 'SaisonID', 'label' => 'Synthetic', 'value_type' => 'integer',
        'encrypted_value' => \Illuminate\Support\Facades\Crypt::encryptString((string) $season)]);
    $makeTeam = function () use ($insert, $season) {
        $id = $insert('teams', ['name' => 'Synthetic team']);
        $insert('team_seasons', ['team_id' => $id, 'season_id' => $season, 'label' => 'Synthetic team']);
    };
    $makeTeam();$service = app(\App\ClubUnio\Mobile\ChatService::class);$service->conversations($actor, $tenant);
    $db->enableQueryLog();$db->flushQueryLog();$one = $service->conversations($actor, $tenant);$oneQueries = count($db->getQueryLog());$db->disableQueryLog();
    $ok(count($one) === 3, 'one_team_three_chats');
    $ok(!$request->attributes->has(\App\ClubUnio\Mobile\ChatAccess::class), 'scope_removed_after_read');
    for ($i = 1; $i < 20; $i++) $makeTeam();
    $service->conversations($actor, $tenant);
    $db->enableQueryLog();$db->flushQueryLog();$many = $service->conversations($actor, $tenant);$queries = $db->getQueryLog();$db->disableQueryLog();
    $ok(count($many) === 41, 'twenty_teams_forty_one_chats');
    $ok(count($queries) === $oneQueries, 'query_count_constant');
    $ok(!collect($queries)->contains(fn ($q) => preg_match('/^\s*(insert|update|delete)\b/i', $q['query'])), 'existing_memberships_not_rewritten');
    $db->table('clubunio.accounts')->where('id', $actor->id)->update(['active' => false]);
    try { $service->conversations($actor, $tenant);throw new LogicException('revoked_access_granted'); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) { $ok($e->getStatusCode() === 403, 'next_call_rechecks_revocation'); }
    foreach (['de', 'en'] as $locale) {
        foreach (['clubhouse_requests.permission', 'platform_provisioning.host_example', 'work_hub.search_shortcut', 'Social Media', 'ClubUnio'] as $key) {
            $ok(app('translator')->hasForLocale($key, $locale), 'translation_'.$locale.'_'.$key);
        }
    }
    $ok(Http::recorded()->isEmpty(), 'zero_provider_http');
} catch (Throwable $e) {
    $failed = true;fwrite(STDERR, json_encode(['type' => $e::class, 'line' => $e->getLine(), 'check' => $e instanceof LogicException ? $e->getMessage() : null]).PHP_EOL);
} finally { while ($db->transactionLevel()) $db->rollBack(); }
echo json_encode(['target' => $target, 'checks' => count($checks), 'failed' => $failed, 'rollback' => true, 'outbound' => 0]).PHP_EOL;exit($failed ? 1 : 0);
