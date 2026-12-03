<?php
// CLI-only, explicitly authorized DEV demo reviewers; never a deployment/PROD seeder.
if (PHP_SAPI !== 'cli') exit(1);
$root = '/var/www/svs-laravel/current';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{PlatformAdministrationService, AccountSecurity};
use Illuminate\Support\Facades\{DB, Http, Hash, Mail, Queue};
if (DB::connection('clubunio')->getDatabaseName() !== 'clubunio_dev') throw new RuntimeException('DEV only');
$t = Tenant::where('slug', 'fc-horizon-demo')->whereKey(19490)->firstOrFail();
$db = DB::connection('clubunio');
$actor = Account::where('username', 'info@clubunio.com')->firstOrFail();
app(PlatformAdministrationService::class)->authorize($actor);
$dir = '/root/clubunio-review/dev-horizon';
$file = $dir.'/credentials-admin.json';
$issuer = config('clubunio-verein-oidc.issuer');
if ($issuer !== 'https://auth.clubunio.com/realms/clubunio') throw new RuntimeException('Unexpected issuer');
$http = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15);
$token = (clone $http)->asForm()->withBasicAuth(config('clubunio-keycloak-migration.client'), config('clubunio-keycloak-migration.secret'))
    ->post($issuer.'/protocol/openid-connect/token', ['grant_type'=>'client_credentials'])->throw()->json('access_token');
$http = $http->withToken($token);
$users = 'https://auth.clubunio.com/admin/realms/clubunio/users';
if (is_file($file)) {
    $saved = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if (($saved['format']??null)!=='clubunio-dev-horizon-admin-review-v1' || ($saved['tenant_id']??null)!==19490 || count($saved['accounts']??[])!==2) throw new RuntimeException('Incomplete manifest; reconcile without overwriting accounts');
    foreach ($saved['accounts'] as $entry) {
        $a = Account::whereKey($entry['account_id'])->where('username',$entry['username'])->where('active',true)->firstOrFail();
        if ($db->table('clubunio.tenant_accounts')->where('account_id',$a->id)->count() !== 1
            || !$db->table('clubunio.tenant_accounts')->where('account_id',$a->id)->where('tenant_id',$t->id)->where('role','admin')->exists()
            || $db->table('clubunio.platform_admins')->where('account_id',$a->id)->exists()
            || !$db->table('clubunio.keycloak_account_links')->where('issuer',$issuer)->where('subject',$entry['subject'])->where('account_id',$a->id)->exists()) throw new RuntimeException('Isolation mismatch');
        $u=$http->get($users.'/'.$entry['subject'])->throw()->json();
        if (($u['username']??null)!==$entry['username'] || !($u['enabled']??false) || ($u['requiredActions']??[])!==[]) throw new RuntimeException('IdP mismatch');
        $credentials=$http->get($users.'/'.$entry['subject'].'/credentials')->throw()->json();
        if (in_array('otp',array_column($credentials,'type'),true)
            || !app(\App\ClubUnio\Services\StoreReviewMfaException::class)->allows($a)
            || app(AccountSecurity::class)->requiresStrongLogin($a)) throw new RuntimeException('Password-only Store exception not ready');
    }
    echo json_encode(['verified'=>true,'mfa_required'=>false,'accounts'=>count($saved['accounts']),'tenant_id'=>19490,'isolated'=>true]); exit;
}
throw new RuntimeException('Historical provisioning completed. Restore the owned private manifest; do not recreate or re-enroll Store accounts.');
