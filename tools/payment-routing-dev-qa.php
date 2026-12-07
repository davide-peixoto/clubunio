<?php
/** Native DEV rollback acceptance. No provider request, financial posting or delivery. */
if (PHP_SAPI !== 'cli' || count($argv) !== 2) exit(2);
$root = realpath($argv[1]);
if ($root !== realpath('/var/www/svs-laravel/current') || gethostname() !== 'svs-pi-server') exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Integrations\{IntegrationConnections, InvoicePaymentPurpose, InvoicePaymentService, PaymentRouting};
use App\ClubUnio\Integrations\Payments\PaymentEventsDevelopmentSimulation;
use App\ClubUnio\Models\{Account, Invoice};
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Notification, Queue};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_dev'
    || $db->selectOne('SELECT current_user AS name')->name !== 'clubunio_dev_app') exit(2);
Http::preventStrayRequests();
Mail::fake();
Notification::fake();
Queue::fake();
$checks = [];
$assert = function (bool $condition, string $label) use (&$checks): void {
    if (! $condition) throw new LogicException($label);
    $checks[] = $label;
};
$reject = function (int $status, callable $action, string $label) use ($assert): void {
    $denied = false;
    try { $action(); }
    catch (HttpExceptionInterface $error) { $denied = $error->getStatusCode() === $status; }
    $assert($denied, $label);
};
$tables = ['integration_connections', 'integration_payment_policies', 'integration_payment_attempts',
    'integration_payment_attempt_routes', 'integration_payment_accounts', 'integration_payment_transactions',
    'integration_payment_events', 'invoices', 'invoice_lines', 'members', 'invoice_categories',
    'invoice_statuses', 'bexio_balances', 'sponsor_run_invoices'];
$before = [];
foreach ($tables as $table) $before[$table] = $db->table('clubunio.'.$table)->count();
$lookupState = fn (string $table) => $db->table('clubunio.'.$table)->where('tenant_id', 19490)
    ->orderBy('id')->get(['id', 'code', 'active'])->toJson();
