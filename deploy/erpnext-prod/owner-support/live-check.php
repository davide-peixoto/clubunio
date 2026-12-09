<?php
// Read-only native application/API acceptance, executed as the actual app user.
$appRoot='/home/runcloud/webapps/ClubUnioProd';
require $appRoot.'/vendor/autoload.php';
$app=require $appRoot.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){fwrite(STDERR,"Owner read-only acceptance failed.\n");exit(1);});
$client=app(App\ClubUnio\Services\OwnerErpNextClient::class);
if(!$client->enabled()||config('clubunio-owner-erpnext.namespace')!=='clubunio-prod')throw new RuntimeException('Owner configuration');
$check=0;
foreach([
 ['Customer',[['custom_clubunio_owner_reference','=','clubunio:acceptance:nonexistent']],['name','custom_clubunio_owner_reference']],
 ['Issue',[['custom_clubunio_owner_reference','=','clubunio:acceptance:nonexistent']],['name','customer','custom_clubunio_owner_reference','status']],
 ['Comment',[['custom_clubunio_owner_reference','=','clubunio:acceptance:nonexistent']],['name','reference_name','custom_clubunio_owner_reference']],
 ['ClubUnio Support Reply',[['docstatus','=',1],['visible_to_club','=',1],['name','=','clubunio-nonexistent-acceptance']],['name','issue','body','docstatus','visible_to_club']],
] as [$type,$filters,$fields]){
 if(count($client->find($type,$filters,$fields))!==0)throw new RuntimeException('Unexpected acceptance reference');$check++;
}
$db=Illuminate\Support\Facades\DB::connection('clubunio');
if($db->selectOne('select current_database() as n')->n!=='clubunio_prod')throw new RuntimeException('Database');
$tables=[];foreach(['platform_erpnext_customers','support_erpnext_links','support_erpnext_replies']as$table)$tables[$table]=$db->table('clubunio.'.$table)->count();
echo json_encode(['actual_app_identity'=>posix_geteuid(),'api_read_checks'=>$check,'tables'=>$tables,'owner_enabled'=>true,'database'=>'clubunio_prod','financial_writes'=>0,'api_writes'=>0]).PHP_EOL;
