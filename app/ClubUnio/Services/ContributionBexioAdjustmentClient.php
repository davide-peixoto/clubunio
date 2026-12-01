<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Fixed sandbox-only position endpoint. No refresh, redirects, retries or financial endpoints. */
class ContributionBexioAdjustmentClient
{
    public function gate(Tenant $tenant): void
    {
        if (config('clubunio-contribution-adjustments.enabled') !== true
            || config('clubunio-contribution-adjustments.sandbox_only') !== true
            || ! in_array((int) $tenant->id, config('clubunio-contribution-adjustments.tenant_ids', []), true)) {
            $this->fail('disabled');
        }
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['contribution' => trans('contribution_bexio_adjustments.'.$key)]);
    }

    public function connectionHash(Tenant $tenant): string
    {
        $this->gate($tenant);

        return app(BexioSandboxFixtureService::class)->connectionHash($tenant);
    }

    private function token(Tenant $tenant, string $connectionHash): string
    {
        $this->gate($tenant);
        if (DB::connection('clubunio')->transactionLevel() !== 0) {
            $this->fail('transaction');
        }
        AccountingProvider::require($tenant, AccountingProvider::BEXIO);
        $service = app(BexioConnectionService::class);
        $connection = $service->connection($tenant);
        if (! hash_equals($connectionHash, $this->connectionHash($tenant))
            || empty($connection['fingerprint']) || ! hash_equals($service->configuration($tenant)['fingerprint'], $connection['fingerprint'])
            || ! is_string($connection['access_token'] ?? null) || $connection['access_token'] === ''
            || ($connection['expires_at'] ?? 0) <= time() + 60) {
            $this->fail('token');
        }

        return $connection['access_token'];
    }

    public function read(Tenant $tenant, string $invoiceId, string $connectionHash): array
    {
        if (! preg_match('/^[1-9][0-9]{0,14}$/D', $invoiceId)) {
            $this->fail('unmapped');
        }
        $token = $this->token($tenant, $connectionHash);
        app(BexioSandboxClient::class)->verify($token);
        $remote = app(BexioSandboxClient::class)->get($token, '/2.0/kb_invoice/'.$invoiceId);
        $currencies = app(BexioSandboxClient::class)->get($token, '/3.0/currencies', ['limit' => 500]);
        if (! array_is_list($currencies) || count($currencies) >= 500) {
            $this->fail('remote');
        }
        $matches = array_values(array_filter($currencies, static fn ($row) => is_array($row)
            && (string) ($row['id'] ?? '') === (string) ($remote['currency_id'] ?? '')));
        if (count($matches) !== 1 || ($matches[0]['name'] ?? '') !== 'CHF') {
            $this->fail('remote');
        }

        return $remote;
    }

    /** Called only after the durable running transition committed. Every response needs a fresh GET proof. */
    public function update(Tenant $tenant, string $invoiceId, string $positionId, string $type, array $payload, string $connectionHash): void
    {
        if (! preg_match('/^[1-9][0-9]{0,14}$/D', $invoiceId) || ! preg_match('/^[1-9][0-9]{0,14}$/D', $positionId)
            || ! in_array($type, ['KbPositionCustom', 'KbPositionArticle'], true)
            || array_diff(array_keys($payload), ['amount', 'amount_reserved', 'amount_open', 'amount_completed', 'unit_id', 'account_id', 'tax_id', 'discount_in_percent', 'text', 'unit_price', 'article_id'])
            || array_diff(['amount', 'unit_id', 'account_id', 'tax_id', 'discount_in_percent', 'text', 'unit_price'], array_keys($payload))
            || ! is_string($payload['text'] ?? null) || strlen($payload['text']) > 16000
            || ! is_string($payload['unit_price'] ?? null) || ! preg_match('/^\d{1,9}\.\d{2}$/D', $payload['unit_price'])
            || (isset($payload['article_id']) && ($type !== 'KbPositionArticle' || ! is_int($payload['article_id']) || $payload['article_id'] < 1))) {
            $this->fail('unmapped');
        }
        foreach (['unit_id', 'account_id', 'tax_id'] as $field) {
            if (! is_int($payload[$field]) || $payload[$field] < 1 || $payload[$field] > 2147483647) {
                $this->fail('unmapped');
            }
        }
        foreach (['amount', 'amount_reserved', 'amount_open', 'amount_completed', 'discount_in_percent'] as $field) {
            if (array_key_exists($field, $payload) && (! is_string($payload[$field]) || ! preg_match('/^\d{1,9}(?:\.\d{1,6})?$/D', $payload[$field]))) {
                $this->fail('unmapped');
            }
        }
        if (! preg_match('/^1(?:\.0{1,6})?$/D', $payload['amount']) || ! preg_match('/^0(?:\.0{1,6})?$/D', $payload['discount_in_percent'])
            || ($type === 'KbPositionArticle' && ! isset($payload['article_id']))) {
            $this->fail('unmapped');
        }
        $token = $this->token($tenant, $connectionHash);
        app(BexioSandboxClient::class)->verify($token);
        $route = $type === 'KbPositionCustom' ? 'kb_position_custom' : 'kb_position_article';
        // Official contract: POST /2.0/kb_invoice/{invoice}/kb_position_{custom|article}/{position}.
        // https://docs.bexio.com/ : Default positions / Edit a default position;
        // Item positions / Edit an item position.
        // Reviewed 2026-12-01: send the complete mutable body; partial updates are not assumed.
        $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(25)->withoutRedirecting()
            ->post('https://api.bexio.com/2.0/kb_invoice/'.$invoiceId.'/'.$route.'/'.$positionId, $payload);
        if (! $response->successful()) {
            $this->fail('uncertain');
        }
    }
}
