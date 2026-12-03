<?php
// Owner CLI only. Credential input travels via stdin and is never logged.
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\TenantAiConfiguration;
use Illuminate\Support\Facades\{DB,Crypt};
try {
    if(PHP_SAPI!=='cli')exit(2);
    require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    [$action,$env,$database]=array_slice($argv,1);abort_unless(in_array($env,['dev','stage','prod'],true),403);
    $wire=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    if($database!=='-'){
        abort_unless(in_array($action,['test','probe'],true) && preg_match('/^clubunio_ai_rehearsal_[a-f0-9]{8}$/D',$database),403);
        abort_unless(($wire['rehearsal_connection']['username']??'')==='userunio',403);
        config(['database.connections.clubunio.url'=>null,'database.connections.clubunio.host'=>'127.0.0.1','database.connections.clubunio.port'=>5432,'database.connections.clubunio.database'=>$database,'database.connections.clubunio.sslmode'=>'disable','database.connections.clubunio.username'=>'userunio','database.connections.clubunio.password'=>$wire['rehearsal_connection']['password']]);DB::purge('clubunio');
    }
    $db=DB::connection('clubunio');abort_unless($db->getDatabaseName()===($database==='-'?'clubunio_'.$env:$database),403);
    abort_unless($db->selectOne('select current_database() as name')->name===($database==='-'?'clubunio_'.$env:$database),403);
    if(in_array($action,['role','probe'],true)){echo json_encode(['role'=>$db->selectOne('select current_user as name')->name],JSON_THROW_ON_ERROR);exit;}
    $tenant=Tenant::where('slug','sv-sissach')->sole();$ai=app(TenantAiConfiguration::class);
    $row=$ai->table()->where('tenant_id',$tenant->id)->first();abort_unless($row,409);
    $digest=fn($r)=>hash('sha256',json_encode($r,JSON_THROW_ON_ERROR));
    if($action==='backup'){echo json_encode($row,JSON_THROW_ON_ERROR);exit;}
    if($action==='export'){
        abort_unless($env==='prod'&&$database==='-',403);$c=$ai->credentials($tenant,false);
        echo json_encode(['project_id'=>$c['project'],'api_key'=>$c['key']],JSON_THROW_ON_ERROR);exit;
    }
    if($action==='seal'){
        $input=$wire;
        abort_unless(isset($input['project_id'],$input['api_key']),422);
        echo json_encode(['secret'=>Crypt::encryptString(json_encode($input,JSON_THROW_ON_ERROR)),'before'=>$digest($row)],JSON_THROW_ON_ERROR);exit;
    }
    abort_unless(in_array($action,['test','apply'],true),403);
    $packet=$wire;
    $input=json_decode(Crypt::decryptString($packet['secret']),true,512,JSON_THROW_ON_ERROR);
    $member=$db->table('clubunio.tenant_accounts as ta')->join('clubunio.accounts as a','a.id','=','ta.account_id')->where('ta.tenant_id',$tenant->id)->where('ta.role','admin')->where('a.active',true)->where('a.api_only',false)->orderBy('a.id')->first(['a.id']);abort_unless($member,403);$actor=Account::findOrFail($member->id);
    $others=fn()=>$ai->table()->where('tenant_id','!=',$tenant->id)->orderBy('tenant_id')->get()->toJson();
    $otherBefore=$others();$usageBefore=$ai->table('usage')->count();
    $db->beginTransaction();
    try {
        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();$row=$ai->table()->where('tenant_id',$tenant->id)->first();abort_unless(hash_equals($packet['before'],$digest($row)),409);
        $values=['mode'=>$row->mode,'project_id'=>$input['project_id'],'api_key'=>$input['api_key'],'enabled'=>false,'privacy_reviewed'=>true,'monthly_limit_microusd'=>(int)$row->monthly_limit_microusd,'revision'=>(int)$row->revision];
        $ai->save($actor,$tenant,$values);$ai->verify($actor,$tenant);
        $values['api_key']='';$values['enabled']=true;$values['revision']++;
        $ai->save($actor,$tenant,$values);$c=$ai->credentials($tenant);
        abort_unless($c['project']===$input['project_id']&&hash_equals(hash('sha256',$c['key']),hash('sha256',$input['api_key']))&&$c['limit']===(int)$row->monthly_limit_microusd,409);
        abort_unless($others()===$otherBefore&&$ai->table('usage')->count()===$usageBefore,409);
        $result=['target'=>$env,'enabled'=>true,'verified'=>true,'privacy_reviewed'=>true,'budget_microusd'=>$c['limit'],'revision'=>$c['revision'],'other_connections_preserved'=>true,'usage_unchanged'=>true,'paid_generations'=>0,'rollback'=>$action==='test'];
        if($action==='test')$db->rollBack();else $db->commit();
        echo json_encode($result,JSON_THROW_ON_ERROR);
    }catch(Throwable $e){$db->rollBack();throw $e;}
}catch(Throwable $e){$reasons=[];foreach(['password authentication failed','no pg_hba.conf entry','Connection refused','does not exist','SSL','timeout','server closed','could not translate','permission denied','invalid connection option','certificate','authentication failed'] as $reason)if(stripos($e->getMessage(),$reason)!==false)$reasons[]=$reason;fwrite(STDERR,json_encode(['failed'=>true,'exception_class'=>get_class($e),'status'=>method_exists($e,'getStatusCode')?$e->getStatusCode():null,'sqlstate'=>$e instanceof \Illuminate\Database\QueryException?($e->errorInfo[0]??null):null,'reasons'=>$reasons]));exit(1);}
