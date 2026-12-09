<?php

/**
 * Native runtime smoke test, always rolled back. No PHPUnit/Mockery required.
 * php owner-platform-dev-qa.php /absolute/app/path clubunio_dev [clubunio|clubora]
 * No provider, mail, queue or payment dispatch is permitted.
 */

declare(strict_types=1);

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PlatformOnboarding;
use App\ClubUnio\Services\PlatformOperations;
use App\ClubUnio\Services\PlatformSubscriptions;
use App\ClubUnio\Services\PlatformTenantSmtp;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

if (PHP_SAPI !== 'cli' || ($argv[2] ?? null) !== 'clubunio_dev') {
    fwrite(STDERR, "Explicit app path and exact clubunio_dev argument required.\n");
    exit(2);
}
$appPath = realpath($argv[1] ?? '');
$schema = $argv[3] ?? 'clubunio';
if (!$appPath || !is_file($appPath.'/bootstrap/app.php') || !in_array($schema,['clubunio','clubora'],true)) {
    fwrite(STDERR, "Invalid application path or reviewed schema.\n");
    exit(2);
}
require $appPath.'/vendor/autoload.php';
$app = require $appPath.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$db = null;
$initialLevel = 0;
$createdTenantIds = [];
$createdAccountIds = [];
$checks = [];
$failure = null;
$assert = static function (bool $condition,string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('QA_ASSERT:'.$label);
    $checks[] = $label;
};
$table = static fn(string $name): string => $schema.'.'.$name;

