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
$file = $dir.'/credentials.json';
$issuer = config('clubunio-verein-oidc.issuer');
if ($issuer !== 'https://auth.clubunio.com/realms/clubunio') throw new RuntimeException('Unexpected issuer');
$http = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15);
$token = (clone $http)->asForm()->withBasicAuth(config('clubunio-keycloak-migration.client'), config('clubunio-keycloak-migration.secret'))
    ->post($issuer.'/protocol/openid-connect/token', ['grant_type'=>'client_credentials'])->throw()->json('access_token');
$http = $http->withToken($token);
$users = 'https://auth.clubunio.com/admin/realms/clubunio/users';
if (is_file($file)) {
    $saved = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if (($saved['format']??null)!=='clubunio-dev-horizon-review-v1' || ($saved['tenant_id']??null)!==19490 || count($saved['accounts']??[])!==2) throw new RuntimeException('Incomplete manifest; reconcile without overwriting accounts');
    if (in_array('--configure-modules',$argv,true)) {
        $db->transaction(function() use($db,$t,$actor) {
            foreach (['Spesen'=>'Spesen','Mitglieder'=>'Mitglieder','Teams'=>'My Teams','Teamplanung'=>'Teamplanung'] as $key=>$label) {
                if (!$db->table('clubunio.mobile_module_options')->where('tenant_id',$t->id)->where('key',$key)->exists()) {
                    $db->table('clubunio.mobile_module_options')->insert(['tenant_id'=>$t->id,'key'=>$key,'name'=>$label,'active'=>true]);
                }
            }
            foreach ($db->table('clubunio.team_seasons')->where('tenant_id',$t->id)->pluck('id') as $i=>$team) {
                if (!$db->table('clubunio.team_events')->where('tenant_id',$t->id)->where('team_season_id',$team)
                    ->where('title','Store Review Demo Training')->where('starts_at','>',now())->exists()) {
                    $start=now('Europe/Zurich')->startOfDay()->addDays($i+2)->setTime(18,0);
                    $db->table('clubunio.team_events')->insert(['tenant_id'=>$t->id,'team_season_id'=>$team,
                        'title'=>'Store Review Demo Training','kind'=>'TRAINING','mode'=>'ABMELDEN','status'=>'AKTIV',
                        'starts_at'=>$start->toIso8601String(),'ends_at'=>$start->copy()->addMinutes(90)->toIso8601String(),'location'=>'Horizon Arena DEMO']);
                }
            }
            $db->table('clubunio.platform_changes')->insert(['actor_id'=>$actor->id,'tenant_id'=>$t->id,'action'=>'review.dev.horizon.modules',
                'details'=>json_encode(['reason'=>'Enable missing core demo modules and upcoming synthetic trainings for Store review; existing releases unchanged.'])]);
        });
    }
    foreach ($saved['accounts'] as $entry) {
        $a = Account::whereKey($entry['account_id'])->where('username',$entry['username'])->where('active',true)->firstOrFail();
        if ($db->table('clubunio.tenant_accounts')->where('account_id',$a->id)->count() !== 1
            || !$db->table('clubunio.tenant_accounts')->where('account_id',$a->id)->where('tenant_id',$t->id)->where('role','trainer')->exists()
            || $db->table('clubunio.platform_admins')->where('account_id',$a->id)->exists()
            || !$db->table('clubunio.keycloak_account_links')->where('issuer',$issuer)->where('subject',$entry['subject'])->where('account_id',$a->id)->exists()) throw new RuntimeException('Isolation mismatch');
        $u=$http->get($users.'/'.$entry['subject'])->throw()->json();
        if (($u['username']??null)!==$entry['username'] || !($u['enabled']??false) || ($u['requiredActions']??[])!==[]) throw new RuntimeException('IdP mismatch');
        if (app(AccountSecurity::class)->requiresStrongLogin($a)) throw new RuntimeException('Interactive MFA required; no bypass allowed');
    }
    echo json_encode(['verified'=>true,'configured'=>in_array('--configure-modules',$argv,true),'accounts'=>count($saved['accounts']),'tenant_id'=>19490,'isolated'=>true]); exit;
}
$names = ['apple'=>'horizon.review.apple@example.invalid', 'google'=>'horizon.review.google@example.invalid'];
foreach ($names as $username) {
    if (Account::where('username',$username)->exists() || $http->get($users,['username'=>$username,'exact'=>'true'])->throw()->json() !== []) throw new RuntimeException('Name collision; do not overwrite');
}
if (!in_array('--apply',$argv,true)) { echo json_encode(['ready'=>true,'tenant_id'=>19490,'accounts'=>2,'role'=>'trainer','writes'=>0]); exit; }
Mail::fake(); Queue::fake();
if (!is_dir($dir)) mkdir($dir,0700,true);
chmod($dir,0700);
$manifest=['format'=>'clubunio-dev-horizon-review-v1','tenant_id'=>19490,'origin'=>'https://dev.clubunio.ch','created_at'=>gmdate('c'),'accounts'=>[]];
// Persist recovery identity after each successful IdP creation; never silently retry collisions.
foreach ($names as $store=>$username) {
    $password = bin2hex(random_bytes(20));
    $response=$http->post($users,['username'=>$username,'email'=>$username,'firstName'=>ucfirst($store),'lastName'=>'Horizon Demo',
        'enabled'=>true,'emailVerified'=>true,'requiredActions'=>[],
        'credentials'=>[['type'=>'password','value'=>$password,'temporary'=>false]]]);
    if ($response->status()!==201 || !preg_match('~/users/([a-f0-9-]{36})$~D',(string)$response->header('Location'),$match)) throw new RuntimeException('IdP creation rejected: '.$response->status());
    $subject=$match[1];
    $entry=['store'=>$store,'username'=>$username,'password'=>$password,'subject'=>$subject,'account_id'=>null,'state'=>'pending_local'];
    $manifest['accounts'][]=$entry;
    file_put_contents($file,json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX); chmod($file,0600);
    $entry=$db->transaction(function() use($db,$t,$actor,$entry,$issuer,$store) {
        $a=new Account; $a->forceFill(['username'=>$entry['username'],'display_name'=>ucfirst($store).' Horizon Demo',
            'password'=>Hash::make(bin2hex(random_bytes(32))),'active'=>true,'api_only'=>false,'preferred_locale'=>'en'])->save();
        $db->table('clubunio.tenant_accounts')->insert(['tenant_id'=>$t->id,'account_id'=>$a->id,'role'=>'trainer','portal_enabled'=>true]);
        if (app(AccountSecurity::class)->requiresStrongLogin($a)) throw new RuntimeException('Review role requires MFA; no policy bypass');
        $member=$db->table('clubunio.members')->insertGetId(['tenant_id'=>$t->id,'first_name'=>ucfirst($store),'last_name'=>'Horizon Demo',
            'email'=>$entry['username'],'birth_date'=>'1990-04-15','city'=>'Horizon']);
        $db->table('clubunio.account_member_links')->insert(['tenant_id'=>$t->id,'account_id'=>$a->id,'member_id'=>$member,'kind'=>'self','state'=>'approved','source'=>'store-review-fixture']);
        $function=$db->table('clubunio.staff_functions')->where('tenant_id',$t->id)->where('code','store_review_coach')->value('id');
        if (!$function) $function=$db->table('clubunio.staff_functions')->insertGetId(['tenant_id'=>$t->id,'code'=>'store_review_coach','name'=>'Demo Coach','active'=>true]);
        foreach ($db->table('clubunio.team_seasons')->where('tenant_id',$t->id)->pluck('id') as $team) {
            $db->table('clubunio.team_staff')->insert(['tenant_id'=>$t->id,'member_id'=>$member,'team_season_id'=>$team,'staff_function_id'=>$function]);
        }
        $db->table('clubunio.keycloak_account_links')->insert(['issuer'=>$issuer,'subject'=>$entry['subject'],'account_id'=>$a->id]);
        $db->table('clubunio.platform_changes')->insert(['actor_id'=>$actor->id,'tenant_id'=>$t->id,'action'=>'review.dev.horizon.create',
            'details'=>json_encode(['account_id'=>$a->id,'store'=>$store,'synthetic'=>true,'reason'=>'User-authorized DEV FC Horizon Store review account, coach only.'])]);
        return array_merge($entry,['account_id'=>(int)$a->id,'member_id'=>$member,'state'=>'active']);
    });
    $manifest['accounts'][array_key_last($manifest['accounts'])]=$entry;
    file_put_contents($file,json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX); chmod($file,0600);
}
echo json_encode(['created'=>true,'accounts'=>2,'tenant_id'=>19490,'credentials_file'=>$file,'emails_sent'=>0]);
