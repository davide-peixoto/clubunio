<?php
/** Native DEV/Stage acceptance. Every fixture is synthetic and rolled back; no provider HTTP. */
if (PHP_SAPI !== 'cli' || count($argv) !== 3 || !in_array($argv[2], ['dev', 'stage'], true)) exit(2);
$target = $argv[2];
$root = realpath($argv[1]);
$expectedRoot = $target === 'dev' ? '/var/www/svs-laravel/current' : '/home/runcloud/webapps/ClubUnioStage';
if ($root === false || $root !== realpath($expectedRoot)) exit(2);
if ($target === 'dev' && gethostname() !== 'svs-pi-server') exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Integrations\{IntegrationConnection, IntegrationConnections, PaymentRouting};
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Integrations\Payments\Sandbox\{SandboxGate, SandboxCheckoutService, SandboxConnectionService, SandboxPaymentEventIngress};
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Notification, Queue};
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_'.$target
    || $db->selectOne('SELECT current_user AS name')->name !== 'clubunio_'.$target.'_app') exit(2);
Http::preventStrayRequests();
Mail::fake(); Notification::fake(); Queue::fake();
$checks = []; $failed = []; $rollback = false; $ok = false; $phase = 'preflight'; $diagnostics = null;
$assert = function (bool $condition, string $label) use (&$checks, &$failed): void {
    if (!$condition) { $failed[] = $label; throw new LogicException('native_qa_assertion_failed'); }
    $checks[] = $label;
};
$reject = function (string $kind, callable $action, string $label) use ($assert, $db): void {
    $denied = false;
    try { $db->transaction($action); }
    catch (Throwable $error) {
        $denied = match ($kind) {
            '409', '422', '404' => $error instanceof HttpExceptionInterface && $error->getStatusCode() === (int) $kind,
            'unique', 'foreign_key' => $error instanceof Illuminate\Database\QueryException
                && ($error->errorInfo[0] ?? null) === ($kind === 'unique' ? '23505' : '23503'),
            default => $error instanceof LogicException || $error instanceof InvalidArgumentException,
        };
    }
    $assert($denied, $label);
};
$tables = ['tenants', 'integration_connections', 'integration_payment_policies', 'integration_payment_accounts',
    'integration_payment_transactions', 'integration_payment_events', 'integration_sandbox_checkouts', 'platform_changes'];
