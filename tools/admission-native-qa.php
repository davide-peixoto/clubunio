<?php
// Real PostgreSQL services with synthetic records, always rolled back and without outbound delivery.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev','stage','prod'], true)) exit(2);
$environment=$argv[2];$copy=$argv[3]??null;
if($copy!==null&&!preg_match('/^clubunio_admissions_'.preg_quote($environment,'/').'_[a-f0-9]{8}$/D',$copy))exit(2);
$root = realpath($argv[1] ?? '');
if (! $root || ! is_file($root.'/vendor/autoload.php')) exit(2);
$liveRoot=$environment==='dev'?realpath('/var/www/svs-laravel/current'):'/home/runcloud/webapps/ClubUnio'.ucfirst($environment);
if($copy===null&&$root!==$liveRoot)exit(2);
if($copy!==null&&!str_starts_with($root,$liveRoot.'/storage/framework/admissions-qa/'))exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Account, Member, Registration, Tenant};
use App\ClubUnio\Services\{AdmissionContributionService, ContributionInvoiceService, MemberService, RegistrationDataService, RegistrationProcessForms, RegistrationProcessService};
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};
use Illuminate\Validation\ValidationException;

if($copy!==null){DB::purge('clubunio');config(['database.connections.clubunio.database'=>$copy,'database.connections.clubunio.url'=>null]);}
$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== ($copy??'clubunio_'.$environment)
    || $db->selectOne('SELECT current_user AS name')->name !== 'clubunio_'.$environment.'_app'
    || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
