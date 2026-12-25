<?php
// Run from the application directory on Stage with a protected STDIN, never over HTTP.
use App\ClubUnio\Models\{Setting,Tenant};
use App\ClubUnio\Services\{StageErpSites,ErpNextConfiguration};
use Illuminate\Support\Facades\{Crypt,DB};

if (PHP_SAPI!=='cli') exit(2);
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $data=json_decode(stream_get_contents(STDIN,32768),true,32,JSON_THROW_ON_ERROR);
    $id=$data['stage_tenant'];
    $bound=StageErpSites::binding($id);
    if ($bound['origin']!==StageErpSites::origin($data) || $data['origin']!==$bound['origin']) exit(3);
    $db=DB::connection('clubunio');
    if ($db->selectOne('select current_database() as db')->db!=='clubunio_stage') exit(4);
    $db->transaction(function() use ($id,$data,$db) {
        $tenant=Tenant::whereKey($id)->lockForUpdate()->firstOrFail();
        $setup=$db->table('clubora.platform_erp_setup')->where('tenant_id',$id)->first();
        if (!$setup || $setup->step!=5 || $setup->provider!==$tenant->accounting_provider
            || $setup->request_id!==$data['stage_site']) throw new RuntimeException();
        $key=['tenant_id'=>$id,'area'=>'erpnext','key'=>'ERPNEXT_CONNECTION'];
        $service=app(ErpNextConfiguration::class);
        if (!Setting::where($key)->exists()) {
            $setting=(new Setting)->forceFill($key+['encrypted_value'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),
                'label'=>'ERPNext','enabled'=>true,'is_secret'=>true,'value_type'=>'string']);
            $setting->save();
            $db->table('clubora.setting_changes')->insert(['tenant_id'=>$id,'setting_id'=>$setting->id,'actor_id'=>$setup->updated_by]);
        }
        if ($service->verifiedConnection($tenant)!==$data) throw new RuntimeException();
    });
    echo "bound\n";
} catch (Throwable $e) {
    fwrite(STDERR,get_class($e).' '.(int)$e->getCode().' line '.$e->getLine()."\n");
    exit(5);
}
