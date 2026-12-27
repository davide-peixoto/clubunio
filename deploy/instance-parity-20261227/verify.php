<?php
use App\ClubUnio\Services\{DocumentSafety,RoleMfaPolicy,PlatformTenantSmtp,KeycloakMigrationGateway};
use App\ClubUnio\Mobile\MobilePublicIdentityPolicy;
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function verifyAlignment($ok) {if(!$ok) throw new RuntimeException('Alignment check '.debug_backtrace()[0]['line']);}
$env=$argv[1];
$db=Illuminate\Support\Facades\DB::connection('clubunio');$db->beginTransaction();$db->statement('SET TRANSACTION READ ONLY');
verifyAlignment($db->getDatabaseName()==='clubunio_'.$env);
Illuminate\Support\Facades\Http::preventStrayRequests();
$app->make(DocumentSafety::class)->assertClean('ClubUnio synthetic validation 27');
$c=$app->make(App\ClubUnio\Http\ClubhouseController::class);
$pdf=(new ReflectionMethod($c,'pdf'))->invoke($c,'%PDF-1.4',1);
verifyAlignment($pdf->headers->get('X-Frame-Options')==='SAMEORIGIN' && str_contains($pdf->headers->get('Content-Security-Policy'),'sandbox'));
verifyAlignment(str_contains(file_get_contents('app/ClubUnio/Services/ErpNextSupport.php'),"'On Hold'=>'waiting'"));
verifyAlignment(substr_count(file_get_contents('app/ClubUnio/Services/ClubhouseMenus.php'),'->assertClean(')>=2);
verifyAlignment(RoleMfaPolicy::PROTECTED_ROLES===['admin','office']);
$gateway=app(KeycloakMigrationGateway::class);
$m=new ReflectionMethod($gateway,'passwordSetupActions');
verifyAlignment(in_array('CONFIGURE_TOTP',$m->invoke($gateway,true),true) && !in_array('CONFIGURE_TOTP',$m->invoke($gateway,false),true));
verifyAlignment(app(MobilePublicIdentityPolicy::class)->keycloakRegistrationDomain('https://unassigned.invalid')===null);
$smtp=app(PlatformTenantSmtp::class);
verifyAlignment($smtp->ready() && !$smtp->canManageClub(null,null));
$m=new ReflectionMethod($smtp,'isMicrosoftHost');
verifyAlignment($m->invoke(null,'smtp.office365.com') && !$m->invoke(null,'mail.example.org'));
verifyAlignment(is_readable(base_path('tools/Set-ClubUnioMicrosoft365Mail.ps1')));
$routes=app('router')->getRoutes();
foreach(['show','save','graph-download','graph-handoff'] as $suffix){
 $r=$routes->getByName('clubunio.smtp.'.$suffix);
 verifyAlignment($r && ($suffix==='graph-handoff'||in_array('auth:clubunio',$r->middleware(),true)));
}
foreach(['de','en'] as $lang){
 verifyAlignment(trans('platform_smtp.provider',[],$lang)!=='platform_smtp.provider');
 verifyAlignment(trans('public-registration.intake_notice',[],$lang)!=='public-registration.intake_notice');
}
if($env==='prod') verifyAlignment($db->table('clubunio.tenants')->where('id',12)->value('accounting_provider')==='bexio');
else {
 verifyAlignment(app()->environment('staging'));
 verifyAlignment(!$db->table('clubunio.platform_tenant_smtp')->where('enabled',true)->exists());
 $msg=(new Symfony\Component\Mime\Email())->to('nobody@example.invalid')->cc('cc@example.invalid')->bcc('bcc@example.invalid');
 $test=app(App\ClubUnio\Services\TestMailGuard::class)->handle(new Illuminate\Mail\Events\MessageSending($msg,['mailer'=>PlatformTenantSmtp::MAILER_NAME]));
 verifyAlignment($test===false||(count($msg->getTo())===1 && $msg->getTo()[0]->getAddress()===App\ClubUnio\Services\TestMailGuard::RECIPIENT && !$msg->getCc() && !$msg->getBcc()));
}
$db->rollBack();
echo json_encode(['status'=>'ok','route_count'=>count($routes)]);
