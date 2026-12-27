<?php
// Called only over SSH stdin by run.py. Never accepts account IDs or raw Keycloak subjects from callers.
use App\ClubUnio\Http\{PlatformOidcController,SupportCenterController};
use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{KeycloakWebAssurance,SupportAccess,SupportPilotAssignment};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e) {
    fwrite(STDERR,'CU_CHECK_FAILED: '.preg_replace('/[^\w.]/','',basename($e->getFile())).':'.($e instanceof LogicException ? $e->getCode() : $e->getLine()).PHP_EOL);
    exit(1);
});
function checked($ok): void { if (!$ok) throw new LogicException('Binding mismatch', debug_backtrace()[0]['line']); }
[, $env, $action] = $argv;
[$tenant,$slug,$origin] = match ($env) {
    'dev'=>[4,'sv-sissach','https://dev.clubunio.ch'],
    'stage'=>[3,'sv-sissach-refresh','https://stage.clubunio.com'],
};
$login = hex2bin('__NOMINATION_HEX__');
$host = $env.'-clubunio.svsissach.ch';
$client = 'clubunio-platform-'.$env;
$db = DB::connection('clubunio');
$cfg = config('clubunio-platform-oidc');
checked(in_array($action,['check','apply','verify','rollback'],true)
    && $db->selectOne('select current_database() n')->n === 'clubunio_'.$env
    && config('clubunio-support.enabled') && $cfg['client'] === $client && $cfg['origin'] === $origin
    && $cfg['issuer'] === 'https://auth.clubunio.com/realms/clubunio'
    && $cfg['enabled'] && PlatformOidcController::required() && KeycloakWebAssurance::level(true)
    && $db->table('clubunio.tenants')->where(['id'=>$tenant,'slug'=>$slug,'name'=>'SV Sissach'])->exists()
    && $db->table('clubunio.tenant_domains')->where(['tenant_id'=>$tenant,'host'=>$host,'active'=>true])->exists()
    && $db->table('clubunio.platform_erpnext_customers')->where(['tenant_id'=>$tenant,
        'origin'=>'https://erp-dev.clubunio.com','reference'=>"clubunio:owner:clubunio-$env:tenant:$tenant",
        'status'=>'linked','customer_id'=>'SV Sissach [ClubUnio '.strtoupper($env).']'])->exists());

$actor = Account::whereRaw('lower(username) = ?', [$login])->sole();
app(SupportAccess::class)->platform(Request::create($origin.'/platform/support'), $actor);
$id = (int)$actor->id;
$subjects = array_keys($cfg['subjects'], $id, true);
checked(count($subjects) === 1 && is_string($subjects[0]) && $subjects[0] !== '');
$pin = hash('sha256', implode("\0", [$client, $tenant, $id, $login, $subjects[0]]));
$raw = json_encode(compact('client','tenant','pin') + ['account'=>$id], JSON_THROW_ON_ERROR);
$path = storage_path('app/private/owner-support-editor.json');
checked(!is_link($path) && is_writable(dirname($path)));
$open = $db->table('clubunio.support_tickets')->where(['audience'=>'platform','tenant_id'=>$tenant])
    ->where('status','<>','closed')->count();
if ($action === 'apply' && !file_exists($path)) {
    checked($open === 0);
    umask(0077);
    $temp = $path.'.'.bin2hex(random_bytes(8));
    $file = fopen($temp, 'xb');
    try {
        checked(fwrite($file,$raw) === strlen($raw) && fflush($file) && fsync($file));
        checked(chmod($temp,0400) && link($temp,$path));
    } finally {
        fclose($file);
        unlink($temp);
    }
}
if (file_exists($path)) {
    checked(is_file($path) && fileperms($path) % 512 === 0400 && fileowner($path) === posix_geteuid()
        && hash_equals($raw,file_get_contents($path)));
    if ($action === 'rollback') checked(unlink($path));
} else checked($action === 'check');
$bound = file_exists($path);
$rollback_test = false;
if ($action === 'verify') {
    $service = app(SupportPilotAssignment::class);
    checked($service->defaultEditor($tenant) === $id && $service->defaultEditor($tenant+1) === null);
    config(['clubunio-support.triage_enabled'=>false]);
    $db->beginTransaction();
    try {
        $probe = $db->table('clubunio.accounts')->insertGetId(['username'=>'cu-check-'.bin2hex(random_bytes(8)).'@example.invalid',
            'display_name'=>'CU TEST','active'=>true,'password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_BCRYPT),
            'api_only'=>false,'preferred_locale'=>'de']);
        $db->table('clubunio.tenant_accounts')->insert(['account_id'=>$probe,'tenant_id'=>$tenant,'role'=>'office','portal_enabled'=>false]);
        $test = Account::findOrFail($probe);
        $call = function(array $data) use ($host,$tenant,$test) {
            $request = Request::create('https://'.$host.'/support','POST',$data,[],[],['HTTP_ACCEPT'=>'application/json']);
            $request->setUserResolver(fn($guard)=>$guard === 'clubunio' ? $test : null);
            $response = app(SupportCenterController::class)($request,$tenant);
            checked($response->isSuccessful());
            return $response->getData(true)['data']['id'];
        };
        $fields = ['subject'=>'SVS TEST', 'body'=>'TEST'];
        $source = $call(['operation'=>'create'] + $fields);
        $call(['operation'=>'escalate','ticket'=>$source] + $fields);
        $ticket = $db->table('clubunio.support_tickets')->where(['source_id'=>$source,'tenant_id'=>$tenant,'audience'=>'platform'])->sole();
        checked((int)$ticket->assignee_id === $id && $ticket->status === 'open'
            && !$db->table('clubunio.support_tickets')->where('id',$source)->value('assignee_id'));
        config(['clubunio-platform-oidc.subjects'=>[]]);
        checked($service->defaultEditor($tenant) === null);
    } finally {
        config(['clubunio-platform-oidc.subjects'=>$cfg['subjects']]);
        $db->rollBack();
    }
    checked(!$db->table('clubunio.support_tickets')->where('id',$source)->exists()
        && !$db->table('clubunio.accounts')->where('id',$probe)->exists()
        && $service->defaultEditor($tenant) === $id);
    $rollback_test = true;
}
echo json_encode(compact('env','action','open','bound','rollback_test')),PHP_EOL;
