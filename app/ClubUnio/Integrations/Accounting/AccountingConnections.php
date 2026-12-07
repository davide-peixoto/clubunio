<?php

namespace App\ClubUnio\Integrations\Accounting;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Models\{Account, Setting, Tenant};
use App\ClubUnio\Services\{AccountingProvider, BexioConnectionService, ErpNextConfiguration, PlatformAdministrationService};
use Illuminate\Support\Facades\{DB, Schema, Validator};
use Throwable;

/** References canonical settings only. Never owns, refreshes or copies credentials. */
final class AccountingConnections
{
    public const MODE = 'accounting';
    public const PROVIDERS = ['bexio', 'erpnext'];

    public function available(): bool
    {
        // Adoption precedes enforcement during a reviewed release.
        return app(IntegrationConnections::class)->available();
    }

    public function installed(): bool
    {
        return Schema::connection('clubunio')->hasTable('clubora.integration_connections')
            && Schema::connection('clubunio')->hasTable('clubora.tenant_settings');
    }

    /** The ClubUnio owner ERPNext account is platform-scoped, never a tenant adoption. */
    public function platformConfiguration(): array
    {
        $origin = rtrim((string) config('clubunio-owner-erpnext.origin'), '/');
        $origin = preg_match('~\Ahttps://[a-z0-9.-]+\z~iD', $origin) ? $origin : null;
        $namespace = (string) config('clubunio-owner-erpnext.namespace');
        $namespace = preg_match('/\A[a-zA-Z0-9-]{1,32}\z/D', $namespace) ? $namespace : null;
        $credentials = $this->secretPresent(config('clubunio-owner-erpnext.api_key'))
            && $this->secretPresent(config('clubunio-owner-erpnext.api_secret'));
        $enabled = config('clubunio-owner-erpnext.enabled') === true;
        return ['scope' => 'platform', 'provider' => 'erpnext', 'enabled' => $enabled,
            'configured' => $enabled && $origin !== null && $namespace !== null && $credentials,
            'origin' => $origin, 'namespace' => $namespace, 'credential_present' => $credentials];
    }

    public function configuration(int $tenantId): array
    {
        $tenant = Tenant::findOrFail($tenantId);
        $installed = $this->installed();
        $rows = $installed ? IntegrationConnection::where('tenant_id', $tenantId)->where('mode', self::MODE)
            ->whereIn('provider', self::PROVIDERS)->get()->keyBy('provider') : collect();
        $result = [];
        foreach (self::PROVIDERS as $provider) {
            $row = $rows->get($provider);
            $source = null;
            $sourceAvailable = false;
            $reason = null;
            if ($this->available() && $installed) {
                $sourceAvailable = $this->sourceRow($tenant, $provider) !== null;
                if ($sourceAvailable) {
                    try { $source = $this->source($tenant, $provider); }
                    catch (Throwable) { $reason = 'invalid_source'; }
                }
            } else {
                $reason = 'unavailable';
            }
            $valid = $row !== null && $source !== null && $this->matches($row, $source);
            $status = $row === null ? ($reason === 'invalid_source' ? 'invalid' : 'unconfigured')
                : ($reason === 'invalid_source' ? 'invalid' : (!$valid ? 'stale' : ($row->status === 'ready' ? 'ready' : 'disabled')));
            if ($row !== null && !$valid && $reason === null) $reason = 'stale_binding';
            $result[$provider] = ['provider' => $provider, 'mode' => self::MODE,
                'selected' => $tenant->accounting_provider === $provider, 'adopted' => $row !== null,
                'status' => $status, 'revision' => $row?->revision ?? 0, 'source_type' => 'tenant_settings',
                'source_managed' => true, 'source_available' => $sourceAvailable, 'reference_valid' => $valid,
                'verification' => 'local_reference', 'reason' => $reason, 'connection_id' => $row ? (int) $row->id : null];
        }
        return $result;
    }

