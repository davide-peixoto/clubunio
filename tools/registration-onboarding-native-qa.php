<?php
// Explicit native release checks. Read-only business verification, no delivery or account creation.
if (PHP_SAPI !== 'cli' || !in_array($argv[2] ?? '', ['dev','stage','prod'], true)) exit(2);
$root = realpath($argv[1]); $env = $argv[2];
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http,Mail};
use App\ClubUnio\Models\{Account,Registration,RegistrationProcess,Tenant};
use App\ClubUnio\Services\{RegistrationApplicantService,RegistrationProcessService,TestOutboxDispatcher,AdmissionContributionService};
$db=DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_'.$env) exit(3);
$compiled=sys_get_temp_dir().'/clubunio-onboarding-qa-'.$env;
if(!is_dir($compiled)&&!mkdir($compiled,0700,true))exit(4);
config(['view.compiled'=>$compiled]);
$checks=0; $check=function($ok)use(&$checks){if(!$ok)throw new RuntimeException('Native onboarding invariant failed at '.($checks+1));$checks++;};
Http::preventStrayRequests(); Mail::fake();
$check(config('clubunio-registration-onboarding.enabled') === true);
$check(config('clubunio-registration-onboarding.send_enabled') === false);
$check(config('clubunio-registration-onboarding.messages_enabled') === false);
$check(config('clubunio-registration-onboarding.test_only') === true);
$check(config('clubunio-registration-onboarding.test_recipients') === ['admin@svsissach.ch']);
$check(app(RegistrationApplicantService::class)->dispatch() === ['sent'=>0,'attention'=>0]);
$check(app(TestOutboxDispatcher::class)->dispatch('registration_events') === ['accepted'=>0,'failed'=>0]);
$counts=[];
foreach(config('clubunio-registration-onboarding.tenant_ids') as $tenantId){
 $tenant=Tenant::findOrFail($tenantId);
 $n=$db->table('clubunio.registrations')->where('tenant_id',$tenantId)->count();
 $p=$db->table('clubunio.registration_processes')->where('tenant_id',$tenantId)->count();$check($p===$n);
 $accepted=$db->table('clubunio.registrations as r')->join('clubunio.registration_statuses as s',fn($q)=>$q->on('s.tenant_id','=','r.tenant_id')->on('s.id','=','r.status_id'))
 ->where('r.tenant_id',$tenantId)->where(fn($q)=>$q->whereNotNull('r.accepted_at')->orWhere('s.workflow_key','accepted'))->pluck('r.id');
 $closed=RegistrationProcess::where('tenant_id',$tenantId)->whereIn('registration_id',$accepted)->get();
 $check($closed->count()===$accepted->count());$check($closed->every(fn($r)=>$r->stage==='accepted'&&$r->completed_at&&$r->completion_source==='historical_accepted'));
 $check((bool)$db->table('clubunio.registration_process_policies')->where('tenant_id',$tenantId)->value('enabled'));
 $actor=Account::where('active',true)->whereIn('id',$db->table('clubunio.tenant_accounts')->where('tenant_id',$tenantId)->whereIn('role',['admin','office'])->select('account_id'))->firstOrFail();
 $example=$closed->first();
 if($example){
  $registration=Registration::withoutGlobalScopes()->where('tenant_id',$tenantId)->findOrFail($example->registration_id);
  foreach(['start','assign','license','contribution','accept','reopen']as$action)$check(!app(RegistrationProcessService::class)->available($actor,$tenant,$registration,$example,$action));
  $facts=app(RegistrationProcessService::class)->view($actor,$tenant,$registration->id);$check($facts['allowed_actions']===[]);
  foreach(['de','en']as$locale){app()->setLocale($locale);$html=view('clubunio.registration-process',compact('facts'))->render();$check(str_contains($html,trans('registration_onboarding.historical_completed')));}
 }
 $counts[]=['tenant_id'=>$tenantId,'registrations'=>$n,'processes'=>$p,'completed'=>$closed->count()];
}
$check($db->table('clubunio.registration_applicant_invitations')->whereIn('tenant_id',config('clubunio-registration-onboarding.tenant_ids'))->count()===0);
$check(Http::recorded()->isEmpty());
$check(Mail::sent(\Illuminate\Mail\Mailable::class)->isEmpty());
$check(Mail::queued(\Illuminate\Mail\Mailable::class)->isEmpty());
echo json_encode(['checks'=>$checks,'counts'=>$counts,'outbound'=>0,'new_accounts'=>0,'failed'=>false],JSON_THROW_ON_ERROR).PHP_EOL;
