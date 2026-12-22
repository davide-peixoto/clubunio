<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class BexioConnectionService
{
    public const CONNECTION_KEY = 'BEXIO_OIDC_CONNECTION';

    public static function canManage(?Account $actor, Tenant $tenant): bool
    {
        if (app(OwnerSupport::class)->active()) return app(OwnerSupport::class)->allows($actor, $tenant);
        return $actor && $actor->fresh()?->active && $actor->tenants()->whereKey($tenant->id)->wherePivot('role', 'admin')->exists();
    }

    public function configuration(Tenant $tenant): array
    {
        $values = [];
        foreach (Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')
            ->whereIn('key', ['BEXIO_CLIENT_ID', 'BEXIO_CLIENT_SECRET', 'BEXIO_AUTHORIZE_SCOPES'])->get() as $row) {
            $values[$row->key] = trim(Crypt::decryptString($row->encrypted_value));
        }
        $id = $values['BEXIO_CLIENT_ID'] ?? '';
        $secret = $values['BEXIO_CLIENT_SECRET'] ?? '';
        if ($id === '' || $secret === '') {
            throw new \RuntimeException('Missing client configuration', 401);
        }
        $scopes = preg_split('/\s+/', $values['BEXIO_AUTHORIZE_SCOPES'] ?? 'kb_invoice_show');
        $scopes = array_values(array_unique(array_filter([...$scopes, 'openid', 'offline_access'])));

        return ['id' => $id, 'secret' => $secret, 'scopes' => $scopes,
            'fingerprint' => hash('sha256', $id."\0".$secret."\0".implode(' ', $scopes))];
    }

    public function connection(Tenant $tenant): array
    {
        $row = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('key', self::CONNECTION_KEY)->first();

        return $row ? json_decode(Crypt::decryptString($row->encrypted_value), true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public function connect(Tenant $tenant, array $tokens, string $fingerprint, int $actorId, mixed $companyClaim = null): void
    {
        abort_unless(self::canManage(Account::find($actorId), $tenant), 403);
        AccountingProvider::require($tenant, AccountingProvider::BEXIO);
        $company = self::companyId($companyClaim);
        $previous = $this->connection($tenant);
        $binding = $this->invoiceBinding($tenant, $previous);
        if ($previous !== []) {
            $expectedCompany = $previous['company_id'] ?? $this->currentCompany($tenant);
            if (! hash_equals($expectedCompany, $company)) {
                throw new BexioConnectionCheckFailed('company_mismatch');
            }
        }
        $this->checkInvoiceAccess($tenant, (string) ($tokens['access_token'] ?? ''), $binding);

        DB::connection('clubunio')->transaction(function () use ($tenant, $tokens, $fingerprint, $actorId, $company, $binding, $previous) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless(self::canManage(Account::find($actorId), $tenant), 403);
            AccountingProvider::require($tenant, AccountingProvider::BEXIO);
            if (! hash_equals($this->configuration($tenant)['fingerprint'], $fingerprint)) {
                throw new \RuntimeException('Configuration changed', 409);
            }
            $current = $this->connection($tenant);
            foreach (['connected_at', 'authorization_id', 'fingerprint', 'company_id', 'invoice_binding'] as $key) {
                abort_unless(($current[$key] ?? null) === ($previous[$key] ?? null), 409);
            }
            $this->store($tenant, $tokens, [
                'fingerprint' => $fingerprint, 'connected_by' => $actorId, 'connected_at' => now()->toIso8601String(),
                'authorization_id' => (string) \Illuminate\Support\Str::uuid(), 'company_id' => $company,
                'invoice_binding' => $binding ?? hash('sha256', "bexio-invoices\0".$tenant->id."\0".$company),
            ]);
        });
    }

    public function invoiceBinding(Tenant $tenant, ?array $connection = null): ?string
    {
        $connection ??= $this->connection($tenant);
        if (isset($connection['company_id'], $connection['invoice_binding'])) {
            return $connection['invoice_binding'];
        }
        if (empty($connection['fingerprint']) || empty($connection['connected_at'])) {
            return null;
        }

        return hash('sha256', $connection['fingerprint']."\0".$connection['connected_at']);
    }

    private static function companyId(mixed $id): string
    {
        if ((! is_int($id) && ! is_string($id)) || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,127}$/D', (string) $id)) {
            throw new BexioConnectionCheckFailed('company_unverified');
        }

        return (string) $id;
    }

    private function currentCompany(Tenant $tenant): string
    {
        try {
            $response = Http::withToken($this->accessToken($tenant))->acceptJson()->connectTimeout(5)->timeout(10)
                ->withoutRedirecting()->get(BexioOidcClient::PROVIDER.'/protocol/openid-connect/userinfo');
            if ($response->successful()) {
                return self::companyId($response->json('company_id'));
            }
        } catch (\RuntimeException|\Illuminate\Http\Client\ConnectionException) {
            // Older grants with no verified company require review.
        }

        throw new BexioConnectionCheckFailed('company_unverified');
    }

    private function checkInvoiceAccess(Tenant $tenant, string $token, ?string $binding): void
    {
        try {
            $db = DB::connection('clubunio');
            $sample = $binding && $db->getSchemaBuilder()->hasTable('clubora.bexio_invoice_imports')
                ? $db->table('clubora.bexio_invoice_imports as imported')
                    ->join('clubora.invoices as invoice', fn ($join) => $join->on('invoice.tenant_id', 'imported.tenant_id')
                        ->on('invoice.id', 'imported.invoice_id')->on('invoice.member_id', 'imported.member_id')
                        ->on('invoice.bexio_invoice_id', 'imported.remote_id'))
                    ->where('imported.tenant_id', $tenant->id)->where('imported.connection_hash', $binding)
                    ->whereIn('imported.state', ['preserved', 'mirrored'])->where('invoice.active', true)
                    ->orderByDesc('imported.id')->value('imported.remote_id')
                : null;
            if ($sample === null) {
                $result = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(10)->withoutRedirecting()
                    ->get('https://api.bexio.com/2.0/kb_invoice', ['limit' => 1]);
                if (! $result->successful() || ! is_array($result->json()) || ! array_is_list($result->json())) {
                    throw new BexioConnectionCheckFailed('invoice_access');
                }
                $sample = $result->json('0.id');
            }
            if ($sample !== null) {
                app(BexioInvoiceImportClient::class)->readPdfWithToken($token, BexioInvoiceImportClient::id($sample));
            }
        } catch (\RuntimeException|\Illuminate\Http\Client\ConnectionException) {
            throw new BexioConnectionCheckFailed('invoice_access');
        }
    }

    public function accessToken(Tenant $tenant, ?string $rejectedToken = null): string
    {
        // A PostgreSQL row lock serializes rotation across local and Pi processes.
        return DB::connection('clubunio')->transaction(function () use ($tenant, $rejectedToken) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            AccountingProvider::require($tenant, AccountingProvider::BEXIO);
            $config = $this->configuration($tenant);
            $connection = $this->connection($tenant);
            if (empty($connection['refresh_token']) || empty($connection['fingerprint'])
                || ! hash_equals($config['fingerprint'], $connection['fingerprint'])) {
                throw new \RuntimeException('Independent Bexio connection required', 401);
            }
            $token = $connection['access_token'] ?? '';
            if ($token !== '' && ($connection['expires_at'] ?? 0) > time() + 60
                && ($rejectedToken === null || ! hash_equals($token, $rejectedToken))) {
                return $token;
            }
            $response = Http::asForm()->acceptJson()->withBasicAuth($config['id'], $config['secret'])
                ->connectTimeout(5)->timeout(20)->withoutRedirecting()->post(BexioOidcClient::TOKEN_ENDPOINT, [
                    'grant_type' => 'refresh_token', 'refresh_token' => $connection['refresh_token'],
                ]);
            if (! $response->successful()) {
                throw new \RuntimeException('Token refresh failed', $response->status() === 400 ? 401 : $response->status());
            }
            $tokens = $response->json();
            if (! is_array($tokens)) {
                throw new \RuntimeException('Invalid token response', 502);
            }
            // Some providers omit a new refresh token; keep the current one in that case.
            $tokens['refresh_token'] ??= $connection['refresh_token'];
            $this->store($tenant, $tokens, $connection);

            return $tokens['access_token'];
        });
    }

    private function store(Tenant $tenant, array $tokens, array $metadata): void
    {
        foreach (['access_token', 'refresh_token'] as $field) {
            if (! is_string($tokens[$field] ?? null) || trim($tokens[$field]) === '' || strlen($tokens[$field]) > 32000) {
                throw new \RuntimeException('Invalid token response', 502);
            }
        }
        if (strtolower($tokens['token_type'] ?? '') !== 'bearer' || ! is_numeric($tokens['expires_in'] ?? null)
            || (int) $tokens['expires_in'] <= 0) {
            throw new \RuntimeException('Invalid token lifetime/type', 502);
        }
        $data = array_intersect_key($metadata, array_flip([
            'fingerprint', 'connected_by', 'connected_at', 'authorization_id', 'company_id', 'invoice_binding',
        ]));
        $data += ['access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token'],
            'expires_at' => time() + (int) $tokens['expires_in'], 'refreshed_at' => now()->toIso8601String()];
        $row = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('key', self::CONNECTION_KEY)->first() ?? new Setting;
        $row->forceFill(['tenant_id' => $tenant->id, 'area' => 'bexio', 'key' => self::CONNECTION_KEY,
            'label' => 'Bexio OpenID-Verbindung (automatisch)', 'value_type' => 'string', 'is_secret' => true,
            'enabled' => true, 'encrypted_value' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR))])->save();
    }
}
