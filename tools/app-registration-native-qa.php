<?php
// Synthetic HTTP transport and rollback fixtures on an explicitly named isolated native copy only.
if (PHP_SAPI !== 'cli' || !preg_match('/^clubunio_app_identity_qa_[a-f0-9]{8}$/D',$argv[2] ?? '')) exit(2);
$root=$argv[1]; $database=$argv[2];
require $root.'/vendor/autoload.php'; $app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){
 fwrite(STDERR,get_class($e).($e instanceof Symfony\Component\HttpKernel\Exception\HttpExceptionInterface?' HTTP'.$e->getStatusCode():'').PHP_EOL);
 foreach($e->getTrace()as$f)fwrite(STDERR,($f['file']??'').':'.($f['line']??0).' '.($f['function']??'').PHP_EOL);
 exit(1);
});
use Illuminate\Support\Facades\{DB,Http,Mail,Hash};
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Mobile\{MobileKeycloakRegistration,MobilePublicIdentityPolicy};
$db=DB::connection('clubunio');
if($db->getDatabaseName()!==$database || $db->selectOne('select current_database() as n')->n!==$database) exit(3);
$initialIdentityReady=app(MobileKeycloakRegistration::class)->configured();
config(['cache.default'=>'array','clubunio-mobile.bootstrap.enabled'=>false,
 'clubunio-keycloak-migration.client'=>'synthetic','clubunio-keycloak-migration.secret'=>'synthetic',
 'clubunio-verein-oidc.issuer'=>'https://keycloak.test/realms/test']);
Http::preventStrayRequests(); Mail::fake(); $checks=0;
$check=function($ok)use(&$checks){if(!$ok)throw new RuntimeException('App registration native check failed at '.($checks+1));$checks++;};
$check($initialIdentityReady);
$tenant=Tenant::where('slug','sv-sissach')->firstOrFail();
$origin=config('clubunio-verein-oidc.origin');
$check(app(MobilePublicIdentityPolicy::class)->enabled($tenant,'registration'));
$check(!app(MobilePublicIdentityPolicy::class)->enabled($tenant,'password_reset'));
$check(!app(MobilePublicIdentityPolicy::class)->membershipAccount($tenant));
$check(!app(App\ClubUnio\Services\MessageDeliveryGate::class)->allowed());
$users='https://keycloak.test/admin/realms/test/users';
foreach(['de','en']as$locale)foreach([201,409,500]as$status){
 $db->beginTransaction();
 try{
  Http::swap(new Illuminate\Http\Client\Factory); Http::preventStrayRequests();
  app()->setLocale($locale); $email='qa-app-'.bin2hex(random_bytes(8)).'@example.invalid';
  $subject=(string)Illuminate\Support\Str::uuid();
  Http::fake([
   'https://keycloak.test/realms/test/protocol/openid-connect/token'=>Http::response(['access_token'=>'synthetic']),
   $users.'?*'=>Http::response([]),$users=>Http::response(null,$status,['Location'=>$users.'/'.$subject]),
   $users.'/'.$subject=>Http::response(['id'=>$subject,'email'=>$email,'enabled'=>true,'emailVerified'=>false]),
   $users.'/'.$subject.'/send-verify-email?*'=>Http::response(null,204),
  ]);
  $request=Illuminate\Http\Request::create($origin.'/mobile/v1/public/identity/clubs/'.$tenant->id.'/register','POST',[
   'email'=>$email,'first_name'=>'Synthetic','last_name'=>'App','password'=>'Synthetic-Password-42!',
   'request_key'=>(string)Illuminate\Support\Str::uuid()]);
  $request->attributes->set('mobile.public.tenant',$tenant); $request->attributes->set('mobile.public.origin',$origin);
  $request->server->set('REMOTE_ADDR','192.0.2.'.($checks+1));
  $result=app(MobileKeycloakRegistration::class)->register($request); $check($result['accepted']===true);
  $account=Account::where('username',$email)->first();
  if($status===201){
   $check($account!==null && !$account->active && !$account->api_only);
   $check(!Hash::check('Synthetic-Password-42!',$account->password));
   $check($db->table('clubunio.keycloak_account_links')->where('subject',$subject)->where('account_id',$account->id)->exists());
   $membership=$db->table('clubunio.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$account->id)->first();
   $check($membership->role==='member' && !$membership->portal_enabled);
   $row=$db->table('clubunio.mobile_identity_challenges')->where('request_key',$request->input('request_key'))->first();
   $check($row->state==='completed' && $row->delivery_state==='sent' && $row->payload_encrypted===null);
  }else $check($account===null);
  $count=Http::recorded()->count();
  app(MobileKeycloakRegistration::class)->register($request);
  $check(Http::recorded()->count()===$count);
 }finally{$db->rollBack();}
}
$check(Mail::sent(fn(Illuminate\Mail\Mailable $mail)=>true)->isEmpty());
$check(Mail::queued(fn(Illuminate\Mail\Mailable $mail)=>true)->isEmpty());
echo json_encode(['passed'=>true,'checks'=>$checks,'actual_provider_calls'=>0,'emails_sent'=>0,'fixtures_rolled_back'=>true]),PHP_EOL;
