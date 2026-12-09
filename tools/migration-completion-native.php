<?php
/** Root release helper calls this as the actual application role. No provider operations. */
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{MigrationCompletionService, MigrationReviewList};
use Illuminate\Support\Facades\{DB, Http, Mail};

[$script, $root, $database, $mode] = $argv;
chdir($root); require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error) {
    fwrite(STDERR, get_class($error).' '.$error->getMessage().PHP_EOL.$error->getTraceAsString().PHP_EOL);
    exit(1);
});
$db = DB::connection('clubunio');
abort_unless($db->getDatabaseName() === $database && in_array($mode, ['preview', 'qa', 'apply'], true), 409);
if ($mode === 'qa') abort_unless(str_starts_with($database, 'clubunio_completion_qa_'), 409);
Http::preventStrayRequests(); Mail::fake();
$plans = []; $results = [];
$expected = $mode === 'apply' ? json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) : [];
$tenants = Tenant::whereIn('slug', ['sv-sissach', 'sv-sissach-refresh'])->orderBy('id')->get();
abort_unless($tenants->isNotEmpty(), 409);
$db->beginTransaction();
try {
    foreach ($tenants as $tenant) {
        $actor = Account::where('active', true)->where('api_only', false)->whereHas('tenants', fn ($q) => $q
            ->where('clubora.tenants.id', $tenant->id)->whereIn('role', ['admin','office']))->orderBy('id')->get()
            ->first(fn ($a) => $a->hasUnrestrictedBackofficeAccess($tenant));
        abort_unless($actor, 403);
        $service = app(MigrationCompletionService::class);
        $preview = $service->run($actor, $tenant); $plans[] = $preview;
        if ($mode === 'preview') continue;
        if ($mode === 'apply') abort_unless(isset($expected[(string)$tenant->id])
            && hash_equals($expected[(string)$tenant->id], $preview['plan_hash']), 409);
        $beforePlans = $db->table('clubora.training_plans')->where('tenant_id', $tenant->id)->orderBy('id')->get();
        $applied = $service->run($actor, $tenant, $preview['plan_hash']);
        $again = $service->run($actor, $tenant);
        abort_unless($again['self_fallback'] === 0 && $again['plan_links'] === 0, 409);
        if ($mode === 'qa') {
            $linked = App\ClubUnio\Models\LegacyTrainingPlan::where('tenant_id', $tenant->id)->get()->first(fn($r)=>$r->state==='imported');
            if ($linked) {
                try {
                    $id = app(App\ClubUnio\Services\LegacyTrainingPlanImporter::class)->import($actor, $tenant, $linked->id,
                        ['revision'=>$linked->revision, 'owner_id'=>$linked->owner_id, 'team_season_id'=>$linked->team_season_id,
                            'decision_note'=>'Idempotency check', 'schematic_confirmed'=>true]);
                    abort_unless((int) $id === (int) $linked->plan_id, 409);
                } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                    // The native historical write guard remains authoritative and must still reject a second import.
                    if (! $linked->getAttribute('legacy_read_only') || $error->getStatusCode() !== 409) throw $error;
                }
            }
        }
        abort_unless($beforePlans->toJson() === $db->table('clubora.training_plans')->where('tenant_id', $tenant->id)->orderBy('id')->get()->toJson(), 409);
        $report = app(MigrationReviewList::class)->report($actor, $tenant, 'members');
        $results[] = array_diff_key($applied, ['plan_hash'=>true]) + ['open_after'=>$report['counts']['open'], 'repeat_writes'=>0, 'training_content_unchanged'=>true];
    }
    abort_unless(Http::recorded()->isEmpty()
        && Mail::sent(fn(Illuminate\Mail\Mailable $mail)=>true)->isEmpty()
        && Mail::queued(fn(Illuminate\Mail\Mailable $mail)=>true)->isEmpty(), 409);
    if ($mode === 'apply') $db->commit(); else $db->rollBack();
} catch (Throwable $error) {
    $db->rollBack(); throw $error;
}
echo json_encode(['passed'=>true, 'mode'=>$mode, 'plans'=>$mode !== 'apply'?$plans:[], 'results'=>$results,
    'outbound'=>0, 'rollback'=>$mode !== 'apply'], JSON_THROW_ON_ERROR).PHP_EOL;
