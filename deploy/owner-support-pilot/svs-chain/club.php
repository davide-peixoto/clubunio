<?php
// Execute on the native DEV or Stage deployment, via stdin only.
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\ClubUnio\Http\SupportCenterController;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{OwnerErpNextClient,ErpNextSupport,PlatformSupportMetrics,SupportAccess};
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){
    fwrite(STDERR,get_class($e).' '.basename($e->getFile()).':'.$e->getLine().' '.$e->getCode().PHP_EOL);
    foreach ($e->getTrace() as $frame) if (($frame['file']??'')==='Standard input code') fwrite(STDERR,'line '.$frame['line'].PHP_EOL);
    exit(1);
});
function ensurePilot($ok): void { if (!$ok) throw new LogicException('SVS check failed'); }
[, $env,$action]=$argv;
[$tenant,$slug,$origin]=match($env){
    'dev'=>[4,'sv-sissach','https://dev.clubunio.ch'],
    'stage'=>[3,'sv-sissach-refresh','https://stage.clubunio.com'],
};
ensurePilot(in_array($action,['check','start','sync','verify'],true));
$db=DB::connection('clubunio');
$client=app(OwnerErpNextClient::class);
$erp=app(ErpNextSupport::class);
$host=$env.'-clubunio.svsissach.ch';
ensurePilot($db->selectOne('select current_database() n')->n==='clubunio_'.$env
    && $client->origin()==='https://erp-dev.clubunio.com' && $erp->enabled()
    && config('clubunio-owner-erpnext.platform_origin')===$origin
    && config('clubunio-owner-erpnext.namespace')==='clubunio-'.$env
    && $db->table('clubunio.tenants')->where(['id'=>$tenant,'slug'=>$slug,'name'=>'SV Sissach'])->exists()
    && $db->table('clubunio.tenant_domains')->where(['tenant_id'=>$tenant,'host'=>$host,'active'=>true])->exists());
