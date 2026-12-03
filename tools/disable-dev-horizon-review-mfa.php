<?php
// CLI-only correction authorized by the operator: two DEV demo accounts, never general MFA.
if (PHP_SAPI!=='cli') exit(1);
$root='/var/www/svs-laravel/current';
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{RoleMfaPolicy,StoreReviewMfaException,AccountSecurity,PlatformAdministrationService};
use Illuminate\Support\Facades\{DB,Http};
$db=DB::connection('clubunio');
if ($db->getDatabaseName()!=='clubunio_dev' || config('app.url')!=='https://dev.clubunio.ch') throw new RuntimeException('DEV only');
$file='/root/clubunio-review/dev-horizon/credentials-admin.json';
$manifest=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
if ($manifest['tenant_id']!==19490 || count($manifest['accounts'])!==2) throw new RuntimeException('Unexpected fixture');
$actor=Account::where('username','info@clubunio.com')->firstOrFail();
app(PlatformAdministrationService::class)->authorize($actor);
if (!app(RoleMfaPolicy::class)->mandatory($actor)) throw new RuntimeException('Platform MFA changed');
$issuer=config('clubunio-verein-oidc.issuer');
$http=Http::acceptJson()->withoutRedirecting()->timeout(15);
$token=(clone $http)->asForm()->withBasicAuth(config('clubunio-keycloak-migration.client'),config('clubunio-keycloak-migration.secret'))
    ->post($issuer.'/protocol/openid-connect/token',['grant_type'=>'client_credentials'])->throw()->json('access_token');
$http=$http->withToken($token);$removed=0;
foreach ($manifest['accounts'] as &$entry) {
    $a=Account::whereKey($entry['account_id'])->where('username',$entry['username'])->firstOrFail();
    if (!app(StoreReviewMfaException::class)->allows($a) || app(AccountSecurity::class)->requiresStrongLogin($a)
        || app(PlatformAdministrationService::class)->allowed($a)) throw new RuntimeException('Account not eligible for exact scoped exception');
    $url='https://auth.clubunio.com/admin/realms/clubunio/users/'.$entry['subject'];
    $user=$http->get($url)->throw()->json();
    if ($user['username']!==$entry['username'] || !($user['enabled']??false) || ($user['requiredActions']??[])!==[]) throw new RuntimeException('IdP identity/actions mismatch');
    $credentials=$http->get($url.'/credentials')->throw()->json();
    foreach ($credentials as $credential) {
        if ($credential['type']==='password') continue;
        if ($credential['type']!=='otp') throw new RuntimeException('Unexpected additional credential; do not delete');
        if (in_array('--apply',$argv,true)) {
            if ($http->delete($url.'/credentials/'.$credential['id'])->status()!==204) throw new RuntimeException('OTP removal failed');
            $removed++;
        }
    }
    unset($entry['totp_secret'],$entry['totp_secret_base32']);
}
unset($entry);
if (in_array('--apply',$argv,true)) {
    if (!is_file($file.'.before-no-mfa')) {copy($file,$file.'.before-no-mfa');chmod($file.'.before-no-mfa',0600);}
    $manifest['mfa_mode']='password-only-scoped-dev-exception';
    file_put_contents($file,json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);chmod($file,0600);
    $db->table('clubunio.platform_changes')->insert(['actor_id'=>$actor->id,'tenant_id'=>19490,'action'=>'review.dev.horizon.mfa-disabled',
        'details'=>json_encode(['accounts'=>array_column($manifest['accounts'],'account_id'),'otp_credentials_removed'=>$removed,
            'reason'=>'Explicit operator correction: no MFA for these two isolated DEV Store accounts; no platform or real-club access.'])]);
}
echo json_encode(['verified'=>true,'applied'=>in_array('--apply',$argv,true),'review_accounts'=>2,'otp_removed'=>$removed,'regular_platform_mfa_preserved'=>true]);
