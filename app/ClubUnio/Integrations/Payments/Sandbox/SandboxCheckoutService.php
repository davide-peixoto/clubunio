<?php

namespace App\ClubUnio\Integrations\Payments\Sandbox;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\InvoicePaymentPurpose;
use App\ClubUnio\Integrations\InvoicePaymentService;
use App\ClubUnio\Integrations\PaymentRouting;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Models\Invoice;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Durable sandbox intent. Test receipts never settle the financial invoice. */
final class SandboxCheckoutService
{
    public const TABLE = 'clubora.integration_sandbox_checkouts';

    public function create(Invoice $invoice, string $requestId): array
    {
        abort_unless(app(SandboxGate::class)->enabled(), 409);
        abort_unless(Str::isUuid($requestId), 422);
        $purpose = app(InvoicePaymentPurpose::class)->purpose($invoice);
        $decision = $purpose ? app(PaymentRouting::class)->resolve((int) $invoice->tenant_id, $purpose, 'payment.checkout.create', 'CHF', 'sandbox') : null;
        abort_unless($decision['allowed'] ?? false, 409, trans('invoice_payment.not_configured'));
        $row = app(PaymentRouting::class)->withBinding($decision['binding'], function ($current) use ($invoice, $requestId) {
            $fresh = Invoice::where('tenant_id', $invoice->tenant_id)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $amount = app(InvoicePaymentService::class)->payableAmount($fresh);
            abort_unless($amount > 0, 409, trans('invoice_payment.not_payable'));
            $db = DB::connection('clubunio');
            $binding = $current['binding'];
            abort_unless(app(InvoicePaymentPurpose::class)->purpose($fresh) === $binding['purpose'], 409, trans('payment_routing.changed'));
            $activeKey = hash('sha256', $invoice->tenant_id.':'.$invoice->id);
            $existing = $db->table(self::TABLE)->where('tenant_id', $invoice->tenant_id)
                ->where(function ($q) use ($requestId, $activeKey) { $q->where('client_request_id', $requestId)->orWhere('active_key', $activeKey); })->lockForUpdate()->first();
            if ($existing) {
                abort_unless((int) $existing->invoice_id === (int) $invoice->id
                    && (int) $existing->amount_minor === $amount && (int) $existing->invoice_revision === (int) $fresh->revision
                    && json_decode(Crypt::decryptString($existing->binding_encrypted), true, 32, JSON_THROW_ON_ERROR) === $binding,
                    409, trans('payment_routing.changed'));
                return $existing;
            }
            $reference = 'cu-'.str_replace('-', '', (string) Str::uuid());
            $scope = self::scope($binding);
            $tx = app(PaymentIdentityStore::class)->reserveTransaction($scope, $binding['account_id'], [
                'reference' => $reference, 'amount_minor' => $amount, 'currency' => 'CHF']);
            $nonce = bin2hex(random_bytes(32));
            $id = $db->table(self::TABLE)->insertGetId([
                'tenant_id' => $binding['tenant_id'], 'connection_id' => $binding['connection_id'], 'account_id' => $binding['account_id'],
                'payment_transaction_id' => $tx['id'], 'invoice_id' => $fresh->id, 'invoice_revision' => (int) $fresh->revision,
                'purpose' => $binding['purpose'], 'client_request_id' => $requestId, 'reference' => $reference,
                'amount_minor' => $amount, 'currency' => 'CHF', 'binding_encrypted' => Crypt::encryptString(json_encode($binding, JSON_THROW_ON_ERROR)),
                'active_key' => $activeKey, 'state' => 'reserved', 'callback_token_encrypted' => Crypt::encryptString($nonce),
                'callback_token_hash' => hash('sha256', $nonce), 'callback_expires_at' => now()->addDays(7),
                'creation_request_id' => str_replace('-', '', (string) Str::uuid()), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return $db->table(self::TABLE)->where('id', $id)->first();
        });
        return $this->initialize($row);
    }

    private function initialize(object $row): array
    {
        $lease = bin2hex(random_bytes(32));
        $binding = json_decode(Crypt::decryptString($row->binding_encrypted), true, 32, JSON_THROW_ON_ERROR);
        // Only the original reserved intent may perform a POST. Ambiguous outcomes require recovery.
        $claimed = app(PaymentRouting::class)->withBinding($binding, function () use ($row, $lease) {
            $this->validateInvoice($row);
            return DB::connection('clubunio')->table(self::TABLE)->where('id', $row->id)->where('state', 'reserved')
                ->update(['state' => 'creating', 'creation_lease_token' => $lease, 'creation_lease_expires_at' => now()->addMinutes(2), 'updated_at' => now()]);
        });
        if ($claimed) {
            $binding = json_decode(Crypt::decryptString($row->binding_encrypted), true, 32, JSON_THROW_ON_ERROR);
            $connection = IntegrationConnection::where('tenant_id', $row->tenant_id)->whereKey($row->connection_id)->firstOrFail();
            try {
                app(SandboxGate::class)->connection($connection);
                abort_unless($connection->status === 'ready' && (int) $connection->revision === $binding['connection_revision'], 409);
                $created = app(SandboxProviderTransport::class)->create($connection, $this->transportAttempt($row));
                app(PaymentRouting::class)->withBinding($binding, function () use ($row, $created, $lease, $binding) {
                    $this->validateInvoice($row);
                    $locked = DB::connection('clubunio')->table(self::TABLE)->where('id', $row->id)->lockForUpdate()->first();
                    abort_unless(hash_equals($lease, (string) $locked->creation_lease_token)
                        && \Carbon\CarbonImmutable::parse($locked->creation_lease_expires_at)->isFuture(), 409);
                    app(PaymentIdentityStore::class)->bindExternalIds(self::scope($binding), (int) $row->payment_transaction_id,
                        $created['external_checkout_id'], $created['external_payment_id']);
                    DB::connection('clubunio')->table(self::TABLE)->where('id', $row->id)->update([
                        'state' => 'pending', 'checkout_url_encrypted' => Crypt::encryptString($created['checkout_url']),
                        'creation_lease_token' => null, 'creation_lease_expires_at' => null, 'updated_at' => now()]);
                });
            } catch (\Throwable $e) {
                if (app(SandboxGate::class)->enabled()) {
                    try {
                        app(PaymentIdentityStore::class)->scoped(self::scope($binding), function () use ($row, $lease, $e) {
                            DB::connection('clubunio')->table(self::TABLE)->where('id', $row->id)->where('creation_lease_token', $lease)
                                ->update(['state' => 'review', 'last_error_code' => $e instanceof SandboxTransportException ? $e->errorCode() : 'sandbox_create_uncertain',
                                    'creation_lease_token' => null, 'creation_lease_expires_at' => null, 'updated_at' => now()]);
                        });
                    } catch (\Throwable) { /* Revocation also fences error recovery. */ }
                }
            }
        }
        return $this->dto(DB::connection('clubunio')->table(self::TABLE)->where('id', $row->id)->first(), true);
    }

    private function validateInvoice(object $row): void
    {
        $invoice = Invoice::where('tenant_id', $row->tenant_id)->whereKey($row->invoice_id)->lockForUpdate()->firstOrFail();
        abort_unless((int) $invoice->revision === (int) $row->invoice_revision
            && app(InvoicePaymentService::class)->payableAmount($invoice) === (int) $row->amount_minor
            && app(InvoicePaymentPurpose::class)->purpose($invoice) === $row->purpose, 409, trans('payment_routing.changed'));
    }

    public function status(Invoice $invoice, int $attemptId): array
    {
        abort_unless(app(SandboxGate::class)->enabled(), 404);
        $row = DB::connection('clubunio')->table(self::TABLE)->where(['id' => $attemptId, 'tenant_id' => $invoice->tenant_id, 'invoice_id' => $invoice->id])->first();
        abort_unless($row, 404);
        $scope = ['tenant_id' => (int) $row->tenant_id, 'connection_id' => (int) $row->connection_id, 'mode' => 'sandbox'];
        $account = app(PaymentIdentityStore::class)->account($scope, (int) $row->account_id);
        if (in_array($account['provider'], ['stripe', 'sumup'], true) && $row->state === 'pending') {
            app(\App\ClubUnio\Integrations\Payments\PaymentEventInbox::class)->enqueue($scope, (int) $row->account_id,
                app(SandboxPaymentEventEnvelope::class)->callback($account['provider'], (int) $row->account_id, (int) $row->payment_transaction_id, 'browser_return'));
        }
        return $this->dto($row, false);
    }

    public function transportAttempt(object $row): array
    {
        $token = Crypt::decryptString($row->callback_token_encrypted);
        $base = '/payments/sandbox/attempts/'.$row->id.'/'.$token;
        $scope = ['tenant_id' => (int) $row->tenant_id, 'connection_id' => (int) $row->connection_id, 'mode' => 'sandbox'];
        $tx = app(PaymentIdentityStore::class)->transaction($scope, (int) $row->payment_transaction_id);
        return ['reference' => $row->reference, 'amount_minor' => (int) $row->amount_minor, 'currency' => 'CHF',
            'return_url' => app(SandboxGate::class)->url($base.'/return'), 'notify_url' => app(SandboxGate::class)->url($base.'/notify'),
            'idempotency_key' => 'cu-sandbox-'.$row->creation_request_id, 'request_id' => $row->creation_request_id,
            'external_checkout_id' => $tx['external_checkout_id'], 'external_payment_id' => $tx['external_payment_id'],
            'capture_request_id' => $row->capture_request_id, 'capture_retry_indicator' => (int) $row->capture_retry_indicator];
    }

    public static function scope(array $binding): array
    {
        return ['tenant_id' => (int) $binding['tenant_id'], 'connection_id' => (int) $binding['connection_id'], 'mode' => 'sandbox'];
    }

    public function dto(object $row, bool $includeUrl = false): array
    {
        $connection = IntegrationConnection::where('tenant_id', $row->tenant_id)->whereKey($row->connection_id)->firstOrFail();
        $state = in_array($row->state, ['pending', 'paid', 'failed', 'cancelled', 'review'], true) ? $row->state : 'pending';
        return ['mode' => 'sandbox', 'status' => $state, 'checkout_url' => $includeUrl && $state === 'pending' && $row->checkout_url_encrypted
            ? Crypt::decryptString($row->checkout_url_encrypted) : null, 'attempt_id' => (int) $row->id,
            'reference' => $row->reference, 'provider' => $connection->provider, 'amount_minor' => (int) $row->amount_minor, 'currency' => 'CHF'];
    }
}
