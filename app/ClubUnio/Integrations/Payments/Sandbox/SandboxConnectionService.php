<?php

namespace App\ClubUnio\Integrations\Payments\Sandbox;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\Rule;

/** Platform-owned configuration; provider traffic deliberately precedes all database locks. */
final class SandboxConnectionService
{
    public function save(Account $actor, int $tenantId, #[\SensitiveParameter] array $input): IntegrationConnection
    {
        abort_unless(app(SandboxGate::class)->enabled(), 404);
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_if(array_diff(array_keys($input), ['provider', 'mode', 'status', 'revision', 'reason', 'credentials']), 422);
        $data = Validator::make(array_intersect_key($input, array_flip(['provider', 'status', 'revision', 'reason', 'mode'])), [
            'provider' => ['required', Rule::in(SandboxGate::PROVIDERS)], 'mode' => 'sometimes|in:sandbox',
            'status' => 'required|in:disabled,ready', 'revision' => 'required|integer|min:0', 'reason' => 'required|string|min:10|max:500',
        ])->validate();
        Tenant::whereKey($tenantId)->firstOrFail();
        $existing = IntegrationConnection::where('tenant_id', $tenantId)->where('provider', $data['provider'])->where('mode', 'sandbox')->first();
        abort_unless(($existing?->revision ?? 0) === (int) $data['revision'], 409);
        $previous = $existing?->credentials ?? [];
        $supplied = $input['credentials'] ?? [];
        abort_unless(is_array($supplied), 422);
        $allowed = match ($data['provider']) {
            'stripe' => ['api_key', 'account_id', 'webhook_secret'],
            'sumup' => ['api_key', 'merchant_code'],
            'saferpay' => ['authorization', 'customer_id', 'terminal_id'],
        };
        abort_if(array_diff(array_keys($supplied), $allowed), 422);
        $credentials = array_intersect_key($previous, array_flip($allowed));
        foreach ($supplied as $field => $value) {
            abort_unless($value === null || (is_string($value) && strlen($value) <= 2048 && ! preg_match('/[\x00-\x1f\x7f]/', $value)), 422);
            if ($value !== null && $value !== '') $credentials[$field] = $value;
        }
        $changed = $credentials !== $previous;
        $verified = null;
        if ($data['status'] === 'ready' || $changed) {
            if ($data['provider'] === 'stripe' && $data['status'] === 'ready') {
                abort_unless(is_string($credentials['webhook_secret'] ?? null)
                    && preg_match('/\Awhsec_[A-Za-z0-9]{8,240}\z/D', $credentials['webhook_secret']) === 1, 422);
            }
            $candidate = new IntegrationConnection;
            $candidate->forceFill(['tenant_id' => $tenantId, 'provider' => $data['provider'], 'mode' => 'sandbox', 'status' => 'disabled', 'credentials' => $credentials]);
            $verified = app(SandboxProviderTransport::class)->verify($candidate);
        }
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenantId, $data, $existing, $credentials, $verified) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $row = IntegrationConnection::where('tenant_id', $tenantId)->where('provider', $data['provider'])->where('mode', 'sandbox')->lockForUpdate()->first();
            abort_unless(($row?->revision ?? 0) === (int) $data['revision'] && ($row?->id ?? null) === ($existing?->id ?? null), 409);
            if ($row && $verified !== null) {
                $accounts = DB::connection('clubunio')->table('clubora.integration_payment_accounts')
                    ->where(['tenant_id' => $tenantId, 'connection_id' => $row->id, 'mode' => 'sandbox'])->lockForUpdate()->get();
                abort_if($accounts->contains(fn ($a) => $a->provider !== $data['provider'] || $a->external_account_id !== $verified['external_account_id']), 409);
            }
            $row ??= new IntegrationConnection;
            // bindAccount requires ready, but this intermediate state is private to this transaction.
            $row->forceFill(['tenant_id' => $tenantId, 'provider' => $data['provider'], 'mode' => 'sandbox',
                'status' => $verified !== null ? 'ready' : $data['status'], 'credentials' => $credentials,
                'revision' => (int) $data['revision'] + 1, 'updated_by' => $actor->id])->save();
            if ($verified !== null) {
                try {
                    app(PaymentIdentityStore::class)->bindAccount(['tenant_id' => $tenantId, 'connection_id' => (int) $row->id, 'mode' => 'sandbox'], $verified['external_account_id']);
                } catch (\LogicException $error) {
                    if ($error->getMessage() === 'payment_account_binding_conflict') abort(409);
                    throw $error;
                }
            }
            if ($row->status !== $data['status']) $row->forceFill(['status' => $data['status']])->save();
            DB::connection('clubunio')->table('clubora.platform_changes')->insert([
                'actor_id' => $actor->id, 'tenant_id' => $tenantId, 'action' => 'integration.configure',
                'details' => json_encode(['connection_id' => $row->id, 'provider' => $row->provider, 'mode' => 'sandbox',
                    'status' => $row->status, 'revision' => $row->revision, 'credentials_changed' => $credentials !== ($existing?->credentials ?? []),
                    'verified' => $verified !== null, 'reason' => $data['reason']], JSON_THROW_ON_ERROR),
            ]);
            return $row;
        });
    }

    /** Values safe for platform views: no raw credentials, secret prefixes or secret suffixes. */
    public function configuration(int $tenantId): array
    {
        abort_unless(app(SandboxGate::class)->enabled(), 404);
        $rows = IntegrationConnection::where('tenant_id', $tenantId)->where('mode', 'sandbox')->whereIn('provider', SandboxGate::PROVIDERS)->get()->keyBy('provider');
        $result = [];
        foreach (SandboxGate::PROVIDERS as $provider) {
            $row = $rows->get($provider);
            $account = $row ? DB::connection('clubunio')->table('clubora.integration_payment_accounts')
                ->where(['tenant_id' => $tenantId, 'connection_id' => $row->id, 'provider' => $provider, 'mode' => 'sandbox'])->value('external_account_id') : null;
            $credentials = $row?->credentials ?? [];
            $result[$provider] = ['provider' => $provider, 'mode' => 'sandbox', 'status' => $row?->status ?? 'disabled',
                'revision' => $row?->revision ?? 0, 'configured' => $credentials !== [], 'external_account_id' => $account,
                'has_webhook_secret' => $provider === 'stripe' && ! empty($credentials['webhook_secret'])];
        }
        return $result;
    }
}
