<?php
// Explicitly authorized DEV-only test profile. No global MFA or real-club access changes.
if(PHP_SAPI!=='cli'||!in_array($argv[1]??'', ['--inspect','--apply'],true))exit(2);
$root='/var/www/svs-laravel/current';require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{AccessProfile,Account,Tenant};
use App\ClubUnio\Services\{AccessProfileService,AccountAdministrationService,AccountSecurity,PermissionCatalog};
use Illuminate\Support\Facades\{DB,Http,Mail,Queue};
try{
    $db=DB::connection('clubunio');abort_unless($db->getDatabaseName()==='clubunio_dev'&&(new Tenant)->getTable()==='clubunio.tenants',403);
    $tenant=Tenant::whereKey(19490)->where('slug','fc-horizon-demo')->firstOrFail();
    $actor=Account::where('username','fc-horizon-demo@example.invalid')->where('active',true)->firstOrFail();
    abort_unless(app(AccountAdministrationService::class)->allowed($actor,$tenant),403);
    $issuer=config('clubunio-verein-oidc.issuer');abort_unless($issuer==='https://auth.clubunio.com/realms/clubunio',403);
    $username='horizon.admission.office@example.invalid';$dir='/root/clubunio-review/dev-admission-office';$file=$dir.'/credentials.json';
    $permissions=['registrations.view','registrations.create','registrations.update','registrations.approve','registrations.sport_review','registrations.accept','registrations.license','registrations.configure',
        'members.view','members.create','members.update','teams.view','seasons.view','contributions.view','contributions.create','contributions.update','contributions.approve',
        'invoices.view','invoices.create','invoices.update','invoices.approve','documents.view','documents.upload','documents.download'];
    abort_unless(array_diff($permissions,PermissionCatalog::keys())===[],409);
    $http=Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15);
    $token=(clone $http)->asForm()->withBasicAuth(config('clubunio-keycloak-migration.client'),config('clubunio-keycloak-migration.secret'))
        ->post($issuer.'/protocol/openid-connect/token',['grant_type'=>'client_credentials'])->throw()->json('access_token');
    $http=$http->withToken($token);$users='https://auth.clubunio.com/admin/realms/clubunio/users';
    if(is_file($file)){
        $saved=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        abort_unless(($saved['state']??null)==='active'&&($saved['tenant_id']??null)===19490&&($saved['username']??null)===$username,409);
        $a=Account::whereKey($saved['account_id'])->where('username',$username)->where('active',true)->firstOrFail();
        $profile=AccessProfile::where('tenant_id',19490)->whereKey($saved['profile_id'])->where('active',true)->firstOrFail();
        $actual=$profile->permissions;sort($actual);$expected=$permissions;sort($expected);
        $identity=$http->get($users.'/'.$saved['subject'])->throw()->json();
        abort_unless(!$a->api_only&&$actual===$expected&&($identity['username']??null)===$username&&($identity['enabled']??false)&&($identity['requiredActions']??[])===[]
            &&$db->table('clubunio.tenant_accounts')->where('account_id',$a->id)->count()===1
            &&$db->table('clubunio.tenant_accounts')->where('tenant_id',19490)->where('account_id',$a->id)->where('role','profile')->where('portal_enabled',false)->where('access_profile_id',$saved['profile_id'])->exists()
            &&!$db->table('clubunio.platform_admins')->where('account_id',$a->id)->exists()
            &&$db->table('clubunio.keycloak_account_links')->where('issuer',$issuer)->where('subject',$saved['subject'])->where('account_id',$a->id)->exists()
            &&!app(AccountSecurity::class)->requiresStrongLogin($a),409);
        echo json_encode(['verified'=>true,'tenant_id'=>19490,'role'=>'profile','mfa_required'=>false,'credentials_file'=>$file]);exit;
    }
    abort_unless(!Account::where('username',$username)->exists()&&$http->get($users,['username'=>$username,'exact'=>'true'])->throw()->json()===[],409);
    if($argv[1]==='--inspect'){echo json_encode(['ready'=>true,'tenant_id'=>19490,'role'=>'profile','permissions'=>count($permissions),'mfa_policy_unchanged'=>true]);exit;}
    Mail::fake();Queue::fake();umask(0077);if(!is_dir($dir))mkdir($dir,0700,true);chmod($dir,0700);
    $password=bin2hex(random_bytes(24));
    $response=$http->post($users,['username'=>$username,'email'=>$username,'emailVerified'=>true,'enabled'=>true,'firstName'=>'DEMO','lastName'=>'Admission Office',
        'requiredActions'=>[],'credentials'=>[['type'=>'password','value'=>$password,'temporary'=>false]]]);
    abort_unless($response->status()===201&&preg_match('~/users/([a-f0-9-]{36})$~D',(string)$response->header('Location'),$match),409);
    $saved=['format'=>'clubunio-dev-admission-office-v1','origin'=>'https://dev.clubunio.ch','tenant_id'=>19490,'username'=>$username,'password'=>$password,
        'subject'=>$match[1],'state'=>'pending_local'];
    file_put_contents($file,json_encode($saved,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);chmod($file,0600);
    $saved=$db->transaction(function()use($db,$actor,$tenant,$saved,$permissions,$issuer){
        $profile=app(AccessProfileService::class)->save($actor,$tenant,null,['name'=>'DEMO Admission Web QA','active'=>true,'permissions'=>$permissions,
            'description'=>'DEV fictional club only. No account management, secrets, platform or provider dispatch rights.','reason'=>'User-authorized isolated administrative browser acceptance without MFA.']);
        $local=bin2hex(random_bytes(24));
        $membership=app(AccountAdministrationService::class)->save($actor,$tenant,null,['username'=>$saved['username'],'display_name'=>'DEMO Admission Office','active'=>true,
            'role'=>'profile','access_profile_id'=>$profile->id,'portal_enabled'=>false,'password'=>$local,'password_confirmation'=>$local,
            'reason'=>'User-authorized DEV demo browser acceptance; existing protected roles and MFA unchanged.']);
        $a=Account::findOrFail($membership->account_id);
        abort_unless(!app(AccountSecurity::class)->requiresStrongLogin($a)&&$a->canAccessTenant($tenant),409);
        $db->table('clubunio.keycloak_account_links')->insert(['issuer'=>$issuer,'subject'=>$saved['subject'],'account_id'=>$a->id]);
        $db->table('clubunio.platform_changes')->insert(['actor_id'=>$actor->id,'tenant_id'=>$tenant->id,'action'=>'admissions.demo.office',
            'details'=>json_encode(['account_id'=>$a->id,'profile_id'=>$profile->id,'synthetic_only'=>true,'mfa_policy_unchanged'=>true],JSON_THROW_ON_ERROR)]);
        return $saved+['account_id'=>(int)$a->id,'profile_id'=>(int)$profile->id];
    });
    $saved['state']='active';file_put_contents($file,json_encode($saved,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);chmod($file,0600);
    echo json_encode(['created'=>true,'tenant_id'=>19490,'account_id'=>$saved['account_id'],'profile_id'=>$saved['profile_id'],'role'=>'profile','mfa_required'=>false,'mfa_policy_unchanged'=>true,'credentials_file'=>$file,'outbound'=>0]);
}catch(Throwable $error){fwrite(STDERR,json_encode(['failed'=>true,'type'=>$error::class,'line'=>$error->getLine(),'code'=>$error->getCode()]).PHP_EOL);exit(1);}
