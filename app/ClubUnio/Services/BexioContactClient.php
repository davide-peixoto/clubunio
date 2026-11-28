<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Tenant;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class BexioContactClient
{
    private const ORIGIN = 'https://api.bexio.com/2.0';

    private const PAGE_SIZE = 500;

    public function __construct(private BexioConnectionService $connection) {}

    public function get(Tenant $tenant, int $id): ?array
    {
        $this->id($id);
        $response = $this->request($tenant, 'GET', '/contact/'.$id);
        if ($response->status() === 404) {
            return null;
        }

        return $this->contact($this->data($response), $id);
    }

    public function findByNumber(Tenant $tenant, string $nr): ?array
    {
        $number = $this->number($nr);
        if ($number === null) {
            throw new \RuntimeException('Invalid Bexio contact number', 422);
        }
        $matches = [];
        // Separate exact searches avoid AND semantics and undocumented OR syntax.
        foreach (array_unique([$number, str_pad($number, 6, '0', STR_PAD_LEFT)]) as $variant) {
            foreach ($this->pages($tenant, 'POST', '/contact/search', [
                ['field' => 'nr', 'value' => $variant, 'criteria' => '='],
            ]) as $row) {
                $row = $this->contact($row);
                if ($this->number($row['nr'] ?? null) !== $number) {
                    continue;
                }
                $matches[$this->id($row['id'])] = $row;
                if (count($matches) > 1) {
                    throw new \RuntimeException('Ambiguous Bexio contact number', 409);
                }
            }
        }

        return $matches ? reset($matches) : null;
    }

    public function create(Tenant $tenant, array $payload): array
    {
        $this->requireWrites();

        return $this->contact($this->data($this->request($tenant, 'POST', '/contact', $payload)));
    }

    public function update(Tenant $tenant, int $id, array $payload): array
    {
        $this->requireWrites();
        $this->id($id);

        // Bexio edits contacts with POST, not PUT/PATCH. The caller owns merging.
        return $this->contact($this->data($this->request($tenant, 'POST', '/contact/'.$id, $payload)), $id);
    }

    public function countries(Tenant $tenant): array
    {
        $countries = [];
        foreach ($this->pages($tenant, 'GET', '/country') as $row) {
            $this->contact($row);
            $countries[] = $row;
        }

        return $countries;
    }

    private function requireWrites(): void
    {
        if (config('clubunio-bexio-contacts.allow_writes', false) !== true) {
            throw new \RuntimeException('Bexio contact writes disabled', 403);
        }
    }

    private function request(Tenant $tenant, string $method, string $path, array $payload = [], array $query = []): Response
    {
        try {
            $token = $this->connection->accessToken($tenant);
            $request = Http::withToken($token)->acceptJson()->asJson()
                ->connectTimeout(5)->timeout(25)->withoutRedirecting();

            return $request->send($method, self::ORIGIN.$path, $method === 'GET'
                ? ['query' => $query] : ['query' => $query, 'json' => $payload]);
        } catch (\Throwable $exception) {
            // Do not chain transport/auth exceptions: they may contain tokens or bodies.
            $code = (int) $exception->getCode();
            throw new \RuntimeException('Bexio contact transport failed', $code >= 400 && $code <= 599 ? $code : 502);
        }
    }

    private function data(Response $response): array
    {
        if (! $response->successful()) {
            throw new \RuntimeException('Bexio contact request failed', $response->status());
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new \RuntimeException('Invalid Bexio contact response', 502);
        }

        return $data;
    }

    private function pages(Tenant $tenant, string $method, string $path, array $payload = []): \Generator
    {
        for ($page = 0; $page < 100; $page++) {
            $rows = $this->data($this->request($tenant, $method, $path, $payload, [
                'limit' => self::PAGE_SIZE, 'offset' => $page * self::PAGE_SIZE, 'order_by' => 'id',
            ]));
            if (! array_is_list($rows)) {
                throw new \RuntimeException('Invalid Bexio contact list', 502);
            }
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    throw new \RuntimeException('Invalid Bexio contact list entry', 502);
                }
                yield $row;
            }
            if (count($rows) < self::PAGE_SIZE) {
                return;
            }
        }
        throw new \RuntimeException('Incomplete Bexio contact list', 502);
    }

    private function contact(array $data, ?int $expected = null): array
    {
        $id = $this->id($data['id'] ?? null);
        if ($expected !== null && $id !== $expected) {
            throw new \RuntimeException('Bexio contact identity mismatch', 502);
        }

        return $data;
    }

    private function id(mixed $value): int
    {
        if ((! is_int($value) && ! is_string($value)) || ! preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)
            || (int) $value > 2147483647) {
            throw new \RuntimeException('Invalid Bexio contact ID', 502);
        }

        return (int) $value;
    }

    private function number(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        $value = trim((string) $value);
        if (strlen($value) > 255 || ! preg_match('/^[0-9]+$/D', $value)) {
            return null;
        }
        $value = ltrim($value, '0');

        return $value === '' ? null : $value;
    }
}