$lookupBefore = [];
foreach (['invoice_categories', 'invoice_statuses'] as $table) $lookupBefore[$table] = $lookupState($table);
$ok = false;
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='30s'");
    $db->statement("SET LOCAL lock_timeout='5s'");
    $connections = app(IntegrationConnections::class);
    $routing = app(PaymentRouting::class);
    $assert($connections->available() && $routing->installed(), 'routing_schema_and_dev_feature_present');
    $tenantId = 19490;
    $assert($db->table('clubunio.tenants')->where('id', $tenantId)->exists(), 'synthetic_demo_tenant_exists');
    $actorId = $db->table('clubunio.platform_admins as p')->join('clubunio.accounts as a', 'a.id', '=', 'p.account_id')
        ->where('p.active', true)->where('a.active', true)->where('a.api_only', false)->value('a.id');
    $actor = Account::findOrFail($actorId);
    $reason = 'Rollback-only native payment routing acceptance';
    $save = function (string $purpose, string $mode, ?int $connection = null) use ($routing, $actor, $tenantId, $reason): array {
        $prior = $routing->configuration($tenantId)['policies'][$purpose];
        return $routing->save($actor, $tenantId, ['purpose' => $purpose, 'online_mode' => $mode,
            'connection_id' => $connection, 'revision' => $prior['revision'], 'reason' => $reason]);
    };
    $nativeConnections = [];
    foreach (['stripe', 'payrexx'] as $provider) {
        $prior = $db->table('clubunio.integration_connections')->where('tenant_id', $tenantId)
            ->where('provider', $provider)->where('mode', 'simulation')->first();
        $nativeConnections[$provider] = $connections->save($actor, $tenantId, ['provider' => $provider,
            'mode' => 'simulation', 'status' => 'ready', 'revision' => $prior?->revision ?? 0, 'reason' => $reason]);
    }
    $stripe = $nativeConnections['stripe'];
    $payrexx = $nativeConnections['payrexx'];
    $save('default', 'enabled', $stripe->id);
    $save('membership_fee', 'disabled');
    $save('general_invoice', 'inherit');
    $save('sponsor_run', 'enabled', $payrexx->id);
    $assert($routing->resolve($tenantId, 'membership_fee')['reason'] === 'disabled', 'membership_off_beats_ready_default');
    $general = $routing->resolve($tenantId, 'general_invoice');
    $assert($general['allowed'] && $general['connection']->id === $stripe->id, 'general_invoice_inherits_explicit_stripe');
    $assert($general['binding']['default_policy_id'] !== null, 'default_policy_revision_is_bound');
    $assert($routing->resolve($tenantId, 'sponsor_run')['connection']->id === $payrexx->id, 'sponsor_run_uses_separate_payrexx');
    $assert($routing->resolve($tenantId, 'unregistered')['reason'] === 'unknown_purpose', 'unknown_purpose_denied');
    $assert($routing->resolve($tenantId, 'sponsor_run', 'payment.checkout.create', 'EUR')['reason'] === 'unsupported_currency', 'unsupported_currency_denied');
    foreach (['payment.authorize', 'payment.capture', 'payment.tokenize', 'payment.charge'] as $capability) {
        $assert(! $routing->resolve($tenantId, 'sponsor_run', $capability)['allowed'], 'unsupported_'.$capability.'_denied');
    }
    $reject(422, fn () => $save('sponsor_run', 'enabled', PHP_INT_MAX), 'foreign_or_missing_connection_rejected');
    $reject(422, fn () => $save('membership_fee', 'disabled', $stripe->id), 'disabled_rule_cannot_hide_connection');
    $assert($routing->withBinding($general['binding'], fn ($decision) => $decision['connection']->id) === $stripe->id, 'native_policy_and_connection_locks_allow_valid_binding');
    $save('general_invoice', 'enabled', $payrexx->id);
    $reject(409, fn () => $routing->withBinding($general['binding'], fn () => false), 'stale_binding_cannot_switch_provider');
    $save('general_invoice', 'enabled', $stripe->id);
    $freshPolicy = $routing->configuration($tenantId)['policies']['general_invoice'];
    $reject(409, fn () => $routing->save($actor, $tenantId, ['purpose' => 'general_invoice', 'online_mode' => 'disabled',
        'connection_id' => null, 'revision' => $freshPolicy['revision'] - 1, 'reason' => $reason]), 'stale_configuration_revision_rejected');
    foreach (['SELECT', 'INSERT'] as $privilege) {
        $assert((bool) $db->selectOne("SELECT has_table_privilege(current_user,'clubunio.integration_payment_attempts',?) AS allowed", [$privilege])->allowed, 'old_attempt_'.$privilege.'_preserved');
    }
    foreach (['UPDATE', 'DELETE'] as $privilege) {
        $assert(! $db->selectOne("SELECT has_table_privilege(current_user,'clubunio.integration_payment_attempts',?) AS allowed", [$privilege])->allowed, 'old_attempt_'.$privilege.'_still_denied');
    }
    foreach (['invoices', 'invoice_categories', 'invoice_lines'] as $table) {
        $assert((bool) $db->selectOne("SELECT has_table_privilege(current_user,?,'UPDATE') AS allowed", ['clubunio.'.$table])->allowed, 'existing_'.$table.'_permits_source_row_locks');
    }
    // DEMO need not have billing catalogues. Seed only inside this rollback transaction.
    $category = $db->table('clubunio.invoice_categories')->where('tenant_id', $tenantId)->where('code', 'other')->first();
    if ($category) {
        $categoryId = (int) $category->id;
        if (! $category->active) $db->table('clubunio.invoice_categories')->where('id', $categoryId)->update(['active' => true]);
    } else {
        $categoryId = (int) $db->table('clubunio.invoice_categories')->insertGetId([
            'tenant_id' => $tenantId, 'code' => 'other', 'name' => 'Synthetic routing acceptance', 'active' => true]);
    }
    $status = $db->table('clubunio.invoice_statuses')->where('tenant_id', $tenantId)->where('code', 'O')->first();
    if ($status) {
        $statusId = (int) $status->id;
        if (! $status->active) $db->table('clubunio.invoice_statuses')->where('id', $statusId)->update(['active' => true]);
    } else {
        $statusId = (int) $db->table('clubunio.invoice_statuses')->insertGetId([
            'tenant_id' => $tenantId, 'code' => 'O', 'name' => 'Synthetic open routing invoice', 'active' => true]);
    }
    $assert($categoryId > 0 && $statusId > 0, 'rollback_fixture_has_stable_general_category_and_open_status');
    $memberId = $db->table('clubunio.members')->insertGetId(['tenant_id' => $tenantId,
        'first_name' => 'Routing', 'last_name' => 'Synthetic Rollback Probe']);
    $createInvoice = function () use ($db, $tenantId, $memberId, $categoryId, $statusId): Invoice {
        $invoiceId = $db->table('clubunio.invoices')->insertGetId(['tenant_id' => $tenantId,
            'member_id' => $memberId, 'invoice_category_id' => $categoryId, 'status_id' => $statusId,
            'active' => true, 'revision' => 1, 'tax_mode' => 'exempt']);
        $db->table('clubunio.invoice_lines')->insert(['tenant_id' => $tenantId, 'invoice_id' => $invoiceId,
            'active' => true, 'contribution' => false, 'description' => 'Synthetic routing acceptance',
            'gross_amount' => '10.0000', 'discount' => '0.0000', 'net_amount' => '10.0000']);
        return Invoice::where('tenant_id', $tenantId)->findOrFail($invoiceId);
    };
    $invoice = $createInvoice();
    $classifier = app(InvoicePaymentPurpose::class);
    $assert($classifier->purpose($invoice, true) === 'general_invoice', 'native_locked_source_classification');
    $payments = app(InvoicePaymentService::class);
    $assert($payments->metadata($invoice)['available'], 'general_invoice_button_uses_explicit_route');
    $first = $payments->simulate($invoice);
    $repeat = $payments->simulate($invoice);
    $assert($first['attempt_id'] === $repeat['attempt_id'] && $first['reference'] === $repeat['reference'], 'native_attempt_retry_reuses_same_attempt');
    $assert($first['provider'] === 'stripe' && $first['checkout_url'] === null && $first['amount_minor'] === 1000, 'native_checkout_remains_simulated_and_scoped');
    $route = $db->table('clubunio.integration_payment_attempt_routes')->where('tenant_id', $tenantId)->where('invoice_id', $invoice->id)->first();
    $assert($route && (int) $route->connection_id === $stripe->id && $route->purpose === 'general_invoice', 'immutable_invoice_route_persisted');
    $assert(! str_contains($route->binding_encrypted, 'general_invoice') && json_decode(Crypt::decryptString($route->binding_encrypted), true)['connection_id'] === $stripe->id, 'route_binding_is_encrypted_and_exact');
    $save('general_invoice', 'enabled', $payrexx->id);
    $assert(! $payments->metadata($invoice)['available'], 'provider_switch_hides_new_checkout_for_bound_invoice');
    $reject(409, fn () => $payments->simulate($invoice), 'provider_switch_cannot_create_second_attempt');
    $assert($db->table('clubunio.integration_payment_attempts')->where('tenant_id', $tenantId)->where('invoice_id', $invoice->id)->count() === 1, 'provider_switch_preserves_single_old_attempt');
    $assert((int) $db->table('clubunio.integration_payment_attempt_routes')->where('id', $route->id)->value('connection_id') === $stripe->id, 'historical_route_stays_original_provider');
    $save('general_invoice', 'disabled');
    $assert(! $payments->metadata($invoice)['available'], 'disabled_online_rule_hides_button');
    $reject(409, fn () => $payments->simulate($invoice), 'disabled_online_rule_rejects_post');
    $assert($db->table('clubunio.invoices')->where('id', $invoice->id)->value('active') && $db->table('clubunio.invoice_lines')->where('invoice_id', $invoice->id)->count() === 1, 'online_disable_preserves_invoice_and_lines');
    $event = app(PaymentEventsDevelopmentSimulation::class)->run($actor, $tenantId, 'stripe', 'paid');
    $assert($event['payment_state'] === 'paid' && $event['event_status'] === 'processed', 'historical_event_processing_survives_online_disable');
    $other = $createInvoice();
    $db->table('clubunio.invoice_lines')->where('invoice_id', $other->id)->update(['contribution' => true]);
    $assert($classifier->purpose($other, true) === 'membership_fee', 'native_line_marker_uses_membership_policy');
    $assert(! $payments->metadata($other)['available'], 'membership_disabled_while_sponsor_enabled');
    $reject(409, fn () => $payments->simulate($other), 'membership_cannot_bypass_disabled_rule');
    $db->table('clubunio.invoice_lines')->insert(['tenant_id' => $tenantId, 'invoice_id' => $other->id,
        'active' => true, 'contribution' => false, 'description' => 'Mixed synthetic source', 'net_amount' => '1.0000']);
    $assert($classifier->purpose($other, true) === null, 'mixed_membership_and_general_lines_fail_closed');
    $scopedInvoice = $createInvoice();
    $scopedAttempt = $db->table('clubunio.integration_payment_attempts')->insertGetId(['tenant_id' => $tenantId,
        'connection_id' => $stripe->id, 'invoice_id' => $scopedInvoice->id,
        'reference' => 'routing-native-fk-'.bin2hex(random_bytes(8)), 'amount_minor' => 1000,
        'currency' => 'CHF', 'provider' => 'stripe', 'status' => 'simulated_pending', 'created_at' => now(), 'updated_at' => now()]);
    $scopeRejected = false;
    try {
        $db->transaction(fn () => $db->table('clubunio.integration_payment_attempt_routes')->insert([
            'tenant_id' => $tenantId, 'invoice_id' => $scopedInvoice->id, 'invoice_revision' => 1,
            'attempt_id' => $scopedAttempt, 'connection_id' => $payrexx->id, 'purpose' => 'general_invoice',
            'amount_minor' => 1000, 'currency' => 'CHF', 'binding_encrypted' => Crypt::encryptString('{}'), 'created_at' => now()]));
    } catch (Illuminate\Database\QueryException $error) { $scopeRejected = ($error->errorInfo[0] ?? null) === '23503'; }
    $assert($scopeRejected, 'native_attempt_connection_composite_fk_rejects_mismatch');
    $assert($db->table('clubunio.bexio_balances')->count() === $before['bexio_balances']
        && $db->table('clubunio.sponsor_run_invoices')->count() === $before['sponsor_run_invoices'], 'no_accounting_or_sponsor_billing_writes');
    $db->table('clubunio.platform_admins')->where('account_id', $actor->id)->update(['active' => false]);
    $reject(403, fn () => $save('sponsor_run', 'disabled'), 'revoked_platform_admin_cannot_reconfigure');
    $assert(Http::recorded()->isEmpty(), 'no_provider_http_requests');
    $assert(Mail::sent(Illuminate\Mail\Mailable::class)->isEmpty()
        && Mail::queued(Illuminate\Mail\Mailable::class)->isEmpty(), 'no_mail_delivery');
    $ok = true;
} finally {
    $db->rollBack();
}
foreach ($tables as $table) $assert($db->table('clubunio.'.$table)->count() === $before[$table], 'rollback_restores_'.$table.'_row_count');
foreach ($lookupBefore as $table => $state) $assert($lookupState($table) === $state, 'rollback_restores_'.$table.'_activation');
echo json_encode(['ok' => $ok, 'target' => 'dev', 'rollback' => true, 'checks' => $checks, 'count' => count($checks)], JSON_THROW_ON_ERROR).PHP_EOL;
