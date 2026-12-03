<?php
// Owner-driven, fingerprint-bound adoption. Rehearsal always rolls back; no invented decisions.
if(PHP_SAPI!=='cli'||!in_array($argv[2]??'', ['dev','stage','prod'],true)||!in_array($argv[3]??'', ['inspect','rehearse','apply'],true))exit(2);
$root=realpath($argv[1]??'');$env=$argv[2];$mode=$argv[3];$copy=$argv[4]??null;
$live=$env==='dev'?realpath('/var/www/svs-laravel/current'):'/home/runcloud/webapps/ClubUnio'.ucfirst($env);
if(!$root||($copy===null&&$root!==$live)||($copy!==null&&(!preg_match('/^clubunio_admissions_'.preg_quote($env,'/').'_[a-f0-9]{8}$/D',$copy)||!str_starts_with($root,$live.'/storage/framework/admissions-qa/'))))exit(2);
if($mode==='apply'&&($copy!==null||($env==='prod'&&!getenv('CLUBUNIO_SVS_RELEASE_TICKET'))))exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{AdmissionLegacyMigrationService,RegistrationProcessService};
use Illuminate\Support\Facades\{DB,Http,Mail,Notification,Queue};
if($copy!==null){DB::purge('clubunio');config(['database.connections.clubunio.database'=>$copy,'database.connections.clubunio.url'=>null]);}
$db=DB::connection('clubunio');
if($db->getDriverName()!=='pgsql'||$db->getDatabaseName()!==($copy??'clubunio_'.$env)||$db->selectOne('SELECT current_user AS role')->role!=='clubunio_'.$env.'_app'||(new Tenant)->getTable()!=='clubunio.tenants')exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();config(['cache.default'=>'array']);
$allowed=match($env){'dev'=>[4=>'sv-sissach'],'stage'=>[1=>'sv-sissach',3=>'sv-sissach-refresh'],'prod'=>[12=>'sv-sissach']};
$baseline=function(int $tenant)use($db):string{
    $rows=[];
    foreach(['registrations','registration_statuses','members','invoices','invoice_lines','team_players','tenant_accounts','account_member_links']as$table){
        $rows[$table]=$db->table('clubunio.'.$table)->where('tenant_id',$tenant)->orderBy('id')->get()->map(fn($row)=>(array)$row)->all();
    }
    return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
};
$input=stream_get_contents(STDIN);$spec=$input===''?[]:json_decode($input,true,512,JSON_THROW_ON_ERROR);
$result=['version'=>1,'target'=>$env,'mode'=>$mode,'tenants'=>[],'outbound'=>0];
try{
    if($mode==='apply'&&(($spec['version']??null)!==1||($spec['target']??null)!==$env||count($spec['tenants']??[])!==count($allowed)))throw new LogicException('Exact reviewed rehearsal evidence required');
    $db->beginTransaction();
    foreach($allowed as$id=>$slug){
        $tenant=Tenant::whereKey($id)->where('slug',$slug)->lockForUpdate()->firstOrFail();
        $actor=Account::whereRaw('lower(username)=?',['davide.peixoto@svsissach.ch'])->where('active',true)->firstOrFail();
        $before=$baseline($id);
        if($mode==='inspect'){
            $summary=$db->table('clubunio.registrations as r')->leftJoin('clubunio.registration_statuses as s',fn($j)=>$j->on('s.id','=','r.status_id')->on('s.tenant_id','=','r.tenant_id'))
                ->where('r.tenant_id',$id)->selectRaw('s.workflow_key, count(*) as total')->groupBy('s.workflow_key')->get()->map(fn($row)=>(array)$row)->all();
            $result['tenants'][]=['tenant_id'=>$id,'source_hash'=>$before,'summary'=>$summary];continue;
        }
        $approved=collect($spec['tenants']??[])->firstWhere('tenant_id',$id);
        if($mode==='apply'&&(!$approved||!hash_equals($approved['source_hash']??'',$before)))throw new LogicException('Concurrent legacy data change');
        $service=app(RegistrationProcessService::class);$policy=$db->table('clubunio.registration_process_policies')->where('tenant_id',$id)->first();
        if(!$policy?->enabled)$service->configure($actor,$tenant,['revision'=>$policy->revision??0,'enabled'=>true,'license_required'=>true]);
        $migration=app(AdmissionLegacyMigrationService::class);$plan=$migration->plan($actor,$tenant);
        if($mode==='apply'&&($approved['rows']??null)!==$plan['rows'])throw new LogicException('Unreviewed adoption selection');
        $applied=$migration->apply($actor,$tenant,$plan);$again=$migration->apply($actor,$tenant,$plan);
        if($again['changed']!==0||!hash_equals($before,$baseline($id)))throw new LogicException('Legacy business data changed or replay wrote data');
        $result['tenants'][]=['tenant_id'=>$id,'source_hash'=>$before,'counts'=>$plan['counts'],'rows'=>$plan['rows'],'changed'=>$applied['changed'],'replay_writes'=>0,
            'historical_business_data_unchanged'=>true,'plan_fingerprint'=>$plan['plan_fingerprint']];
    }
    if($mode==='apply'){$db->commit();$result['applied']=true;}else{$db->rollBack();$result['rollback']=true;}
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $error){while($db->transactionLevel())$db->rollBack();fwrite(STDERR,json_encode(['failed'=>true,'type'=>$error::class,'line'=>$error->getLine(),
    'fields'=>$error instanceof Illuminate\Validation\ValidationException?array_keys($error->errors()):null]).PHP_EOL);exit(1);}