$before = [];
$tag = 'sandbox-native-qa-'.bin2hex(random_bytes(8));
$tenantIds = [];
try {
    $assert(config('clubunio-payment-sandbox.deployment') === $target && app(SandboxGate::class)->enabled(), 'sandbox_gate_matches_deployment_host');
    $assert(!app()->environment('local', 'testing'), 'native_runtime_not_testing_override');
    $originalUrl = config('app.url');
    try {
        config(['app.url' => 'https://prod.clubunio.ch']);
        $assert(!app(SandboxGate::class)->enabled(), 'sandbox_gate_rejects_wrong_host');
    } finally { config(['app.url' => $originalUrl]); }
    $invalidProvider = new IntegrationConnection;
    $invalidProvider->forceFill(['provider' => 'payrexx', 'mode' => 'sandbox']);
    $reject('404', fn () => app(SandboxGate::class)->connection($invalidProvider), 'deferred_payrexx_not_enabled');
    // This probe never creates an invoice. Guard against accidental financial side effects.
    $phase = 'register_financial_write_guard';
    $db->listen(function ($event): void {
        if ($event->connectionName !== 'clubunio') return;
        if (preg_match('/\A\s*(?:insert\s+into|update|delete\s+from)\s+["\x60]?clubunio["\x60]?\.["\x60]?(?:invoices|invoice_lines|invoice_categories|invoice_statuses|bexio_balances|sponsor_run_invoices)\b/i', $event->sql)) {
            throw new LogicException('native_qa_financial_write_forbidden');
        }
    });
    $phase = 'foundation_schema_probe';
    $assert(app(IntegrationConnections::class)->installed() && app(PaymentIdentityStore::class)->installed()
        && app(PaymentRouting::class)->installed(), 'foundation_schema_installed');
    $phase = 'baseline_table_counts';
    foreach ($tables as $table) $before[$table] = $db->table('clubunio.'.$table)->count();
    $phase = 'synthetic_fixture_transaction';
    $db->beginTransaction();
    $db->statement("SET LOCAL statement_timeout='30s'");
    $db->statement("SET LOCAL lock_timeout='5s'");
    // New tenant scopes prevent touching any customer connection, account or credentials.
    foreach (['primary', 'foreign'] as $suffix) $tenantIds[] = (int) $db->table('clubunio.tenants')->insertGetId([
        'name' => 'Synthetic sandbox rollback QA', 'slug' => $tag.'-'.$suffix]);
    [$tenantId, $foreignTenantId] = $tenantIds;
    $actorId = $db->table('clubunio.platform_admins as p')->join('clubunio.accounts as a', 'a.id', '=', 'p.account_id')
        ->where('p.active', true)->where('a.active', true)->where('a.api_only', false)->value('a.id');
    $assert($actorId !== null, 'active_platform_administrator_available');
    $actor = Account::findOrFail($actorId);
    $identities = app(PaymentIdentityStore::class); $routing = app(PaymentRouting::class);
    // Per-run synthetic HMAC fixture; never a provider-issued credential.
    $fixtureSigningSecret = 'whsec_'.bin2hex(random_bytes(24));
    $createConnection = function (int $tenant, string $provider, string $mode = 'sandbox') use ($actor, $fixtureSigningSecret) {
        $row = new IntegrationConnection;
        $row->forceFill(['tenant_id' => $tenant, 'provider' => $provider, 'mode' => $mode, 'status' => 'ready',
            'revision' => 1, 'updated_by' => $actor->id, 'credentials' => ['webhook_secret' => $fixtureSigningSecret]])->save();
        return $row;
    };
    $stripe = $createConnection($tenantId, 'stripe');
    $sumup = $createConnection($tenantId, 'sumup');
    $foreign = $createConnection($foreignTenantId, 'stripe');
    $simulation = $createConnection($tenantId, 'stripe', 'simulation');
    $scope = ['tenant_id' => $tenantId, 'connection_id' => (int) $stripe->id, 'mode' => 'sandbox'];
    $sumupScope = ['tenant_id' => $tenantId, 'connection_id' => (int) $sumup->id, 'mode' => 'sandbox'];
    $foreignScope = ['tenant_id' => $foreignTenantId, 'connection_id' => (int) $foreign->id, 'mode' => 'sandbox'];
    $account = $identities->bindAccount($scope, 'acct_'.$tag);
    $sumupAccount = $identities->bindAccount($sumupScope, 'M'.$tag);
    $assert($identities->activeAccount($scope)['id'] === $account['id'], 'sandbox_account_lookup_scoped');
    $reject('logic', fn () => $identities->bindAccount($foreignScope, 'acct_'.$tag), 'same_merchant_cannot_cross_tenants');
    $saveRouting = function (string $purpose, string $online, ?int $connection = null) use ($routing, $actor, $tenantId): array {
        $prior = $routing->configuration($tenantId, 'sandbox')['policies'][$purpose];
        return $routing->save($actor, $tenantId, ['mode' => 'sandbox', 'purpose' => $purpose, 'online_mode' => $online,
            'connection_id' => $connection, 'revision' => $prior['revision'], 'reason' => 'Synthetic rollback-only sandbox native acceptance']);
    };
    $saveRouting('default', 'enabled', (int) $stripe->id);
    $saveRouting('general_invoice', 'inherit');
    $saveRouting('membership_fee', 'disabled');
    $decision = $routing->resolve($tenantId, 'general_invoice', 'payment.checkout.create', 'CHF', 'sandbox');
    $assert($decision['allowed'] && $decision['binding']['account_id'] === $account['id'], 'sandbox_routing_binds_verified_account');
    $assert(!$routing->resolve($tenantId, 'general_invoice')['allowed'], 'sandbox_policy_does_not_enable_simulation');
    $assert(!$routing->resolve($foreignTenantId, 'general_invoice', 'payment.checkout.create', 'CHF', 'sandbox')['allowed'], 'sandbox_routing_does_not_leak_tenant');
    $assert(!$routing->resolve($tenantId, 'membership_fee', 'payment.checkout.create', 'CHF', 'sandbox')['allowed'], 'disabled_purpose_overrides_ready_default');
    $reject('422', fn () => $saveRouting('sponsor_run', 'enabled', (int) $simulation->id), 'simulation_connection_rejected_by_sandbox_routing');
    $reject('422', fn () => $saveRouting('sponsor_run', 'enabled', (int) $foreign->id), 'foreign_tenant_connection_rejected_by_routing');
    $reference = 'cu-'.str_replace('-', '', (string) Str::uuid());
    $reservation = ['reference' => $reference, 'amount_minor' => 1250, 'currency' => 'CHF'];
    $transaction = $identities->reserveTransaction($scope, $account['id'], $reservation);
    $same = $identities->reserveTransaction($scope, $account['id'], $reservation);
    $assert($same['id'] === $transaction['id'] && $transaction['external_checkout_id'] === null, 'reservation_idempotent_before_provider_post');
    $reject('logic', fn () => $identities->reserveTransaction($scope, $account['id'], array_replace($reservation, ['amount_minor' => 1251])), 'reserved_amount_immutable');
    $checkoutId = 'cs_test_'.str_replace('-', '', (string) Str::uuid());
    $identities->bindExternalIds($scope, $transaction['id'], $checkoutId, 'pi_'.str_replace('-', '', (string) Str::uuid()));
    $assert($identities->resolve($scope, $account['id'], 'checkout', $checkoutId)['id'] === $transaction['id'], 'provider_checkout_maps_original_reservation');
    $reject('logic', fn () => $identities->bindExternalIds($scope, $transaction['id'], 'cs_test_changed'), 'external_checkout_identity_immutable');
    $reject('logic', fn () => $identities->transaction($foreignScope, $transaction['id']), 'foreign_scope_cannot_read_transaction');
    $nonce = bin2hex(random_bytes(32));
    $ledger = ['tenant_id' => $tenantId, 'connection_id' => $stripe->id, 'account_id' => $account['id'],
        'payment_transaction_id' => $transaction['id'], 'invoice_id' => null, 'invoice_revision' => null,
        'purpose' => 'general_invoice', 'client_request_id' => (string) Str::uuid(), 'reference' => $reference,
        'amount_minor' => 1250, 'currency' => 'CHF', 'binding_encrypted' => Crypt::encryptString(json_encode($decision['binding'], JSON_THROW_ON_ERROR)),
        'active_key' => hash('sha256', $tag), 'state' => 'pending', 'checkout_url_encrypted' => Crypt::encryptString('https://checkout.stripe.com/c/pay/'.$checkoutId),
        'callback_token_encrypted' => Crypt::encryptString($nonce), 'callback_token_hash' => hash('sha256', $nonce),
        'callback_expires_at' => now()->addHour(), 'creation_request_id' => str_replace('-', '', (string) Str::uuid()), 'created_at' => now(), 'updated_at' => now()];
    $ledgerId = $db->table('clubunio.integration_sandbox_checkouts')->insertGetId($ledger);
    $row = $db->table('clubunio.integration_sandbox_checkouts')->where('id', $ledgerId)->first();
    $assert(!str_contains($row->callback_token_encrypted, $nonce) && !str_contains($row->binding_encrypted, 'general_invoice'), 'callback_and_route_binding_encrypted_at_rest');
    $dto = app(SandboxCheckoutService::class)->dto($row, false);
    $assert($dto['mode'] === 'sandbox' && $dto['amount_minor'] === 1250 && $dto['checkout_url'] === null
        && !str_contains(json_encode($dto), $nonce) && !array_key_exists('credentials', $dto), 'app_dto_hides_nonce_binding_and_checkout_url_on_status');
    $assert(app(SandboxCheckoutService::class)->dto($row, true)['checkout_url'] === 'https://checkout.stripe.com/c/pay/'.$checkoutId, 'checkout_dto_uses_original_encrypted_url');
    $ingress = app(SandboxPaymentEventIngress::class); $now = time();
    $body = json_encode(['id' => 'evt_native'.bin2hex(random_bytes(8)), 'object' => 'event', 'livemode' => false,
        'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => $checkoutId, 'object' => 'checkout.session', 'livemode' => false,
            'payment_status' => 'paid', 'status' => 'complete', 'amount_total' => 1250, 'currency' => 'chf', 'client_reference_id' => $reference]]], JSON_THROW_ON_ERROR);
    $signature = 't='.$now.',v1='.hash_hmac('sha256', $now.'.'.$body, $fixtureSigningSecret);
    $firstEvent = $ingress->stripe($scope, $account['id'], $body, $signature, $now);
    $duplicateEvent = $ingress->stripe($scope, $account['id'], $body, $signature, $now);
    $assert(!$firstEvent['duplicate'] && $duplicateEvent['duplicate'] && $firstEvent['event_id'] === $duplicateEvent['event_id'], 'native_signed_webhook_is_idempotent');
    $reject('logic', fn () => $ingress->stripe($scope, $account['id'], $body.' ', $signature, $now), 'tampered_stripe_webhook_rejected');
    $reject('logic', fn () => $ingress->stripe($scope, $account['id'], $body, $signature, $now + 301), 'expired_stripe_signature_rejected');
    $receipt = $ingress->callback($scope, $account['id'], $transaction['id'], $nonce, $nonce, '', 'browser_return');
    $assert($receipt['mode'] === 'sandbox', 'nonce_callback_enqueues_reread_signal_only');
    $reject('logic', fn () => $ingress->callback($scope, $account['id'], $transaction['id'], str_repeat('0', 64), $nonce), 'invalid_callback_nonce_rejected');
    $assert($identities->transaction($scope, $transaction['id'])['state'] === 'pending', 'callback_paid_claim_never_marks_transaction_paid');
    $otherTransaction = $identities->reserveTransaction($sumupScope, $sumupAccount['id'], ['reference' => 'cu-'.str_replace('-', '', (string) Str::uuid()), 'amount_minor' => 1250, 'currency' => 'CHF']);
    $foreignLedger = array_replace($ledger, ['client_request_id' => (string) Str::uuid(), 'reference' => $otherTransaction['reference'],
        'payment_transaction_id' => $otherTransaction['id'], 'active_key' => hash('sha256', $tag.'foreign')]);
    $reject('foreign_key', fn () => $db->table('clubunio.integration_sandbox_checkouts')->insert($foreignLedger), 'native_ledger_composite_fk_rejects_cross_account_transaction');
    $duplicateLedger = array_replace($ledger, ['client_request_id' => (string) Str::uuid(), 'reference' => $otherTransaction['reference'],
        'payment_transaction_id' => $otherTransaction['id'], 'connection_id' => $sumup->id, 'account_id' => $sumupAccount['id']]);
    $reject('unique', fn () => $db->table('clubunio.integration_sandbox_checkouts')->insert($duplicateLedger), 'native_active_invoice_key_unique');
    foreach (['SELECT', 'INSERT', 'UPDATE'] as $privilege) $assert((bool) $db->selectOne("SELECT has_table_privilege(current_user,'clubunio.integration_sandbox_checkouts',?) AS allowed", [$privilege])->allowed, 'sandbox_ledger_role_'.$privilege);
    $assert(!$db->selectOne("SELECT has_table_privilege(current_user,'clubunio.integration_sandbox_checkouts','DELETE') AS allowed")->allowed, 'sandbox_ledger_history_delete_denied');
    $safe = app(SandboxConnectionService::class)->configuration($tenantId);
    $assert(!str_contains(json_encode($safe), 'whsec_'), 'platform_configuration_does_not_expose_signing_secret');
    foreach (['de', 'en'] as $locale) {
        $html = view('clubunio.payments.sandbox-return', ['locale' => $locale, 'appLink' => 'clubunio-payments://return?tenant='.$tenantId.'&attempt='.$ledgerId])->render();
        $assert(str_contains($html, 'lang="'.$locale.'"') && str_contains($html, trans('payment_sandbox.open_app', [], $locale))
            && !str_contains($html, 'payment_sandbox.') && !str_contains($html, $nonce), 'native_'.$locale.'_app_return_render');
    }
    $saveRouting('general_invoice', 'disabled');
    $reject('409', fn () => $routing->withBinding($decision['binding'], fn () => null), 'disabled_routing_invalidates_reserved_binding');
    $assert($identities->transaction($scope, $transaction['id'])['reference'] === $reference, 'routing_disable_preserves_historical_mapping');
    $assert(true, 'no_financial_table_writes_under_query_guard');
    $assert(Http::recorded()->isEmpty(), 'no_provider_http_requests');
    $assert(Mail::sent(Illuminate\Mail\Mailable::class)->isEmpty()
        && Mail::queued(Illuminate\Mail\Mailable::class)->isEmpty()
        && Notification::sentNotifications() === [] && Queue::pushedJobs() === [], 'no_mail_notifications_or_queue_delivery');
    $ok = true;
} catch (Throwable $error) {
    $diagnostics = ['phase' => $phase, 'class' => class_basename($error), 'file' => basename($error->getFile()), 'line' => $error->getLine()];
    // Internal machine codes only; arbitrary exception text may contain SQL, PII or credentials.
    if (preg_match('/\A[a-z][a-z0-9_]{2,99}\z/D', $error->getMessage())) $diagnostics['code'] = $error->getMessage();
    $diagnostics['frames'] = array_slice(array_map(fn ($f) => ['class' => $f['class'] ?? null, 'function' => $f['function'] ?? null,
        'file' => isset($f['file']) ? basename($f['file']) : null, 'line' => $f['line'] ?? null], $error->getTrace()), 0, 6);
    if ($failed === []) $failed[] = 'native_qa_unexpected_'.class_basename($error);
} finally {
    try { while ($db->transactionLevel() > 0) $db->rollBack(); $rollback = true; }
    catch (Throwable) { $rollback = false; $failed[] = 'rollback_failed'; }
}
if ($rollback && $before !== []) {
    foreach ($tables as $table) {
        // Row scopes, not global counts: other tenants may legitimately change concurrently.
        $query = $db->table('clubunio.'.$table);
        if ($table === 'tenants') $remaining = $query->whereIn('id', $tenantIds)->count();
        else $remaining = $query->whereIn('tenant_id', $tenantIds)->count();
        if ($remaining !== 0) $failed[] = 'rollback_left_fixture_'.$table;
        else $checks[] = 'rollback_removed_fixture_'.$table;
    }
}
echo json_encode(['ok' => $ok && $failed === [] && $rollback, 'target' => $target, 'rollback' => $rollback,
    'count' => count($checks), 'checks' => $checks, 'failed' => $failed, 'diagnostics' => $diagnostics], JSON_THROW_ON_ERROR).PHP_EOL;
exit($ok && $failed === [] && $rollback ? 0 : 1);
