<?php
// Native DEV-only acceptance: every fixture and all its audit data roll back.
declare(strict_types=1);
if(PHP_SAPI!=='cli' || ($argv[2]??'')!=='clubunio_dev')exit(2);
$root=realpath($argv[1]??'');if(!$root || !is_file($root.'/bootstrap/app.php'))exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection('clubunio');
if($db->getDriverName()!=='pgsql' || $db->getDatabaseName()!=='clubunio_dev' || $db->selectOne('SELECT current_database() AS name')->name!=='clubunio_dev' || $db->transactionLevel()!==0)exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();Illuminate\Support\Facades\Mail::fake();Illuminate\Support\Facades\Queue::fake();
$checks=[];$assert=function(bool $condition,string $name)use(&$checks){if(!$condition)throw new RuntimeException('QA_ASSERT:'.$name);$checks[]=$name;};
$original=app('request');$db->beginTransaction();
try{
    $actor=(new App\ClubUnio\Models\Account)->forceFill(['username'=>'completion-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(12)).'@example.test','display_name'=>'Synthetic completion QA','password'=>Illuminate\Support\Facades\Hash::make(Illuminate\Support\Str::random(48)),'active'=>true,'api_only'=>false]);$actor->save();
    $schema=explode('.',$actor->getTable())[0];$assert($schema==='clubunio','native_schema');
    $db->table($schema.'.platform_admins')->insert(['account_id'=>$actor->id,'active'=>true]);
    $tenant=App\ClubUnio\Models\Tenant::create(['slug'=>'completion-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(12)),'name'=>'Synthetic completion club']);
    $request=Illuminate\Http\Request::create((config('clubunio-platform-oidc.origin')?:config('app.url')).'/platform/monitoring');
    $session=new Illuminate\Session\Store('completion-qa',new Illuminate\Session\ArraySessionHandler(30));$session->start();$request->setLaravelSession($session);app()->instance('request',$request);$request->setUserResolver(fn()=>$actor);
    view()->share('errors',new Illuminate\Support\ViewErrorBag);
    config(['clubunio-monitoring.enabled'=>true,'clubunio-monitoring.sources'=>['qa-local'=>['environment'=>'dev','kind'=>'local','enabled'=>true]],'clubunio-provisioning.probes_enabled'=>true,'clubunio-provisioning.mutations_enabled'=>false,'clubunio-provisioning.cname_target'=>'peixoto.cloud']);
    $monitor=app(App\ClubUnio\Services\PlatformMonitoring::class);$assert($monitor->ready(),'monitoring_migration');
    for($index=0;$index<3;$index++){
        $sample=['id'=>(string)Illuminate\Support\Str::uuid(),'observed_at'=>now()->subSeconds(12-$index*2)->toIso8601String(),'metrics'=>['cpu_percent'=>99,'db_available'=>1]];
        $assert($monitor->record('qa-local',$sample),'sample_'.$index);
        $assert(!$monitor->record('qa-local',$sample),'sample_idempotent_'.$index);
    }
    $alert=$db->table($schema.'.platform_monitor_alerts')->where('source','qa-local')->where('metric','cpu_percent')->where('state','active')->first();$assert((bool)$alert,'threshold_alert');
    $monitor->acknowledge($actor,(int)$alert->id);
    $assert((int)$db->table($schema.'.platform_monitor_alerts')->where('id',$alert->id)->value('acknowledged_by')===(int)$actor->id,'personal_acknowledgement');
    for($index=0;$index<2;$index++)$monitor->record('qa-local',['id'=>(string)Illuminate\Support\Str::uuid(),'observed_at'=>now()->subSeconds(4-$index)->toIso8601String(),'metrics'=>['cpu_percent'=>10,'db_available'=>1]]);
    $assert($db->table($schema.'.platform_monitor_alerts')->where('id',$alert->id)->value('state')==='resolved','recovery');
    $assert($db->table($schema.'.platform_monitor_notifications')->where('alert_id',$alert->id)->count()===2,'opening_and_recovery_inbox');
    $snapshot=$monitor->snapshot('dev',1);$assert(count($snapshot['latest'])>=2 && count($snapshot['series'])>=2,'native_time_series');
    $assert($snapshot['availability']['observed']>0 || $snapshot['availability']['availability_percent']===null,'missing_external_availability_unknown');
    $domains=app(App\ClubUnio\Services\PlatformDomainProvisioning::class);
    $host='completion-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(12)).'.example.org';
    $plan=$domains->create($actor,$tenant,$host,'Synthetic isolated domain workflow acceptance');
    $assert($plan->state==='ownership_pending' && (int)$plan->revision===1,'new_plan_requires_ownership');
    $assert(!$domains->accepted($plan),'unverified_domain_not_accepted');
    $assert(!$db->table($schema.'.tenant_domains')->where('host',$host)->exists(),'no_live_domain_activation');
    $providers=app(App\ClubUnio\Services\PlatformProviderAcceptance::class);
    $smtp=$providers->configuration($tenant,'smtp');$assert(!$smtp['configured'],'missing_smtp_unconfigured');
    $providers->run($actor,$tenant,'smtp',$smtp['revision'],true);
    $assert($providers->summary($tenant)['smtp']['state']==='unconfigured','smtp_probe_not_false_success');
    $assert(class_exists(App\ClubUnio\Services\PlatformSmtpProbeTransport::class),'native_smtp_api_compatible');
    foreach(['de','en'] as $locale){
        app()->setLocale($locale);
        $views=[
            app(App\ClubUnio\Http\PlatformMonitoringController::class)->show($request,$monitor),
            app(App\ClubUnio\Http\PlatformProvisioningController::class)->show($request,(int)$tenant->id,$domains,$providers),
        ];
        foreach($views as $index=>$view){
            $html=$view instanceof Illuminate\Contracts\View\View?$view->render():$view->getContent();
            $page=app(App\ClubUnio\Services\PlatformReactPresentation::class)->page($html,$request);
            $assert($page['schema_version']===1 && $page['locale']===$locale && count($page['tree'])>0,'react_contract_'.$locale.'_'.$index);
        }
    }
    $db->table($schema.'.platform_admins')->where('account_id',$actor->id)->update(['active'=>false]);
    try{$monitor->acknowledge($actor,(int)$alert->id);$assert(false,'revocation_denied');}catch(Symfony\Component\HttpKernel\Exception\HttpException $error){$assert($error->getStatusCode()===403,'revocation_denied');}
    $id=$tenant->id;$db->rollBack();$assert(!App\ClubUnio\Models\Tenant::find($id),'fixture_rollback');
    echo json_encode(['ok'=>true,'checks'=>count($checks),'labels'=>$checks,'rollback'=>true,'provider_calls'=>false],JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $error){
    while($db->transactionLevel())$db->rollBack();
    fwrite(STDERR,json_encode(['ok'=>false,'class'=>$error::class,'file'=>basename($error->getFile()),'line'=>$error->getLine(),'checks'=>count($checks),'last'=>$checks?end($checks):null,'sqlstate'=>$error instanceof Illuminate\Database\QueryException?($error->errorInfo[0]??null):null],JSON_THROW_ON_ERROR)."\n");exit(1);
}finally{app()->instance('request',$original);}
