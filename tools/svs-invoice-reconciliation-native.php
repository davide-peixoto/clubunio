<?php

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\DashboardService;
use App\ClubUnio\Services\ImportedInvoiceReconciliationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

[$script,$root,$database,$mode] = $argv;
chdir($root);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) {
    fwrite(STDERR, $e::class.' '.$e->getMessage().PHP_EOL.$e->getTraceAsString().PHP_EOL);
    exit(1);
});
$db = DB::connection('clubunio');
abort_unless($db->getDatabaseName() === $database && in_array($mode, ['qa', 'qa-commit', 'apply'], true), 409);
if ($mode !== 'apply') {
    abort_unless(str_starts_with($database, 'clubunio_svs_rehearsal_'), 409);
}
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$capture = json_decode(Crypt::decryptString($input['cipher']), true, 512, JSON_THROW_ON_ERROR);
abort_unless(strtotime($capture['captured_at']) > time() - 10800 && strtotime($capture['captured_at']) <= time(), 409);
Http::preventStrayRequests();
Mail::fake();
Notification::fake();
$tenant = Tenant::findOrFail(12);
$actor = Account::findOrFail(2);
$service = app(ImportedInvoiceReconciliationService::class);
$fingerprint = function () use ($db) {
    $out = [];
    $tables = $db->select("select tablename from pg_tables where schemaname='clubunio' order by tablename");
    foreach ($tables as $row) {
        $table = $row->tablename;
        if (in_array($table, ['invoices', 'invoice_lines', 'bexio_invoice_imports', 'bexio_balances', 'object_changes'])) {
            continue;
        }
        $out[$table] = $db->selectOne('select encode(sha256(convert_to(coalesce(jsonb_agg(to_jsonb(t) order by to_jsonb(t))::text,\'[]\'),\'UTF8\')),\'hex\') hash from clubunio."'.$table.'" t')->hash;
    }
    foreach (['invoices' => ['status_id', 'workflow_status_id', 'invoice_category_id', 'season_id', 'revision', 'updated_at'], 'invoice_lines' => ['status_id', 'contribution', 'updated_at']] as $table => $exclude) {
        $expr = "to_jsonb(t)-ARRAY['".implode("','", $exclude)."']";
        $out[$table] = $db->selectOne("select encode(sha256(convert_to(coalesce(jsonb_agg($expr order by t.id)::text,'[]'),'UTF8')),'hex') hash from clubunio.$table t")->hash;
    }
    foreach (['invoices', 'invoice_lines', 'bexio_invoice_imports', 'bexio_balances', 'object_changes'] as $table) {
        $out[$table.'_other_tenants'] = $db->selectOne("select encode(sha256(convert_to(coalesce(jsonb_agg(to_jsonb(t) order by to_jsonb(t))::text,'[]'),'UTF8')),'hex') hash from clubunio.$table t where tenant_id<>12")->hash;
    }
    $out['cash'] = $db->selectOne("select encode(sha256(convert_to(coalesce(jsonb_agg(jsonb_build_array(id,cash_received_cents,cash_excess_cents) order by id)::text,'[]'),'UTF8')),'hex') hash from clubunio.bexio_balances where tenant_id=12 and (cash_received_cents is not null or cash_excess_cents is not null)")->hash;

    return $out;
};
$db->beginTransaction();
try {
    $before = $fingerprint();
    $plan = $service->run($actor, $tenant, $capture, $input['calendar_policy'] ?? 'separate');
    if ($mode === 'apply') {
        abort_unless(hash_equals($input['expected'], $plan['plan_hash']), 409);
    }
    $applied = $service->run($actor, $tenant, $capture, $input['calendar_policy'] ?? 'separate', $plan['plan_hash']);
    if ($mode !== 'apply') {
        $dashboard = app(DashboardService::class);
        $chart = collect($dashboard->invoicesByStatus($actor, $tenant))->keyBy('status');
        $draft = $db->table('clubunio.bexio_balances')->where('tenant_id', 12)->where('object_type', 'invoice')->where('remote_status', '7')->pluck('object_id')->all();
        abort_unless($dashboard->openInvoices($actor, $tenant)->whereIn('clubunio.invoices.id', $draft)->count() === 0, 409);
        abort_unless(isset($chart['Storniert']), 409);
    }
    $repeat = $service->run($actor, $tenant, $capture, $input['calendar_policy'] ?? 'separate');
    abort_unless($repeat['summary']['changes'] === 0, 409);
    abort_unless($before === $fingerprint(), 409);
    abort_unless(Http::recorded()->isEmpty() && Mail::sent(fn (Mailable $m) => true)->isEmpty() && Mail::queued(fn (Mailable $m) => true)->isEmpty(), 409);
    if ($mode !== 'qa') {
        $db->commit();
    } else {
        $db->rollBack();
    }
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}
echo json_encode(['passed' => true, 'mode' => $mode, 'plan_hash' => $plan['plan_hash'], 'summary' => $applied['summary'], 'repeat_writes' => 0, 'protected_fingerprints' => count($before), 'outbound' => 0, 'rollback' => $mode === 'qa'], JSON_THROW_ON_ERROR),PHP_EOL;
