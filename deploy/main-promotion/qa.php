<?php
// Synthetic fixtures on a restored Stage copy, all rolled back; no real HTTP.
if (PHP_SAPI !== 'cli') exit(2);
[$script,$root,$home,$database] = $argv;
$manifest=json_decode(file_get_contents($home.'/qa-meta.json'),true,32,JSON_THROW_ON_ERROR);
$trace=fn ($stage)=>file_put_contents($home.'/qa-stage.txt',$stage);
$trace('bootstrap-start');
$tenantId=(int) $manifest['tenant_id'];$origin=$manifest['origin'];
if (!preg_match('/^clubunio_identity_qa_[a-f0-9]{12}$/D',$database)) exit($tenantId);
$loader = require $root.'/vendor/autoload.php';
$loader->setPsr4('App\\', [$root.'/app']);
foreach ($loader->getClassMap() as $name => $oldPath) {
    if (str_starts_with($name, 'App\\')) {
        $local=$root.'/app/'.str_replace('\\','/',substr($name,4)).'.php';
        if (is_file($local)) $loader->addClassMap([$name=>$local]);
    }
}
$classmap = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($home.'/files/app',FilesystemIterator::SKIP_DOTS)) as $file) {
    $source=file_get_contents($file->getPathname());
    if (preg_match('/namespace\s+([^;]+);/',$source,$ns) && preg_match('/(?:final\s+)?class\s+(\w+)/',$source,$cl)) $classmap[$ns[1].'\\'.$cl[1]]=$file->getPathname();
}
$loader->addClassMap($classmap);
$app = require $root.'/bootstrap/app.php';
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class,function () use ($database,$home,$tenantId,$root) {
    $connection=config('clubunio.connection');$connection['database']=$database;
    if(str_contains((string)($connection['host']??''),'127.0.0.1')) {
        $native=require $root.'/bootstrap/cache/config.php';$endpoint=$native['clubunio']['connection'];
        foreach(['host','port','sslmode','sslrootcert']as$key)$connection[$key]=$endpoint[$key];
    }
    config(['clubunio.connection'=>$connection,'database.connections.clubunio'=>$connection,
        'filesystems.disks.local.root'=>$home.'/qa-disk', 'filesystems.disks.public.root'=>$home.'/qa-public',
        'clubunio-verein-oidc.automatic_identity_tenant_ids'=>[$tenantId], 'cache.default'=>'array','mail.default'=>'array','session.driver'=>'array',
        'view.compiled'=>$home.'/compiled','view.paths'=>[$home.'/files/resources/views',$root.'/resources/views'],
        'logging.default'=>'null',
        'clubunio-mobile.public_identity.keycloak_registration_enabled'=>true]);
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$trace('identity-start');
set_exception_handler(function (Throwable $e) use ($home) { file_put_contents($home.'/qa-private-error.log',(string)$e);fwrite(STDERR,"Native identity QA failed; inspect private log.\n");exit(1); });
use App\ClubUnio\Models\{Account,Member,Tenant};
use App\ClubUnio\Services\AutomaticClubIdentity;
use Illuminate\Support\Facades\{Crypt,DB,Http,Mail,Queue};
$db=DB::connection('clubunio');
if ($db->selectOne('select current_database() as n')->n !== $database) exit(4);
Http::preventStrayRequests();Http::fake(fn () => throw new RuntimeException('Unexpected provider transport'));
Mail::fake();Queue::fake();$app['translation.loader']->addPath($home.'/files/lang');
$checks=0;$check=function ($ok) use (&$checks) { if (!$ok) throw new RuntimeException('Identity native check '.($checks+1).' failed');$checks++; };
$otherTenantId=(int) Tenant::where('id','!=',$tenantId)->value('id');if(!$otherTenantId)exit(8);
$db->beginTransaction();
try {
    $routes=new Illuminate\Routing\RouteCollection;
    foreach(app('router')->getRoutes()->getRoutes() as $existingRoute) $routes->add($existingRoute);
    app('router')->setRoutes($routes);app('url')->setRoutes($routes);
    Illuminate\Support\Facades\Route::get('/app/registration/return',App\ClubUnio\Http\RegistrationAppReturnController::class)->name('clubunio.registration.app-return');
    Illuminate\Support\Facades\Route::getRoutes()->refreshNameLookups();
    $bare=Illuminate\Http\Request::create($origin.'/vereinslogin/oidc/callback');
    $bare->setRouteResolver(fn ()=>(new Illuminate\Routing\Route('GET','/',fn()=>null))->name('clubunio.verein.oidc.callback'));
    $response=app(App\ClubUnio\Http\PlatformOidcController::class)->callback($bare,app(App\ClubUnio\Services\PlatformAdministrationService::class));
    $check(Illuminate\Http\Request::create($response->getTargetUrl())->hasValidRelativeSignature());
    foreach(['de','en'] as $locale) {
        $url=$origin.Illuminate\Support\Facades\URL::temporarySignedRoute('clubunio.registration.app-return',now()->addDay(),['locale'=>$locale,'club'=>$tenantId],absolute:false);
        $response=app(App\ClubUnio\Http\RegistrationAppReturnController::class)(Illuminate\Http\Request::create($url));
        $html=$response->getContent();$check($response->getStatusCode()===200&&str_contains($html,'://registration?origin=')&&str_contains($html,'club='.$tenantId));
        $check(str_contains($html,trans('identity_registration.return_signin',[],$locale))&&!str_contains($html,'return_secret'));
    }
    $tenant=Tenant::findOrFail($tenantId);$check(in_array($tenant->slug,['sv-sissach','sv-sissach-refresh'],true));
    $suffix=bin2hex(random_bytes(6));$email='identity-qa-'.$suffix.'@example.invalid';
    $a=new Account;$a->forceFill(['username'=>$email,'display_name'=>'Synthetic Identity','password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_BCRYPT,['cost'=>4]),'active'=>false,'api_only'=>false])->save();
    $membership=$db->table('clubunio.tenant_accounts')->insertGetId(['tenant_id'=>$tenantId,'account_id'=>$a->id,'role'=>'member','portal_enabled'=>false]);
    $issuer=config('clubunio-verein-oidc.issuer');$subject=(string) Illuminate\Support\Str::uuid();
    $db->table('clubunio.keycloak_account_links')->insert(['issuer'=>$issuer,'subject'=>$subject,'account_id'=>$a->id]);
    $db->table('clubunio.mobile_identity_challenges')->insert(['id'=>(string) Illuminate\Support\Str::uuid(),'tenant_id'=>$tenantId,'account_id'=>$a->id,'purpose'=>'register',
        'request_key'=>(string) Illuminate\Support\Str::uuid(),'request_fingerprint'=>hash('sha256',random_bytes(32)),'email_hash'=>hash('sha256',random_bytes(32)),
        'secret_hash'=>hash('sha256',random_bytes(32)),'state'=>'completed','delivery_state'=>'sent','expires_at'=>now()->addDay(),'completed_at'=>now()]);
    $db->table('clubunio.object_changes')->insert(['tenant_id'=>$tenantId,'actor_id'=>$a->id,'object_type'=>'accounts','object_id'=>$a->id,'after_value'=>json_encode(['event'=>'keycloak_app_registration'])]);
    $m=new Member;$m->forceFill(['tenant_id'=>$tenantId,'first_name'=>'Synthetic','last_name'=>'Identity','email'=>$email,'birth_date'=>'1990-01-01'])->save();
    $season=$db->table('clubunio.seasons')->insertGetId(['tenant_id'=>$tenantId,'name'=>'Identity QA '.$suffix,'active'=>true,'starts_on'=>now()->subYear()->toDateString(),'ends_on'=>now()->addYear()->toDateString()]);
    $q=$db->table('clubunio.tenant_settings')->where('tenant_id',$tenantId)->where('area','general')->where('key','SaisonID');$check($q->count()===1);$q->update(['encrypted_value'=>Crypt::encryptString((string) $season)]);
    $team=$db->table('clubunio.teams')->insertGetId(['tenant_id'=>$tenantId,'name'=>'Identity QA '.$suffix,'active'=>true]);
    $ts=$db->table('clubunio.team_seasons')->insertGetId(['tenant_id'=>$tenantId,'team_id'=>$team,'season_id'=>$season,'label'=>'Identity QA '.$suffix,'active'=>true]);
    $function=$db->table('clubunio.staff_functions')->where('tenant_id',$tenantId)->where('code','TRAINER')->where('active',true)->value('id');
    if (!$function) $function=$db->table('clubunio.staff_functions')->insertGetId(['tenant_id'=>$tenantId,'code'=>'IDENTITY_QA_'.$suffix,'name'=>'Trainer','active'=>true]);
    $service=app(AutomaticClubIdentity::class);$claims=(object) ['iss'=>$issuer,'sub'=>$subject,'email'=>$email,'email_verified'=>true,'given_name'=>'Synthetic','family_name'=>'Identity',
        'iat'=>time(),'auth_time'=>time(),'exp'=>time()+300,'acr'=>config('clubunio-verein-oidc.mobile_mfa_acr')];
    $row=fn () => $db->table('clubunio.tenant_accounts')->where('id',$membership)->first();
    $links=fn () => $db->table('clubunio.account_member_links')->where('tenant_id',$tenantId)->where('account_id',$a->id);
    $check($service->candidates($tenant,'unknown-'.$suffix.'@example.invalid','Unknown','Identity')===null);
    $service->verifiedLogin($a,(object) (['email_verified'=>false]+(array) $claims));$check(!$a->fresh()->active);
    $service->verifiedLogin($a,(object) (['sub'=>'unbound-subject']+(array) $claims));$check(!$a->fresh()->active);
    $jsonRequest=fn ($data) => Illuminate\Http\Request::create($origin.'/api/mobile/v1/session/security/pair','POST',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($data));
    $proofSecret=bin2hex(random_bytes(32));$pairing=app(App\ClubUnio\Http\KeycloakMobilePairingController::class);
    $pair=$pairing->pair($jsonRequest(['proof_hash'=>hash('sha256',$proofSecret),'native'=>true]),'begin')->getData(true)['data']+['native'=>true];
    $app->instance(App\ClubUnio\Services\KeycloakCodeExchange::class,new class($claims) {
        public function __construct(private object $claims) {}
        public function verify(...$args): object { return $this->claims; }
    });
    $session=$app['session']->driver('array');$state=bin2hex(random_bytes(32));
    $session->put('clubunio.oidc.pending',['state'=>$state,'expires'=>time()+120,'verifier'=>'synthetic','nonce'=>'synthetic','pair'=>$pair,
        'callback'=>$origin.'/vereinslogin/oidc/callback','client'=>config('clubunio-verein-oidc.client'),'fresh_authentication'=>true]);
    $request=Illuminate\Http\Request::create($origin.'/vereinslogin/oidc/callback?'.http_build_query(['state'=>$state,'code'=>'synthetic-code']));
    $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET','/',fn () => null))->name('clubunio.verein.oidc.callback'));$request->setLaravelSession($session);
    $response=app(App\ClubUnio\Http\PlatformOidcController::class)->callback($request,app(App\ClubUnio\Services\PlatformAdministrationService::class));
    $check(str_starts_with($response->getTargetUrl(),(config('clubunio-verein-oidc.mobile_callback_scheme')??'clubunio-auth').'://signin?'));
    parse_str(parse_url($response->getTargetUrl(),PHP_URL_QUERY),$return);$check(($return['pair']??null)===$pair['pair']&&strlen($return['return_secret']??'')===64);
    $check($a->fresh()->active);$check($row()->portal_enabled);$check($links()->where('kind','self')->where('state','approved')->value('member_id')===$m->id);
    $issued=$pairing->pair($jsonRequest(['pair'=>$pair['pair'],'proof'=>$proofSecret,'return_secret'=>$return['return_secret']]),'redeem')->getData(true)['data'];
    $check(in_array($tenantId,array_column($issued['tenants'],'id'),true));
    $contextRequest=Illuminate\Http\Request::create($origin.'/api/mobile/v1/context');$contextRequest->headers->set('Authorization','Bearer '.$issued['token']);
    $contextRequest->attributes->set('mobile.actor',app(App\ClubUnio\Mobile\MobileSessions::class)->authenticate($contextRequest));
    $context=app(App\ClubUnio\Mobile\MobileController::class)->context($contextRequest)->getData(true)['data'];$check(in_array($tenantId,array_column($context['tenants'],'id'),true));
    $auditCount=$db->table('clubunio.object_changes')->where('actor_id',$a->id)->count();$service->verifiedLogin($a,$claims);$check($auditCount===$db->table('clubunio.object_changes')->where('actor_id',$a->id)->count());
    $staff=$db->table('clubunio.team_staff')->insertGetId(['tenant_id'=>$tenantId,'member_id'=>$m->id,'team_season_id'=>$ts,'staff_function_id'=>$function,'active'=>true]);
    $service->verifiedLogin($a,$claims);$check($row()->role==='trainer');
    $lead=$db->table('clubunio.technical_leads')->insertGetId(['tenant_id'=>$tenantId,'member_id'=>$m->id,'team_season_id'=>$ts,'active'=>true]);
    $service->verifiedLogin($a,$claims);$check($row()->role==='technical_lead');
    $db->table('clubunio.technical_leads')->where('id',$lead)->update(['active'=>false]);$service->verifiedLogin($a,$claims);$check($row()->role==='trainer');
    $db->table('clubunio.team_staff')->where('id',$staff)->update(['active'=>false]);$service->verifiedLogin($a,$claims);$check($row()->role==='member');
    $db->table('clubunio.clubhouse_grants')->insert(['tenant_id'=>$tenantId,'account_id'=>$a->id,'hours_write'=>true]);
    $grant=json_encode($db->table('clubunio.clubhouse_grants')->where('tenant_id',$tenantId)->where('account_id',$a->id)->first());
    $profile=$db->table('clubunio.access_profiles')->insertGetId(['tenant_id'=>$tenantId,'name'=>'Identity QA '.$suffix,'permissions'=>'[]','active'=>true]);
    foreach (['admin','office','profile'] as $role) {
        $db->table('clubunio.tenant_accounts')->where('id',$membership)->update(['role'=>$role,'access_profile_id'=>$role==='profile'?$profile:null,'portal_enabled'=>$role!=='profile']);
        $service->verifiedLogin($a,$claims);$check($row()->role===$role);
        if ($role==='profile') $check($row()->access_profile_id===$profile&&!$row()->portal_enabled);
    }
    $check($grant===json_encode($db->table('clubunio.clubhouse_grants')->where('tenant_id',$tenantId)->where('account_id',$a->id)->first()));
    $db->table('clubunio.tenant_accounts')->where('id',$membership)->update(['role'=>'member','access_profile_id'=>null,'portal_enabled'=>false]);$service->verifiedLogin($a,$claims);$check(!$row()->portal_enabled);
    $db->table('clubunio.tenant_accounts')->where('id',$membership)->update(['portal_enabled'=>true]);$a->refresh()->forceFill(['active'=>false])->save();$service->verifiedLogin($a,$claims);$check(!$a->fresh()->active);
    $a->refresh()->forceFill(['active'=>true])->save();$db->table('clubunio.members')->where('id',$m->id)->update(['exit_date'=>'2000-01-01']);$service->verifiedLogin($a,$claims);$check($links()->where('kind','self')->value('state')==='revoked');
    $db->table('clubunio.members')->where('id',$m->id)->update(['exit_date'=>null]);$service->verifiedLogin($a,$claims);$check($links()->where('kind','self')->value('state')==='approved');
    $db->table('clubunio.members')->where('id',$m->id)->update(['email'=>null,'first_name'=>'Child','birth_date'=>now()->subYears(10)->toDateString(),'mother_email'=>$email,'mother_name'=>'Synthetic Identity']);
    $service->verifiedLogin($a,$claims);$check($links()->where('kind','parent')->where('state','approved')->exists());
    $contact=$db->table('clubunio.canonical_contacts')->insertGetId(['tenant_id'=>$tenantId,'kind'=>'person','name'=>'Synthetic Identity','email'=>$email,'login_email'=>$email]);
    $relation=$db->table('clubunio.representative_relation_types')->where('tenant_id',$tenantId)->where('active',true)->value('id');$check($relation!==null);
    $rep=$db->table('clubunio.member_representatives')->insertGetId(['tenant_id'=>$tenantId,'member_id'=>$m->id,'contact_id'=>$contact,'relation_type_id'=>$relation,
        'state'=>'approved','approved_by'=>$a->id,'approved_at'=>now(),'login_enabled'=>true,'right_view'=>true]);
    $service->verifiedLogin($a,$claims);$check($links()->where('kind','parent')->value('representative_id')===$rep);
    $db->table('clubunio.member_representatives')->where('id',$rep)->update(['state'=>'revoked']);$check($service->candidates($tenant,$email,'Synthetic','Identity')===null);
    $b=new Account;$otherEmail='existing-'.$suffix.'@example.invalid';$otherSubject=(string) Illuminate\Support\Str::uuid();
    $b->forceFill(['username'=>$otherEmail,'display_name'=>'Known Identity','password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_BCRYPT,['cost'=>4]),'active'=>true,'api_only'=>false])->save();
    $db->table('clubunio.keycloak_account_links')->insert(['issuer'=>$issuer,'subject'=>$otherSubject,'account_id'=>$b->id]);
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id'=>$otherTenantId,'account_id'=>$b->id,'role'=>'office','portal_enabled'=>true]);
    $other=new Member;$other->forceFill(['tenant_id'=>$tenantId,'first_name'=>'Known','last_name'=>'Identity','email'=>$otherEmail,'birth_date'=>'1990-01-01'])->save();
    $otherClaims=(object) (['sub'=>$otherSubject,'email'=>$otherEmail,'given_name'=>'Known']+(array) $claims);
    $service->verifiedLogin($b,$otherClaims);
    $added=$db->table('clubunio.tenant_accounts')->where('tenant_id',$tenantId)->where('account_id',$b->id)->first();$check($added&&$added->role==='member'&&$added->portal_enabled);
    $check($db->table('clubunio.tenant_accounts')->where('tenant_id',$otherTenantId)->where('account_id',$b->id)->value('role')==='office');
    $check($db->table('clubunio.account_member_links')->where('tenant_id',$tenantId)->where('account_id',$b->id)->where('member_id',$other->id)->where('state','approved')->exists());
    $otherLink=fn () => $db->table('clubunio.account_member_links')->where('tenant_id',$tenantId)->where('account_id',$b->id)->where('member_id',$other->id);
    $otherLink()->update(['state'=>'pending','source'=>'legacy_candidate','reviewed_by'=>null]);$service->verifiedLogin($b,$otherClaims);$check($otherLink()->value('state')==='approved');
    $otherLink()->update(['state'=>'pending','reviewed_by'=>$b->id]);$service->verifiedLogin($b,$otherClaims);$check($otherLink()->value('state')==='pending');
    foreach (['de','en'] as $locale) {
        app()->setLocale($locale);$request=Illuminate\Http\Request::create($origin.'/api/mobile/v1/public/identity/clubs/'.$tenantId.'/register','POST',[
            'email'=>'unknown-'.$suffix.'@example.invalid','first_name'=>'Unknown','last_name'=>'Identity','password'=>bin2hex(random_bytes(16)),'request_key'=>(string) Illuminate\Support\Str::uuid()]);
        $request->attributes->set('mobile.public.origin',$origin);$request->attributes->set('mobile.public.tenant',$tenant);
        $request->headers->set('Accept-Language',$locale);
        $before=Account::count();$response=app(App\ClubUnio\Mobile\MobileKeycloakRegistration::class)->register($request);
        $check($response['accepted']===true&&Account::count()===$before);$check($response['message']!== 'identity_registration.automatic_accepted');
    }
    $check(Http::recorded()->count()===0);
} finally { $db->rollBack(); }
$identityChecks=$checks;
$trace('identity-complete');
$check(config('auth.providers.clubunio_users.driver')==='clubunio-account');
$spec=app(App\ClubUnio\Api\ApiDocumentation::class)->specification([]);
$schema=$spec['components']['schemas'];
$check($schema['website_organisation']['properties']['data']['items']['properties']['role']['type']==='string');
$check($schema['website_teams']['properties']['data']['items']['properties']['players']['type']==='array');
$check(in_array('team_id',array_column($spec['paths']['/website/teams']['get']['parameters'],'name'),true));
$check($schema['website_training_times']['properties']['data']['items']['properties']['hall']['type']==='string');
$create=function ($class,$data) { $r=new $class;$r->forceFill($data)->save();return $r; };
$db->beginTransaction();
try {
    $trace('feeds-start');
    $t=$create(Tenant::class,['name'=>'Main deployment fixture','slug'=>'main-qa-'.bin2hex(random_bytes(6))]);
    $other=$create(Tenant::class,['name'=>'Other deployment fixture','slug'=>'main-qa-'.bin2hex(random_bytes(6))]);
    $owned=fn ($class,$data)=>$create($class,$data+['tenant_id'=>$t->id]);
    $season=$owned(App\ClubUnio\Models\Season::class,['name'=>'Main QA','active'=>true,'legacy_id'=>99100]);
    $owned(App\ClubUnio\Models\Setting::class,['area'=>'general','key'=>'SaisonID','label'=>'Season','value_type'=>'integer','enabled'=>true,'encrypted_value'=>Crypt::encryptString('99100')]);
    $team=$owned(App\ClubUnio\Models\Team::class,['name'=>'Public team','description'=>'Display label','legacy_id'=>100,'sfv_team_id'=>32198,'active'=>true]);
    $ts=$owned(App\ClubUnio\Models\TeamSeason::class,['team_id'=>$team->id,'season_id'=>$season->id,'label'=>'Public','active'=>true]);
    $member=$owned(Member::class,['first_name'=>'Synthetic','last_name'=>'Person','email'=>'private@example.invalid']);
    $archived=$owned(Member::class,['first_name'=>'Hidden','last_name'=>'Archived','archived_at'=>now()]);
    foreach ([$member,$archived] as $person) $owned(App\ClubUnio\Models\TeamPlayer::class,['team_season_id'=>$ts->id,'member_id'=>$person->id,'active'=>true]);
    $owned(App\ClubUnio\Models\TeamStaff::class,['team_season_id'=>$ts->id,'member_id'=>$member->id,'active'=>true]);
    $teams=app(App\ClubUnio\Services\WebsiteTeamData::class);
    $check($teams->season($t)->id===$season->id);$check($teams->season($other)===null);
    $data=$teams->team($ts->fresh(['team','season']),$t,true);
    $check(count($data['players'])===1);$check($data['players'][0]['name']==='Synthetic P.');
    $check(count($data['staff'])===1);$check($data['staff'][0]['name']==='Synthetic Person');
    $check(array_keys($data['players'][0])===['id','name']);$check(array_keys($data['staff'][0])===['id','name','role']);
    $check(!str_contains(json_encode($data),'private@example.invalid'));
    $check(!isset($teams->team($ts,$t,false)['players']));
    $winter=$owned(App\ClubUnio\Models\TrainingOption::class,['category'=>'period','code'=>'W','name'=>'Winter','active'=>true]);
    $summer=$owned(App\ClubUnio\Models\TrainingOption::class,['category'=>'period','code'=>'S','name'=>'Summer','active'=>true]);
    $setting=$owned(App\ClubUnio\Models\Setting::class,['area'=>'general','key'=>'SIGNAGE_PERIOD_ID','label'=>'Plan','value_type'=>'integer','enabled'=>true,'encrypted_value'=>Crypt::encryptString((string)$winter->id)]);
    foreach([$winter,$summer] as $period)$owned(App\ClubUnio\Models\TrainingSlot::class,['team_season_id'=>$ts->id,'period_id'=>$period->id,'starts_at'=>'18:00','ends_at'=>'19:00','active'=>true,'website_visible'=>true]);
    $slots=function ()use($t,$teams){$q=App\ClubUnio\Models\TrainingSlot::where('tenant_id',$t->id)->where('active',true)->where('website_visible',true);$teams->scopeTraining($q,$t);return $q->get();};
    $check($slots()->count()===1&&$slots()->first()->period_id===$winter->id);
    $setting->forceFill(['encrypted_value'=>Crypt::encryptString((string)$summer->id)])->save();
    $check($slots()->count()===1&&$slots()->first()->period_id===$summer->id);
    $setting->forceFill(['encrypted_value'=>Crypt::encryptString('0')])->save();$check($slots()->isEmpty());
    $function=$owned(App\ClubUnio\Models\ClubFunction::class,['name'=>'Office','active'=>true,'is_board'=>true]);
    $assignment=$owned(App\ClubUnio\Models\MemberFunction::class,['member_id'=>$member->id,'club_function_id'=>$function->id,'active'=>true]);
    $org=app(App\ClubUnio\Services\WebsiteOrganisationData::class);
    $rows=fn ()=>$org->query($t)->orderBy('id')->get()->map(fn($r)=>$org->row($r))->all();
    $o=$rows();$check(count($o)===1);$check($o[0]['is_board']===true);
    $check(array_keys($o[0])===['id','name','function_id','legacy_function_id','role','is_board']);
    $check(!str_contains(json_encode($o),'private@example.invalid'));$check($org->query($other)->count()===0);
    $function->forceFill(['active'=>false])->save();$check($rows()===[]);
    $function->forceFill(['active'=>true])->save();$assignment->forceFill(['active'=>false])->save();$check($rows()===[]);
    $assignment->forceFill(['active'=>true])->save();$member->forceFill(['exit_date'=>'2000-01-01'])->save();$check($rows()===[]);
    $member->forceFill(['exit_date'=>null,'archived_at'=>now()])->save();$check($rows()===[]);
    $domain=app(App\ClubUnio\Services\VereinOidcDomain::class);
    $check($domain->configuration(Illuminate\Http\Request::create('http://untrusted.example.invalid'))===null);
    $check($domain->configuration(Illuminate\Http\Request::create('https://untrusted.example.invalid'))===null);
    // DEV uses main's configuration API; Stage/PROD additionally retain the native tenant adapter.
    if ($manifest['target']!=='dev') {
        $check(method_exists($domain,'tenant'));
        $check($domain->tenant(Illuminate\Http\Request::create('https://untrusted.example.invalid'))===null);
    }
} finally { $db->rollBack(); }
$httpChecks=[['/up',[200]],['/login',[200,302]],['/api/v1/website/organisation',[401]]];
foreach (['de','en'] as $locale) {
    foreach (['clubunio.marketing','clubunio.marketing.privacy'] as $name) {
        if (Illuminate\Support\Facades\Route::has($name)) $httpChecks[]=[route($name,['locale'=>$locale],absolute:false),[200]];
    }
}
foreach ($httpChecks as [$path,$statuses]) {
    $trace('http '.$path);
    $request=Illuminate\Http\Request::create($origin.$path);
    $kernel=app(Illuminate\Contracts\Http\Kernel::class);$response=$kernel->handle($request);
    if (!in_array($response->getStatusCode(),$statuses,true)) {
        file_put_contents($home.'/http-private-error.log',$path.' status='.$response->getStatusCode().' '.(isset($response->exception)?(string)$response->exception:''));
    }
    $check(in_array($response->getStatusCode(),$statuses,true));$kernel->terminate($request,$response);
}
$check(Http::recorded()->count()===0);
$trace('complete');
echo json_encode(['native_checks'=>$checks,'identity_checks'=>$identityChecks,'rolled_back'=>true,'provider_requests'=>0,'target'=>$manifest['target'].'-copy','sql_role'=>$db->selectOne('select current_user as n')->n],JSON_THROW_ON_ERROR).PHP_EOL;
