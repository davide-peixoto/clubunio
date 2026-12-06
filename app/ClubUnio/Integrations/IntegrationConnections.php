<?php
namespace App\ClubUnio\Integrations;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Support\Facades\{DB, Schema, Validator};
use Illuminate\Validation\Rule;

final class IntegrationConnections
{
    public function available(): bool
    {
        return config('clubunio-integration-platform.enabled', false)
            && (app()->environment('local', 'testing') || config('clubunio-integration-platform.development', false));
    }

    public function installed(): bool
    {
        return Schema::connection('clubunio')->hasTable('clubora.integration_connections')
            && Schema::connection('clubunio')->hasTable('clubora.integration_payment_attempts');
    }

    public function readyPayment(int $tenantId): ?IntegrationConnection
    {
        if (! $this->available() || ! $this->installed()) return null;
        // Incoming-only RaiseNow is deliberately not selected as a checkout provider.
        return IntegrationConnection::where('tenant_id', $tenantId)->where('mode', 'simulation')
            ->where('status', 'ready')->whereIn('provider', ['stripe', 'payrexx', 'sumup', 'saferpay'])
            ->orderBy('id')->first();
    }

    public function save(Account $actor, int $tenantId, array $input): IntegrationConnection
    {
        abort_unless($this->available(), 404);
        app(PlatformAdministrationService::class)->authorize($actor);
        $data = Validator::make($input, [
            'provider' => ['required', Rule::in(array_keys(app(IntegrationCatalog::class)->all()))],
            'mode' => 'required|in:simulation', 'status' => 'required|in:disabled,ready',
            'revision' => 'required|integer|min:0', 'reason' => 'required|string|min:10|max:500',
        ])->validate();
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenantId, $data) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $row = IntegrationConnection::where('tenant_id', $tenantId)->where('provider', $data['provider'])
                ->where('mode', 'simulation')->lockForUpdate()->first();
            abort_unless(($row?->revision ?? 0) === (int) $data['revision'], 409);
            $row ??= new IntegrationConnection;
            $row->forceFill(['tenant_id' => $tenantId, 'provider' => $data['provider'], 'mode' => 'simulation',
                'status' => $data['status'], 'revision' => (int) $data['revision'] + 1, 'updated_by' => $actor->id])->save();
            DB::connection('clubunio')->table('clubora.platform_changes')->insert([
                'actor_id' => $actor->id, 'tenant_id' => $tenantId, 'action' => 'integration.configure',
                'details' => json_encode(['connection_id' => $row->id, 'provider' => $row->provider,
                    'mode' => $row->mode, 'status' => $row->status, 'revision' => $row->revision,
                    'reason' => $data['reason']], JSON_THROW_ON_ERROR),
            ]);
            return $row;
        });
    }
}
