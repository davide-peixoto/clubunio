<?php
/** Isolated, synthetic Stage review fixture. No imports, Store actions or outbound jobs. */
if(PHP_SAPI!=='cli')exit(1);
$root=$argv[1]??'';$apply=in_array('--apply',$argv,true);
if(realpath($root)!=='/home/runcloud/webapps/ClubUnioStage')throw new RuntimeException('Stage root required');
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Support\Facades\{DB,Crypt,Hash,Http,Mail,Queue};
if(config('database.connections.clubunio.database')!=='clubunio_stage')throw new RuntimeException('Stage database required');
Http::preventStrayRequests();Mail::fake();Queue::fake();
$db=DB::connection('clubunio');$slug='clubunio-store-review';
$private='/root/clubunio-review/stage';$secretFile=$private.'/credentials.json';
if(Tenant::where('slug',$slug)->exists()){
    if(!$apply) {echo json_encode(['exists'=>true,'changed'=>false]);exit;}
    if(!is_file($secretFile))throw new RuntimeException('Existing fixture without owner manifest; manual reconciliation required');
    $saved=json_decode(file_get_contents($secretFile),true,512,JSON_THROW_ON_ERROR);
    $tenant=Tenant::where('slug',$slug)->firstOrFail();
    if((int)$tenant->id!==$saved['tenant_id'])throw new RuntimeException('Fixture identity changed');
    foreach($saved['accounts'] as $entry){
        if(!Account::whereKey($entry['account_id'])->where('username',$entry['username'])->exists())throw new RuntimeException('Fixture account changed');
        if($db->table('clubora.tenant_accounts')->where('account_id',$entry['account_id'])->where('tenant_id','<>',$tenant->id)->exists())throw new RuntimeException('Review account escaped isolated tenant');
    }
    echo json_encode(['exists'=>true,'changed'=>false,'tenant_id'=>(int)$tenant->id,'login_state'=>$saved['login_state']]);exit;
}
if(is_file($secretFile))throw new RuntimeException('Private manifest exists without tenant; reconcile before creating');
$operator=Account::where('username','davide.peixoto@svsissach.ch')->where('active',true)->where('api_only',false)->firstOrFail();
$platform=app(PlatformAdministrationService::class);$platform->authorize($operator);
$db->beginTransaction();
try {
    $db->select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['clubunio-stage-store-review-v1']);
    $t=$platform->create($operator,['slug'=>$slug,'name'=>'ClubUnio DEMO · Store Review','username'=>$operator->username,
        'reason'=>'User-authorized isolated Stage fixture for Apple/Google review and screenshots; synthetic data only.']);
    $insert=fn($table,$row)=>$db->table('clubora.'.$table)->insertGetId($row+['tenant_id'=>$t->id]);
    $setting=function($area,$key,$value,$type='string')use($insert){return $insert('tenant_settings',['area'=>$area,'key'=>$key,'label'=>$key,'value_type'=>$type,'encrypted_value'=>Crypt::encryptString($value),'enabled'=>true,'is_secret'=>false]);};
    $status=$insert('member_statuses',['code'=>'review_active','name'=>'Demo-Mitglied / Demo member','active'=>true,'member_card_eligible'=>true]);
    $type=$insert('member_types',['code'=>'review_member','name'=>'Demo-Mitglied / Demo member','active'=>true]);
    $season=$insert('seasons',['name'=>'2026/2027 · DEMO','starts_on'=>'2026-07-01','ends_on'=>'2027-06-30']);
    $setting('general','SaisonID',(string)$season,'integer');$setting('app','MaintenanceMode','false','boolean');
    $setting('app','RegistrationActive','false','boolean');
    $function=$insert('staff_functions',['code'=>'review_trainer','name'=>'Trainer / Coach','active'=>true]);
    $team=$insert('teams',['name'=>'Demo Juniors','description'=>'Synthetic review team. No real members.']);
    $teamSeason=$insert('team_seasons',['team_id'=>$team,'season_id'=>$season,'label'=>'Demo Juniors · 2026/2027']);
    $members=[];
    foreach([['Alex','Demo'],['Sam','Demo'],['Jamie','Beispiel'],['Taylor','Beispiel'],['Robin','Beispiel'],['Kim','Beispiel']] as $i=>[$first,$last]){
        $members[]=$insert('members',['first_name'=>$first,'last_name'=>$last,'email'=>'review-member-'.($i+1).'@example.invalid','birth_date'=>($i<2?'1990':'2013').'-04-15',
            'member_number'=>90001+$i,'status_id'=>$status,'type_id'=>$type,'city'=>'Demostadt','street'=>'Musterweg','house_number'=>'1','postal_code'=>'0000']);
        if($i>=2)$insert('team_players',['member_id'=>end($members),'team_season_id'=>$teamSeason]);
    }
    $accounts=[];
    foreach(['apple','google'] as $i=>$store){
        $username='review.'.$store.'@clubunio.com';
        if(Account::where('username',$username)->exists())throw new RuntimeException('Review name already taken; no existing account changed');
        $password=bin2hex(random_bytes(20));
        $a=new Account;$a->forceFill(['username'=>$username,'display_name'=>($i===0?'Alex':'Sam').' Demo','password'=>Hash::make(bin2hex(random_bytes(32))),
            'active'=>false,'api_only'=>false,'preferred_locale'=>'en'])->save();
        $db->table('clubora.tenant_accounts')->insert(['tenant_id'=>$t->id,'account_id'=>$a->id,'role'=>'trainer','portal_enabled'=>true]);
        $insert('account_member_links',['account_id'=>$a->id,'member_id'=>$members[$i],'kind'=>'self','state'=>'approved','source'=>'store-review-fixture']);
        $insert('team_staff',['member_id'=>$members[$i],'team_season_id'=>$teamSeason,'staff_function_id'=>$function]);
        $accounts[]=['store'=>$store,'username'=>$username,'password'=>$password,'account_id'=>(int)$a->id,'member_id'=>$members[$i]];
    }
    app(App\ClubUnio\Services\TeamPlanningService::class)::seedOptions($t->id);
    $day=now('Europe/Zurich')->startOfDay();
    for($i=1;$i<=4;$i++){
        $start=$day->copy()->addDays($i*2)->setTime(18,0);
        $insert('team_events',['team_season_id'=>$teamSeason,'title'=>'Demo-Training','kind'=>'TRAINING','mode'=>'ABMELDEN',
            'starts_at'=>$start->toIso8601String(),'ends_at'=>$start->copy()->addMinutes(90)->toIso8601String(),'location'=>'Demo-Sportplatz','status'=>'AKTIV']);
    }
    foreach(['Spesen'=>'Spesen','Mitglieder'=>'Mitglieder','Teams'=>'My Teams','Teamplanung'=>'Teamplanung','Chat'=>'Chat'] as $key=>$label){
        $db->table('clubora.mobile_module_options')->insert(['tenant_id'=>$t->id,'key'=>$key,'name'=>$label,'active'=>true]);
        $db->table('clubora.mobile_module_releases')->insert(['tenant_id'=>$t->id,'module_key'=>$key,'mode'=>'all','roles'=>'[]','profile_ids'=>'[]','account_ids'=>'[]']);
    }
    $db->table('clubora.platform_changes')->insert(['actor_id'=>$operator->id,'tenant_id'=>$t->id,'action'=>'review.stage.prepare',
        'details'=>json_encode(['fixture'=>'store-review-v1','accounts'=>array_column($accounts,'account_id'),'state'=>'pending_keycloak','synthetic'=>true],JSON_THROW_ON_ERROR)]);
    $manifest=['format'=>'clubunio-store-review-v1','tenant_id'=>(int)$t->id,'slug'=>$slug,'login_state'=>'pending_keycloak',
        'origin'=>'https://stage.clubunio.com','accounts'=>$accounts,'created_at'=>gmdate('c')];
    if($apply){
        if(!is_dir($private)&&!mkdir($private,0700,true))throw new RuntimeException('Private directory unavailable');chmod($private,0700);
        if(file_put_contents($secretFile,json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Private credential write failed');chmod($secretFile,0600);
        $db->commit();
    }else{$db->rollBack();}
    echo json_encode(['passed'=>true,'applied'=>$apply,'tenant_id'=>(int)$t->id,'synthetic_members'=>6,'teams'=>1,'events'=>4,'review_accounts'=>2,'login_state'=>'pending_keycloak','accounts_active'=>false,'providers_called'=>false]);
} catch(Throwable $e){if($db->transactionLevel())$db->rollBack();throw $e;}
