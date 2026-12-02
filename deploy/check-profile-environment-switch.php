<?php
if(PHP_SAPI!=='cli')exit(1);
$root=$argv[1];require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(config('database.connections.clubunio.database')!==$argv[2])exit(2);
$origin=match($argv[2]){'clubunio_dev'=>'https://dev.clubunio.ch','clubunio_stage'=>'https://stage.clubunio.com','clubunio_prod'=>'https://app.clubunio.com',default=>throw new RuntimeException('Unknown instance')};
Illuminate\Support\Facades\Http::preventStrayRequests();
config(['clubunio-mobile.native_keybox_enabled'=>false,'clubunio-mobile.public_identity.enabled'=>false]);
$db=Illuminate\Support\Facades\DB::connection('clubunio');$db->beginTransaction();
try {
    $db->statement('SET TRANSACTION READ ONLY');
    $id=$db->table('clubunio.tenant_accounts as m')->join('clubunio.accounts as a','a.id','=','m.account_id')
        ->whereIn('m.role',['admin','office'])->where('a.active',true)->where('a.api_only',false)->value('a.id');
    $actor=App\ClubUnio\Models\Account::findOrFail($id);
    $r=Illuminate\Http\Request::create($origin.'/api/mobile/v1/profile');$r->attributes->set('mobile.actor',$actor);$app->instance('request',$r);
    $profile=app(App\ClubUnio\Mobile\MobileAccountController::class)->profile($r)->getData(true)['data'];
    $expected=$db->table('clubunio.tenant_accounts')->where('account_id',$id)->whereIn('role',['admin','office'])
        ->orderBy('tenant_id')->distinct()->pluck('tenant_id')->map(fn($v)=>(int)$v)->all();
    if(!$expected||($profile['environment_switch_tenants']??null)!==$expected)throw new RuntimeException('Profile capability mismatch');
    $blocked=clone $actor;$blocked->active=false;
    if(app(App\ClubUnio\Mobile\MobileEnvironmentSwitch::class)->tenants($r,$blocked)!==[])throw new RuntimeException('Inactive account accepted');
} finally {$db->rollBack();}
echo json_encode(['passed'=>true,'profileCapability'=>true,'rolesRestricted'=>true,'inactiveDenied'=>true,'readOnly'=>true]);