config(['clubunio-support.triage_enabled'=>false]);
$subject='[TEST '.strtoupper($env).' 20261226] SV Sissach / ClubUnio Support';
$customer='SV Sissach [ClubUnio '.strtoupper($env).']';
$login='cu-svs-check-20261226-'.$env.'@example.invalid';
$ref=$client->reference('tenant',$tenant);
$links=fn()=>$db->table('clubunio.platform_erpnext_customers')->where('tenant_id',$tenant);
$owner=fn()=>$db->table('clubunio.support_tickets')->where(['tenant_id'=>$tenant,'subject'=>$subject,'audience'=>'platform']);
$account=fn()=>$db->table('clubunio.accounts')->where('username',$login);
$membership=fn($id)=>$db->table('clubunio.tenant_accounts')->where('account_id',$id);
$render=function($actor,$params) use ($host,$tenant) {
    $request=Request::create('https://'.$host.'/support',isset($params['operation'])?'POST':'GET',$params,[],[],['HTTP_ACCEPT'=>'application/json']);
    $request->setUserResolver(fn($guard)=>$guard==='clubunio'?$actor:null);
    $r=app(SupportCenterController::class)($request,$tenant);
    ensurePilot($r->isSuccessful());
    return $r->getData(true)['data'];
};
if ($action==='start'||$action==='check') {
    $db->beginTransaction();
    $db->select('select pg_advisory_xact_lock(261226,?)',[$tenant]);
    ensurePilot(!$account()->exists()&&!$links()->exists()&&!$owner()->exists());
    $id=$db->table('clubunio.accounts')->insertGetId(['username'=>$login,'display_name'=>'ClubUnio SVS TEST',
        'active'=>true,'password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_BCRYPT),'api_only'=>false,'preferred_locale'=>'de']);
    $db->table('clubunio.tenant_accounts')->insert(['account_id'=>$id,'tenant_id'=>$tenant,'role'=>'office','portal_enabled'=>false]);
    $actor=Account::findOrFail($id);
    $source=$render($actor,['operation'=>'create','subject'=>$subject,'body'=>'[TEST] Interne Vereinsanfrage / Club test request.'])['id'];
    $render($actor,['operation'=>'reply','ticket'=>$source,'internal'=>true,'body'=>'[TEST] SVS-LOCAL-ONLY']);
    $render($actor,['operation'=>'escalate','ticket'=>$source,'subject'=>$subject,'body'=>'[TEST] Supportweg prüfen / Verify support workflow.']);
    $ticket=$owner()->sole();
    ensurePilot($ticket->source_id===$source && (int)$ticket->requester_id===$id);
    $remote=$client->find('Customer',[['custom_clubunio_owner_reference','=',$ref]],['name','custom_clubunio_owner_reference']);
    ensurePilot(count($remote)<=1);
    if ($action==='check') {
        $db->rollBack();
        echo "SVS ".$env." local controller rehearsal rolled back\n";
        exit;
    }
    $row=$remote[0]??$client->create('Customer',['customer_name'=>$customer,'customer_type'=>'Company',
        'customer_group'=>config('clubunio-owner-erpnext.customer_group'),'territory'=>config('clubunio-owner-erpnext.territory'),
        'custom_clubunio_owner_reference'=>$ref]);
    ensurePilot($row['name']===$customer && $row['custom_clubunio_owner_reference']===$ref);
    $r=$client->get('Customer',$customer);
    ensurePilot($r['customer_name']===$customer && $r['custom_clubunio_owner_reference']===$ref && !$r['disabled']);
    $db->table('clubunio.platform_erpnext_customers')->insert(['tenant_id'=>$tenant,'origin'=>$client->origin(),
        'reference'=>$ref,'actor_id'=>$id,'customer_id'=>$customer,'status'=>'linked']);
    $db->table('clubunio.platform_changes')->insert(['actor_id'=>$id,'tenant_id'=>$tenant,'action'=>'erpnext.customer.link',
        'details'=>json_encode(['customer'=>$customer,'reason'=>$subject,'source'=>'svs-chain/club.php'])]);
    $erp->queue($ticket->id);
    ensurePilot($membership($id)->delete()===1 && $account()->update(['active'=>false])===1);
    $db->commit();
}
$ticket=$owner()->sole();
$binding=$links()->sole();
$id=$account()->where('active',false)->sole()->id;
ensurePilot((int)$ticket->requester_id===(int)$id && !$membership($id)->exists()
    && $binding->reference===$ref && $binding->customer_id===$customer && $binding->status==='linked');
if ($action!=='verify') ensurePilot($erp->process($ticket->id));
$link=$db->table('clubunio.support_erpnext_links')->where('ticket_id',$ticket->id)->sole();
ensurePilot($link->customer_id===$customer && $link->status==='linked' && $link->reference===$client->reference('ticket',$ticket->id));
$issue=$client->get('Issue',$link->issue_id);
ensurePilot($issue['customer']===$customer && $issue['subject']===$subject
    && $issue['custom_clubunio_owner_reference']===$link->reference && !str_contains($issue['description'],'SVS-LOCAL-ONLY'));
if ($action==='verify') {
    $db->beginTransaction();
    $account()->update(['active'=>true]);
    $db->table('clubunio.tenant_accounts')->insert(['account_id'=>$id,'tenant_id'=>$tenant,'role'=>'office','portal_enabled'=>false]);
    $actor=Account::findOrFail($id);
    $view=$render($actor,['ticket'=>$ticket->source_id]);
    ensurePilot($view['staff'] && $view['selected']['id']===$ticket->source_id && !$view['selected']['platform_support_open']);
    $expected='[TEST '.strtoupper($env).'] Übertragung bestätigt / Transfer confirmed.';
    ensurePilot($erp->replies($ticket->id)->count()===1 && collect($view['updates'])->where('body',$expected)->count()===1);
    ensurePilot(!app(SupportAccess::class)->tickets($tenant,$id,false)->where('id',$ticket->id)->exists()
        && !app(SupportAccess::class)->tickets($tenant+1,$id,true)->where('id',$ticket->source_id)->exists());
    if ($view['selected']['status']!=='closed') $render($actor,['operation'=>'close','ticket'=>$ticket->source_id]);
    ensurePilot($membership($id)->delete()===1 && $account()->update(['active'=>false])===1);
    $db->commit();
    $metrics=collect(app(PlatformSupportMetrics::class)->dashboard()['rows'])->where('id',$ticket->id)->sole();
    ensurePilot($metrics['priority']==='CU-P3' && $metrics['status']==='closed' && $metrics['sla']==='met');
}
echo json_encode(['env'=>$env,'action'=>$action,'issue'=>$issue['name'],'status'=>$issue['status'],'ticket'=>$ticket->id,
    'replies'=>$erp->replies($ticket->id)->count(),'login_disabled'=>!$account()->value('active'),'sla'=>$metrics['sla']??null]),PHP_EOL;
