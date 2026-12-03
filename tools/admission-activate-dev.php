<?php
if (PHP_SAPI !== 'cli' || ($argv[2] ?? '') !== '--enable-sv-sissach') exit(2);
$root=realpath($argv[1]??'');if(!$root||!is_file($root.'/vendor/autoload.php'))exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\RegistrationProcessService;
use Illuminate\Support\Facades\DB;
$db=DB::connection('clubunio');
if($db->getDriverName()!=='pgsql'||$db->getDatabaseName()!=='clubunio_dev'||(new Tenant)->getTable()!=='clubunio.tenants')exit(2);
$result=$db->transaction(function()use($db){
    $tenant=Tenant::where('slug','sv-sissach')->lockForUpdate()->firstOrFail();
    $actor=Account::whereRaw('lower(username)=?',['davide.peixoto@svsissach.ch'])->where('active',true)->firstOrFail();
    abort_unless($db->table('clubunio.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$actor->id)->where('role','admin')->exists(),403);
    $hash=function($table)use($db,$tenant){return $db->selectOne("SELECT md5(coalesce(string_agg(to_jsonb(t)::text,',' ORDER BY id),'')) AS hash FROM clubunio.$table t WHERE tenant_id=?",[$tenant->id])->hash;};
    $before=[];foreach(['registrations','members','invoices','team_players']as$table)$before[$table]=$hash($table);
    $p=$db->table('clubunio.registration_process_policies')->where('tenant_id',$tenant->id)->first();
    if(!$p?->enabled)app(RegistrationProcessService::class)->configure($actor,$tenant,['revision'=>$p->revision??0,'enabled'=>true,'license_required'=>true]);
    foreach($before as$table=>$expected)if($hash($table)!==$expected)throw new LogicException('Unexpected business-data change');
    return ['target'=>'dev','tenant'=>'sv-sissach','enabled'=>true,'license_required'=>true,'historical_business_data_unchanged'=>true,
        'tracked_applications'=>$db->table('clubunio.registration_processes')->where('tenant_id',$tenant->id)->count()];
});echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