try {
    $db = DB::connection('clubunio');
    if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_dev'
        || $db->selectOne('SELECT current_database() AS name')->name !== 'clubunio_dev') {
        throw new RuntimeException('QA_ASSERT:Exact native ClubUnio DEV database required');
    }
    $assert((new Tenant)->getTable() === $table('tenants'),'runtime_tenant_schema');
    $assert((new Account)->getTable() === $table('accounts'),'runtime_account_schema');
    Http::preventStrayRequests();
    Mail::fake();
    Queue::fake();
    config(['clubunio-representatives.enabled'=>false,'clubunio-bexio-contacts.enabled'=>false]);
    $initialLevel = $db->transactionLevel();
    if ($initialLevel !== 0) throw new RuntimeException('QA_ASSERT:No caller transaction allowed');
    $db->beginTransaction();
    $tag = 'owner-qa-'.Str::lower(Str::random(12));
    $actor = new Account;
    $actor->forceFill(['username'=>$tag.'@example.test','display_name'=>'Synthetic owner QA',
        'password'=>Hash::make(Str::random(48)),'active'=>true,'api_only'=>false])->save();
    $createdAccountIds[] = (int)$actor->id;
    $db->table($table('platform_admins'))->insert(['account_id'=>$actor->id,'active'=>true]);
    $one = Tenant::create(['slug'=>$tag.'-one','name'=>'Synthetic owner QA one']);
    $two = Tenant::create(['slug'=>$tag.'-two','name'=>'Synthetic owner QA two']);
    $createdTenantIds = [(int)$one->id,(int)$two->id];

    // Resumable setup and bounded team migration; no real member or tenant touched.
    $onboarding = app(PlatformOnboarding::class);
    $onboarding->save($actor,$one,['revision'=>0,'contact_name'=>'Synthetic contact',
        'contact_email'=>'synthetic@example.test','steps'=>['contacts']]);
    $assert((int)$db->table($table('platform_onboarding'))->where('tenant_id',$one->id)->value('revision')===1,'onboarding_revision_saved');
    $onboarding->save($actor,$one,['revision'=>1,'contact_name'=>'Synthetic contact',
        'contact_email'=>'synthetic@example.test','steps'=>['contacts','branding']]);
    $assert((int)$db->table($table('platform_onboarding'))->where('tenant_id',$one->id)->value('revision')===2,'onboarding_resumed');
    try {
        $onboarding->save($actor,$one,['revision'=>0]);
        throw new RuntimeException('QA_ASSERT:stale_onboarding_rejected');
    } catch (HttpExceptionInterface $e) { $assert($e->getStatusCode()===409,'stale_onboarding_rejected'); }
    $rows = [['external_id','name','description'],['team-001','Synthetic team','Native QA only']];
    $batch = $onboarding->stage($actor,$one,'teams',$rows,[]);
    $assert($batch===$onboarding->stage($actor,$one,'teams',$rows,[]),'import_stage_idempotent');
    $assert($onboarding->preview($one,$batch)['rows'][0]['errors']===[],'import_preview_valid');
    try {
        $onboarding->preview($two,$batch);
        throw new RuntimeException('QA_ASSERT:import_tenant_isolation');
    } catch (HttpExceptionInterface $e) { $assert($e->getStatusCode()===404,'import_tenant_isolation'); }
    $onboarding->apply($actor,$one,$batch);
    $onboarding->apply($actor,$one,$batch);
    $assert($db->table($table('teams'))->where('tenant_id',$one->id)->count()===1,'import_apply_idempotent');
    $assert($db->table($table('teams'))->where('tenant_id',$two->id)->count()===0,'import_other_tenant_unchanged');
    $assert($db->table($table('platform_imports'))->where('id',$batch)->value('status')==='applied','import_ledger_applied');

    // Contract arithmetic and billing preview only; no invoices/providers/payments.
    $subscriptions = app(PlatformSubscriptions::class);
    $before = $subscriptions->metrics()['CHF'] ?? ['active'=>0,'mrr_minor'=>0,'unpaid_minor'=>0];
    $contract = ['revision'=>0,'reason'=>'Synthetic native contract QA','status'=>'active',
        'starts_on'=>today()->startOfMonth()->toDateString(),'renews_on'=>today()->startOfMonth()->addYear()->toDateString(),
        'package'=>'club','interval'=>'month','currency'=>'CHF','base_minor'=>10001,'discount_bps'=>1000,
        'modules'=>['members'],'addons'=>[['label'=>'Synthetic addon','minor'=>1000]],
        'oneoffs'=>[['label'=>'Synthetic setup','minor'=>5000]]];
    $subscriptions->save($actor,(int)$one->id,$contract);
    $previewInput = ['revision'=>1,'period_start'=>$contract['starts_on'],'include_oneoffs'=>true,'reason'=>'Synthetic native billing QA'];
    $previewId = $subscriptions->preview($actor,(int)$one->id,$previewInput);
    $assert($previewId===$subscriptions->preview($actor,(int)$one->id,$previewInput),'billing_preview_idempotent');
    $assert((int)$db->table($table('platform_billing_previews'))->where('id',$previewId)->value('total_minor')===14901,'billing_integer_rounding');
    $after = $subscriptions->metrics()['CHF'];
    $assert($after['active']-$before['active']===1,'billing_active_metric');
    $assert($after['mrr_minor']-$before['mrr_minor']===9901,'billing_mrr_integer_metric');
    $assert($after['unpaid_minor']-$before['unpaid_minor']===14901,'billing_unpaid_integer_metric');
    $assert($db->table($table('platform_subscriptions'))->where('tenant_id',$two->id)->count()===0,'subscription_tenant_isolation');

    // Owner-recorded evidence is labelled evidence, never a claimed live probe.
    $operations = app(PlatformOperations::class);
    $operations->record($actor,['tenant_id'=>$one->id,'environment'=>'dev','kind'=>'backup','status'=>'unknown',
        'title'=>'Synthetic backup evidence','evidence'=>'Synthetic QA record; no actual backup claimed.',
        'observed_at'=>now()->subMinute()->toIso8601String(),'valid_until'=>now()->addHour()->toIso8601String()]);
    $records = $operations->records('dev',(int)$one->id);
    $assert(count($records)===1 && $records[0]->effective_status==='unknown','operations_evidence_roundtrip');
    $assert($operations->records('dev',(int)$two->id)===[],'operations_tenant_isolation');

    // Save and read encrypted synthetic SMTP configuration; never resolve DNS/connect.
    $smtp = app(PlatformTenantSmtp::class);
    $smtpPassword = Str::random(40);
    $smtpInput = ['revision'=>0,'enabled'=>false,'host'=>'smtp.example.test','port'=>587,
        'username'=>'synthetic@example.test','from_address'=>'synthetic@example.test','reason'=>'Synthetic SMTP QA without network'];
    $smtp->save($actor,(int)$one->id,$smtpInput,$smtpPassword);
    $encrypted = (string)$db->table($table('platform_tenant_smtp'))->where('tenant_id',$one->id)->value('encrypted_config');
    $assert(!str_contains($encrypted,$smtpPassword),'smtp_password_encrypted');
    $assert(json_decode(Crypt::decryptString($encrypted),true,512,JSON_THROW_ON_ERROR)['password']===$smtpPassword,'smtp_encryption_roundtrip');
    $metadata = $smtp->metadata((int)$one->id);
    $assert(!array_key_exists('password',$metadata) && $metadata['has_password'] && $metadata['revision']===1,'smtp_metadata_hides_secret');
    $smtpInput['revision'] = 1;
    $smtp->save($actor,(int)$one->id,$smtpInput,null);
    $saved = (string)$db->table($table('platform_tenant_smtp'))->where('tenant_id',$one->id)->value('encrypted_config');
    $assert(json_decode(Crypt::decryptString($saved),true,512,JSON_THROW_ON_ERROR)['password']===$smtpPassword,'smtp_empty_secret_preserved');
    $assert(!$smtp->configured((int)$one->id),'smtp_remains_disabled');
    $assert(!$smtp->metadata((int)$two->id)['has_password'],'smtp_tenant_isolation');
    $assert($db->table($table('tenant_accounts'))->where('account_id',$actor->id)->count()===0,'owner_no_membership_created');
} catch (Throwable $e) {
    $failure = $e;
} finally {
    if ($db && $db->transactionLevel()>$initialLevel) {
        while ($db->transactionLevel()>$initialLevel) $db->rollBack();
    }
}

