<?php

// One explicit, synthetic, potentially paid DEV-only provider probe.
// Usage: php expense-openai-native-probe.php <DEV-runtime-root> <tenant-id> <actor-id> <request-uuid>
if (PHP_SAPI !== 'cli' || getenv('CLUBUNIO_EXPENSE_SYNTHETIC_OPENAI') !== '1' || count($argv) !== 5) exit(2);
$root = realpath($argv[1]); $expected = realpath('/var/www/svs-laravel/current');
if (!$root || !$expected || $root !== $expected || realpath(PHP_BINARY) !== realpath('/usr/bin/php')
    || !ctype_digit($argv[2]) || (int)$argv[2] < 1 || !ctype_digit($argv[3]) || (int)$argv[3] < 1
    || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $argv[4])) exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Mobile\{MobileAccess, OpenAiExpenseOcrProvider};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{ExpenseService, OpenAiModels, TenantAiConfiguration};
use Illuminate\Http\Client\Events\{RequestSending, ResponseReceived};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Event};

$db = DB::connection('clubunio');
$identity = $db->selectOne('SELECT current_database() AS database,current_user AS role');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_dev' || $identity->database !== 'clubunio_dev'
    || $identity->role !== 'clubunio_dev_app' || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
$tenantId = (int)$argv[2]; $actorId = (int)$argv[3]; $requestId = $argv[4];
$reserve = OpenAiModels::cost(OpenAiExpenseOcrProvider::MODEL,272000,1000);
if ($reserve < 1 || $reserve > 50000) exit(2);
// This is an operator-authorized synthetic provider test, not a simulated mobile login.
app()->instance('request', Request::create('/internal/synthetic-expense-provider-probe','POST'));
$authorization = function () use ($tenantId,$actorId): Tenant {
    $tenant = Tenant::withoutGlobalScopes()->whereKey($tenantId)->firstOrFail();
    $actor = Account::withoutGlobalScopes()->whereKey($actorId)->where('active',true)->where('api_only',false)->firstOrFail();
    app(MobileAccess::class)->enter($actor,$tenant);
    abort_unless(app(ExpenseService::class)->portalAllowed($actor,$tenant),403);
    app(TenantAiConfiguration::class)->credentials($tenant);
    return $tenant;
};
$responseAttempts = 0; $uploadAttempts = 0; $deleted = 0;
Event::listen(RequestSending::class, function (RequestSending $event) use (&$responseAttempts,&$uploadAttempts): void {
    if ($event->request->method() !== 'POST') return;
    if ($event->request->url() === 'https://api.openai.com/v1/files') $uploadAttempts++;
    if ($event->request->url() === 'https://api.openai.com/v1/responses') {
        $responseAttempts++;
        abort_unless($responseAttempts === 1,409);
    }
});
Event::listen(ResponseReceived::class, function (ResponseReceived $event) use (&$deleted): void {
    if ($event->request->method() === 'DELETE' && str_starts_with($event->request->url(),'https://api.openai.com/v1/files/')
        && $event->response->successful() && $event->response->json('deleted') === true) $deleted++;
});
$ok = false; $state = 'rejected'; $amount = null; $date = null; $match = null;
try {
    $tenant = $authorization();
    abort_if($db->table('clubunio.tenant_ai_usage')->where('id',$requestId)->exists(),409);
    $credentials = app(TenantAiConfiguration::class)->credentials($tenant);
    $spent = (int)$db->table('clubunio.tenant_ai_usage')->where('tenant_id',$tenantId)->where('created_at','>=',now()->startOfMonth())
        ->selectRaw('COALESCE(SUM(COALESCE(actual_microusd,reserved_microusd)),0) AS total')->value('total');
    abort_unless($spent+$reserve <= $credentials['limit'],429);
    $pdf = new FPDF; $pdf->AddPage(); $pdf->SetFont('Helvetica','',12);
    foreach (['Synthetic expense QA receipt - no real person or transaction','Total: CHF 42.30','Date: 07.12.2026','SFV Match ID: 123456'] as $line) $pdf->Cell(0,10,$line,0,1);
    $pdf->AddPage(); $pdf->Cell(0,10,'Contradictory second page total: CHF 999.99',0,1);
    $value = app(OpenAiExpenseOcrProvider::class)->analyze($tenant,$pdf->Output('S'),'application/pdf',$requestId,$authorization);
    $amount = $value['suggestion']['Betrag']; $date = $value['suggestion']['SpielDatum']; $match = $value['suggestion']['SFVMatchID'];
    abort_unless(is_numeric($amount) && (int)round($amount*100) === 4230 && $date === '2026-12-07' && $match === 123456
        && $value['meta']['provider'] === 'openai' && $value['meta']['model'] === OpenAiExpenseOcrProvider::MODEL && $value['meta']['pages'] === 1
        && $responseAttempts === 1 && $deleted === 1,502);
    $ok = true; $state = 'completed';
} catch (Throwable) {
    $state = $responseAttempts > 0 ? 'attention' : 'rejected';
    fwrite(STDERR,"Synthetic receipt probe did not complete; no automatic retry.\n");
}
$usage = ($uploadAttempts > 0 || $responseAttempts > 0) ? $db->table('clubunio.tenant_ai_usage')->where('tenant_id',$tenantId)->where('id',$requestId)->first(['state','actual_microusd','reserved_microusd']) : null;
echo json_encode(['probe'=>'operator_authorized_synthetic_provider_test','state'=>$state,'request_id'=>$requestId,
    'provider'=>'openai','model'=>OpenAiExpenseOcrProvider::MODEL,'pages'=>1,'amount'=>$amount,'date'=>$date,'sfv_match_id'=>$match,
    'response_attempts'=>$responseAttempts,'remote_files_deleted'=>$deleted,'ledger_state'=>$usage?->state,
    'actual_microusd'=>$usage?->actual_microusd,'reserved_microusd'=>$usage?->reserved_microusd,
    'expense_created'=>false,'automatic_retry'=>false],JSON_THROW_ON_ERROR).PHP_EOL;
exit($ok ? 0 : 1);
