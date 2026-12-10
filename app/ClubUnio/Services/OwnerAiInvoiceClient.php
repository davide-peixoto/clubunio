<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\Http;

/** Operator ERP only. Never submits, sends, pays, or touches a club's own ERP. */
final class OwnerAiInvoiceClient
{
    public function __construct(private OwnerErpNextClient $owner) {}

    public function destination(): array
    {
        abort_unless(config('clubunio-ai-billing.erpnext_drafts_enabled') === true, 503);
        $company = trim((string) config('clubunio-ai-billing.erpnext_company'));
        $item = trim((string) config('clubunio-ai-billing.erpnext_item_code'));
        abort_unless($company !== '' && mb_strlen($company) <= 140 && $item !== '' && mb_strlen($item) <= 140, 503);
        return ['origin' => $this->owner->origin(), 'company' => $company, 'item_code' => $item];
    }

    public function find(string $reference): array
    {
        $rows = $this->request('GET', null, ['filters' => json_encode([['custom_clubunio_owner_reference', '=', $reference]], JSON_THROW_ON_ERROR),
            'fields' => json_encode(['name'], JSON_THROW_ON_ERROR), 'limit_page_length' => 2]);
        abort_unless(array_is_list($rows) && count($rows) <= 1, 409);
        return $rows ? $this->request('GET', (string) $rows[0]['name']) : [];
    }

    public function create(array $payload): array
    {
        abort_unless(($payload['docstatus'] ?? null) === 0 && !isset($payload['submit_on_creation']), 422);
        return $this->request('POST', null, $payload);
    }

    private function request(string $method, ?string $id, array $data = []): array
    {
        $destination = $this->destination();
        $key = (string) config('clubunio-owner-erpnext.api_key');
        $secret = (string) config('clubunio-owner-erpnext.api_secret');
        abort_unless(preg_match('/\A[A-Za-z0-9_-]{8,128}\z/D', $key) && preg_match('/\A[A-Za-z0-9_-]{8,128}\z/D', $secret), 503);
        abort_if($id !== null && ($id === '' || mb_strlen($id) > 140), 409);
        $response = Http::baseUrl($destination['origin'])->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(15)
            ->withHeaders(['Authorization' => 'token '.$key.':'.$secret])
            ->send($method, '/api/resource/Sales%20Invoice'.($id === null ? '' : '/'.rawurlencode($id)), [$method === 'GET' ? 'query' : 'json' => $data]);
        abort_unless($response->successful() && is_array($response->json('data')), 502);
        return $response->json('data');
    }
}
