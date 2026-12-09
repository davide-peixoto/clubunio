<?php
// Isolated DEV demonstration data. Never an authentication shortcut or production seeder.
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['--inspect','--prepare'], true)) exit(2);
$root='/var/www/svs-laravel/current';
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Registration,Tenant};
use App\ClubUnio\Services\{KeycloakSportRole,MemberBillingRecipientService,RegistrationDataService,RegistrationMessageService,RegistrationProcessService};
use Illuminate\Support\Facades\{DB,Http,Mail,Notification,Queue};
$db=DB::connection('clubunio');
if ($db->getDatabaseName()!=='clubunio_dev' || (new Tenant)->getTable()!=='clubunio.tenants') exit(2);
$tenant=Tenant::whereKey(19490)->where('slug','fc-horizon-demo')->firstOrFail();
$admin=Account::where('username','fc-horizon-demo@example.invalid')->where('active',true)->firstOrFail();
abort_unless($db->table('clubunio.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$admin->id)->where('role','admin')->exists(),403);
$coaches=Account::whereIn('username',['horizon.review.apple@example.invalid','horizon.review.google@example.invalid'])->where('active',true)->get();
abort_unless($coaches->count()===2,409);
foreach ($coaches as $coach) abort_unless($db->table('clubunio.tenant_accounts')->where('account_id',$coach->id)->count()===1
    && $db->table('clubunio.tenant_accounts')->where('account_id',$coach->id)->where('tenant_id',$tenant->id)->where('role','trainer')->exists(),409);
if ($argv[1]==='--inspect') {
    echo json_encode(['tenant_id'=>$tenant->id,'process_enabled'=>app(RegistrationProcessService::class)->enabled($tenant),'canonical_billing'=>app(MemberBillingRecipientService::class)->enabled($tenant),
        'effective_roles'=>$coaches->map(fn($a)=>app(KeycloakSportRole::class)->freshMembership($a,$tenant)?->role)->all(),
        'fixtures'=>Registration::where('tenant_id',$tenant->id)->where('last_name','Admission-Web-QA-20261203')->pluck('id')->all()],JSON_THROW_ON_ERROR).PHP_EOL;exit;
}
Http::preventStrayRequests();Mail::fake();Queue::fake();Notification::fake();
$app->instance(RegistrationMessageService::class,new class extends RegistrationMessageService { public function record(Tenant $tenant, Registration $r, string $event): void {} });
$result=$db->transaction(function()use($db,$tenant,$admin,$coaches){
    Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
    $memberIds=$db->table('clubunio.account_member_links')->where('tenant_id',$tenant->id)->whereIn('account_id',$coaches->modelKeys())->where('kind','self')->where('state','approved')->pluck('member_id');
    abort_unless($memberIds->count()===2,409);
    $function=$db->table('clubunio.staff_functions')->where('tenant_id',$tenant->id)->where('active',true)->where('code','TRAINER')->value('id');
    if(!$function)$function=$db->table('clubunio.staff_functions')->insertGetId(['tenant_id'=>$tenant->id,'code'=>'TRAINER','name'=>'Trainer','active'=>true]);
    $old=$db->table('clubunio.staff_functions')->where('tenant_id',$tenant->id)->where('code','store_review_coach')->pluck('id');
    $changed=$db->table('clubunio.team_staff')->where('tenant_id',$tenant->id)->whereIn('member_id',$memberIds)->whereIn('staff_function_id',$old)->update(['staff_function_id'=>$function]);
    $lookup=function($table,$code,$extra=[])use($db,$tenant){$row=$db->table('clubunio.'.$table)->where('tenant_id',$tenant->id)->where('code',$code)->where('active',true)->first();
        return $row?->id??$db->table('clubunio.'.$table)->insertGetId(['tenant_id'=>$tenant->id,'code'=>$code,'name'=>'DEMO '.$code,'active'=>true]+$extra);};
    $country=$lookup('countries','CH',['iso3'=>'CHE']);$gender=$lookup('genders','X');
    foreach(['submitted','review','trial','accepted','rejected','pool']as$key)$lookup('registration_statuses',$key,['workflow_key'=>$key]);
    $type=$lookup('member_types','admission_demo');
    if(!$db->table('clubunio.member_statuses')->where('tenant_id',$tenant->id)->where('active',true)->where('restores_membership',true)->exists())$lookup('member_statuses','admission_demo',['restores_membership'=>true]);
    $billing=$lookup('billing_recipients','SELF',['email_field'=>'email']);
    $team=$db->table('clubunio.team_seasons as ts')->join('clubunio.seasons as s',fn($j)=>$j->on('s.id','=','ts.season_id')->on('s.tenant_id','=','ts.tenant_id'))
        ->where('ts.tenant_id',$tenant->id)->where('ts.active',true)->where('s.active',true)->where('s.starts_on','<=',now()->toDateString())->where('s.ends_on','>=',now()->toDateString())->orderBy('ts.id')->value('ts.id');
    abort_unless($team,409);
    $season=$db->table('clubunio.team_seasons')->where('id',$team)->value('season_id');
    $price=$db->table('clubunio.contribution_prices')->where('tenant_id',$tenant->id)->where('name','DEMO Admission Fee 300')->value('id');
    if(!$price)$price=$db->table('clubunio.contribution_prices')->insertGetId(['tenant_id'=>$tenant->id,'name'=>'DEMO Admission Fee 300','amount'=>'300.00','active'=>true]);
    if(!$db->table('clubunio.contribution_rules')->where('tenant_id',$tenant->id)->where('season_id',$season)->where('gender_id',$gender)->exists())
        $db->table('clubunio.contribution_rules')->insert(['tenant_id'=>$tenant->id,'season_id'=>$season,'price_id'=>$price,'gender_id'=>$gender,'year_from'=>1990,'year_to'=>2020,'active'=>true]);
    $lookup('invoice_categories','contribution');$lookup('invoice_line_statuses','P');$lookup('invoice_workflow_statuses','draft');$lookup('invoice_workflow_statuses','released');
    $lead=$db->table('clubunio.members')->where('tenant_id',$tenant->id)->where('first_name','DEMO')->where('last_name','Admission Technical Lead')->value('id');
    if(!$lead)$lead=$db->table('clubunio.members')->insertGetId(['tenant_id'=>$tenant->id,'first_name'=>'DEMO','last_name'=>'Admission Technical Lead','birth_date'=>'1988-01-01']);
    $leadAccount=Account::where('username','admission.qa.lead@example.invalid')->first();
    if(!$leadAccount){
        $leadAccount=new Account;$leadAccount->forceFill(['username'=>'admission.qa.lead@example.invalid','display_name'=>'DEMO Admission Technical Lead',
            'password'=>Illuminate\Support\Facades\Hash::make(bin2hex(random_bytes(32))),'active'=>true,'api_only'=>true])->save();
        $db->table('clubunio.tenant_accounts')->insert(['tenant_id'=>$tenant->id,'account_id'=>$leadAccount->id,'role'=>'technical_lead','portal_enabled'=>true]);
        $db->table('clubunio.account_member_links')->insert(['tenant_id'=>$tenant->id,'account_id'=>$leadAccount->id,'member_id'=>$lead,'kind'=>'self','state'=>'approved','source'=>'admission_demo_fixture']);
    }
    abort_unless($leadAccount->api_only && $db->table('clubunio.tenant_accounts')->where('account_id',$leadAccount->id)->count()===1
        && $db->table('clubunio.tenant_accounts')->where('account_id',$leadAccount->id)->where('tenant_id',$tenant->id)->where('role','technical_lead')->exists(),409);
    if(!$db->table('clubunio.technical_leads')->where('tenant_id',$tenant->id)->where('team_season_id',$team)->where('member_id',$lead)->exists())$db->table('clubunio.technical_leads')->insert(['tenant_id'=>$tenant->id,'team_season_id'=>$team,'member_id'=>$lead,'active'=>true]);
    $service=app(RegistrationProcessService::class);$policy=$db->table('clubunio.registration_process_policies')->where('tenant_id',$tenant->id)->first();
    if(!$policy?->enabled)$service->configure($admin,$tenant,['revision'=>$policy->revision??0,'enabled'=>true,'license_required'=>true]);
    $ids=[];
    foreach(['Attended','Scheduled','Minor']as$state){
        $r=Registration::where('tenant_id',$tenant->id)->where('first_name','DEMO '.$state)->where('last_name','Admission-Web-QA-20261203')->first();
        if(!$r){
            $values=['first_name'=>'DEMO '.$state,'last_name'=>'Admission-Web-QA-20261203','birth_date'=>$state==='Minor'?'2014-01-01':'2000-01-01','email'=>'admission-qa@example.invalid',
                'street'=>'Demo','house_number'=>'1','postal_code'=>'0000','city'=>'Demo','country_id'=>$country,'nationality_id'=>$country,'gender_id'=>$gender];
            $values+=app(MemberBillingRecipientService::class)->enabled($tenant)?['representatives'=>[],'billing_recipient_key'=>'self']:['billing_recipient_id'=>$billing];
            if($state==='Minor'){
                abort_unless(app(MemberBillingRecipientService::class)->enabled($tenant),409);
                $relation=$db->table('clubunio.representative_relation_types')->where('tenant_id',$tenant->id)->where('code','authorized_contact')->where('active',true)->value('id');
                if(!$relation)$relation=app(App\ClubUnio\Services\RepresentativeService::class)->saveRelation($admin,$tenant,null,['code'=>'authorized_contact','name_de'=>'Gesetzliche Vertretung (DEMO)','name_en'=>'Legal representative (DEMO)','active'=>true,'revision'=>0])->id;
                $key=(string)Illuminate\Support\Str::uuid();
                $values['representatives']=[['client_key'=>$key,'kind'=>'person','name'=>'DEMO Guardian','email'=>'guardian-qa@example.invalid','relation_type_id'=>$relation,'is_legal'=>true,'login_enabled'=>false]];
                $values['billing_recipient_key']='representative:'.$key;
            }
            $r=app(RegistrationDataService::class)->save($admin,$tenant,null,$values);
            $f=$service->view($admin,$tenant,$r->id);
            $f=$service->transition($admin,$tenant,$r->id,['action'=>'assign','revision'=>$f['process']['revision'],'registration_revision'=>$f['registration_revision'],
                'team_season_id'=>$team,'technical_lead_member_id'=>$lead,'reason'=>'Synthetic demo browser acceptance only']);
            $start=now('Europe/Zurich')->startOfDay()->addDays($state==='Scheduled'?1:-1)->setTime(18,0);
            $service->saveTrial($admin,$tenant,$r->id,['revision'=>$f['process']['revision'],'registration_revision'=>$f['registration_revision'],
                'starts_at'=>$start->toIso8601String(),'ends_at'=>$start->copy()->addHour()->toIso8601String(),'state'=>$state==='Scheduled'?'scheduled':'attended','reason'=>'Synthetic demo browser trial only']);
        }
        $ids[$state]=$r->id;
    }
    $db->table('clubunio.platform_changes')->insert(['actor_id'=>$admin->id,'tenant_id'=>$tenant->id,'action'=>'admissions.demo.prepare','details'=>json_encode(['synthetic'=>true,'corrected_coach_assignments'=>$changed,'registration_ids'=>$ids],JSON_THROW_ON_ERROR)]);
    return ['tenant_id'=>$tenant->id,'registrations'=>$ids,'member_type_id'=>$type,'corrected_coach_assignments'=>$changed,'outbound'=>0];
});echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