if ($db && !$db->transactionLevel() && $createdTenantIds) {
    try {
        $assert($db->table($table('tenants'))->whereIn('id',$createdTenantIds)->count()===0,'rollback_tenants_absent');
        $assert($db->table($table('accounts'))->whereIn('id',$createdAccountIds)->count()===0,'rollback_accounts_absent');
        $assert($db->table($table('platform_changes'))->whereIn('actor_id',$createdAccountIds)->count()===0,'rollback_audit_absent');
    } catch (Throwable $rollbackFailure) { $failure ??= $rollbackFailure; }
}
if ($failure) {
    $error = ['class'=>$failure::class,'line'=>$failure->getLine(),'file'=>basename($failure->getFile())];
    if (str_starts_with($failure->getMessage(),'QA_ASSERT:')) $error['assertion'] = substr($failure->getMessage(),10);
    if ($failure instanceof ValidationException) $error['validation_fields'] = array_keys($failure->errors());
    if ($failure instanceof \Illuminate\Database\QueryException) $error['sqlstate'] = $failure->errorInfo[0] ?? null;
    fwrite(STDERR,json_encode(['ok'=>false,'passed'=>count($checks),'checks'=>$checks,'error'=>$error],JSON_THROW_ON_ERROR)."\n");
    exit(1);
}
echo json_encode(['ok'=>true,'database'=>'clubunio_dev','schema'=>$schema,'passed'=>count($checks),'checks'=>$checks,'rollback'=>true,'external_calls'=>false],JSON_THROW_ON_ERROR)."\n";
