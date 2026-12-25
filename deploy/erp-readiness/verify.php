<?php
// Invoke as clubunio-stage via stdin from the verified Stage webroot.
use App\ClubUnio\Services\{ErpAccess,StageErpSites};
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

if (PHP_SAPI !== 'cli' || getcwd() !== '/home/runcloud/webapps/ClubUnioStage') exit(2);
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function checkStageRole($condition,$label) {
    if (!$condition) throw new RuntimeException($label);
}
$db=DB::connection('clubunio');
checkStageRole(app()->environment('staging') && config('app.url')==='https://stage.clubunio.com'
    && $db->selectOne('select current_database() as db')->db==='clubunio_stage', 'Wrong environment');
$binding=StageErpSites::binding(264);
checkStageRole(StageErpSites::available(264) && !StageErpSites::available(253), 'Site binding');
checkStageRole(!hash_equals($binding['bridge_hash'],config('clubunio-stage-erpnext-pilot.authorization_hash')), 'Shared credentials');
$read=fn()=>[ErpAccess::snapshot(253),ErpAccess::snapshot(264)];
$original=$read();
$shared=array_intersect(array_column($original[0],'account'),array_column($original[1],'account'));
checkStageRole(count($shared)===1,'Shared test membership required');
$id=(int)reset($shared);
checkStageRole(ErpAccess::manager(264,$id) && ErpAccess::manager(253,$id),'No shared manager');
$db->beginTransaction();
try {
    $db->statement("SET LOCAL lock_timeout = '3s'");
    $db->table('clubunio.tenants')->where('id',264)->lockForUpdate()->first();
    $key=['account_id'=>$id,'tenant_id'=>264];
    $get=fn()=>$db->table('clubunio.erp_access')->where($key)->first();
    $version=(int)$get()->version;
    // Vary the first assignment when the test user already holds the first role.
    $cases = [...array_map(fn($k)=>[$k],ErpAccess::MODULES),['sales','purchase'],['stock','projects','quality'],[]];
    if (ErpAccess::selected($get()) === $cases[0]) {
        [$cases[0],$cases[1]]=[$cases[1],$cases[0]];
    }
    foreach ($cases as $modules) {
        ErpAccess::change(264,$id,$id,'none',$version,$modules);
        $now=$get();
        checkStageRole((int)$now->version===$version+1, 'Version not advanced');
        $version++;
        $grant=ErpAccess::grant(264,$id);
        checkStageRole(($grant ? ErpAccess::selected($grant) : [])===$modules,'Role mismatch');
        checkStageRole(ErpAccess::snapshot(253)===$original[0], 'Pilot modified');
        checkStageRole(!$grant || $grant->kc_state==='pending', 'Unexpected active access');
    }
    try {
        ErpAccess::change(264,$id,$id,'none',$version-1,['sales']);
        throw new RuntimeException('Stale assignment accepted');
    } catch (HttpExceptionInterface $e) {
        checkStageRole($e->getStatusCode()===409,'Wrong stale result');
    }
    echo "PASS 11 roles, 2 combinations, revoke, stale update, unchanged pilot, independent credentials\n";
} finally {
    $db->rollBack();
}
checkStageRole($original===$read(),'Rollback mismatch');
echo "PASS unchanged assignments after rollback\n";
