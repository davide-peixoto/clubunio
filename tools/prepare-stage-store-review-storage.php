<?php
if(PHP_SAPI!=='cli')exit(1);
$root=$argv[1]??'';if(realpath($root)!=='/home/runcloud/webapps/ClubUnioStage')throw new RuntimeException('Stage root required');
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(config('database.connections.clubunio.database')!=='clubunio_stage')throw new RuntimeException('Stage database required');
use App\ClubUnio\Models\{Account,Tenant};use App\ClubUnio\Services\{PlatformAdministrationService,TenantDocumentStorage};use Illuminate\Support\Facades\Http;
Http::preventStrayRequests();
$t=Tenant::where('slug','clubunio-store-review')->where('name','ClubUnio DEMO · Store Review')->firstOrFail();
$owner=Account::where('username','davide.peixoto@svsissach.ch')->firstOrFail();$service=app(PlatformAdministrationService::class);$service->authorize($owner);
$storage=app(TenantDocumentStorage::class);$existing=$storage->active($t);
if($existing&&$existing->provider!=='managed')throw new RuntimeException('Existing non-managed destination preserved');
if(!$existing){
    if(!in_array('--apply',$argv,true)){echo json_encode(['passed'=>true,'planned'=>'new private managed storage for isolated review tenant']);exit;}
    $service->change($owner,(int)$t->id,['revision'=>$t->platform_revision,'operation'=>'storage','provider'=>'managed',
        'reason'=>'User-authorized private managed destination for synthetic Stage Store review only; no customer storage credentials.']);
}
$profile=$storage->active($t);
if(!$profile||$profile->provider!=='managed'||!$storage->canUpload($t))throw new RuntimeException('Review storage unavailable');
echo json_encode(['passed'=>true,'tenant_id'=>(int)$t->id,'provider'=>'managed','own_private_destination'=>true,'can_upload'=>true,'customer_credentials_used'=>false]);
