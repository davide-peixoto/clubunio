<?php
/** Native acceptance: no messages, providers or push deliveries; only the approved PROD policy persists. */
use App\ClubUnio\Models\{Account,Tenant,MobileModuleRelease};
use App\ClubUnio\Services\{MobileModuleReleases,MobileModuleSettings,AccountAdministrationService};
use App\ClubUnio\Mobile\{ChatAccess,MobileBootstrapState,MobileAccountController};
use App\ClubUnio\Resources\MobileModuleReleaseResource;
use Illuminate\Support\Facades\{DB,Http};
use Filament\Facades\Filament;
use Illuminate\Http\Request;

if(PHP_SAPI!=='cli'||!in_array($argv[1]??'', ['dev','stage','prod'],true))exit(1);
$env=$argv[1];$root=$argv[2];
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Http::preventStrayRequests();
$db=DB::connection('clubunio');
function ensure($condition,string $label): void {if(!$condition)throw new RuntimeException($label);}
ensure($db->getDatabaseName()==='clubunio_'.$env,'Database guard');
$service=app(MobileModuleReleases::class);
ensure($service->enabled()&&$service->ready(),'Release policy enabled and migrated');
$tenant=Tenant::where('slug','sv-sissach')->sole();
$adminId=$db->table('clubunio.tenant_accounts as m')->join('clubunio.accounts as a','a.id','=','m.account_id')
    ->where('m.tenant_id',$tenant->id)->where('m.role','admin')->where('a.active',true)->where('a.api_only',false)
    ->orderBy('a.id')->value('a.id');
$admin=Account::findOrFail($adminId);
ensure(app(AccountAdministrationService::class)->allowed($admin,$tenant),'Authorized administrator');
$policy=MobileModuleRelease::where('tenant_id',$tenant->id)->where('module_key','Chat')->sole();
if($env==='prod'&&$policy->mode==='off'&&$policy->revision===1) {
    $policy=$service->save($admin,$tenant,$policy->id,['module_key'=>'Chat','mode'=>'pilot','roles'=>['admin','office'],
        'profile_ids'=>[],'account_ids'=>[],'revision'=>1,'reason'=>'Approved PROD SV Sissach chat pilot: Admin/Backoffice; user confirmation 30.11.2026.']);
}
ensure($policy->mode===($env==='prod'?'pilot':'all'),'Expected audience mode');
if($env==='prod') {
    ensure($policy->roles===['admin','office']&&$policy->profile_ids===[]&&$policy->account_ids===[],'Approved PROD audience only');
    ensure(!MobileModuleRelease::where('tenant_id','<>',$tenant->id)->where('module_key','Chat')->where('mode','<>','off')->exists(),'Other PROD tenants remain off');
}
$db->beginTransaction();
try {
    $db->statement('SET TRANSACTION READ ONLY');
    $roles=[];$checked=0;
    foreach($db->table('clubunio.tenant_accounts as m')->join('clubunio.accounts as a','a.id','=','m.account_id')
        ->where('m.tenant_id',$tenant->id)->where('a.active',true)->where('a.api_only',false)
        ->get(['a.id','m.role']) as $link) {
        $actor=Account::findOrFail($link->id);
        $expected=$env!=='prod'||in_array($link->role,['admin','office'],true);
        ensure($service->allows($actor,$tenant,'Chat')===$expected,'Role audience mismatch');
        $visible=in_array('Chat',app(MobileModuleSettings::class)->visibleKeys($actor,$tenant),true);
        $allowed=app(ChatAccess::class)->allows($actor,$tenant,'view');
        ensure(!$allowed||($expected&&$visible),'Chat expanded permissions');
        if(!$expected)ensure(!$allowed&&!$visible,'Excluded role still sees chat');
        $roles[$link->role]=($roles[$link->role]??0)+1;
        $checked++;
    }
    ensure($checked>0&&($roles['admin']??0)>0,'Native accounts checked');
    // Full module/bootstrap payload once per audience; never issue a login or send a chat.
    foreach(['admin','office','trainer'] as $role) {
        $id=$db->table('clubunio.tenant_accounts as m')->join('clubunio.accounts as a','a.id','=','m.account_id')
            ->where('m.tenant_id',$tenant->id)->where('m.role',$role)->where('a.active',true)->where('a.api_only',false)->value('a.id');
        if(!$id)continue;
        $actor=Account::findOrFail($id);
        $request=Request::create('https://'.($env==='prod'?'app.clubunio.com':$env.'.clubunio.com').'/api/mobile/v1/clubs/'.$tenant->id.'/modules');
        $request->attributes->set('mobile.actor',$actor);$request->attributes->set('mobile.tenant',$tenant);
        $app->instance('request',$request);
        $data=app(MobileAccountController::class)->modules($request)->getData(true)['data'];
        $allowed=app(ChatAccess::class)->allows($actor,$tenant,'view');
        ensure($data['chat_available']===$allowed,'Modules availability mismatch');
        ensure(in_array('Chat',array_column($data['modules'],'key'),true)===$allowed,'Navigation mismatch');
        ensure(app(MobileBootstrapState::class)->personalState($actor,$tenant)['chatAvailable']===$allowed,'Bootstrap mismatch');
    }
    Filament::setCurrentPanel(Filament::getPanel('clubunio'));
    Filament::auth()->setUser($admin);Filament::setTenant($tenant);
    ensure(MobileModuleReleaseResource::canViewAny(),'Admin management unavailable');
    foreach(['de','en'] as $language) {
        app()->setLocale($language);
        ensure(trans('app-modules.title')!=='app-modules.title','Missing translation');
        MobileModuleReleaseResource::form(\Filament\Schemas\Schema::make())->getComponents();
    }
    ensure(collect(app('router')->getRoutes())->contains(fn($r)=>str_contains($r->uri(),'mobile-module-releases')),'Management route missing');
} finally {$db->rollBack();}
echo json_encode(['passed'=>true,'environment'=>$env,'tenant'=>$tenant->id,'mode'=>$policy->mode,'roles'=>$roles,'accountsChecked'=>$checked,'nativePayloads'=>true,'management'=>true,'providerCalls'=>0],JSON_THROW_ON_ERROR);
