<?php
// Synthetic fixtures on a restored Stage copy, all rolled back; no real HTTP.
if (PHP_SAPI !== 'cli') exit(2);
[$script,$root,$home,$database] = $argv;
if (!preg_match('/^clubunio_identity_qa_[a-f0-9]{12}$/D',$database)) exit(3);
$loader = require $root.'/vendor/autoload.php';
$classmap = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($home.'/files/app',FilesystemIterator::SKIP_DOTS)) as $file) {
    $source=file_get_contents($file->getPathname());
    if (preg_match('/namespace\s+([^;]+);/',$source,$ns) && preg_match('/(?:final\s+)?class\s+(\w+)/',$source,$cl)) $classmap[$ns[1].'\\'.$cl[1]]=$file->getPathname();
}
$loader->addClassMap($classmap);
$app = require $root.'/bootstrap/app.php';
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class,function () use ($database,$home) {
    $connection=config('clubunio.connection');$connection['database']=$database;
    config(['clubunio.connection'=>$connection,'database.connections.clubunio'=>$connection,
        'clubunio-verein-oidc.automatic_identity_tenant_ids'=>[3], 'cache.default'=>'array','mail.default'=>'array','session.driver'=>'array',
        'view.compiled'=>$home.'/compiled']);
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) use ($home) { file_put_contents($home.'/qa-private-error.log',(string)$e);fwrite(STDERR,"Native identity QA failed; inspect private log.\n");exit(1); });
use App\ClubUnio\Models\{Account,Member,Tenant};
use App\ClubUnio\Services\AutomaticClubIdentity;
use Illuminate\Support\Facades\{Crypt,DB,Http,Mail,Queue};
$db=DB::connection('clubunio');
if ($db->selectOne('select current_database() as n')->n !== $database) exit(4);
Http::preventStrayRequests();Http::fake(fn () => throw new RuntimeException('Unexpected provider transport'));
Mail::fake();Queue::fake();$app['translation.loader']->addPath($home.'/files/lang');
$checks=0;$check=function ($ok) use (&$checks) { if (!$ok) throw new RuntimeException('Identity native check '.($checks+1).' failed');$checks++; };
$db->beginTransaction();
try {
    $tenant=Tenant::findOrFail(3);$check($tenant->slug==='sv-sissach-refresh');
    $suffix=bin2hex(random_bytes(6));$email='identity-qa-'.$suffix.'@example.invalid';
    $a=new Account;$a->forceFill(['username'=>$email,'display_name'=>'Synthetic Identity','password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_BCRYPT,['cost'=>4]),'active'=>false,'api_only'=>false])->save();
    $membership=$db->table('clubunio.tenant_accounts')->insertGetId(['tenant_id'=>3,'account_id'=>$a->id,'role'=>'member','portal_enabled'=>false]);
    $issuer=config('clubunio-verein-oidc.issuer');$subject=(string) Illuminate\Support\Str::uuid();
    $db->table('clubunio.keycloak_account_links')->insert(['issuer'=>$issuer,'subject'=>$subject,'account_id'=>$a->id]);
    $db->table('clubunio.mobile_identity_challenges')->insert(['id'=>(string) Illuminate\Support\Str::uuid(),'tenant_id'=>3,'account_id'=>$a->id,'purpose'=>'register',
        'request_key'=>(string) Illuminate\Support\Str::uuid(),'request_fingerprint'=>hash('sha256',random_bytes(32)),'email_hash'=>hash('sha256',random_bytes(32)),
        'secret_hash'=>hash('sha256',random_bytes(32)),'state'=>'completed','delivery_state'=>'sent','expires_at'=>now()->addDay(),'completed_at'=>now()]);
    $db->table('clubunio.object_changes')->insert(['tenant_id'=>3,'actor_id'=>$a->id,'object_type'=>'accounts','object_id'=>$a->id,'after_value'=>json_encode(['event'=>'keycloak_app_registration'])]);
    $m=new Member;$m->forceFill(['tenant_id'=>3,'first_name'=>'Synthetic','last_name'=>'Identity','email'=>$email,'birth_date'=>'1990-01-01'])->save();
    $season=$db->table('clubunio.seasons')->insertGetId(['tenant_id'=>3,'name'=>'Identity QA '.$suffix,'active'=>true,'starts_on'=>now()->subYear()->toDateString(),'ends_on'=>now()->addYear()->toDateString()]);
    $q=$db->table('clubunio.tenant_settings')->where('tenant_id',3)->where('area','general')->where('key','SaisonID');$check($q->count()===1);$q->update(['encrypted_value'=>Crypt::encryptString((string) $season)]);
    $team=$db->table('clubunio.teams')->insertGetId(['tenant_id'=>3,'name'=>'Identity QA '.$suffix,'active'=>true]);
    $ts=$db->table('clubunio.team_seasons')->insertGetId(['tenant_id'=>3,'team_id'=>$team,'season_id'=>$season,'label'=>'Identity QA '.$suffix,'active'=>true]);
    $function=$db->table('clubunio.staff_functions')->where('tenant_id',3)->where('code','TRAINER')->where('active',true)->value('id');
    if (!$function) $function=$db->table('clubunio.staff_functions')->insertGetId(['tenant_id'=>3,'code'=>'IDENTITY_QA_'.$suffix,'name'=>'Trainer','active'=>true]);
    $service=app(AutomaticClubIdentity::class);$claims=(object) ['iss'=>$issuer,'sub'=>$subject,'email'=>$email,'email_verified'=>true,'given_name'=>'Synthetic','family_name'=>'Identity',
        'iat'=>time(),'auth_time'=>time(),'exp'=>time()+300,'acr'=>config('clubunio-verein-oidc.mobile_mfa_acr')];
    $row=fn () => $db->table('clubunio.tenant_accounts')->where('id',$membership)->first();
    $links=fn () => $db->table('clubunio.account_member_links')->where('tenant_id',3)->where('account_id',$a->id);
    $check($service->candidates($tenant,'unknown-'.$suffix.'@example.invalid','Unknown','Identity')===null);
    $service->verifiedLogin($a,(object) (['email_verified'=>false]+(array) $claims));$check(!$a->fresh()->active);
    $service->verifiedLogin($a,(object) (['sub'=>'unbound-subject']+(array) $claims));$check(!$a->fresh()->active);
    $jsonRequest=fn ($data) => Illuminate\Http\Request::create('https://stage.clubunio.com/api/mobile/v1/session/security/pair','POST',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($data));
    $proofSecret=bin2hex(random_bytes(32));$pairing=app(App\ClubUnio\Http\KeycloakMobilePairingController::class);
    $pair=$pairing->pair($jsonRequest(['proof_hash'=>hash('sha256',$proofSecret),'native'=>true]),'begin')->getData(true)['data']+['native'=>true];
    $app->instance(App\ClubUnio\Services\KeycloakCodeExchange::class,new class($claims) {
        public function __construct(private object $claims) {}
        public function verify(...$args): object { return $this->claims; }
    });
    $session=$app['session']->driver('array');$state=bin2hex(random_bytes(32));
    $session->put('clubunio.oidc.pending',['state'=>$state,'expires'=>time()+120,'verifier'=>'synthetic','nonce'=>'synthetic','pair'=>$pair,
        'callback'=>'https://stage.clubunio.com/vereinslogin/oidc/callback','client'=>config('clubunio-verein-oidc.client'),'fresh_authentication'=>true]);
    $request=Illuminate\Http\Request::create('https://stage.clubunio.com/vereinslogin/oidc/callback?'.http_build_query(['state'=>$state,'code'=>'synthetic-code']));
    $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET','/',fn () => null))->name('clubunio.verein.oidc.callback'));$request->setLaravelSession($session);
    $response=app(App\ClubUnio\Http\PlatformOidcController::class)->callback($request,app(App\ClubUnio\Services\PlatformAdministrationService::class));
    $check(str_starts_with($response->getTargetUrl(),(config('clubunio-verein-oidc.mobile_callback_scheme')??'clubunio-auth').'://signin?'));
    parse_str(parse_url($response->getTargetUrl(),PHP_URL_QUERY),$return);$check(($return['pair']??null)===$pair['pair']&&strlen($return['return_secret']??'')===64);
    $check($a->fresh()->active);$check($row()->portal_enabled);$check($links()->where('kind','self')->where('state','approved')->value('member_id')===$m->id);
    $issued=$pairing->pair($jsonRequest(['pair'=>$pair['pair'],'proof'=>$proofSecret,'return_secret'=>$return['return_secret']]),'redeem')->getData(true)['data'];
    $check(in_array(3,array_column($issued['tenants'],'id'),true));
    $contextRequest=Illuminate\Http\Request::create('https://stage.clubunio.com/api/mobile/v1/context');$contextRequest->headers->set('Authorization','Bearer '.$issued['token']);
    $contextRequest->attributes->set('mobile.actor',app(App\ClubUnio\Mobile\MobileSessions::class)->authenticate($contextRequest));
    $context=app(App\ClubUnio\Mobile\MobileController::class)->context($contextRequest)->getData(true)['data'];$check(in_array(3,array_column($context['tenants'],'id'),true));
    $auditCount=$db->table('clubunio.object_changes')->where('actor_id',$a->id)->count();$service->verifiedLogin($a,$claims);$check($auditCount===$db->table('clubunio.object_changes')->where('actor_id',$a->id)->count());
    $staff=$db->table('clubunio.team_staff')->insertGetId(['tenant_id'=>3,'member_id'=>$m->id,'team_season_id'=>$ts,'staff_function_id'=>$function,'active'=>true]);
    $service->verifiedLogin($a,$claims);$check($row()->role==='trainer');
    $lead=$db->table('clubunio.technical_leads')->insertGetId(['tenant_id'=>3,'member_id'=>$m->id,'team_season_id'=>$ts,'active'=>true]);
    $service->verifiedLogin($a,$claims);$check($row()->role==='technical_lead');
    $db->table('clubunio.technical_leads')->where('id',$lead)->update(['active'=>false]);$service->verifiedLogin($a,$claims);$check($row()->role==='trainer');
    $db->table('clubunio.team_staff')->where('id',$staff)->update(['active'=>false]);$service->verifiedLogin($a,$claims);$check($row()->role==='member');
    $db->table('clubunio.clubhouse_grants')->insert(['tenant_id'=>3,'account_id'=>$a->id,'hours_write'=>true]);
    $grant=json_encode($db->table('clubunio.clubhouse_grants')->where('tenant_id',3)->where('account_id',$a->id)->first());
    $profile=$db->table('clubunio.access_profiles')->insertGetId(['tenant_id'=>3,'name'=>'Identity QA '.$suffix,'permissions'=>'[]','active'=>true]);
    foreach (['admin','office','profile'] as $role) {
        $db->table('clubunio.tenant_accounts')->where('id',$membership)->update(['role'=>$role,'access_profile_id'=>$role==='profile'?$profile:null,'portal_enabled'=>$role!=='profile']);
        $service->verifiedLogin($a,$claims);$check($row()->role===$role);
        if ($role==='profile') $check($row()->access_profile_id===$profile&&!$row()->portal_enabled);
    }
    $check($grant===json_encode($db->table('clubunio.clubhouse_grants')->where('tenant_id',3)->where('account_id',$a->id)->first()));
    $db->table('clubunio.tenant_accounts')->where('id',$membership)->update(['role'=>'member','access_profile_id'=>null,'portal_enabled'=>false]);$service->verifiedLogin($a,$claims);$check(!$row()->portal_enabled);
    $db->table('clubunio.tenant_accounts')->where('id',$membership)->update(['portal_enabled'=>true]);$a->refresh()->forceFill(['active'=>false])->save();$service->verifiedLogin($a,$claims);$check(!$a->fresh()->active);
    $a->refresh()->forceFill(['active'=>true])->save();$db->table('clubunio.members')->where('id',$m->id)->update(['exit_date'=>'2000-01-01']);$service->verifiedLogin($a,$claims);$check($links()->where('kind','self')->value('state')==='revoked');
    $db->table('clubunio.members')->where('id',$m->id)->update(['exit_date'=>null]);$service->verifiedLogin($a,$claims);$check($links()->where('kind','self')->value('state')==='approved');
    $db->table('clubunio.members')->where('id',$m->id)->update(['email'=>null,'first_name'=>'Child','birth_date'=>now()->subYears(10)->toDateString(),'mother_email'=>$email,'mother_name'=>'Synthetic Identity']);
    $service->verifiedLogin($a,$claims);$check($links()->where('kind','parent')->where('state','approved')->exists());
    $contact=$db->table('clubunio.canonical_contacts')->insertGetId(['tenant_id'=>3,'kind'=>'person','name'=>'Synthetic Identity','email'=>$email,'login_email'=>$email]);
    $relation=$db->table('clubunio.representative_relation_types')->where('tenant_id',3)->where('active',true)->value('id');$check($relation!==null);
    $rep=$db->table('clubunio.member_representatives')->insertGetId(['tenant_id'=>3,'member_id'=>$m->id,'contact_id'=>$contact,'relation_type_id'=>$relation,
        'state'=>'approved','approved_by'=>$a->id,'approved_at'=>now(),'login_enabled'=>true,'right_view'=>true]);
    $service->verifiedLogin($a,$claims);$check($links()->where('kind','parent')->value('representative_id')===$rep);
    $db->table('clubunio.member_representatives')->where('id',$rep)->update(['state'=>'revoked']);$check($service->candidates($tenant,$email,'Synthetic','Identity')===null);
    $b=new Account;$otherEmail='existing-'.$suffix.'@example.invalid';$otherSubject=(string) Illuminate\Support\Str::uuid();
    $b->forceFill(['username'=>$otherEmail,'display_name'=>'Known Identity','password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_BCRYPT,['cost'=>4]),'active'=>true,'api_only'=>false])->save();
    $db->table('clubunio.keycloak_account_links')->insert(['issuer'=>$issuer,'subject'=>$otherSubject,'account_id'=>$b->id]);
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id'=>1,'account_id'=>$b->id,'role'=>'office','portal_enabled'=>true]);
    $other=new Member;$other->forceFill(['tenant_id'=>3,'first_name'=>'Known','last_name'=>'Identity','email'=>$otherEmail,'birth_date'=>'1990-01-01'])->save();
    $otherClaims=(object) (['sub'=>$otherSubject,'email'=>$otherEmail,'given_name'=>'Known']+(array) $claims);
    $service->verifiedLogin($b,$otherClaims);
    $added=$db->table('clubunio.tenant_accounts')->where('tenant_id',3)->where('account_id',$b->id)->first();$check($added&&$added->role==='member'&&$added->portal_enabled);
    $check($db->table('clubunio.tenant_accounts')->where('tenant_id',1)->where('account_id',$b->id)->value('role')==='office');
    $check($db->table('clubunio.account_member_links')->where('tenant_id',3)->where('account_id',$b->id)->where('member_id',$other->id)->where('state','approved')->exists());
    $otherLink=fn () => $db->table('clubunio.account_member_links')->where('tenant_id',3)->where('account_id',$b->id)->where('member_id',$other->id);
    $otherLink()->update(['state'=>'pending','source'=>'legacy_candidate','reviewed_by'=>null]);$service->verifiedLogin($b,$otherClaims);$check($otherLink()->value('state')==='approved');
    $otherLink()->update(['state'=>'pending','reviewed_by'=>$b->id]);$service->verifiedLogin($b,$otherClaims);$check($otherLink()->value('state')==='pending');
    foreach (['de','en'] as $locale) {
        app()->setLocale($locale);$request=Illuminate\Http\Request::create('https://stage.clubunio.com/api/mobile/v1/public/identity/clubs/3/register','POST',[
            'email'=>'unknown-'.$suffix.'@example.invalid','first_name'=>'Unknown','last_name'=>'Identity','password'=>bin2hex(random_bytes(16)),'request_key'=>(string) Illuminate\Support\Str::uuid()]);
        $request->attributes->set('mobile.public.origin','https://stage.clubunio.com');$request->attributes->set('mobile.public.tenant',$tenant);
        $request->headers->set('Accept-Language',$locale);
        $before=Account::count();$response=app(App\ClubUnio\Mobile\MobileKeycloakRegistration::class)->register($request);
        $check($response['accepted']===true&&Account::count()===$before);$check($response['message']!== 'identity_registration.automatic_accepted');
    }
    $check(Http::recorded()->count()===0);
} finally { $db->rollBack(); }
echo json_encode(['native_checks'=>$checks,'rolled_back'=>true,'provider_requests'=>0,'target'=>'stage-copy','sql_role'=>$db->selectOne('select current_user as n')->n]).PHP_EOL;
