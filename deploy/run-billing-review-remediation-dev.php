<?php

declare(strict_types=1);

// READ-ONLY POSTCHECK ONLY. No preview/apply wrapper and no database writes.
// Main: php /root/run-billing-review-remediation-dev.php --verify
// Run the separate source-proof SQL before/after the existing atomic service CLI.
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioBillingRecipientService;
use App\ClubUnio\Services\BillingReviewRemediationService;
use App\ClubUnio\Services\MemberAccessService;
use App\ClubUnio\Services\MemberBillingRecipientService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

ini_set('display_errors', '0');
$level = ob_get_level();
ob_start();
$db = null;
$httpAttempts = 0;
$step = 'operator_target';
$exit = 1;
$need = static function (bool $ok): void {
    if (! $ok) {
        throw new LogicException('Postcheck guard');
    }
};
try {
    $need(PHP_SAPI === 'cli' && $argc === 2 && $argv[1] === '--verify');
    $need(function_exists('posix_geteuid') && posix_geteuid() === 0 && gethostname() === 'svs-pi-server');
    $root = '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1';
    $need(is_link('/var/www/svs-laravel/current') && realpath('/var/www/svs-laravel/current') === $root);
    $file = '/root/billing-remediation-approved-ids.json';
    $need(realpath($file) === $file && is_file($file) && fileowner($file) === 0 && (fileperms($file) & 0077) === 0);
    $raw = file_get_contents($file);
    $cohort = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    $need(($cohort['tenant_id'] ?? null) === 4 && ($cohort['actor_id'] ?? $cohort['account_id'] ?? null) === 19
        && ($cohort['status_id'] ?? null) === 4 && is_string($cohort['source_audit_sha256'] ?? null)
        && preg_match('/^[a-f0-9]{64}$/D', $cohort['source_audit_sha256']) === 1);
    $ids = $cohort['approved_company_ids'] ?? null;
    $need(is_array($ids) && count($ids) === 32 && count(array_unique($ids)) === 32
        && array_filter($ids, static fn ($id) => ! is_int($id) || $id < 1) === []);
    sort($ids, SORT_NUMERIC);
    $cached = require $root.'/bootstrap/cache/config.php';
    $connection = $cached['database']['connections']['clubunio'] ?? [];
    $need(($cached['app']['url'] ?? null) === 'https://dev.clubunio.ch'
        && ($connection['driver'] ?? null) === 'pgsql' && ($connection['database'] ?? null) === 'clubunio_dev'
        && ($connection['username'] ?? null) === 'clubunio_dev_app'
        && ($connection['host'] ?? null) === 'clubunio.com;hostaddr=127.0.0.1'
        && (string) ($connection['port'] ?? '') === '15432' && ($connection['sslmode'] ?? null) === 'verify-full'
        && ! isset($connection['read']) && ! isset($connection['write'])
        && ($cached['clubunio-representatives']['enabled'] ?? null) === true
        && ($cached['clubunio-representatives']['tenant_ids'] ?? null) === [4]);
    unset($cached);
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($connection): void {
        $app['config']->set(['database.default' => 'clubunio', 'database.connections' => ['clubunio' => $connection],
            'clubunio.connection' => $connection, 'cache.default' => 'array', 'session.driver' => 'array']);
    });
    $app->beforeBootstrapping(BootProviders::class, static function () use (&$db, &$httpAttempts, $need): void {
        Http::preventStrayRequests();
        Http::fake(static function () use (&$httpAttempts): never { $httpAttempts++; throw new LogicException('HTTP forbidden'); });
        Mail::fake(); Queue::fake(); Notification::fake(); Event::fake();
        $db = DB::connection('clubunio');
        $db->beginTransaction();
        $db->getPdo()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
        $db->getPdo()->exec("SET LOCAL statement_timeout = '15s'");
        $db->getPdo()->exec("SET LOCAL lock_timeout = '3s'");
        $db->disableQueryLog();
        $db->beforeExecuting(static function ($sql) use ($need): void {
            $need(preg_match('/^\s*select\b/i', $sql) === 1);
        });
        $db->setReconnector(static function (): never { throw new LogicException('Reconnect forbidden'); });
    });
    $step = 'readonly_bootstrap';
    $app->make(Kernel::class)->bootstrap();
    $need((new Member)->getTable() === 'clubunio.members');
    $identity = $db->selectOne("select current_database() as db, current_user as role, current_setting('transaction_read_only') as ro");
    $need($identity->db === 'clubunio_dev' && $identity->role === 'clubunio_dev_app' && $identity->ro === 'on');
    request()->setMethod('POST');
    $day = now('Europe/Zurich')->toDateString();
    $tenant = Tenant::findOrFail(4); $actor = Account::findOrFail(19);
    $step = 'fresh_authorization_and_scope';
    $plan = app(BillingReviewRemediationService::class)->preview($actor, $tenant, 4, $ids);
    $need($plan['company_ids'] === $ids && $plan['company_changes'] === 0 && $plan['status_change_needed'] === false
        && $plan['status_members_total'] === 30 && $plan['status_members_currently_included'] === 0);
    $step = 'thirty_two_identities';
    $members = Member::withoutGlobalScopes()->where('tenant_id', 4)->whereIn('id', $ids)->orderBy('id')->get();
    $need($members->count() === 32);
    foreach ($members as $member) {
        $need($member->billing_recipient_mode === 'self' && $member->billing_representative_id === null && (int) $member->status_id !== 4);
        $recipient = app(MemberBillingRecipientService::class)->identity($member);
        $need($recipient['field'] === 'email' && $recipient['representative_id'] === null && $recipient['recipient_id'] === null
            && $recipient['email'] === trim($member->email) && $recipient['name'] === trim($member->company));
    }
    $billing = app(BexioBillingRecipientService::class);
    foreach ($members->take(2) as $member) {
        $need(preg_match('/^[a-f0-9]{64}$/D', $billing->invoiceSnapshot($member)['billing_recipient_version'] ?? '') === 1);
    }
    $step = 'aggregate_postcounts';
    $table = static fn (string $name) => $db->table('clubunio.'.$name)->where('tenant_id', 4);
    $current = app(MemberAccessService::class)->activeMembers($tenant);
    $review = (clone $current)->whereExists(static fn ($q) => $q->selectRaw('1')->from('clubunio.representative_billing_migrations as l')
        ->where('l.tenant_id', 4)->whereColumn('l.member_id', 'clubunio.members.id')->where('l.state', 'review'));
    $counts = ['original_ledger_review' => $table('representative_billing_migrations')->where('state', 'review')->count(),
        'mode_legacy' => $table('members')->where('billing_recipient_mode', 'legacy')->count(),
        'current_all' => (clone $current)->count(), 'current_review_cohort' => (clone $review)->count(),
        'current_review_open' => (clone $review)->where('billing_recipient_mode', 'legacy')->count(),
        'current_review_resolved' => (clone $review)->whereIn('clubunio.members.id', $ids)->where('billing_recipient_mode', 'self')->count(),
        'deceased_total' => $table('members')->where('status_id', 4)->count(),
        'deceased_current' => (clone $current)->where('status_id', 4)->count()];
    $need($counts === ['original_ledger_review' => 1071, 'mode_legacy' => 1039, 'current_all' => 982,
        'current_review_cohort' => 251, 'current_review_open' => 219, 'current_review_resolved' => 32,
        'deceased_total' => 30, 'deceased_current' => 0]);
    $step = 'one_legacy_rejection';
    $legacy = (clone $review)->where('billing_recipient_mode', 'legacy')->orderBy('clubunio.members.id')->firstOrFail();
    foreach ([fn () => $billing->identity($legacy), fn () => $billing->invoiceSnapshot($legacy)] as $check) {
        $blocked = false;
        try { $check(); } catch (ValidationException) { $blocked = true; }
        $need($blocked);
    }
    $need(now('Europe/Zurich')->toDateString() === $day && hash_file('sha256', $file) === hash('sha256', $raw));
    $need($httpAttempts === 0 && Http::recorded()->isEmpty() && Mail::sent(Mailable::class)->isEmpty() && Mail::queued(Mailable::class)->isEmpty()
        && Queue::pushedJobs() === [] && Queue::rawPushes() === [] && Notification::sentNotifications() === []);
    $db->rollBack();
    $need(ob_get_contents() === '');
    ob_end_clean();
    echo json_encode(['verified' => true, 'read_only' => true, 'tenant_id' => 4, 'actor_id' => 19, 'status_id' => 4,
        'counts' => $counts, 'identities_checked' => 32, 'snapshots_checked' => 2, 'legacy_rejections_checked' => 2,
        'cohort_sha256' => hash('sha256', $raw), 'source_audit_sha256' => $cohort['source_audit_sha256'],
        'ledger_content_proof' => 'compare_separate_before_after_sql_hashes', 'external_delivery_approved' => false], JSON_THROW_ON_ERROR).PHP_EOL;
    $exit = 0;
} catch (Throwable) {
    while (ob_get_level() > $level) { ob_end_clean(); }
    fwrite(STDERR, 'DEV billing read-only postcheck failed: '.$step.PHP_EOL);
} finally {
    try { if ($db && $db->transactionLevel() > 0) { $db->rollBack(0); } }
    catch (Throwable) { fwrite(STDERR, "DEV billing postcheck rollback failed.\n"); $exit = 1; }
}
exit($exit);
