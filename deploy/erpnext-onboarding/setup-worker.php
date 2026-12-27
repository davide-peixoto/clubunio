<?php
// Run from the Stage application root. Input and output must stay on the protected worker channel.
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\PlatformErpSetup;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') exit(1);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('staging') || !PlatformErpSetup::available()) exit(2);
$db = DB::connection('clubunio');
if ($db->selectOne('select current_database() as db')->db !== 'clubunio_stage') exit(2);
$service = app(PlatformErpSetup::class);
$queue = $db->table('clubora.platform_erp_setup')->whereBetween('step',[5,9]);
try {
    if (($argv[1] ?? '') === 'list') {
        echo json_encode($queue->get(['tenant_id','request_id','revision','step']),JSON_THROW_ON_ERROR);
        exit;
    }
    $input = json_decode(stream_get_contents(STDIN,32768),true,16,JSON_THROW_ON_ERROR);
    $row = $queue->where('tenant_id',$input['tenant'])->where('request_id',$input['request'])
        ->where('revision',$input['revision'])->firstOrFail();
    $tenant = Tenant::findOrFail($row->tenant_id);
    \App\ClubUnio\Services\ErpModuleLicense::require((int)$tenant->id);
    $state = $service->read($tenant);
    if ($state['managed'] || $tenant->name !== $state['data']['company_name'] || $tenant->accounting_provider !== $row->provider
        || $state['revision'] !== (int)$row->revision || !$tenant->license_plan) exit(3);
    $actor = Account::findOrFail($row->updated_by);
    app(App\ClubUnio\Services\PlatformAdministrationService::class)->authorize($actor);
    if ($argv[1] === 'read') {
        echo json_encode(['tenant'=>$tenant->id,'name'=>$tenant->name,'template'=>'ch-club-v1',
            'operation'=>$row->request_id.'-'.$row->revision,'stage'=>PlatformErpSetup::STEPS[$state['step']-1]]+$state,JSON_THROW_ON_ERROR);
    } elseif ($argv[1] === 'confirm') {
        $service->advance($actor,$tenant->id,$input,true);
    } else exit(1);
} catch (Throwable) {
    fwrite(STDERR,"ERP_SETUP_REJECTED\n");
    exit(4);
}
