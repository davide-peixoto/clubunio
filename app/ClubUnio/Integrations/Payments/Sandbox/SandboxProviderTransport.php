<?php

namespace App\ClubUnio\Integrations\Payments\Sandbox;

use App\ClubUnio\Integrations\IntegrationConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use JsonException;
use Throwable;

/** Sandbox HTTP only. The caller owns durable attempts, signals, leases and capture intent. */
final class SandboxProviderTransport
{
    public const STRIPE_VERSION = '2026-11-18.endive';
    public const SAFERPAY_VERSION = '1.55';

    public function verify(#[\SensitiveParameter] IntegrationConnection $connection): array
    {
        $c = $this->credentials($connection);
        if ($connection->provider === 'stripe') {
            $account = $this->request($this->stripeClient($c), 'GET', 'https://api.stripe.com/v1/account');
            $balance = $this->request($this->stripeClient($c), 'GET', 'https://api.stripe.com/v1/balance');
            $this->require(($account['id'] ?? null) === $c['account_id'] && ($balance['livemode'] ?? null) === false, 'sandbox_account_mismatch');
            return ['external_account_id' => $c['account_id'], 'sandbox' => true];
        }
        if ($connection->provider === 'sumup') {
            $merchant = $this->request($this->sumupClient($c), 'GET', 'https://api.sumup.com/v1/merchants/'.$c['merchant_code']);
            $this->require(($merchant['merchant_code'] ?? null) === $c['merchant_code'] && ($merchant['sandbox'] ?? null) === true
                && ($merchant['default_currency'] ?? null) === 'CHF', 'sandbox_account_mismatch');
            return ['external_account_id' => $c['merchant_code'], 'sandbox' => true];
        }
        $terminal = $this->request($this->saferpayClient($c)->withHeaders(['Saferpay-ApiVersion' => self::SAFERPAY_VERSION,
            'Saferpay-RequestId' => bin2hex(random_bytes(16))]), 'GET', 'https://test.saferpay.com/api/rest/customers/'.$c['customer_id'].'/terminals/'.$c['terminal_id']);
        $this->require(is_array($terminal['PaymentMethods'] ?? null), 'invalid_provider_response');
        $methods = array_filter($terminal['PaymentMethods'], fn ($m) => is_array($m) && is_array($m['Currencies'] ?? null) && in_array('CHF', $m['Currencies'], true));
        $this->require(($terminal['TerminalId'] ?? null) === $c['terminal_id'] && ($terminal['Type'] ?? null) === 'ECOM' && count($methods) > 0, 'sandbox_account_mismatch');
        return ['external_account_id' => $c['customer_id'].':'.$c['terminal_id'], 'sandbox' => true];
    }

    public function create(#[\SensitiveParameter] IntegrationConnection $connection, array $attempt): array
    {
        $this->ready($connection, $attempt);
        $this->callback($attempt['return_url'] ?? null);
        $this->verify($connection);
        $c = $this->credentials($connection);
        if ($connection->provider === 'stripe') {
            $key = $this->identifier($attempt['idempotency_key'] ?? null, 100);
            $s = $this->request($this->stripeClient($c)->asForm()->withHeaders(['Idempotency-Key' => $key]), 'POST', 'https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment', 'allowed_payment_method_types' => ['card'], 'client_reference_id' => $attempt['reference'],
                'success_url' => $attempt['return_url'], 'cancel_url' => $attempt['return_url'],
                'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'chf', 'unit_amount' => $attempt['amount_minor'], 'product_data' => ['name' => $attempt['reference']]]]],
                'metadata' => ['reference' => $attempt['reference']], 'payment_intent_data' => ['metadata' => ['reference' => $attempt['reference']]],
            ], true);
            $snapshot = $this->stripeSnapshot($s, $attempt, false);
            $url = $this->checkoutUrl($s['url'] ?? null, 'checkout.stripe.com', $s['id']);
            return $this->created($snapshot, $url);
        }
        $this->callback($attempt['notify_url'] ?? null);
        if ($connection->provider === 'sumup') {
            $s = $this->request($this->sumupClient($c), 'POST', 'https://api.sumup.com/v0.1/checkouts', [
                'merchant_code' => $c['merchant_code'], 'checkout_reference' => $attempt['reference'],
                'amount' => $attempt['amount_minor'] / 100, 'currency' => 'CHF',
                'hosted_checkout' => ['enabled' => true], 'redirect_url' => $attempt['return_url'], 'return_url' => $attempt['notify_url'],
            ], true);
            $snapshot = $this->sumupSnapshot($s, $attempt, $c, false);
            return $this->created($snapshot, $this->checkoutUrl($s['hosted_checkout_url'] ?? null, 'checkout.sumup.com', $s['id']));
        }
        $s = $this->saferpayCall($c, '/Payment/v1/PaymentPage/Initialize', $attempt['request_id'] ?? null, [
            'TerminalId' => $c['terminal_id'], 'Payment' => ['Amount' => $this->saferpayAmount($attempt),
                'OrderId' => $attempt['reference'], 'Description' => 'ClubUnio '.$attempt['reference']],
            'ReturnUrl' => ['Url' => $attempt['return_url']],
            'Notification' => ['SuccessNotifyUrl' => $attempt['notify_url'], 'FailNotifyUrl' => $attempt['notify_url']],
        ], true);
        $token = $this->identifier($s['Token'] ?? null, 50);
        $url = $this->checkoutUrl($s['RedirectUrl'] ?? null, 'test.saferpay.com', $token);
        $path = parse_url($url, PHP_URL_PATH);
        $this->require(is_string($path) && strcasecmp($path, '/vt2/api/PaymentPage/'.$c['customer_id'].'/'.$c['terminal_id'].'/'.$token) === 0, 'checkout_url_mismatch');
        return ['external_checkout_id' => $token, 'external_payment_id' => null, 'checkout_url' => $url, 'status' => 'pending'];
    }

    /** Read-only recovery. A reference lookup is never permission for another SumUp POST. */
    public function recoverCreate(#[\SensitiveParameter] IntegrationConnection $connection, array $attempt): ?array
    {
        $this->ready($connection, $attempt);
        if ($connection->provider !== 'sumup') return null;
        $this->verify($connection);
        $c = $this->credentials($connection);
        $rows = $this->request($this->sumupClient($c), 'GET', 'https://api.sumup.com/v0.1/checkouts', ['checkout_reference' => $attempt['reference']]);
        $this->require(array_is_list($rows), 'invalid_provider_response');
        if ($rows === []) return null;
        $this->require(count($rows) === 1, 'ambiguous_provider_reference');
        $s = $rows[0];
        $snapshot = $this->sumupSnapshot($s, array_replace($attempt, ['external_checkout_id' => $s['id'] ?? null]), $c, true);
        return $this->created($snapshot, $this->checkoutUrl($s['hosted_checkout_url'] ?? null, 'checkout.sumup.com', $s['id']));
    }

    public function read(#[\SensitiveParameter] IntegrationConnection $connection, array $attempt): array
    {
        $this->ready($connection, $attempt);
        $this->identifier($attempt['external_checkout_id'] ?? null, 160);
        $this->verify($connection);
        $c = $this->credentials($connection);
        if ($connection->provider === 'stripe') {
            $this->require(preg_match('/\Acs_test_[A-Za-z0-9]+\z/D', $attempt['external_checkout_id']) === 1, 'invalid_checkout_id');
            $s = $this->request($this->stripeClient($c), 'GET', 'https://api.stripe.com/v1/checkout/sessions/'.$attempt['external_checkout_id'], ['expand' => ['payment_intent']]);
            return $this->stripeSnapshot($s, $attempt, true);
        }
        if ($connection->provider === 'sumup') {
            $this->uuid($attempt['external_checkout_id']);
            $s = $this->request($this->sumupClient($c), 'GET', 'https://api.sumup.com/v0.1/checkouts/'.$attempt['external_checkout_id']);
            return $this->sumupSnapshot($s, $attempt, $c, true);
        }
        $this->identifier($attempt['external_checkout_id'], 50);
        $transactionId = $attempt['external_payment_id'] ?? null;
        if ($transactionId !== null) {
            $this->identifier($transactionId, 64);
            $s = $this->saferpayCall($c, '/Payment/v1/Transaction/Inquire', $attempt['request_id'] ?? null, ['TransactionReference' => ['TransactionId' => $transactionId]]);
        } else {
            $this->require(in_array($attempt['signal'] ?? null, ['browser_return', 'notification'], true), 'saferpay_signal_required');
            try {
                $s = $this->saferpayCall($c, '/Payment/v1/PaymentPage/Assert', $attempt['request_id'] ?? null, ['Token' => $attempt['external_checkout_id']]);
            } catch (SandboxTransportException $error) {
                $status = match ($error->providerErrorCode()) { 'TRANSACTION_DECLINED' => 'failed', 'TRANSACTION_ABORTED' => 'cancelled', 'TRANSACTION_NOT_STARTED' => 'pending', default => null };
                if ($status === null || $error->uncertain()) throw $error;
                return $this->snapshot($attempt, $status, $error->providerErrorCode(), null);
            }
        }
        return $this->saferpaySnapshot($s, $attempt);
    }

    public function capture(#[\SensitiveParameter] IntegrationConnection $connection, array $attempt): array
    {
        $this->ready($connection, $attempt);
        $this->require($connection->provider === 'saferpay', 'unsupported_capture');
        $this->identifier($attempt['external_checkout_id'] ?? null, 50);
        $this->identifier($attempt['external_payment_id'] ?? null, 64);
        $this->identifier($attempt['capture_request_id'] ?? null, 50);
        $retry = $attempt['capture_retry_indicator'] ?? 0;
        $this->require(is_int($retry) && $retry >= 0 && $retry <= 5, 'invalid_capture_retry');
        $this->verify($connection);
        $c = $this->credentials($connection);
        // Read before mutation. Recovered CAPTURED transactions never receive another Capture.
        $before = $this->saferpayCall($c, '/Payment/v1/Transaction/Inquire', bin2hex(random_bytes(16)), ['TransactionReference' => ['TransactionId' => $attempt['external_payment_id']]]);
        $snapshot = $this->saferpaySnapshot($before, $attempt);
        if ($snapshot['status'] === 'paid') return $snapshot;
        $this->require($snapshot['provider_status'] === 'AUTHORIZED', 'capture_requires_authorization');
        $captured = $this->saferpayCall($c, '/Payment/v1/Transaction/Capture', $attempt['capture_request_id'], [
            'TransactionReference' => ['TransactionId' => $attempt['external_payment_id']], 'Amount' => $this->saferpayAmount($attempt),
        ], true, $retry);
        try {
            $this->require(in_array($captured['Status'] ?? null, ['CAPTURED', 'PENDING'], true), 'invalid_capture_response');
            $captureId = $this->identifier($captured['CaptureId'] ?? null, 64);
            $after = $this->saferpayCall($c, '/Payment/v1/Transaction/Inquire', bin2hex(random_bytes(16)), ['TransactionReference' => ['TransactionId' => $attempt['external_payment_id']]]);
            $snapshot = $this->saferpaySnapshot($after, $attempt);
            return $snapshot + ['capture_id' => $captureId];
        } catch (SandboxTransportException $error) {
            // Capture was submitted: a failed read must never prove that it failed.
            throw new SandboxTransportException($error->errorCode(), true, $error->retryable());
        }
    }

    private function stripeSnapshot(array $s, array $a, bool $reading): array
    {
        $id = $s['id'] ?? null;
        $this->require(is_string($id) && preg_match('/\Acs_test_[A-Za-z0-9]+\z/D', $id) === 1 && ($s['object'] ?? null) === 'checkout.session'
            && ($s['livemode'] ?? null) === false && ($s['client_reference_id'] ?? null) === $a['reference']
            && ($s['amount_total'] ?? null) === $a['amount_minor'] && ($s['currency'] ?? null) === 'chf'
            && (! $reading || $id === $a['external_checkout_id']), 'provider_state_mismatch');
        $intent = $s['payment_intent'] ?? null;
        $paymentId = is_array($intent) ? ($intent['id'] ?? null) : $intent;
        if ($paymentId !== null) $this->require(is_string($paymentId) && preg_match('/\Api_[A-Za-z0-9]+\z/D', $paymentId) === 1, 'provider_state_mismatch');
        if (($a['external_payment_id'] ?? null) !== null) $this->require($paymentId === $a['external_payment_id'], 'provider_state_mismatch');
        $status = 'review';
        if (($s['payment_status'] ?? null) === 'paid') {
            $this->require($reading && is_array($intent) && ($s['status'] ?? null) === 'complete' && ($intent['livemode'] ?? null) === false
                && ($intent['status'] ?? null) === 'succeeded' && ($intent['amount'] ?? null) === $a['amount_minor']
                && ($intent['amount_received'] ?? null) === $a['amount_minor'] && ($intent['currency'] ?? null) === 'chf'
                && ($intent['metadata']['reference'] ?? null) === $a['reference'], 'provider_state_mismatch');
            $status = 'paid';
        } elseif (($s['payment_status'] ?? null) === 'unpaid') {
            $status = match ($s['status'] ?? null) { 'expired' => 'cancelled', 'open', 'complete' => 'pending', default => 'review' };
            // A declined card leaves an unpaid Checkout Session reusable and pending.
        }
        return $this->snapshot(array_replace($a, ['external_checkout_id' => $id]), $status, (string) ($s['status'] ?? 'UNKNOWN'), $paymentId);
    }

    private function sumupSnapshot(array $s, array $a, array $c, bool $reading): array
    {
        $id = $s['id'] ?? null; $this->uuid($id);
        $this->require(($s['checkout_reference'] ?? null) === $a['reference'] && ($s['merchant_code'] ?? null) === $c['merchant_code']
            && ($s['currency'] ?? null) === 'CHF' && $this->minor($s['amount'] ?? null) === $a['amount_minor']
            && (! $reading || $id === $a['external_checkout_id']), 'provider_state_mismatch');
        $status = match ($s['status'] ?? '') { 'PAID' => 'paid', 'FAILED' => 'failed', 'EXPIRED' => 'cancelled', 'PENDING' => 'pending', default => 'review' };
        $paymentId = null;
        if ($status === 'paid') {
            $this->require($reading, 'provider_state_mismatch');
            $this->require(is_array($s['transactions'] ?? null), 'provider_state_mismatch');
            $transactions = array_values(array_filter($s['transactions'], fn ($t) => is_array($t) && ($t['status'] ?? null) === 'SUCCESSFUL'));
            $this->require(count($transactions) === 1, 'provider_state_mismatch');
            $paymentId = $transactions[0]['id'] ?? null; $this->uuid($paymentId);
            $tx = $this->request($this->sumupClient($c), 'GET', 'https://api.sumup.com/v2.1/merchants/'.$c['merchant_code'].'/transactions', ['id' => $paymentId]);
            $this->require(($tx['id'] ?? null) === $paymentId && ($tx['status'] ?? null) === 'SUCCESSFUL'
                && ($tx['merchant_code'] ?? null) === $c['merchant_code'] && ($tx['currency'] ?? null) === 'CHF'
                && $this->minor($tx['amount'] ?? null) === $a['amount_minor'], 'provider_state_mismatch');
        }
        if (($a['external_payment_id'] ?? null) !== null && $paymentId !== null) $this->require($paymentId === $a['external_payment_id'], 'provider_state_mismatch');
        return $this->snapshot(array_replace($a, ['external_checkout_id' => $id]), $status, (string) ($s['status'] ?? 'UNKNOWN'), $paymentId);
    }

    private function saferpaySnapshot(array $s, array $a): array
    {
        $tx = $s['Transaction'] ?? [];
        $order = $tx['OrderId'] ?? $s['OrderId'] ?? null;
        $this->require(($tx['Type'] ?? null) === 'PAYMENT' && $order === $a['reference']
            && ($tx['Amount']['Value'] ?? null) === (string) $a['amount_minor'] && ($tx['Amount']['CurrencyCode'] ?? null) === 'CHF', 'provider_state_mismatch');
        $id = $this->identifier($tx['Id'] ?? null, 64);
        if (($a['external_payment_id'] ?? null) !== null) $this->require($id === $a['external_payment_id'], 'provider_state_mismatch');
        $status = match ($tx['Status'] ?? '') { 'CAPTURED' => 'paid', 'AUTHORIZED', 'PENDING' => 'pending', 'CANCELED' => 'cancelled', 'FAILED' => 'failed', default => 'review' };
        return array_replace($this->snapshot($a, $status, (string) ($tx['Status'] ?? 'UNKNOWN'), $id), ['requires_capture' => ($tx['Status'] ?? '') === 'AUTHORIZED']);
    }

    private function snapshot(array $a, string $status, string $raw, ?string $payment): array
    {
        return ['external_id' => $a['external_checkout_id'], 'reference' => $a['reference'], 'amount_minor' => $a['amount_minor'],
            'currency' => 'CHF', 'status' => $status, 'external_payment_id' => $payment, 'provider_status' => $raw, 'requires_capture' => false];
    }

    private function created(array $snapshot, string $url): array
    {
        return ['external_checkout_id' => $snapshot['external_id'], 'external_payment_id' => $snapshot['external_payment_id'], 'checkout_url' => $url, 'status' => $snapshot['status']];
    }

    private function ready(IntegrationConnection $c, array $a): void
    {
        $this->credentials($c);
        $this->require($c->status === 'ready', 'sandbox_connection_disabled');
        $this->require(is_int($a['amount_minor'] ?? null) && $a['amount_minor'] > 0 && $a['amount_minor'] <= 99999999
            && ($a['currency'] ?? null) === 'CHF' && is_string($a['reference'] ?? null)
            && preg_match('/\A[A-Za-z0-9:_-]{1,43}\z/D', $a['reference']) === 1, 'invalid_sandbox_attempt');
    }

    private function credentials(#[\SensitiveParameter] IntegrationConnection $c): array
    {
        $this->require($c->mode === 'sandbox' && in_array($c->provider, ['stripe', 'sumup', 'saferpay'], true), 'sandbox_only');
        try { $v = $c->credentials; } catch (Throwable) { throw new SandboxTransportException('invalid_sandbox_credentials'); }
        $this->require(is_array($v), 'invalid_sandbox_credentials');
        if ($c->provider === 'stripe') {
            $this->require(is_string($v['api_key'] ?? null) && preg_match('/\Ask_test_[A-Za-z0-9]{8,240}\z/D', $v['api_key']) === 1
                && is_string($v['account_id'] ?? null) && preg_match('/\Aacct_[A-Za-z0-9]{4,100}\z/D', $v['account_id']) === 1, 'invalid_sandbox_credentials');
        } elseif ($c->provider === 'sumup') {
            $this->require(is_string($v['api_key'] ?? null) && preg_match('/\Asup_sk_[A-Za-z0-9_-]{8,240}\z/D', $v['api_key']) === 1
                && is_string($v['merchant_code'] ?? null) && preg_match('/\AM[A-Z0-9]{5,20}\z/D', $v['merchant_code']) === 1, 'invalid_sandbox_credentials');
        } else {
            $this->require(is_string($v['customer_id'] ?? null) && preg_match('/\A[0-9]{1,12}\z/D', $v['customer_id']) === 1
                && is_string($v['terminal_id'] ?? null) && preg_match('/\A[0-9]{8}\z/D', $v['terminal_id']) === 1
                && is_string($v['authorization'] ?? null) && preg_match('/\ABasic ([A-Za-z0-9+\/=]{8,1024})\z/D', $v['authorization'], $m) === 1, 'invalid_sandbox_credentials');
            $decoded = base64_decode($m[1], true);
            $this->require(is_string($decoded) && preg_match('/\AAPI_'.preg_quote($v['customer_id'], '/').'_[0-9]+:.+\z/Ds', $decoded) === 1, 'invalid_sandbox_credentials');
        }
        return $v;
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()->asJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()->withOptions(['verify' => true]);
    }
    private function stripeClient(#[\SensitiveParameter] array $c): PendingRequest { return $this->client()->withToken($c['api_key'])->withHeaders(['Stripe-Version' => self::STRIPE_VERSION]); }
    private function sumupClient(#[\SensitiveParameter] array $c): PendingRequest { return $this->client()->withToken($c['api_key']); }
    private function saferpayClient(#[\SensitiveParameter] array $c): PendingRequest { return $this->client()->withHeaders(['Authorization' => $c['authorization']])->contentType('application/json'); }

    private function saferpayCall(#[\SensitiveParameter] array $c, string $path, mixed $id, array $body, bool $write = false, int $retry = 0): array
    {
        $id = $this->identifier($id, 50);
        $r = $this->request($this->saferpayClient($c), 'POST', 'https://test.saferpay.com/api'.$path,
            ['RequestHeader' => ['SpecVersion' => self::SAFERPAY_VERSION, 'CustomerId' => $c['customer_id'], 'RequestId' => $id, 'RetryIndicator' => $retry]] + $body, $write);
        if (($r['ResponseHeader']['RequestId'] ?? null) !== $id || ($r['ResponseHeader']['SpecVersion'] ?? null) !== self::SAFERPAY_VERSION) {
            throw new SandboxTransportException('provider_response_mismatch', $write, ! $write);
        }
        return $r;
    }

    private function request(#[\SensitiveParameter] PendingRequest $client, string $method, string $url, array $body = [], bool $write = false): array
    {
        try { $response = $method === 'GET' ? $client->get($url, $body) : $client->post($url, $body); }
        catch (ConnectionException) { throw new SandboxTransportException('provider_transport_failed', $write, true); }
        catch (Throwable) { throw new SandboxTransportException('provider_transport_failed', $write, true); }
        if (! $response->successful()) {
            $status = $response->status();
            $providerError = null;
            if (str_starts_with($url, 'https://test.saferpay.com/') && $status === 402) {
                $error = $response->json();
                if (is_array($error) && ($error['Behavior'] ?? null) === 'DO_NOT_RETRY'
                    && in_array($error['ErrorName'] ?? null, ['TRANSACTION_DECLINED', 'TRANSACTION_ABORTED', 'TRANSACTION_NOT_STARTED'], true)) $providerError = $error['ErrorName'];
            }
            throw new SandboxTransportException($providerError ? 'provider_payment_failed' : 'provider_http_'.$status,
                $write && ($status >= 500 || $status === 429), $status >= 500 || $status === 429, $providerError);
        }
        $raw = $response->body();
        if ($raw === '' || strlen($raw) > 1048576) throw new SandboxTransportException('invalid_provider_response', $write, ! $write);
        try { $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING); }
        catch (JsonException) { throw new SandboxTransportException('invalid_provider_response', $write, ! $write); }
        if (! is_array($data)) throw new SandboxTransportException('invalid_provider_response', $write, ! $write);
        return $data;
    }

    private function checkoutUrl(mixed $url, string $host, string $id): string
    {
        $this->require(is_string($url) && strlen($url) <= 4096 && ! preg_match('/[\x00-\x20\x7f]/', $url), 'checkout_url_mismatch');
        $parts = parse_url($url);
        $this->require(is_array($parts) && ($parts['scheme'] ?? null) === 'https' && ($parts['host'] ?? null) === $host
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port']) && str_contains($parts['path'] ?? '', $id), 'checkout_url_mismatch');
        return $url;
    }
    private function callback(mixed $url): void
    {
        $this->require(is_string($url) && strlen($url) <= 2000 && ! preg_match('/[\x00-\x20\x7f]/', $url), 'invalid_callback_url');
        $p = parse_url($url);
        $this->require(is_array($p) && ($p['scheme'] ?? null) === 'https' && ! empty($p['host']) && ! isset($p['user']) && ! isset($p['pass']) && ! isset($p['fragment']) && ! isset($p['port']), 'invalid_callback_url');
    }
    private function identifier(mixed $id, int $max): string
    {
        $this->require(is_string($id) && strlen($id) >= 1 && strlen($id) <= $max && preg_match('/\A[A-Za-z0-9._:-]+\z/D', $id) === 1, 'invalid_provider_identifier');
        return $id;
    }
    private function uuid(mixed $id): void { $this->require(is_string($id) && preg_match('/\A[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}\z/D', $id) === 1, 'invalid_checkout_id'); }
    private function minor(mixed $amount): int
    {
        $this->require((is_float($amount) || is_int($amount)) && is_finite((float) $amount) && $amount > 0 && $amount <= 999999.99, 'invalid_provider_amount');
        $minor = (int) round($amount * 100);
        $this->require(abs($amount * 100 - $minor) < 0.000001, 'invalid_provider_amount');
        return $minor;
    }
    private function saferpayAmount(array $a): array { return ['Value' => (string) $a['amount_minor'], 'CurrencyCode' => 'CHF']; }
    private function require(bool $condition, string $code): void { if (! $condition) throw new SandboxTransportException($code); }
}
