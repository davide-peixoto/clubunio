<?php
// Transaction rollback proof. No external requests, messages or persistent test tickets.
if(PHP_SAPI!=='cli')exit(1);
$root=$argv[1];require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(config('database.connections.clubunio.database')!==$argv[2])exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
config(['clubunio-support.triage_enabled'=>false]);
$db=Illuminate\Support\Facades\DB::connection('clubunio');$db->beginTransaction();
try {
    $tenant=App\ClubUnio\Models\Tenant::where('slug','sv-sissach')->firstOrFail();
    $id=$db->table('clubunio.tenant_accounts as membership')->join('clubunio.accounts as account','account.id','=','membership.account_id')
        ->where('membership.tenant_id',$tenant->id)->whereIn('membership.role',['admin','office'])
        ->where('account.active',true)->where('account.api_only',false)->value('account.id');
    $actor=App\ClubUnio\Models\Account::findOrFail($id);
    $origin=match($argv[2]) {'clubunio_dev'=>'https://dev.clubunio.ch','clubunio_stage'=>'https://stage.clubunio.com','clubunio_prod'=>'https://app.clubunio.com',default=>throw new RuntimeException('Unknown environment')};
    $request=Illuminate\Http\Request::create($origin.'/support/club/'.$tenant->id,'POST',[
        'operation'=>'create','subject'=>'[ROLLBACK] Synthetic diagnostics check','body'=>'Synthetic request, rolled back.',
        'diagnostics'=>['format'=>'clubunio-support-v1','user'=>['account_id'=>0],
            'package'=>'com.clubunio.synthetic','device'=>['platform'=>'ios','model'=>'Synthetic'],
            'diagnostics'=>['format'=>'clubunio-personal-diagnostics-v1','app'=>'ClubUnio','version'=>'2.0.0','build'=>'1',
                'exportedAt'=>gmdate('c'),'events'=>[],'errors'=>[]]]],[],[],['HTTP_ACCEPT'=>'application/json']);
    $app->instance('request',$request);$request->attributes->set('mobile.actor',$actor);
    $response=app(App\ClubUnio\Http\SupportCenterController::class)($request,(int)$tenant->id);
    if($response->status()!==201)throw new RuntimeException('Ticket request failed');
    $ticket=$response->getData(true)['data']['id'];
    $file=$db->table('clubunio.support_attachments as file')->join('clubunio.support_posts as post','post.id','=','file.post_id')
        ->where('post.ticket_id',$ticket)->first(['file.*']);
    if(!$file||str_contains($file->contents,'Synthetic'))throw new RuntimeException('Encrypted attachment missing');
    $payload=json_decode(Illuminate\Support\Facades\Crypt::decryptString($file->contents),true,512,JSON_THROW_ON_ERROR);
    if($payload['user']['account_id']!==(int)$actor->id||$payload['user']['tenant_id']!==(int)$tenant->id)throw new RuntimeException('Identity mismatch');
    $read=Illuminate\Http\Request::create($origin.'/support/club/'.$tenant->id,'GET',[],[],[],['HTTP_ACCEPT'=>'application/json']);
    $read->attributes->set('mobile.actor',$actor);$app->instance('request',$read);
    $capability=app(App\ClubUnio\Http\SupportCenterController::class)($read,(int)$tenant->id);
    if(($capability->getData(true)['data']['diagnosticsAvailable']??false)!==true)throw new RuntimeException('Capability missing');
    $catalog=app(App\ClubUnio\Services\MobileReleaseCatalog::class)->publicEntries();
    if(!is_array($catalog))throw new RuntimeException('Catalog unavailable');
} finally {$db->rollBack();}
if($db->table('clubunio.support_tickets')->where('id',$ticket)->exists())throw new RuntimeException('Rollback failed');
echo json_encode(['passed'=>true,'encryptedAttachment'=>true,'serverBoundIdentity'=>true,'rollback'=>true,'releaseCatalogReady'=>true]);
