<?php
// CLI-only aggregate checks; injected database/source stay private in the owner pipe.
if (PHP_SAPI !== 'cli' || ! isset($mergeQaDatabase, $mergeQaRoot)) exit(2);
require $mergeQaRoot.'/vendor/autoload.php';
$app=require $mergeQaRoot.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Crypt, Http};
use App\ClubUnio\Services\{MemberMergeAliases, BexioInvoiceImportService};
Http::preventStrayRequests();
if (isset($mergeQaConnection)) {
    DB::purge('clubunio');
    config(['database.connections.clubunio'=>array_replace($mergeQaConnection,['database'=>$mergeQaDatabase,'url'=>null])]);
    foreach ($mergeQaSource as $classSource) eval('?>'.base64_decode($classSource));
}
$db=DB::connection('clubunio');$n=0;
$ok=function($yes)use(&$n){if(!$yes)throw new LogicException('Member merge QA assertion failed');$n++;};
try {
    $ok($db->getDatabaseName()===$mergeQaDatabase);
    $t=App\ClubUnio\Models\Tenant::findOrFail(12);
    $service=app(BexioInvoiceImportService::class);
    $indexMethod=new ReflectionMethod($service,'memberIndex');$match=new ReflectionMethod($service,'member');
    foreach ([3909=>4816,4771=>4794] as $old=>$target) {
        $row=$db->table('clubunio.object_changes')->where('tenant_id',12)->where('object_type','members')->where('object_id',$target)
            ->where('after_value->operation',MemberMergeAliases::OPERATION)->sole();
        $after=json_decode($row->after_value,true);$before=json_decode($row->before_value,true);
        $snapshot=json_decode(Crypt::decryptString($before['merge_snapshot_encrypted']),true);
        $ok($snapshot['member']['id']===$old && $after['source_id']===$old && $after['target_id']===$target);
        $ok(! $db->table('clubunio.members')->where('id',$old)->exists());
        $ok(count($after['bexio_aliases'])>0);
        foreach ($after['bexio_aliases'] as $entry) {
            $b=$entry['binding'];$index=$indexMethod->invoke($service,$t,$b['connection_hash']);
            [$member,$error]=$match->invoke($service,$index,['id'=>$b['contact_id'],'nr'=>$b['contact_number']]);
            $ok($error===null && $member && (int)$member->id===$target);
        }
        foreach ($snapshot['dependents']['bexio_invoice_imports'] as $oldImport) {
            if ($oldImport['member_id']!==$old) continue;
            $metadata=$service->metadata($t,$oldImport['invoice_id']);
            $invoice=$db->table('clubunio.invoices')->where('id',$oldImport['invoice_id'])->first();
            $ok((int)$metadata->member_id===$target && (int)$invoice->member_id===$target
                && $metadata->remote_id===$oldImport['remote_id'] && $invoice->bexio_invoice_id===$oldImport['remote_id']);
        }
    }
    $ok(($indexMethod->invoke($service,$t,str_repeat('0',64))['merge_pairs']??[])===[]);
    echo json_encode(['passed'=>true,'checks'=>$n,'outbound'=>0]).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine(),'checks'=>$n]).PHP_EOL);exit(1);
}
