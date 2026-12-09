<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Owner credentials and destination deliberately independent of club accounting. */
final class OwnerErpNextClient
{
    public function enabled(): bool { return config('clubunio-owner-erpnext.enabled') === true; }

    public function origin(): string
    {
        $origin = rtrim((string) config('clubunio-owner-erpnext.origin'), '/');
        abort_unless($this->enabled() && preg_match('~\Ahttps://[a-z0-9.-]+\z~iD', $origin), 503, trans('owner_erpnext.unavailable'));
        return $origin;
    }

    public function reference(string $kind, int|string $id): string
    {
        $namespace = (string) config('clubunio-owner-erpnext.namespace');
        abort_unless(preg_match('/\A[a-zA-Z0-9-]{1,32}\z/D', $namespace), 503, trans('owner_erpnext.unavailable'));
        return "clubunio:owner:$namespace:$kind:$id";
    }

    public function documentUrl(string $type, string $id): string
    {
        return $this->origin().'/app/'.match ($type) { 'Customer' => 'customer', 'Issue' => 'issue', default => throw new RuntimeException('Unsupported document') }.'/'.rawurlencode($id);
    }

    public function find(string $type, array $filters, array $fields = ['name'], int $offset = 0): array
    {
        $rows = $this->request('GET', $type, ['filters' => json_encode($filters, JSON_THROW_ON_ERROR),
            'fields' => json_encode($fields, JSON_THROW_ON_ERROR), 'limit_page_length' => 100, 'limit_start'=>$offset,'order_by' => 'creation asc,name asc']);
        abort_unless(array_is_list($rows) && count($rows) <= 100, 409, trans('owner_erpnext.review'));
        return $rows;
    }

    public function get(string $type, string $id): array { return $this->request('GET', $type, [], $id); }
    public function create(string $type, array $data): array { return $this->request('POST', $type, $data); }

    private function request(string $method, string $type, array $data, ?string $id = null): array
    {
        abort_unless(in_array($type, ['Customer', 'Issue', 'Comment', 'ClubUnio Support Reply'], true), 422);
        $origin = $this->origin();
        $key = (string) config('clubunio-owner-erpnext.api_key');
        $secret = (string) config('clubunio-owner-erpnext.api_secret');
        abort_unless(preg_match('/\A[A-Za-z0-9_-]{8,128}\z/D', $key) && preg_match('/\A[A-Za-z0-9_-]{8,128}\z/D', $secret), 503, trans('owner_erpnext.unavailable'));
        abort_if($id !== null && ($id === '' || mb_strlen($id) > 140), 422);
        try {
            $response = Http::baseUrl($origin)->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(12)
                ->withHeaders(['Authorization' => 'token '.$key.':'.$secret])
                ->send($method, '/api/resource/'.rawurlencode($type).($id === null ? '' : '/'.rawurlencode($id)),
                    [$method === 'GET' ? 'query' : 'json' => $data]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new RuntimeException(trans('owner_erpnext.unavailable'));
        }
        if (!$response->successful() || !is_array($response->json('data'))) throw new RuntimeException(trans('owner_erpnext.unavailable'));
        return $response->json('data');
    }
}
