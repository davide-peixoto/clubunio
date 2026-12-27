<?php
// Validates the deployed service in an uncommitted Stage transaction.
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{ErpAccess,ErpModuleLicense,PlatformAdministrationService,PlatformErpSetup,StageErpSites};
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

if (PHP_SAPI!=='cli'||getcwd()!=='/home/runcloud/webapps/ClubUnioStage') exit(2);
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=DB::connection('clubunio');
function expectStage($ok,$label) { if (!$ok) throw new RuntimeException($label); }
function expectDenied($operation) {
    try { $operation(); } catch (HttpExceptionInterface $e) {
        expectStage($e->getStatusCode()===403,'Expected denial'); return;
    }
    throw new RuntimeException('Access unexpectedly allowed');
}
expectStage(app()->environment('staging') && config('app.url')==='https://stage.clubunio.com'
    && $db->selectOne('select current_database() as db')->db==='clubunio_stage','Wrong Stage environment');
expectStage(ErpModuleLicense::enabled(253) && ErpModuleLicense::enabled(264),'Test modules');
$manager=app(PlatformAdministrationService::class);
$admin=Account::findOrFail($db->table('clubunio.platform_admins as p')
    ->join('clubunio.accounts as a','a.id','=','p.account_id')->where('p.active',true)
    ->where('a.active',true)->where('a.api_only',false)->value('p.account_id'));
$plain=new Account;
$plain->id=-1;
$original=ErpAccess::snapshot(264);
$pilot=ErpAccess::snapshot(253);
$db->beginTransaction();
try {
    $db->statement("SET LOCAL lock_timeout='3s'");
    $tenant=Tenant::whereKey(264)->lockForUpdate()->firstOrFail();
    $input=['operation'=>'erp-module','reason'=>'Stage transaction verification','revision'=>$tenant->platform_revision,'erp_module_enabled'=>0];
    expectDenied(fn()=>$manager->change($plain,264,$input));
    expectDenied(fn()=>$manager->create($plain,[]));
    $manager->change($admin,264,$input);
    expectStage(!ErpModuleLicense::enabled(264) && ErpModuleLicense::enabled(253),'Entitlement bleed');
    expectDenied(fn()=>app(PlatformErpSetup::class)->advance($admin,264,[]));
    expectDenied(fn()=>StageErpSites::binding(264));
    foreach (ErpAccess::snapshot(264) as $row) expectStage(!$row['roles'] && $row['profile']==='none','Remaining role');
    expectStage(ErpAccess::snapshot(253)===$pilot,'Other club affected');
    $input['revision']++;
    $input['erp_module_enabled']=1;
    $manager->change($admin,264,$input);
    expectStage(ErpModuleLicense::enabled(264),'Inactive');
    foreach (ErpAccess::snapshot(264) as $row) expectStage(!$row['roles'],'Access revived');
    expectStage($db->table('clubunio.platform_erp_setup')->where('tenant_id',264)->count()===1,'Duplicate tenant');
} finally {
    $db->rollBack();
}
expectStage(ErpAccess::snapshot(264)===$original && ErpAccess::snapshot(253)===$pilot,'Rollback mismatch');
echo "PASS platform-only, licence off, worker blocked, one tenant, no revived grants, unchanged other club, rollback\n";
