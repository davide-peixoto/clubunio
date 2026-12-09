<?php
/** Native rehearsal only. Identity-provider claims are synthetic; all writes roll back. */
$target=$argv[2]??'prod';if(!in_array($target,['prod','stage'],true))exit(2);
$root='/home/runcloud/webapps/ClubUnio'.ucfirst($target);$home='/root/clubunio-releases/mobile-login-20261202';
$database=$argv[1]??'';
if(PHP_SAPI!=='cli'||!preg_match('/^clubunio_mobile_login_qa_[a-f0-9]{8}$/D',$database))exit(2);
require $root.'/vendor/autoload.php';
foreach(['app/ClubUnio/Http/PlatformOidcController.php','app/ClubUnio/Http/KeycloakMobilePairingController.php','app/ClubUnio/Services/KeycloakMobileAssurance.php']as$file)require $home.'/files/'.$file;
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http,Mail,Queue};use Illuminate\Http\Request;use Illuminate\Routing\Route;
use App\ClubUnio\Http\{PlatformOidcController,KeycloakMobilePairingController};
use App\ClubUnio\Services\{KeycloakCodeExchange,KeycloakMobileAssurance};
$connection=json_decode(file_get_contents('/root/clubunio-releases/svs-startup-20261202/connection.json'),true,512,JSON_THROW_ON_ERROR);
$connection['database']=$database;
config(['database.connections.clubunio'=>$connection,'cache.default'=>'array','cache.limiter'=>'array','session.driver'=>'array','logging.default'=>'null']);DB::purge('clubunio');
Http::preventStrayRequests();Mail::fake();Queue::fake();$db=DB::connection('clubunio');
if($db->selectOne('select current_database() d')->d!==$database)throw new LogicException('Copy only');
$db->beginTransaction();
try{
 if(config('clubunio-verein-oidc.invites_enabled')!==false||config('clubunio-verein-oidc.mobile_enabled')!==true)throw new LogicException('Exact PROD flags required');
 $origin=$target==='prod'?'https://app.clubunio.com':'https://stage.clubunio.com';$proof=bin2hex(random_bytes(32));$pairing=app(KeycloakMobilePairingController::class);
 $json=fn($path,$body)=>Request::create($origin.$path,'POST',server:['CONTENT_TYPE'=>'application/json'],content:json_encode($body));
 $pair=$pairing->pair($json('/api/mobile/v1/session/security/begin',['proof_hash'=>hash('sha256',$proof),'native'=>true]),'begin')->getData(true)['data'];
 $start=Request::create($origin.'/vereinslogin/oidc/mobile/native?'.http_build_query($pair));
 $start->setRouteResolver(fn()=>(new Route('GET','vereinslogin/oidc/mobile/native',fn()=>null))->name('clubunio.verein.oidc.mobile.native'));
 $session=$app['session']->driver();$start->setLaravelSession($session);
 $controller=app(PlatformOidcController::class);$response=$controller->start($start);
 if($response->getStatusCode()!==302||parse_url($response->headers->get('Location'),PHP_URL_HOST)!=='auth.clubunio.com')throw new LogicException('Keycloak redirect missing');
 $actor=App\ClubUnio\Models\Account::where('username','davide.peixoto@gmail.com')->where('active',true)->firstOrFail();
 $link=$db->table('clubunio.keycloak_account_links')->where('issuer',config('clubunio-verein-oidc.issuer'))->where('account_id',$actor->id)->first();
 if(!$link){$subjects=array_keys((array)config('clubunio-verein-oidc.subjects'),(int)$actor->id,true);if(count($subjects)!==1)throw new LogicException('Approved identity missing');$link=(object)['issuer'=>config('clubunio-verein-oidc.issuer'),'subject'=>$subjects[0]];}
 $claims=(object)['iss'=>$link->issuer,'sub'=>$link->subject,'iat'=>time(),'auth_time'=>time(),'exp'=>time()+600,'acr'=>KeycloakMobileAssurance::level()];
 $app->instance(KeycloakCodeExchange::class,new class($claims){public function __construct(private $claims){} public function verify(...$args){return clone $this->claims;}});
 $pending=$session->get('clubunio.oidc.pending');
 $callback=Request::create($origin.'/vereinslogin/oidc/callback?'.http_build_query(['state'=>$pending['state'],'code'=>'synthetic-copy-code']));
 $callback->setRouteResolver(fn()=>(new Route('GET','vereinslogin/oidc/callback',fn()=>null))->name('clubunio.verein.oidc.callback'));$callback->setLaravelSession($session);
 $finish=$controller->callback($callback,app(App\ClubUnio\Services\PlatformAdministrationService::class));
 $location=$finish->headers->get('Location');if(!str_starts_with($location,'clubunio-auth://signin?'))throw new LogicException('Native callback missing');
 parse_str(parse_url($location,PHP_URL_QUERY),$return);
 $redeem=$pairing->pair($json('/api/mobile/v1/session/security/redeem',['pair'=>$pair['pair'],'proof'=>$proof,'return_secret'=>$return['return_secret']]),'redeem')->getData(true);
 if(!isset($redeem['data']['token']))throw new LogicException('Mobile session not issued');
 $db->rollBack();
 echo json_encode(['passed'=>true,'copy_only'=>true,'rollback'=>true,'invites_still_disabled'=>true,'native_start'=>302,'native_callback'=>true,'session_redeemed'=>true,'provider_calls'=>0,'real_device_login'=>false]),PHP_EOL;
}catch(Throwable $e){if($db->transactionLevel())$db->rollBack();file_put_contents($home.'/qa-error-private.txt',get_class($e).': '.$e->getMessage());fwrite(STDERR,'Native login rehearsal failed; private detail retained'.PHP_EOL);exit(1);}
