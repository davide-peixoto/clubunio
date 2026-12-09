<?php

// Explicit Stage/PROD promotion QA; synthetic data and outbox intents always roll back.
$target=$argv[1]??'';
if(PHP_SAPI!=='cli'||!in_array($target,['stage','prod'],true)||!in_array($argv[2]??'',['controllers','smoke'],true)||($argv[3]??'')!=='--reviewed-promotion-20261202'||count($argv)!==4)exit(2);
$root=realpath('/home/runcloud/webapps/ClubUnio'.ucfirst($target));
if(!$root||getcwd()!==$root||$root!=='/home/runcloud/webapps/ClubUnio'.ucfirst($target))exit(2);
$loader=require $root.'/vendor/autoload.php';$candidate=null;
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ($candidate !== null) app('translation.loader')->addPath($candidate.'/lang');

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{ActiveTrainingPlan, MemberAccessService, PitchPlanningNotificationService, PitchPlanningProjection, PitchPlanningService, TeamPlanningService};
use Carbon\Carbon;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Notification, Queue};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (config('app.url') !== ($target==='stage'?'https://stage.clubunio.com':'https://app.clubunio.com') || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->transactionLevel() !== 0) exit(2);
$who = $db->selectOne('SELECT current_database() AS db,current_user AS role');
if ($who->db !== 'clubunio_'.$target || $who->role !== 'clubunio_'.$target.'_app') exit(2);
if (($argv[2] ?? '') === 'schema') {
    $columns = [];
    foreach (['facility_statuses', 'field_availabilities', 'training_slots', 'mobile_sessions', 'tenant_accounts'] as $table) {
        $columns[$table] = $db->getSchemaBuilder()->getColumnListing('clubunio.'.$table);
    }
    echo json_encode(['target' => $target, 'columns' => $columns], JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
Http::preventStrayRequests();
$mail = Mail::fake(); $notifications = Notification::fake(); $queue = Queue::fake();
config(['cache.default' => 'array', 'clubunio-mobile-push.enabled' => true, 'clubunio-mobile-push.delivery_enabled' => false]);
request()->setMethod('POST');
request()->attributes->set('mobile.season_scope', true);
$sqlCount = 0; $sqlMs = 0.0; $queryShapes = []; $profiles = [];
$benchmark = in_array($argv[2] ?? '', ['benchmark', 'benchmark-linked'], true);
$db->listen(function ($event) use (&$sqlCount, &$sqlMs, &$queryShapes, $benchmark): void {
    $sqlCount++; $sqlMs += $event->time;
    if ($benchmark) {
        // Query shape only: never retain bindings, member data, credentials or provider payloads.
        $shape = preg_replace(["/'(?:[^']|'')*'/", '/\b[0-9]+\b/'], ['?', '?'], $event->sql);
        $key = hash('sha256', $shape);
        $queryShapes[$key] ??= ['shape' => $shape, 'count' => 0, 'ms' => 0.0];
        $queryShapes[$key]['count']++; $queryShapes[$key]['ms'] += $event->time;
    }
});
$checks = []; $failed = false; $step = 'fixtures'; $accountIds = [];
$tag = 'training-cancel-qa-'.bin2hex(random_bytes(8));
$assert = function (bool $condition, string $name) use (&$checks): void {
    if (! $condition) throw new LogicException($name);
    $checks[] = $name;
};
if ($candidate !== null) {
    foreach (['TeamPlanningService', 'MemberAccessService', 'KeycloakSportRole', 'PitchPlanningNotificationService'] as $class) {
        $path = 'app/ClubUnio/Services/'.$class.'.php';
        if (isset($manifest[$path])) $assert((new ReflectionClass('App\\ClubUnio\\Services\\'.$class))->getFileName() === $candidate.'/'.$path,
            'candidate_loaded_'.$class);
    }
}
$fixturesOnly = ($argv[2] ?? '') === 'fixtures';
$smoke = ($argv[2] ?? '') === 'smoke';
$controllersOnly = ($argv[2] ?? '') === 'controllers';
$case = function (string $name, callable $run) use ($db, &$step, $assert, $fixturesOnly, $smoke, $benchmark, $controllersOnly): void {
    if ($fixturesOnly) return;
    if ($controllersOnly !== ($name === 'web_mobile_controller_contract')) return;
    if ($benchmark && $name !== 'cancel_free_and_replay') return;
    if ($smoke && ! in_array($name, ['cancel_free_and_replay', 'occupied_A'], true)) return;
    fwrite(STDERR, 'qa_case:'.$name.PHP_EOL);
    $step = $name; $level = $db->transactionLevel(); $db->beginTransaction();
    try { $run(); $assert($db->transactionLevel() === $level + 1, $name.'_transaction_balanced'); }
    finally { while ($db->transactionLevel() > $level) $db->rollBack(); }
    fwrite(STDERR, 'qa_done:'.$name.PHP_EOL);
};
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='20s'");
    $db->statement("SET LOCAL lock_timeout='3s'");
    $tenantId = $db->table('clubunio.tenants')->insertGetId(['name' => 'Synthetic training cancellation QA', 'slug' => $tag]);
    $insert = fn (string $table, array $data) => $db->table('clubunio.'.$table)->insertGetId($data + ['tenant_id' => $tenantId]);
    $profile = $insert('access_profiles', ['name' => 'Synthetic read only', 'permissions' => json_encode(['planning.view']),
        'created_at' => now()->toIso8601String(), 'updated_at' => now()->toIso8601String()]);
    foreach (['trainer', 'admin', 'profile'] as $role) {
        $id = $db->table('clubunio.accounts')->insertGetId(['username' => $tag.'-'.$role.'@example.invalid',
            'display_name' => 'Synthetic '.$role, 'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT),
            'active' => true, 'api_only' => false]);
        $accountIds[$role] = $id;
        $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenantId, 'account_id' => $id, 'role' => $role,
            'portal_enabled' => $role !== 'profile', 'access_profile_id' => $role === 'profile' ? $profile : null]);
    }
    $status = $insert('member_statuses', ['code' => 'qa', 'name' => 'Synthetic current', 'ends_membership' => false]);
    $member = $insert('members', ['first_name' => 'Synthetic', 'last_name' => 'Trainer', 'status_id' => $status]);
    $insert('account_member_links', ['account_id' => $accountIds['trainer'], 'member_id' => $member,
        'kind' => 'self', 'state' => 'approved', 'source' => 'native_qa']);
    $day = Time::now('Europe/Zurich')->addDays(3)->startOfDay();
    $season = $insert('seasons', ['name' => 'Synthetic season', 'starts_on' => $day->subMonth()->toDateString(), 'ends_on' => $day->addYear()->toDateString()]);
    $team = $insert('teams', ['name' => 'Synthetic team']);
    $teamSeason = $insert('team_seasons', ['team_id' => $team, 'season_id' => $season, 'label' => 'Synthetic current team']);
    $function = $insert('staff_functions', ['code' => 'TRAINER', 'name' => 'Trainer']);
    $insert('team_staff', ['member_id' => $member, 'team_season_id' => $teamSeason, 'staff_function_id' => $function]);
    $period = $insert('training_options', ['category' => 'period', 'code' => 'QA', 'name' => 'Synthetic current period']);
    $otherPeriod = $insert('training_options', ['category' => 'period', 'code' => 'QA2', 'name' => 'Synthetic other period']);
    $weekday = $insert('training_options', ['category' => 'weekday', 'code' => (string) ($day->dayOfWeek + 1), 'name' => 'Synthetic weekday']);
    $field = $insert('training_options', ['category' => 'field', 'code' => 'H', 'name' => 'Synthetic pitch']);
    $open = $insert('facility_statuses', ['code' => 'OPEN', 'name' => 'Open', 'blocks_training' => false]);
    $closed = $insert('facility_statuses', ['code' => 'CLOSED', 'name' => 'Closed', 'blocks_training' => true]);
    $availability = $insert('field_availabilities', ['field_id' => $field, 'status_id' => $open]);
    $areas = [];
    foreach (['A' => 0, 'B' => .5] as $name => $x) $areas[$name] = $insert('pitch_areas', ['field_id' => $field,
        'name_de' => 'Teil '.$name, 'name_en' => 'Area '.$name, 'x' => $x, 'y' => 0, 'width' => .5, 'height' => 1]);
    $slot = $insert('training_slots', ['team_season_id' => $teamSeason, 'period_id' => $period, 'weekday_id' => $weekday,
        'field_id' => $field, 'area_id' => $areas['A'], 'starts_at' => '18:00', 'ends_at' => '19:30', 'all_fields' => true]);
    foreach (['SaisonID' => $season, ActiveTrainingPlan::KEY => $period] as $key => $value) $insert('tenant_settings', [
        'area' => 'general', 'key' => $key, 'label' => 'Synthetic QA setting', 'value_type' => 'string',
        'encrypted_value' => Crypt::encryptString((string) $value), 'enabled' => true, 'is_secret' => false]);
    foreach (['team.created', 'team.changed', 'team.cancelled', 'pitch.booking.created', 'pitch.booking.cancelled'] as $key) {
        foreach (['de-CH', 'en-GB'] as $locale) $insert('message_templates', ['event_key' => $key, 'channel' => 'push', 'locale' => $locale,
            'title' => 'Synthetic QA', 'body' => 'Synthetic planning update']);
    }
    TeamPlanningService::seedOptions($tenantId);
    if (($argv[2] ?? '') === 'benchmark-linked') {
        $assert(config('clubunio-verein-oidc.invites_enabled') === true && filled(config('clubunio-verein-oidc.issuer')), 'native_keycloak_role_resolution_enabled');
        $db->table('clubunio.keycloak_account_links')->insert(['issuer' => config('clubunio-verein-oidc.issuer'),
            'subject' => $tag, 'account_id' => $accountIds['trainer']]);
    }
    $tenant = Tenant::findOrFail($tenantId); $trainer = Account::findOrFail($accountIds['trainer']);
    $admin = Account::findOrFail($accountIds['admin']); $reader = Account::findOrFail($accountIds['profile']);
    $planning = app(TeamPlanningService::class); $pitch = app(PitchPlanningService::class); $projection = app(PitchPlanningProjection::class);
    $assert((int) app(ActiveTrainingPlan::class)->period($tenant)?->id === $period, 'current_training_period');
    $assert($planning->teams($trainer, $tenant, true)->where('id', $teamSeason)->exists(), 'real_trainer_can_manage_assigned_team');
    $eventId = $planning->saveEvent($trainer, $tenant, null, ['team_season_id' => $teamSeason, 'title' => 'Synthetic training',
        'kind' => 'TRAINING', 'mode' => 'ABMELDEN', 'status' => 'AKTIV', 'location' => 'Synthetic pitch A',
        'starts_at' => $day->setTime(18, 0)->format('Y-m-d\TH:i'), 'ends_at' => $day->setTime(19, 30)->format('Y-m-d\TH:i'),
        'deadline_at' => $day->setTime(18, 0)->format('Y-m-d\TH:i')]);
    $sourceKey = 'training:'.$slot.':'.$day->toDateString();
    $hash = hash('sha256', $tag);
    $insert('automatic_team_planning_sources', ['team_season_id' => $teamSeason, 'source_key' => $sourceKey, 'source_kind' => 'training',
        'source_id' => $slot, 'original_date' => $day->toDateString(), 'event_id' => $eventId, 'managed' => true,
        'source_hash' => $hash, 'event_hash' => $hash, 'event_revision' => 1]);
    // Invalid synthetic FCM token; the temporary session secret never leaves this process.
    $session = (string) Str::uuid(); $device = (string) Str::uuid(); $binding = (string) Str::uuid();
    $sessionSecret = bin2hex(random_bytes(32));
    // Synthetic enrolled factor and valid server stamp respect target MFA; all rows roll back.
    $db->table('clubunio.account_security')->insert(['account_id'=>$trainer->id,'totp_encrypted'=>Crypt::encryptString(bin2hex(random_bytes(20)))]);
    $securityStamp=app(App\ClubUnio\Services\AccountSecurity::class)->stamp($trainer);
    if(config('clubunio-verein-oidc.only')){
        // Process-local synthetic provider fixture; no target configuration or provider is changed.
        config(['clubunio-verein-oidc.enabled'=>true,'clubunio-verein-oidc.mobile_enabled'=>true,'clubunio-verein-oidc.invites_enabled'=>false,'clubunio-verein-oidc.mobile_mfa_acr'=>'synthetic-mfa-qa','clubunio-verein-oidc.subjects'=>[$tag=>(int)$trainer->id]]);
        $db->table('clubunio.keycloak_account_links')->insert(['issuer'=>config('clubunio-verein-oidc.issuer'),'subject'=>$tag,'account_id'=>$trainer->id]);
        $securityStamp=app(App\ClubUnio\Services\KeycloakMobileAssurance::class)->stamp($trainer);
        $assert(is_string($securityStamp),'synthetic_native_federated_stamp');
    }
    $db->table('clubunio.mobile_sessions')->insert(['id' => $session, 'account_id' => $trainer->id, 'token_hash' => hash('sha256', $sessionSecret), 'security_stamp'=>$securityStamp,
        'device_name' => 'Synthetic QA', 'expires_at' => now()->addHour()->toIso8601String()]);
    $db->table('clubunio.mobile_push_devices')->insert(['id' => $device, 'proof_hash' => hash('sha256', random_bytes(32)),
        'app_id' => 'synthetic.training.qa', 'platform' => 'android', 'origin' => 'https://example.invalid', 'fixed_tenant_id' => $tenantId,
        'token_cipher' => Crypt::encryptString('synthetic-never-send'), 'token_hash' => hash('sha256', random_bytes(32))]);
    $db->table('clubunio.mobile_push_bindings')->insert(['id' => $binding, 'device_id' => $device, 'account_id' => $trainer->id,
        'session_id' => $session, 'created_at' => now()->subMinute()->toIso8601String()]);

    $row = fn () => $db->table('clubunio.team_events')->where('tenant_id', $tenantId)->where('id', $eventId)->firstOrFail();
    $exception = fn () => $db->table('clubunio.pitch_training_exceptions')->where('tenant_id', $tenantId)->where('training_slot_id', $slot)->firstOrFail();
    $save = function (string $state, array $extra = [], ?Account $actor = null) use ($row, $planning, $trainer, $tenant, $eventId, &$sqlCount, &$sqlMs, &$queryShapes, &$profiles, $benchmark): int {
        fwrite(STDERR, 'qa_save:'.$state.PHP_EOL);
        $started = microtime(true); $queries = $sqlCount; $milliseconds = $sqlMs;
        if ($benchmark) $queryShapes = [];
        $old = $row(); $data = array_intersect_key((array) $old, array_flip(['team_season_id', 'title', 'kind', 'mode', 'location', 'description', 'capacity', 'revision']));
        foreach (['starts_at', 'ends_at', 'deadline_at'] as $key) $data[$key] = Time::parse($old->$key)->tz('Europe/Zurich')->format('Y-m-d\TH:i');
        $id = $planning->saveEvent($actor ?? $trainer, $tenant, $eventId, array_replace($data, ['status' => $state], $extra));
        $profile = ['qa_saved' => $state, 'seconds' => round(microtime(true) - $started, 3),
            'queries' => $sqlCount - $queries, 'sql_ms' => round($sqlMs - $milliseconds, 1)];
        fwrite(STDERR, json_encode($profile, JSON_THROW_ON_ERROR).PHP_EOL);
        if ($benchmark) {
            $shapes = array_values($queryShapes);
            usort($shapes, fn ($a, $b) => $b['count'] <=> $a['count']);
            $profiles[] = $profile + ['repeated_queries' => array_slice($shapes, 0, 20)];
        }
        return $id;
    };
    $snapshot = function () use ($db, $tenantId): array {
        $result = [];
        foreach (['team_events', 'training_slots', 'pitch_training_exceptions', 'automatic_team_planning_sources', 'object_changes',
            'pitch_planning_events', 'team_planning_messages', 'team_participations', 'notifications', 'mobile_inbox', 'mobile_push_outbox'] as $table) {
            $result[$table] = $db->table('clubunio.'.$table)->where('tenant_id', $tenantId)->orderBy('id')->get()->all();
        }
        return $result;
    };
    $reject = function (string $name, callable $run, string $class = ValidationException::class, ?string $fieldName = 'status') use ($snapshot, $assert): void {
        $before = $snapshot(); $rejected = false;
        try { $run(); } catch (Throwable $error) {
            $assert($error instanceof $class, $name.'_exception');
            if ($error instanceof ValidationException && $fieldName !== null) $assert(array_key_exists($fieldName, $error->errors()), $name.'_field');
            if ($error instanceof HttpException) $assert(in_array($error->getStatusCode(), [403, 404, 409], true), $name.'_http_denied');
            $rejected = true;
        }
        $assert($rejected, $name.'_denied'); $assert($before == $snapshot(), $name.'_all_writes_rolled_back');
    };
    $book = fn (?int $area) => $pitch->createManual($admin, $tenant, ['team_season_id' => $teamSeason, 'opponent' => 'Synthetic booking',
        'date' => $day->toDateString(), 'starts_at' => '18:30', 'duration_minutes' => 30, 'field_id' => $field, 'area_id' => $area]);

    $case('web_mobile_controller_contract', function () use ($db, $tenantId, $tenant, $trainer, $eventId, $row, $exception,
        $session, $sessionSecret, $projection, $day, $sourceKey, $book, $areas, $reject, $assert) {
        $originalRequest = request();
        $sessionStore = new Illuminate\Session\Store('training_acceptance', new Illuminate\Session\ArraySessionHandler(120));
        app('redirect')->setSession($sessionStore);
        $web = app(App\ClubUnio\Http\TeamPlanningController::class);
        $webSave = function (string $status) use ($row, $tenant, $trainer, $eventId, $web, $sessionStore) {
            $old = $row();
            $data = array_intersect_key((array) $old, array_flip(['team_season_id', 'title', 'kind', 'mode', 'location', 'description', 'capacity', 'revision']));
            foreach (['starts_at', 'ends_at', 'deadline_at'] as $key) $data[$key] = Time::parse($old->$key)->tz('Europe/Zurich')->format('Y-m-d\TH:i');
            $r = Illuminate\Http\Request::create((string)config('app.url').'/planning/'.$eventId, 'POST', $data + ['status' => $status]);
            $r->setLaravelSession($sessionStore);
            app()->instance('request', $r);
            $r->setUserResolver(fn () => $trainer);
            return $web->save($r, $tenant, $eventId);
        };
        $mobile = function (string $operation, array $data) use ($tenant, $trainer, $eventId, $session, $sessionSecret, $db) {
            $uri = '/api/mobile/v1/clubs/'.$tenant->id.'/planning/events/'.$eventId.(in_array($operation, ['cancel', 'restore'], true) ? '/'.$operation : '');
            $r = Illuminate\Http\Request::create((string)config('app.url').$uri, in_array($operation, ['cancel', 'restore'], true) ? 'POST' : 'PATCH', $data,
                server: ['HTTP_AUTHORIZATION' => 'Bearer '.$session.'.'.$sessionSecret, 'HTTP_ACCEPT' => 'application/json']);
            $route = new Illuminate\Routing\Route($r->method(), '/api/mobile/v1/clubs/{tenant}/planning/events/{event}'.(in_array($operation, ['cancel', 'restore'], true) ? '/'.$operation : ''), fn () => null);
            $route->bind($r);
            $r->setRouteResolver(fn () => $route);
            $r->attributes->set('mobile.actor', $trainer);
            $r->attributes->set('mobile.tenant', $tenant);
            $r->attributes->set('mobile.session', $db->table('clubunio.mobile_sessions')->where('id', $session)->firstOrFail());
            $r->attributes->set('mobile.season_scope', true);
            app()->instance('request', $r);
            return app(App\ClubUnio\Mobile\MobilePlanningController::class)->$operation($r);
        };
        try {
            $weekly = $db->table('clubunio.training_slots')->where('tenant_id', $tenantId)->get()->all();
            $response = $webSave('ABGESAGT');
            $assert($response->getStatusCode() === 302 && $row()->status === 'ABGESAGT' && (bool) $exception()->cancelled, 'web_controller_cancellation_frees_capacity');
            $assert($projection->entries($tenant, $day->toDateString(), $day->toDateString()) === [], 'web_controller_projection_empty');
            $response = $webSave('AKTIV');
            $assert($response->getStatusCode() === 302 && $row()->status === 'AKTIV' && ! $exception()->cancelled, 'web_controller_restores_own_occurrence');
            $visible = $projection->entries($tenant, $day->toDateString(), $day->toDateString());
            $assert(count($visible) === 1 && $visible[0]['key'] === $sourceKey, 'web_restore_projection_visible');
            $response = $mobile('cancel', ['Revision' => (int) $row()->revision, 'scope' => 'single']);
            $body = $response->getData(true)['data'];
            $assert($response->getStatusCode() === 200 && $body['success'] === true && $body['TeamTermin']['Status'] === 'ABGESAGT'
                && (bool) $exception()->cancelled, 'mobile_controller_cancellation_frees_capacity');
            $assert($body['pushWarning'] === true, 'push_unavailable_without_native_capability');
            $assert($body['TeamTermin']['CanEdit'] === false && $body['TeamTermin']['CanCancel'] === false
                && $body['TeamTermin']['CanRestore'] === true, 'mobile_restore_capability_present');
            $revision = (int) $row()->revision;
            $response = $mobile('save', ['Revision' => $revision, 'Status' => 'AKTIV']);
            $assert($response->getStatusCode() === 200 && $row()->status === 'ABGESAGT' && (bool) $exception()->cancelled,
                'current_mobile_patch_cannot_restore');
            $reject('mobile_restore_stale_revision', fn () => $mobile('restore', ['Revision' => 1, 'scope' => 'single']), ValidationException::class, 'revision');
            $reject('mobile_restore_series_scope', fn () => $mobile('restore', ['Revision' => (int) $row()->revision, 'scope' => 'future']), ValidationException::class, 'scope');
            $originalTitle = $row()->title;
            $response = $mobile('restore', ['Revision' => (int) $row()->revision, 'scope' => 'single', 'Titel' => 'MUST NOT CHANGE']);
            $assert($response->getStatusCode() === 200 && $row()->status === 'AKTIV' && ! $exception()->cancelled, 'mobile_restores_mobile_cancellation');
            $assert($row()->title === $originalTitle, 'restore_cannot_edit_fields');
            $reject('mobile_restore_active_event', fn () => $mobile('restore', ['Revision' => (int) $row()->revision, 'scope' => 'single']), HttpException::class);
            $event = app(App\ClubUnio\Mobile\MobilePlanningData::class)->event($trainer, $tenant, $eventId, true, false);
            $assert($event['Status'] === 'AKTIV' && $event['CanEdit'] === true && $event['CanCancel'] === true, 'mobile_dto_reflects_web_restore');
            $webSave('ABGESAGT'); $book($areas['A']);
            $reject('web_restore_occupied_area', fn () => $webSave('AKTIV'));
            $reject('mobile_restore_occupied_area', fn () => $mobile('restore', ['Revision' => (int) $row()->revision, 'scope' => 'single']));
            $assert($weekly == $db->table('clubunio.training_slots')->where('tenant_id', $tenantId)->get()->all(), 'controller_weekly_plan_unchanged');
            $assert($db->table('clubunio.object_changes')->where('tenant_id', $tenantId)->where('object_type', 'team_training_occurrence')->count() >= 5,
                'controller_audit_retained');
        } finally {
            app()->instance('request', $originalRequest);
        }
    });
    $case('fresh_native_authorization', function () use ($db, $tenantId, $tenant, $trainer, $admin, $reader, $member, $teamSeason, $function, $tag, $assert) {
        $access = app(MemberAccessService::class);
        $membership = fn () => $db->table('clubunio.tenant_accounts')->where('tenant_id', $tenantId)->where('account_id', $trainer->id);
        $assert($access->canEnter($admin, $tenant), 'native_admin_entry_without_personal_link');
        $assert(! $access->canEnter($reader, $tenant), 'native_profile_entry_denied');
        if (config('clubunio-verein-oidc.invites_enabled') === true) {
            $membership()->update(['role' => 'member']);
            $assert($access->membership($trainer, $tenant)->role === 'member', 'native_unlinked_base_role');
            $db->table('clubunio.keycloak_account_links')->insert(['issuer' => 'https://example.invalid/'.$tag,
                'subject' => $tag, 'account_id' => $trainer->id]);
            $assert($access->membership($trainer, $tenant)->role === 'member', 'native_wrong_issuer_not_effective');
            // Issuer bindings are insert-only for the runtime role. Never widen grants for QA.
            $db->table('clubunio.keycloak_account_links')->insert(['issuer' => config('clubunio-verein-oidc.issuer'),
                'subject' => $tag, 'account_id' => $trainer->id]);
            $assert($access->membership($trainer, $tenant)->role === 'trainer', 'native_linked_current_trainer');
            $lead = $db->table('clubunio.technical_leads')->insertGetId(['tenant_id' => $tenantId,
                'team_season_id' => $teamSeason, 'member_id' => $member]);
            $assert($access->membership($trainer, $tenant)->role === 'technical_lead', 'native_technical_lead_precedence');
            $db->table('clubunio.technical_leads')->where('id', $lead)->update(['active' => false]);
            $assert($access->membership($trainer, $tenant)->role === 'trainer', 'native_lead_revocation_immediate');
            $db->table('clubunio.staff_functions')->where('id', $function)->update(['active' => false]);
            $assert($access->membership($trainer, $tenant)->role === 'member', 'native_function_revocation_immediate');
        }
        $membership()->update(['portal_enabled' => false]);
        $assert(! $access->canEnter($trainer, $tenant), 'native_portal_revocation_immediate');
        $membership()->update(['portal_enabled' => true]);
        $db->table('clubunio.accounts')->where('id', $trainer->id)->update(['active' => false]);
        $assert($access->membership($trainer, $tenant) === null && ! $access->canEnter($trainer, $tenant), 'native_stale_actor_denied');
        $db->table('clubunio.accounts')->where('id', $trainer->id)->update(['active' => true]);
        $db->table('clubunio.account_member_links')->where('tenant_id', $tenantId)->where('account_id', $trainer->id)->delete();
        $assert(! $access->canEnter($trainer, $tenant), 'native_personal_link_revocation_immediate');
        // Revoke the isolated account without notification FK dependants.
        $db->table('clubunio.tenant_accounts')->where('tenant_id', $tenantId)->where('account_id', $admin->id)->delete();
        $assert($access->membership($admin, $tenant) === null && ! $access->canEnter($admin, $tenant), 'native_membership_revocation_immediate');
    });
    $case('cancel_free_and_replay', function () use ($db, $tenantId, $eventId, $slot, $day, $sourceKey, $save, $exception, $projection, $tenant, $trainer, $assert) {
        $weekly = $db->table('clubunio.training_slots')->where('tenant_id', $tenantId)->where('id', $slot)->first();
        $future = $projection->entries($tenant, $day->addWeek()->toDateString(), $day->addWeek()->toDateString());
        $save('ABGESAGT'); $cancelled = $exception();
        $assert((bool) $cancelled->cancelled && (int) $cancelled->revision === 1, 'dated_exception_cancelled');
        $assert($projection->entries($tenant, $day->toDateString(), $day->toDateString()) === [], 'dated_pitch_capacity_freed');
        $assert($weekly == $db->table('clubunio.training_slots')->where('id', $slot)->first(), 'weekly_slot_unchanged');
        $assert($future == $projection->entries($tenant, $day->addWeek()->toDateString(), $day->addWeek()->toDateString()), 'future_week_unchanged');
        $journal = $db->table('clubunio.object_changes')->where('tenant_id', $tenantId)->where('object_type', 'team_training_occurrence')->where('object_id', $eventId)->firstOrFail();
        $proof = json_decode($journal->after_value, true, flags: JSON_THROW_ON_ERROR);
        $assert($proof['source_key'] === $sourceKey && $proof['trusted_origin'] === true && $proof['cancelled'] === true
            && (int) $proof['exception_id'] === (int) $cancelled->id && strlen($proof['exception_hash']) === 64 && strlen($proof['event_placement_hash']) === 64, 'native_ownership_proof');
        $event = $db->table('clubunio.pitch_planning_events')->where('tenant_id', $tenantId)->where('source_key', $sourceKey)->where('action', 'cancelled')->firstOrFail();
        $assert($event->notifications_recorded_at !== null && $event->delivery_state === 'held' && $event->payload_encrypted === null, 'transactional_pitch_event_no_email');
        $assert($db->table('clubunio.notifications')->where('tenant_id', $tenantId)->where('account_id', $trainer->id)->where('object_type', 'pitch_planning')->exists(), 'real_trainer_notification');
        $assert($db->table('clubunio.mobile_inbox')->where('tenant_id', $tenantId)->where('account_id', $trainer->id)->where('kind', 'pitch_planning')->exists(), 'real_mobile_inbox');
        $outbox = $db->table('clubunio.mobile_push_outbox')->where('tenant_id', $tenantId)->get();
        $assert($outbox->isNotEmpty() && $outbox->every(fn ($intent) => $intent->state === 'pending' && $intent->finished_at === null), 'real_push_intents_pending_only');
        $counts = fn () => [$db->table('clubunio.notifications')->where('tenant_id', $tenantId)->count(), $db->table('clubunio.mobile_push_outbox')->where('tenant_id', $tenantId)->count()];
        $before = $counts();
        app(PitchPlanningNotificationService::class)->record($tenant, json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR));
        $assert($before === $counts(), 'notification_replay_idempotent');
        $proofCount = $db->table('clubunio.object_changes')->where('tenant_id', $tenantId)->where('object_type', 'team_training_occurrence')->count();
        $save('ABGESAGT');
        $assert($cancelled == $exception() && $proofCount === $db->table('clubunio.object_changes')->where('tenant_id', $tenantId)->where('object_type', 'team_training_occurrence')->count(), 'repeat_cancellation_no_exception_or_proof_rewrite');
    });
    $case('restore_other_half', function () use ($save, $book, $areas, $exception, $assert) {
        $save('ABGESAGT'); $book($areas['B']); $save('AKTIV');
        $assert(! $exception()->cancelled && (int) $exception()->revision === 2, 'other_half_allows_restore');
    });
    foreach (['occupied_A' => $areas['A'], 'occupied_whole' => null] as $name => $area) $case($name, function () use ($save, $book, $area, $reject, $name) {
        $save('ABGESAGT'); $book($area); $reject($name, fn () => $save('AKTIV'));
    });
    $case('blocked_pitch', function () use ($save, $pitch, $admin, $tenant, $field, $day, $reject) {
        $save('ABGESAGT');
        $pitch->saveBlock($admin, $tenant, ['date' => $day->toDateString(), 'starts_at' => '18:00', 'duration_minutes' => 90,
            'field_id' => $field, 'area_id' => null, 'reason' => 'Synthetic closure']);
        $reject('block_restore', fn () => $save('AKTIV'));
    });
    $case('unavailable_pitch', function () use ($save, $db, $tenantId, $availability, $closed, $reject) {
        $save('ABGESAGT'); $db->table('clubunio.field_availabilities')->where('tenant_id', $tenantId)->where('id', $availability)->update(['status_id' => $closed]);
        $reject('unavailable_restore', fn () => $save('AKTIV'));
    });
    $case('location_drift', function () use ($save, $reject) {
        $save('ABGESAGT'); $save('ABGESAGT', ['location' => 'Synthetic changed location']);
        $reject('location_drift_restore', fn () => $save('AKTIV'));
    });
    $case('current_period_changed', function () use ($save, $db, $tenantId, $otherPeriod, $reject) {
        $save('ABGESAGT'); $db->table('clubunio.tenant_settings')->where('tenant_id', $tenantId)->where('area', 'general')->where('key', ActiveTrainingPlan::KEY)
            ->update(['encrypted_value' => Crypt::encryptString((string) $otherPeriod)]);
        $reject('hidden_current_period_restore', fn () => $save('AKTIV'));
    });
    $case('past_restore', function () use ($save, $day, $reject) {
        $save('ABGESAGT'); Carbon::setTestNow($day->setTime(18, 0)); Time::setTestNow($day->setTime(18, 0));
        try { $reject('started_occurrence_restore', fn () => $save('AKTIV')); }
        finally { Carbon::setTestNow(); Time::setTestNow(); }
    });
    $case('read_only_actor', fn () => $reject('read_only_cancel', fn () => $save('ABGESAGT', [], $reader), HttpException::class));
    $case('fresh_role_revocation', function () use ($db, $tenantId, $trainer, $save, $reject) {
        $db->table('clubunio.tenant_accounts')->where('tenant_id', $tenantId)->where('account_id', $trainer->id)->update(['role' => 'member']);
        $reject('revoked_trainer_cancel', fn () => $save('ABGESAGT'), HttpException::class);
    });
    $case('untrusted_legacy_origin', function () use ($db, $tenantId, $save, $reject) {
        $db->table('clubunio.automatic_team_planning_sources')->where('tenant_id', $tenantId)->update(['managed' => false]);
        $reject('untrusted_legacy_cancel', fn () => $save('ABGESAGT'));
    });
    $step = 'zero_outbound';
    $assert(Http::recorded()->isEmpty(), 'zero_http_requests');
    $assert((new ReflectionProperty($mail, 'mailables'))->getValue($mail) === []
        && (new ReflectionProperty($mail, 'queuedMailables'))->getValue($mail) === [], 'zero_mail_attempts');
    $assert($notifications->sentNotifications() === [] && $queue->pushedJobs() === [] && $queue->pushedRaw()->isEmpty(), 'zero_notification_or_queue_dispatch');
    $assert(config('clubunio-mobile-push.delivery_enabled') === false && $db->transactionLevel() === 1, 'provider_delivery_disabled_outer_transaction_open');
} catch (Throwable $error) {
    $trace = array_values(array_filter($error->getTrace(), fn ($frame) => ($frame['file'] ?? null) === __FILE__));
    $details = ['failed_check' => $step, 'error_type' => class_basename($error),
        'qa_lines' => array_slice(array_column($trace, 'line'), 0, 3) ?: [$error->getLine()]];
    if ($error instanceof HttpException) $details['http_status']=$error->getStatusCode();
    $details['frames']=array_map(fn($f)=>[basename($f['file']??''),$f['line']??0,$f['function']??''],array_slice($error->getTrace(),0,7));
    if ($controllersOnly && $error instanceof TypeError) $details['type_error'] = explode(', called in ', $error->getMessage())[0];
    if ($error instanceof Illuminate\Database\QueryException) {
        $details['sql_state'] = $error->errorInfo[0] ?? null;
        $details['database_error'] = explode("\n", (string) ($error->getPrevious()?->getMessage()))[0];
    }
    fwrite(STDERR, json_encode($details, JSON_THROW_ON_ERROR).PHP_EOL);
    $failed = true;
} finally {
    Carbon::setTestNow(); Time::setTestNow();
    while ($db->transactionLevel() > 0) $db->rollBack();
}
$assert(! $db->table('clubunio.tenants')->where('slug', $tag)->exists()
    && ! $db->table('clubunio.accounts')->whereIn('id', array_values($accountIds))->exists(), 'all_synthetic_fixtures_rolled_back');
if ($failed) exit(1);
echo json_encode(['target' => $target, 'rollback' => true, 'provider_calls' => false, 'fixtures_only' => $fixturesOnly,
    'smoke' => $smoke, 'controllers_only' => $controllersOnly, 'candidate_verified' => $candidate !== null, 'queries' => $sqlCount, 'sql_ms' => round($sqlMs, 1),
    'profiles' => $profiles, 'checks' => $checks], JSON_THROW_ON_ERROR).PHP_EOL;
