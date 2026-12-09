<?php

use App\ClubUnio\Api\ApiContext;
use App\ClubUnio\Api\ApiDocumentation;
use App\ClubUnio\Api\Modules\ApiModuleDefinitions;
use App\ClubUnio\Api\Modules\ApiModuleRegistry;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\ApiIntegration;
use App\ClubUnio\Models\ClubFunction;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\DossierMaintenanceService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

$environment = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || ! in_array($environment, ['dev', 'stage', 'prod'], true)) {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_'.$environment) {
    throw new LogicException('Unexpected native QA target');
}
Http::preventStrayRequests();
Http::fake(fn () => throw new RuntimeException('Outbound forbidden'));
Mail::fake();
Notification::fake();
Queue::fake();
$checks = 0;
$check = function (bool $value) use (&$checks): void {
    if (! $value) {
        throw new RuntimeException('Native board QA assertion failed: '.($checks + 1));
    }
    $checks++;
};
$db->beginTransaction();
try {
    $tenant = Tenant::create(['slug' => 'board-qa-'.bin2hex(random_bytes(8)), 'name' => 'Isolated board QA']);
    $actor = new Account;
    $actor->forceFill(['username' => 'board-qa-'.bin2hex(random_bytes(8)), 'display_name' => 'Isolated QA', 'active' => true, 'password' => bcrypt('isolated-fixture')])->save();
    $db->table('clubora.tenant_accounts')->insert(['tenant_id' => $tenant->id, 'account_id' => $actor->id, 'role' => 'admin']);
    $service = app(DossierMaintenanceService::class);
    $model = ClubFunction::class;
    $row = $service->save($actor, $tenant, $model, null, null, ['name' => 'Isolated function', 'active' => true, 'is_board' => true]);
    $check($row->fresh()->is_board === true);
    $row = $service->save($actor, $tenant, $model, null, $row->id, ['name' => $row->name, 'active' => true, 'is_board' => false, 'revision' => $row->revision]);
    $check($row->fresh()->is_board === false);
    $check((int) $row->revision === 2);
    $audit = $db->table('clubora.object_changes')->where('tenant_id', $tenant->id)->where('object_id', $row->id)->orderByDesc('id')->first();
    $check(json_decode($audit->after_value, true, 512, JSON_THROW_ON_ERROR)['is_board'] === false);
    try {
        $service->save($actor, $tenant, $model, null, $row->id, ['name' => $row->name, 'active' => true, 'is_board' => true, 'revision' => 1]);
        throw new RuntimeException('Stale revision accepted');
    } catch (ValidationException) {
        $check($row->fresh()->is_board === false);
    }
    $foreign = clone $tenant;
    $foreign->id = -1;
    try {
        $service->save($actor, $foreign, $model, null, $row->id, ['name' => $row->name, 'active' => true, 'is_board' => true, 'revision' => 2]);
        throw new RuntimeException('Foreign tenant accepted');
    } catch (HttpException $error) {
        $check($error->getStatusCode() === 403);
    }
    $row = $service->save($actor, $tenant, $model, null, $row->id, ['name' => $row->name, 'active' => true, 'revision' => 2]);
    $check($row->fresh()->is_board === false);
    $legacy = $service->save($actor, $tenant, $model, null, null, ['name' => 'Old API payload', 'active' => true]);
    $check($legacy->fresh()->is_board === false);
    try {
        $service->save($actor, $tenant, $model, null, $row->id, ['name' => $row->name, 'active' => true, 'is_board' => 'J', 'revision' => $row->revision]);
        throw new RuntimeException('Invalid boolean accepted');
    } catch (ValidationException) {
        $check(true);
    }
    $definition = ApiModuleDefinitions::all()['club_functions'];
    $check(in_array('is_board', $definition['read_fields'], true) && in_array('is_board', $definition['filter_fields'], true));
    $fieldType = new ReflectionMethod(ApiDocumentation::class, 'fieldType');
    $check($fieldType->invoke(app(ApiDocumentation::class), 'is_board', 'club_functions', true)['type'] === 'boolean');
    $check(ClubFunction::where('tenant_id', $tenant->id)->where('is_board', false)->count() === 2);
    $row = $service->save($actor, $tenant, $model, null, $row->id, ['name' => $row->name, 'active' => true, 'is_board' => true, 'revision' => $row->revision]);
    $apiActor = new Account;
    $apiActor->forceFill(['username' => 'board-api-'.bin2hex(random_bytes(8)), 'display_name' => 'Isolated API QA',
        'active' => true, 'api_only' => true, 'password' => bcrypt('isolated-fixture')])->save();
    $profile = $db->table('clubora.access_profiles')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Isolated board API',
        'active' => true, 'permissions' => json_encode(['catalogs.view', 'catalogs.update'])]);
    $db->table('clubora.tenant_accounts')->insert(['tenant_id' => $tenant->id, 'account_id' => $apiActor->id, 'role' => 'profile', 'access_profile_id' => $profile]);
    $integration = new ApiIntegration;
    $integration->forceFill(['tenant_id' => $tenant->id, 'account_id' => $apiActor->id, 'access_profile_id' => $profile,
        'name' => 'Isolated board QA', 'scopes' => ['catalogs:read', 'catalogs:update'], 'active' => true, 'created_by' => $apiActor->id])->save();
    $token = $integration->createToken('isolated-board-qa', ['catalogs:read', 'catalogs:update'], now()->addHour())->accessToken;
    $context = new ApiContext($apiActor, $tenant, $integration, $token);
    $registry = app(ApiModuleRegistry::class);
    $board = $registry->list($context, 'club_functions', ['filters' => ['is_board' => true]]);
    $check(count($board['data']) === 1 && $board['data'][0]['is_board'] === true);
    $other = $registry->list($context, 'club_functions', ['filters' => ['is_board' => false]]);
    $check(count($other['data']) === 1 && $other['data'][0]['is_board'] === false);
    $db->table('clubora.access_profiles')->where('id', $profile)->update(['permissions' => '[]']);
    try {
        $registry->list($context, 'club_functions', ['filters' => ['is_board' => true]]);
        throw new RuntimeException('Revoked API permission accepted');
    } catch (HttpException $error) {
        $check($error->getStatusCode() === 403);
    }
    $app->setLocale('de');
    $check(__('Vorstand') === 'Vorstand');
    $app->setLocale('en');
    $check(__('Vorstand') === 'Board');
} finally {
    $db->rollBack();
}
echo 'PASS board checks='.$checks.'; synthetic fixture rolled back; no external sends'.PHP_EOL;
