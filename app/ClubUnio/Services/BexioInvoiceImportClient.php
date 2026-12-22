<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class BexioInvoiceImportClient
{
    private function token(Tenant $tenant, string $hash): string
    {
        abort_unless(DB::connection('clubunio')->transactionLevel() === 0, 409);
        $service = app(BexioConnectionService::class);
        $connection = $service->connection($tenant);
        $fingerprint = $service->configuration($tenant)['fingerprint'];
        abort_unless(is_string($connection['fingerprint'] ?? null)
            && hash_equals($fingerprint, $connection['fingerprint']), 409);
        $this->assertConnection($tenant, $hash);
        // Only the existing credential refresh may briefly hold its own tenant lock.
        // Invoice/contact/currency/PDF reads never run inside that transaction.
        $token = $service->accessToken($tenant);
        $this->assertConnection($tenant, $hash);
        $current = $service->connection($tenant);
        abort_unless(is_string($current['fingerprint'] ?? null)
            && hash_equals($fingerprint, $current['fingerprint'])
            && hash_equals($fingerprint, $service->configuration($tenant)['fingerprint']), 409);

        return $token;
    }

    public function assertConnection(Tenant $tenant, string $hash): void
    {
        AccountingProvider::require($tenant, AccountingProvider::BEXIO);
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $hash)
            && hash_equals(app(BexioConnectionService::class)->invoiceBinding($tenant) ?? '', $hash), 409);
    }

    private function remaining(?float $deadline): float
    {
        $remaining = $deadline === null ? 25.0 : min(25.0, $deadline - microtime(true));
        if ($remaining <= 0) {
            throw new \RuntimeException('Import deadline exceeded');
        }

        return $remaining;
    }

    private function get(Tenant $tenant, string $hash, string $path, array $query = [], ?float $deadline = null): array
    {
        $this->remaining($deadline);
        $this->assertConnection($tenant, $hash);
        $token = $this->token($tenant, $hash);
        $this->assertConnection($tenant, $hash);
        $remaining = $this->remaining($deadline);
        $response = Http::withToken($token)->acceptJson()->connectTimeout(min(5.0, $remaining))->timeout($remaining)
            ->withoutRedirecting()->get('https://api.bexio.com/'.$path, $query);
        $this->assertConnection($tenant, $hash);
        $this->remaining($deadline);
        if (! $response->successful() || strlen($response->body()) > 8_000_000 || ! is_array($response->json())) {
            throw new \RuntimeException('Bexio invoice import read failed', $response->successful() ? 502 : $response->status());
        }

        return $response->json();
    }

    public function invoices(Tenant $tenant, string $hash, int $offset, int $limit, ?float $deadline = null): array
    {
        abort_unless($offset >= 0 && $limit >= 1 && $limit <= 100, 422);
        $rows = $this->get($tenant, $hash, '2.0/kb_invoice', ['order_by' => 'id_asc', 'offset' => $offset, 'limit' => $limit], $deadline);
        if (! array_is_list($rows) || count($rows) > $limit) {
            throw new \RuntimeException('Invalid invoice page', 502);
        }
        $seen = [];
        foreach ($rows as $row) {
            $id = self::id($row['id'] ?? null);
            if (isset($seen[$id])) {
                throw new \RuntimeException('Duplicate invoice in page', 502);
            }
            $seen[$id] = true;
        }

        return $rows;
    }

    public function invoice(Tenant $tenant, string $hash, string $id, ?float $deadline = null): array
    {
        $row = $this->get($tenant, $hash, '2.0/kb_invoice/'.self::id($id), [], $deadline);
        if (self::id($row['id'] ?? null) !== $id || ! is_array($row['positions'] ?? null)
            || ! array_is_list($row['positions']) || count($row['positions']) > 2000) {
            throw new \RuntimeException('Invalid invoice detail', 502);
        }

        return $row;
    }

    public function contact(Tenant $tenant, string $hash, string $id, ?float $deadline = null): array
    {
        $row = $this->get($tenant, $hash, '2.0/contact/'.self::id($id), ['show_archived' => true], $deadline);
        if (self::id($row['id'] ?? null) !== $id) {
            throw new \RuntimeException('Invalid contact detail', 502);
        }

        return $row;
    }

    public function currency(Tenant $tenant, string $hash, string $id, ?float $deadline = null): array
    {
        $row = $this->get($tenant, $hash, '3.0/currencies/'.self::id($id), [], $deadline);
        if (self::id($row['id'] ?? null) !== $id) {
            throw new \RuntimeException('Invalid currency detail', 502);
        }

        return $row;
    }

    public function pdf(Tenant $tenant, string $hash, string $id): string
    {
        // PDF responses are larger than ordinary JSON, but remain strictly bounded.
        $this->assertConnection($tenant, $hash);
        $token = $this->token($tenant, $hash);
        $this->assertConnection($tenant, $hash);
        $bytes = $this->readPdfWithToken($token, $id);
        $this->assertConnection($tenant, $hash);

        return $bytes;
    }

    public function readPdfWithToken(string $token, string $id): string
    {
        $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(25)->withoutRedirecting()
            ->get('https://api.bexio.com/2.0/kb_invoice/'.self::id($id).'/pdf');
        if (! $response->successful() || strlen($response->body()) > 28_000_000) {
            throw new \RuntimeException('Bexio invoice PDF read failed', $response->successful() ? 502 : $response->status());
        }
        $content = $response->json('content');
        $bytes = is_string($content) ? base64_decode($content, true) : false;
        if ($bytes === false || ! str_starts_with($bytes, '%PDF-') || strlen($bytes) > 20_000_000) {
            throw new \RuntimeException('Invalid invoice PDF', 502);
        }

        return $bytes;
    }

    public static function id(mixed $id): string
    {
        if ((! is_string($id) && ! is_int($id)) || ! preg_match('/^[1-9][0-9]{0,14}$/D', (string) $id)) {
            throw new \UnexpectedValueException('Invalid provider ID');
        }

        return (string) $id;
    }
}
