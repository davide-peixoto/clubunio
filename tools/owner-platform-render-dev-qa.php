<?php
// Synthetic console render proof. Does not claim an interactive platform login.
if (PHP_SAPI !== 'cli' || ($argv[2] ?? '') !== 'clubunio_dev') exit(2);
$root = realpath($argv[1] ?? '');
if (!$root || !is_file($root.'/bootstrap/app.php')) exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = \Illuminate\Support\Facades\DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_dev' || $db->selectOne('SELECT current_database() AS name')->name !== 'clubunio_dev') exit(2);
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Mail::fake();
\Illuminate\Support\Facades\Queue::fake();
$original = app('request');
$results = [];
$db->beginTransaction();
try {
    $suffix = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(12));
    $actor = new \App\ClubUnio\Models\Account;
    $actor->forceFill(['username'=>'owner-render-'.$suffix.'@example.test','display_name'=>'Synthetic Owner Render',
        'password'=>\Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(40)),'active'=>true,'api_only'=>false])->save();
    $schema = explode('.', $actor->getTable())[0];
    $db->table($schema.'.platform_admins')->insert(['account_id'=>$actor->id,'active'=>true]);
    $tenant = \App\ClubUnio\Models\Tenant::create(['name'=>'Synthetic render QA','slug'=>'owner-render-'.$suffix]);
    $origin = config('clubunio-platform-oidc.origin') ?: config('app.url');
    $request = \Illuminate\Http\Request::create($origin.'/platform/owner');
    $session = new \Illuminate\Session\Store('owner-render-qa',new \Illuminate\Session\ArraySessionHandler(30));
    $session->start(); $request->setLaravelSession($session);
    app()->instance('request',$request);
    // Rebinding the request resets its resolver through Laravel's Auth provider.
    $request->setUserResolver(fn()=>$actor);
    view()->share('errors',new \Illuminate\Support\ViewErrorBag);
    $controllers = [
        'dashboard'=>fn()=>app(\App\ClubUnio\Http\PlatformOwnerController::class)->dashboard($request,app(\App\ClubUnio\Services\PlatformOwnerDashboard::class),app(\App\ClubUnio\Services\PlatformOperations::class)),
        'operations'=>fn()=>app(\App\ClubUnio\Http\PlatformOwnerController::class)->operations($request,app(\App\ClubUnio\Services\PlatformOperations::class)),
        'club'=>fn()=>app(\App\ClubUnio\Http\PlatformAdministrationController::class)->show($request,(int)$tenant->id),
        'onboarding'=>fn()=>app(\App\ClubUnio\Http\PlatformOnboardingController::class)->show($request,(int)$tenant->id,app(\App\ClubUnio\Services\PlatformOnboarding::class)),
        'subscriptions'=>fn()=>app(\App\ClubUnio\Http\PlatformSubscriptionsController::class)->show($request,(int)$tenant->id,app(\App\ClubUnio\Services\PlatformSubscriptions::class)),
        'smtp'=>fn()=>app(\App\ClubUnio\Http\PlatformSmtpController::class)->show($request,(int)$tenant->id,app(\App\ClubUnio\Services\PlatformTenantSmtp::class)),
        'monitoring'=>fn()=>app(\App\ClubUnio\Http\PlatformMonitoringController::class)->show($request,app(\App\ClubUnio\Services\PlatformMonitoring::class)),
        'provisioning'=>fn()=>app(\App\ClubUnio\Http\PlatformProvisioningController::class)->show($request,(int)$tenant->id,app(\App\ClubUnio\Services\PlatformDomainProvisioning::class),app(\App\ClubUnio\Services\PlatformProviderAcceptance::class)),
    ];
    foreach (['de','en'] as $locale) {
        app()->setLocale($locale);
        foreach ($controllers as $name=>$render) {
            $value = $render();
            $html = $value instanceof \Illuminate\Contracts\View\View ? $value->render() : $value->getContent();
            if (!is_string($html) || strlen($html)<500 || str_contains($html,'platform_owner.title') || !str_contains($html,'Synthetic Owner Render')) {
                throw new \RuntimeException('Render proof failed: '.$name.':'.$locale);
            }
            $results[] = ['page'=>$name,'locale'=>$locale,'bytes'=>strlen($html)];
        }
    }
    $id=$tenant->id;
    $db->rollBack();
    if (\App\ClubUnio\Models\Tenant::find($id)) throw new \RuntimeException('Render fixture was not rolled back');
    echo json_encode(['ok'=>true,'checks'=>count($results),'pages'=>$results,'rollback'=>true,'authentication'=>'synthetic console rendering'],JSON_THROW_ON_ERROR)."\n";
} catch (\Throwable $error) {
    while($db->transactionLevel()) $db->rollBack();
    fwrite(STDERR,json_encode(['ok'=>false,'class'=>$error::class,'file'=>basename($error->getFile()),'line'=>$error->getLine(),
        'page'=>$name ?? null,'locale'=>$locale ?? null,'pages_passed'=>count($results),
        'html_bytes'=>isset($html) && is_string($html) ? strlen($html) : null,
        'has_actor'=>isset($html) && is_string($html) && str_contains($html,'Synthetic Owner Render'),
        'untranslated_owner_title'=>isset($html) && is_string($html) && str_contains($html,'platform_owner.title'),
        'sqlstate'=>$error instanceof \Illuminate\Database\QueryException ? ($error->errorInfo[0] ?? null) : null],JSON_THROW_ON_ERROR)."\n");
    exit(1);
} finally {
    app()->instance('request',$original);
}