config(['cache.default'=>'array']);
$checks=[]; $failed=false;
$assert=function ($ok,$key) use (&$checks) { if (!$ok) throw new LogicException($key); $checks[]=$key; };
$reject=function (callable $call,$key) use ($assert) { try { $call(); } catch (ValidationException|Symfony\Component\HttpKernel\Exception\HttpException $e) { $assert(true,$key); return; } $assert(false,$key); };
$db->beginTransaction();
try {
    $tenant=Tenant::create(['slug'=>'admission-qa-'.bin2hex(random_bytes(6)),'name'=>'Synthetic admissions QA']);
    config(['clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[$tenant->id]]);
    $account=function($role) use($db,$tenant) { $a=new Account; $a->forceFill(['username'=>bin2hex(random_bytes(8)).'@example.invalid','display_name'=>'Synthetic '.$role,'password'=>bcrypt(bin2hex(random_bytes(16))),'active'=>true,'api_only'=>false])->save();
        $db->table('clubunio.tenant_accounts')->insert(['tenant_id'=>$tenant->id,'account_id'=>$a->id,'role'=>$role,'portal_enabled'=>true]); return $a; };
    $admin=$account('admin'); $coach=$account('trainer'); $lead=$account('technical_lead');
    $insert=fn($table,$values)=>$db->table('clubunio.'.$table)->insertGetId(['tenant_id'=>$tenant->id,'active'=>true]+$values);
    $country=$insert('countries',['code'=>'CH','iso3'=>'CHE','name'=>'Synthetic country']);
    $gender=$insert('genders',['code'=>'qa','name'=>'Synthetic gender']);
    $type=$insert('member_types',['code'=>'qa','name'=>'Synthetic type']);
    $status=$insert('member_statuses',['code'=>'qa','name'=>'Synthetic member','restores_membership'=>true]);
    foreach(['submitted','review','trial','accepted','rejected','pool'] as $key) $insert('registration_statuses',['code'=>$key,'name'=>'Synthetic '.$key,'workflow_key'=>$key]);
    $season=$insert('seasons',['name'=>'Synthetic season','starts_on'=>now('Europe/Zurich')->startOfYear()->toDateString(),'ends_on'=>now('Europe/Zurich')->endOfYear()->toDateString()]);
    $teamId=$insert('teams',['name'=>'Synthetic team']);
    $team=$insert('team_seasons',['team_id'=>$teamId,'season_id'=>$season,'label'=>'Synthetic team / season']);
    foreach([[$coach,101,'Coach'],[$lead,102,'Lead']] as [$a,$number,$name]) {
        $m=new Member; $m->forceFill(['tenant_id'=>$tenant->id,'member_number'=>$number,'first_name'=>'Synthetic','last_name'=>$name,'birth_date'=>'1990-01-01','status_id'=>$status,'type_id'=>$type])->save();
        $db->table('clubunio.account_member_links')->insert(['tenant_id'=>$tenant->id,'account_id'=>$a->id,'member_id'=>$m->id,'kind'=>'self','state'=>'approved','source'=>'admission_qa']);
        if($a->id===$coach->id) { $function=$insert('staff_functions',['code'=>'TRAINER','name'=>'Trainer']); $insert('team_staff',['team_season_id'=>$team,'member_id'=>$m->id,'staff_function_id'=>$function]); }
        else { $leadMember=$m->id; $insert('technical_leads',['team_season_id'=>$team,'member_id'=>$m->id]); }
    }
    $service=app(RegistrationProcessService::class);
    $service->configure($admin,$tenant,['revision'=>0,'enabled'=>true,'license_required'=>true]);
    $db->table('clubunio.message_templates')->where('tenant_id',$tenant->id)->update(['active'=>false]);
    $r=app(RegistrationDataService::class)->save($admin,$tenant,null,['first_name'=>'Synthetic','last_name'=>'Applicant','birth_date'=>'2000-01-01','email'=>'synthetic@example.invalid',
        'street'=>'Fixture','house_number'=>'1','postal_code'=>'0000','city'=>'Fixture','country_id'=>$country,'nationality_id'=>$country,'gender_id'=>$gender,'representatives'=>[],'billing_recipient_key'=>'self']);
    $assert($service->managed($r),'new_application_tracked');
    $command=function($action,$extra=[],$actor=null) use($service,$admin,$tenant,$r) { $facts=$service->view($actor??$admin,$tenant,$r->id);
        return $service->transition($actor??$admin,$tenant,$r->id,$extra+['action'=>$action,'revision'=>$facts['process']['revision'],'registration_revision'=>$facts['registration_revision'],'reason'=>'Synthetic reviewed decision only']); };
    $command('assign',['team_season_id'=>$team,'technical_lead_member_id'=>$leadMember]);
    $reject(fn()=>$command('accept',['member_type_id'=>$type]),'premature_acceptance_blocked');
    $facts=$service->view($admin,$tenant,$r->id);
    $facts=$service->saveTrial($admin,$tenant,$r->id,['revision'=>$facts['process']['revision'],'registration_revision'=>$facts['registration_revision'],'reason'=>'Synthetic trial completed',
        'starts_at'=>now()->subDays(2)->toIso8601String(),'ends_at'=>now()->subDays(2)->addHour()->toIso8601String(),'state'=>'attended']);
    $trial=$facts['trials'][0];
    $service->feedback($coach,$tenant,$r->id,['revision'=>$facts['process']['revision'],'registration_revision'=>$facts['registration_revision'],
        'trial_id'=>$trial['id'],'trial_revision'=>$trial['revision'],'feedback_revision'=>0,'outcome'=>'recommend','note'=>'Synthetic positive coach assessment']);
    $command('recommend',[],$lead);
    $assert(Registration::findOrFail($r->id)->member_id===null,'sporting_approval_does_not_create_member');
    $reject(fn()=>$command('accept',['member_type_id'=>$type],$lead),'technical_lead_cannot_accept');
    $command('consent',['applicant_consent'=>'confirmed','consent_source'=>'applicant']);
    $command('entry',['agreed_entry_on'=>now('Europe/Zurich')->toDateString()]);
    foreach(['de','en'] as $locale) { app()->setLocale($locale); $form=app(RegistrationProcessForms::class)->get($admin,$tenant,$r->id,'accept'); $assert(count($form['fields'])>=4 && $form['label']!== 'registration_process.actions.accept',$locale.'_acceptance_form'); }
    $facts=$command('accept',['member_type_id'=>$type,'billing_recipient_key'=>'self']);
    $member=Member::findOrFail($facts['process']['member_id']);
    $assert($facts['process']['stage']==='accepted' && $member->status_id===$status && !$member->exit_date,'member_created_only_after_final_acceptance');
    $assert($db->table('clubunio.team_players')->where('tenant_id',$tenant->id)->where('member_id',$member->id)->where('team_season_id',$team)->count()===1,'team_assignment_once');
    $assert($db->table('clubunio.invoices')->where('tenant_id',$tenant->id)->count()===0,'acceptance_creates_no_invoice');
    $fees=app(AdmissionContributionService::class);
    $reject(fn()=>$fees->assertBillable($tenant,$member->id,$season),'licence_gate_before_contribution');
    $reject(fn()=>$command('license',['license_state'=>'confirmed']),'licence_evidence_required');
    $command('license',['license_state'=>'confirmed','license_reference'=>'SYNTHETIC-NOT-AN-SFV-LICENCE']);
    $reject(fn()=>$fees->assertBillable($tenant,$member->id,$season),'explicit_contribution_approval_required');
    $fees->policy($admin,$tenant,['season_id'=>$season,'revision'=>0,'reduced_from'=>now('Europe/Zurich')->startOfYear()->addMonths(6)->toDateString(),'reduced_percent'=>50,'family_mode'=>'strongest']);
    $facts=$service->view($admin,$tenant,$r->id);
    $fees->approve($admin,$tenant,$r->id,['revision'=>0,'process_revision'=>$facts['process']['revision'],'mode'=>'cooperation','partner_name'=>'Synthetic partner club','reason'=>'Synthetic season-specific cooperation']);
    $context=$fees->context($tenant,$member->id,$season);
    $assert($fees->calculation($context,30000,0,false)['net_cents']===0,'cooperation_zero_contribution');
    $assert(!$member->fresh()->free_membership,'no_permanent_free_membership');
    $assert($fees->context($tenant,$member->id,$season+100000000)===null,'cooperation_season_scope');
    $fees->approve($admin,$tenant,$r->id,['revision'=>1,'process_revision'=>$facts['process']['revision'],'mode'=>'percentage','percentage'=>50,'reason'=>'Synthetic explicit half-season fee']);
    $price=$insert('contribution_prices',['name'=>'Synthetic annual contribution','amount'=>'300.00']);
    $insert('contribution_rules',['season_id'=>$season,'price_id'=>$price,'gender_id'=>$gender,'year_from'=>1990,'year_to'=>2010]);
    $insert('invoice_categories',['code'=>'contribution','name'=>'Synthetic contribution']);
    $insert('invoice_line_statuses',['code'=>'P','name'=>'Synthetic pending']);
    $insert('invoice_workflow_statuses',['code'=>'draft','name'=>'Synthetic draft']);
    $billing=app(ContributionInvoiceService::class);
    $preview=$billing->preview($admin,$tenant,$member->id,$season);
    $assert($preview['gross_cents']===30000 && $preview['net_cents']===15000,'half_season_calculation_exact_cents');
    $invoice=$billing->create($admin,$tenant,$member->id,$season,$preview['fingerprint']);
    $again=$billing->create($admin,$tenant,$member->id,$season,$preview['fingerprint']);
    $assert($again->id===$invoice->id && $db->table('clubunio.invoices')->where('tenant_id',$tenant->id)->count()===1,'contribution_invoice_idempotent');
    $reject(fn()=>$fees->approve($admin,$tenant,$r->id,['revision'=>2,'process_revision'=>$facts['process']['revision'],'mode'=>'percentage','percentage'=>100,'reason'=>'Synthetic already invoiced change']),'existing_invoice_never_recalculated_silently');
    $fees->policy($admin,$tenant,['season_id'=>$season,'revision'=>1,'reduced_from'=>now('Europe/Zurich')->startOfYear()->addMonths(6)->toDateString(),'reduced_percent'=>50,'family_mode'=>'strongest']);
    $assert((int)$db->table('clubunio.admission_contribution_policies')->where('tenant_id',$tenant->id)->where('season_id',$season)->value('revision')===1,'unchanged_policy_keeps_revision');
    $fees->policy($admin,$tenant,['season_id'=>$season,'revision'=>1,'reduced_from'=>now('Europe/Zurich')->startOfYear()->addMonths(6)->toDateString(),'reduced_percent'=>40,'family_mode'=>'strongest']);
    $fees->assertInvoice($tenant,$invoice);
    $assert(true,'existing_invoice_keeps_approved_calculation_after_policy_change');
    $line=$db->table('clubunio.invoice_lines')->where('tenant_id',$tenant->id)->where('invoice_id',$invoice->id)->where('contribution',true)->first();
    $db->table('clubunio.invoice_lines')->where('id',$line->id)->update(['net_amount'=>'300.00','discount'=>'0.00']);
    $reject(fn()=>$fees->assertInvoice($tenant,$invoice),'manual_amount_change_cannot_bypass_approval');
    $db->table('clubunio.invoice_lines')->where('id',$line->id)->update(['net_amount'=>$line->net_amount,'discount'=>$line->discount,'contribution'=>false]);
    $reject(fn()=>$fees->assertInvoice($tenant,$invoice),'removing_contribution_flag_cannot_bypass_approval');
    $db->table('clubunio.invoice_lines')->where('id',$line->id)->update(['contribution'=>true]);
    $command('license',['license_state'=>'needs_info','license_note'=>'Synthetic missing evidence']);
    $reject(fn()=>$fees->assertInvoice($tenant,$invoice),'licence_recheck_before_financial_release');
    $reject(fn()=>$command('accept',['member_type_id'=>$type]),'duplicate_acceptance_blocked');
    $assert($db->table('clubunio.members')->where('tenant_id',$tenant->id)->count()===3,'no_duplicate_member');

    // The same real services must admit minors only with current legal evidence.
    $relation=$insert('representative_relation_types',['code'=>'qa_parent','name_de'=>'Synthetic parent','name_en'=>'Synthetic parent']);
    $guardianKey=(string)\Illuminate\Support\Str::uuid();
    $guardian=['client_key'=>$guardianKey,'kind'=>'person','name'=>'Synthetic Guardian','email'=>'guardian@example.invalid',
        'relation_type_id'=>$relation,'is_legal'=>true,'login_enabled'=>false];
    $minorInput=['first_name'=>'Synthetic','last_name'=>'Minor','birth_date'=>'2015-01-01','email'=>'minor@example.invalid',
        'street'=>'Fixture','house_number'=>'1','postal_code'=>'0000','city'=>'Fixture','country_id'=>$country,'nationality_id'=>$country,'gender_id'=>$gender,
        'representatives'=>[$guardian],'billing_recipient_key'=>'representative:'.$guardianKey];
    $reject(fn()=>app(RegistrationDataService::class)->save($admin,$tenant,null,array_replace($minorInput,['representatives'=>[]])), 'minor_requires_legal_representative_at_intake');
    $minor=app(RegistrationDataService::class)->save($admin,$tenant,null,$minorInput);
    $minorCommand=function($action,$extra=[],$actor=null)use($service,$admin,$tenant,$minor){
        $facts=$service->view($actor??$admin,$tenant,$minor->id);
        return $service->transition($actor??$admin,$tenant,$minor->id,$extra+['action'=>$action,'revision'=>$facts['process']['revision'],
            'registration_revision'=>$facts['registration_revision'],'reason'=>'Synthetic U18 acceptance evidence']);
    };
    $minorCommand('assign',['team_season_id'=>$team,'technical_lead_member_id'=>$leadMember]);
    $facts=$service->view($admin,$tenant,$minor->id);
    $facts=$service->saveTrial($admin,$tenant,$minor->id,['revision'=>$facts['process']['revision'],'registration_revision'=>$facts['registration_revision'],
        'reason'=>'Synthetic minor attendance','starts_at'=>now()->subDays(2)->toIso8601String(),'ends_at'=>now()->subDays(2)->addHour()->toIso8601String(),'state'=>'attended']);
    $trial=$facts['trials'][0];
    $service->feedback($coach,$tenant,$minor->id,['revision'=>$facts['process']['revision'],'registration_revision'=>$facts['registration_revision'],
        'trial_id'=>$trial['id'],'trial_revision'=>$trial['revision'],'feedback_revision'=>0,'outcome'=>'recommend','note'=>'Synthetic minor coach assessment']);
    $minorCommand('recommend',[],$lead);
    $minorCommand('entry',['agreed_entry_on'=>now('Europe/Zurich')->toDateString()]);
    $reject(fn()=>$minorCommand('accept',['member_type_id'=>$type]),'minor_cannot_be_accepted_without_consent');
    $reject(fn()=>$minorCommand('consent',['applicant_consent'=>'confirmed','consent_source'=>'applicant']),'minor_self_consent_rejected');
    $reject(fn()=>$minorCommand('consent',['applicant_consent'=>'confirmed','consent_source'=>'representative','consent_representative_key'=>(string)\Illuminate\Support\Str::uuid()]),'unknown_guardian_consent_rejected');
    $minorCommand('consent',['applicant_consent'=>'confirmed','consent_source'=>'representative','consent_representative_key'=>$guardianKey]);
    $facts=$minorCommand('accept',['member_type_id'=>$type,'billing_recipient_key'=>'representative:'.$guardianKey]);
    $child=Member::findOrFail($facts['process']['member_id']);
    $assert($facts['process']['stage']==='accepted','minor_final_acceptance_with_legal_consent');
    $assert($db->table('clubunio.member_representatives')->where('tenant_id',$tenant->id)->where('member_id',$child->id)->where('is_legal',true)->exists(),'minor_canonical_guardian_transferred');
    $assert($db->table('clubunio.team_players')->where('tenant_id',$tenant->id)->where('member_id',$child->id)->where('team_season_id',$team)->count()===1,'minor_team_assignment_once');
    $assert($db->table('clubunio.invoices')->where('tenant_id',$tenant->id)->count()===1,'minor_acceptance_has_no_automatic_invoice');
    $assert(Http::recorded()->isEmpty() && Queue::pushedJobs()===[] && Notification::sentNotifications()===[],'no_outbound_delivery');
} catch(Throwable $e) {
    $failed=true;
    fwrite(STDERR,json_encode(['class'=>$e::class,'line'=>$e->getLine(),'check'=>$e instanceof LogicException?$e->getMessage():null,
        'fields'=>$e instanceof ValidationException?array_keys($e->errors()):null,'sqlstate'=>$e instanceof Illuminate\Database\QueryException?($e->errorInfo[0]??null):null,
        'trace'=>array_map(fn($f)=>[basename($f['file']??''),$f['line']??0,($f['class']??'').'::'.($f['function']??'')],array_slice($e->getTrace(),0,12))]).PHP_EOL);
} finally { while($db->transactionLevel()) $db->rollBack(); }
$persisted=isset($tenant) ? $db->table('clubunio.tenants')->where('id',$tenant->id)->count() : 0;
if(isset($tenant))foreach(['registrations','members','registration_processes','team_players','invoices'] as $table){
    $persisted+=$db->table('clubunio.'.$table)->where('tenant_id',$tenant->id)->count();
}
if($persisted)$failed=true;else $checks[]='rollback_leaves_no_durable_fixture';
echo json_encode(['target'=>$environment,'checks'=>$checks,'failed'=>$failed,'rollback'=>true,'persistent_fixture_rows'=>$persisted,'outbound'=>0],JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed?1:0);