    public function adopt(Account $actor, int $tenantId, string $reason): array
    {
        $this->require($this->available(), 'unavailable', 404);
        $this->require($this->installed(), 'unavailable', 503);
        app(PlatformAdministrationService::class)->authorize($actor);
        $data = Validator::make(['reason' => $reason], ['reason' => 'required|string|min:10|max:500'], [],
            ['reason' => trans('integrations.reason')])->validate();
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenantId, $data) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            $tenant = Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $provider = $tenant->accounting_provider;
            if (!in_array($provider, self::PROVIDERS, true)) {
                return ['provider' => null, 'changed' => false, 'adopted' => false, 'connection_id' => null,
                    'configuration' => $this->configuration($tenantId)];
            }
            // The same tenant lock also serializes canonical Bexio refresh and ERPNext saves.
            $source = $this->source($tenant, $provider);
            $row = IntegrationConnection::where('tenant_id', $tenantId)->where('provider', $provider)
                ->where('mode', self::MODE)->lockForUpdate()->first();
            if ($row !== null) {
                $this->require($row->getRawOriginal('credentials') === null, 'unexpected_credentials');
                $this->require($this->matches($row, $source), 'stale_binding');
                $this->require($row->status === 'ready', 'disabled_binding');
                return ['provider' => $provider, 'changed' => false, 'adopted' => true,
                    'connection_id' => (int) $row->id, 'configuration' => $this->configuration($tenantId)];
            }
            $row = new IntegrationConnection;
            $row->forceFill(['tenant_id' => $tenantId, 'provider' => $provider, 'mode' => self::MODE,
                'status' => 'ready', 'revision' => 1, 'settings' => $source, 'credentials' => null,
                'updated_by' => $actor->id])->save();
            DB::connection('clubunio')->table('clubora.platform_changes')->insert([
                'actor_id' => $actor->id, 'tenant_id' => $tenantId, 'action' => 'integration.accounting.adopt',
                'details' => json_encode(['connection_id' => (int) $row->id, 'provider' => $provider,
                    'mode' => self::MODE, 'revision' => 1, 'source_type' => 'tenant_settings',
                    'verification' => 'local_reference', 'reason' => $data['reason']], JSON_THROW_ON_ERROR),
            ]);
            return ['provider' => $provider, 'changed' => true, 'adopted' => true,
                'connection_id' => (int) $row->id, 'configuration' => $this->configuration($tenantId)];
        });
    }

    public function assertBound(Tenant $tenant, string $provider): ?IntegrationConnection
    {
        if (!app(AccountingFrameworkGate::class)->enabled()) return null;
        $this->require(in_array($provider, self::PROVIDERS, true), 'unsupported_provider');
        $this->require($this->installed(), 'unavailable');
        return DB::connection('clubunio')->transaction(function () use ($tenant, $provider) {
            $fresh = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->require($fresh->accounting_provider === $provider, 'unsupported_provider');
            $row = IntegrationConnection::where('tenant_id', $fresh->id)->where('provider', $provider)
                ->where('mode', self::MODE)->lockForUpdate()->first();
            $this->require($row !== null, 'missing_binding');
            $this->require($row->getRawOriginal('credentials') === null, 'unexpected_credentials');
            $this->require($row->status === 'ready', 'disabled_binding');
            $this->require($this->matches($row, $this->source($fresh, $provider)), 'stale_binding');
            return $row;
        });
    }

    private function sourceRow(Tenant $tenant, string $provider): ?Setting
    {
        $key = $provider === 'bexio' ? BexioConnectionService::CONNECTION_KEY : 'ERPNEXT_CONNECTION';
        return Setting::where('tenant_id', $tenant->id)->where('area', $provider)->where('key', $key)->first();
    }

    private function source(Tenant $tenant, string $provider): array
    {
        try {
            $row = $this->sourceRow($tenant, $provider);
            $this->require($row !== null, 'invalid_source');
            if ($provider === 'bexio') {
                $canonical = app(BexioConnectionService::class);
                $configuration = $canonical->configuration($tenant);
                $connection = $canonical->connection($tenant);
                $this->require(is_string($connection['fingerprint'] ?? null)
                    && hash_equals($configuration['fingerprint'], $connection['fingerprint'])
                    && $this->secretPresent($connection['refresh_token'] ?? null)
                    && is_numeric($connection['expires_at'] ?? null) && (int) $connection['expires_at'] > 0
                    && is_string($connection['connected_at'] ?? null) && $connection['connected_at'] !== '', 'invalid_source');
                // Canonical rotation preserves both components; reauthorization changes connected_at.
                $fingerprint = hash('sha256', $connection['fingerprint']."\0".$connection['connected_at']);
            } else {
                $connection = app(ErpNextConfiguration::class)->verifiedConnection($tenant);
                $this->require($this->secretPresent($connection['api_key'] ?? null)
                    && $this->secretPresent($connection['api_secret'] ?? null)
                    && is_string($connection['company'] ?? null) && trim($connection['company']) !== '', 'invalid_source');
                $fingerprint = hash('sha256', json_encode(['origin' => $connection['origin'], 'company' => $connection['company']],
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }
            return ['version' => 1, 'source_type' => 'tenant_settings', 'source_area' => $provider,
                'source_key' => $row->key, 'source_setting_id' => (int) $row->id, 'binding_fingerprint' => $fingerprint];
        } catch (Throwable) {
            // Never retain exceptions containing canonical settings, SQL bindings or secret values.
            abort(409, trans('accounting_integrations.errors.invalid_source'));
        }
    }

    private function matches(IntegrationConnection $row, array $source): bool
    {
        if ($row->getRawOriginal('credentials') !== null || !is_array($row->settings)) return false;
        $settings = $row->settings;
        ksort($settings);ksort($source);
        return $settings === $source;
    }

    private function secretPresent(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && strlen($value) <= 32000;
    }

    private function require(bool $condition, string $key, int $status = 409): void
    {
        abort_unless($condition, $status, trans('accounting_integrations.errors.'.$key));
    }
}
