<?php
// Provider READ ONLY, no member/support payload or credential is emitted.
use App\ClubUnio\Services\OwnerErpNextClient;
use Illuminate\Support\Facades\DB;
$root=getcwd(); require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){fwrite(STDERR,"Owner Pi read-only acceptance failed\n");exit(1);});
$database=DB::connection('clubunio')->selectOne('select current_database() n')->n;
if(!in_array($database,['clubunio_dev','clubunio_stage'],true))throw new LogicException('DEV/Stage only');
$env=substr($database,strlen('clubunio_'));$client=app(OwnerErpNextClient::class);
if(!$client->enabled()||$client->origin()!=='https://erp-dev.clubunio.com'||config('clubunio-owner-erpnext.namespace')!=='clubunio-'.$env)throw new LogicException('Pi-only target required');
$checks=0;
foreach([
 ['Customer',[['custom_clubunio_owner_reference','=','clubunio:acceptance:nonexistent']],['name']],
 ['Issue',[['custom_clubunio_owner_reference','=','clubunio:acceptance:nonexistent']],['name']],
 ['Comment',[['custom_clubunio_owner_reference','=','clubunio:acceptance:nonexistent']],['name']],
 ['ClubUnio Support Reply',[['docstatus','=',1],['visible_to_club','=',1],['name','=','clubunio-nonexistent-acceptance']],['name']],
]as[$type,$filters,$fields]){
 if($client->find($type,$filters,$fields)!==[])throw new LogicException('Unexpected QA reference');$checks++;
}
$tables=[];foreach(['platform_erpnext_customers','support_erpnext_links','support_erpnext_replies']as$t)$tables[$t]=DB::connection('clubunio')->table('clubunio.'.$t)->count();
echo json_encode(['api_read_checks'=>$checks,'origin'=>$client->origin(),'namespace'=>config('clubunio-owner-erpnext.namespace'),'tables'=>$tables,'financial_writes'=>0,'provider_writes'=>0,'actual_app_uid'=>posix_geteuid()]),PHP_EOL;
