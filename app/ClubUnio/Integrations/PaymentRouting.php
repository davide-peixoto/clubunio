<?php

namespace App\ClubUnio\Integrations;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Explicit development policies. Never infer consent from a ready connection. */
final class PaymentRouting
{
    private const MODE = 'simulation';
    private const CAPABILITIES = ['payment.checkout.create', 'payment.authorize', 'payment.capture', 'payment.tokenize', 'payment.charge'];

    public function purposes(): array
    {
        return ['default', 'membership_fee', 'general_invoice', 'sponsor_run'];
    }

    public function installed(): bool
    {
        return app(IntegrationConnections::class)->installed()
            && Schema::connection('clubunio')->hasTable('clubora.integration_payment_policies');
    }

    public function configuration(int $tenantId, string $mode = 'simulation'): array
    {
        $installed = $this->installed();
        $policies = [];
        foreach ($this->purposes() as $purpose) {
            $row = $installed ? $this->policy($tenantId, $purpose, false, $mode) : null;
            $decision = $this->resolve($tenantId, $purpose, 'payment.checkout.create', 'CHF', $mode);
            $policies[$purpose] = $this->values($purpose, $row) + ['preview' => [
                'allowed' => $decision['allowed'], 'reason' => $decision['reason'],
                'provider' => $decision['connection']?->provider,
                'connection_id' => $decision['connection'] ? (int) $decision['connection']->id : null,
            ]];
        }
        $connections = $installed ? IntegrationConnection::where('tenant_id', $tenantId)->where('mode', $mode)
            ->whereIn('provider', IntegrationCatalog::PAYMENTS)->orderBy('id')->get()->map(function ($row) {
                $catalog = app(IntegrationCatalog::class)->get($row->provider);
                return ['id' => (int) $row->id, 'provider' => $row->provider, 'name' => $catalog['name'],
                    'status' => $row->status, 'mode' => $row->mode, 'revision' => (int) $row->revision,
                    'capabilities' => $catalog['capabilities']];
            })->all() : [];

        return ['installed' => $installed, 'policies' => $policies, 'connections' => $connections];
    }

    public function save(Account $actor, int $tenantId, array $input): array
    {
        abort_unless(app(IntegrationConnections::class)->available() && $this->installed(), 404);
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_if(array_diff(array_keys($input), ['purpose', 'online_mode', 'connection_id', 'revision', 'reason', 'capabilities', 'mode']), 422);
        $data = Validator::make($input, [
            'mode' => 'sometimes|in:simulation,sandbox',
            'purpose' => ['required', Rule::in($this->purposes())],
            'online_mode' => 'required|in:disabled,enabled,inherit',
            'connection_id' => 'nullable|integer|min:1', 'revision' => 'required|integer|min:0',
            'reason' => 'required|string|min:10|max:500',
            'capabilities' => 'sometimes|array|min:1', 'capabilities.*' => ['required', 'string', 'distinct', Rule::in(self::CAPABILITIES)],
        ], [], ['purpose' => trans('payment_routing.purpose'), 'online_mode' => trans('payment_routing.online_payment'),
            'connection_id' => trans('payment_routing.connection'), 'revision' => trans('payment_routing.revision'),
            'reason' => trans('integrations.reason'), 'capabilities' => trans('integrations.capabilities')])->validate();
        $mode = $data['mode'] ?? 'simulation';
        abort_unless(($mode === 'simulation' && app(IntegrationConnections::class)->simulationsAvailable()) || ($mode === 'sandbox' && app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled()), 422);
        abort_if($data['purpose'] === 'default' && $data['online_mode'] === 'inherit', 422);
        $connectionId = $data['connection_id'] ?? null;
        abort_unless($data['online_mode'] === 'enabled' ? $connectionId !== null : $connectionId === null, 422, trans('payment_routing.invalid_connection'));
        $capabilities = $data['capabilities'] ?? ['payment.checkout.create'];
        sort($capabilities);

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenantId, $data, $connectionId, $capabilities, $mode) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $row = $this->policy($tenantId, $data['purpose'], true, $mode);
            abort_unless(($row ? (int) $row->revision : 0) === (int) $data['revision'], 409, trans('payment_routing.changed'));
            if ($connectionId !== null) {
                $connection = IntegrationConnection::where('tenant_id', $tenantId)->whereKey($connectionId)
                    ->where('mode', $mode)->where('status', 'ready')->lockForUpdate()->first();
                $catalog = $connection ? (app(IntegrationCatalog::class)->all()[$connection->provider] ?? null) : null;
                abort_unless(($mode !== 'sandbox' || in_array($connection?->provider, \App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::PROVIDERS, true)) && $catalog && $catalog['category'] === 'payments'
                    && ! array_diff($capabilities, $catalog['capabilities']), 422, trans('payment_routing.invalid_connection'));
            }
            $values = ['tenant_id' => $tenantId, 'mode' => $mode, 'purpose' => $data['purpose'],
                'online_mode' => $data['online_mode'], 'connection_id' => $connectionId,
                'capabilities' => json_encode($capabilities, JSON_THROW_ON_ERROR),
                'revision' => (int) $data['revision'] + 1, 'updated_by' => $actor->id, 'updated_at' => now()];
            $table = DB::connection('clubunio')->table('clubora.integration_payment_policies');
            if ($row) {
                $table->where('id', $row->id)->update($values);
            } else {
                $values['created_at'] = now();
                $table->insert($values);
            }
            DB::connection('clubunio')->table('clubora.platform_changes')->insert([
                'actor_id' => $actor->id, 'tenant_id' => $tenantId, 'action' => 'integration.payment_routing.configure',
                'details' => json_encode(['purpose' => $data['purpose'], 'mode' => $mode,
                    'online_mode' => $data['online_mode'], 'connection_id' => $connectionId,
                    'capabilities' => $capabilities, 'revision' => $values['revision'], 'reason' => $data['reason']], JSON_THROW_ON_ERROR),
            ]);

            return $this->values($data['purpose'], $this->policy($tenantId, $data['purpose'], false, $mode));
        });
    }

    public function resolve(int $tenantId, string $purpose, string $capability = 'payment.checkout.create', string $currency = 'CHF', string $mode = 'simulation'): array
    {
        return $this->decision($tenantId, $purpose, $capability, $currency, false, $mode);
    }

    /** Keep this outer transaction until the attempt and its immutable route are recorded. */
    public function withBinding(array $binding, callable $callback): mixed
    {
        abort_unless(is_int($binding['tenant_id'] ?? null) && is_string($binding['purpose'] ?? null)
            && is_string($binding['capability'] ?? null) && is_string($binding['currency'] ?? null), 409, trans('payment_routing.changed'));

        return DB::connection('clubunio')->transaction(function () use ($binding, $callback) {
            Tenant::whereKey($binding['tenant_id'])->lockForUpdate()->firstOrFail();
            $decision = $this->decision($binding['tenant_id'], $binding['purpose'], $binding['capability'], $binding['currency'], true, $binding['mode'] ?? 'simulation');
            $current = $decision['binding'];
            ksort($current);
            ksort($binding);
            abort_unless($decision['allowed'] && $current === $binding, 409, trans('payment_routing.changed'));

            return $callback($decision);
        });
    }

    private function decision(int $tenantId, string $purpose, string $capability, string $currency, bool $lock = false, string $mode = 'simulation'): array
    {
        $deny = fn (string $reason) => ['allowed' => false, 'reason' => $reason, 'purpose' => $purpose, 'connection' => null, 'binding' => []];
        if (!in_array($mode, ['simulation', 'sandbox'], true) || ($mode === 'simulation' && !app(IntegrationConnections::class)->simulationsAvailable()) || ($mode === 'sandbox' && !app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled())) return $deny('unavailable');
        if (! app(IntegrationConnections::class)->available() || ! $this->installed()) return $deny('unavailable');
        if (! in_array($purpose, $this->purposes(), true)) return $deny('unknown_purpose');
        if ($currency !== 'CHF') return $deny('unsupported_currency');
        if (! in_array($capability, self::CAPABILITIES, true)) return $deny('unsupported_capability');
        $policy = $this->policy($tenantId, $purpose, $lock, $mode);
        if (! $policy) return $deny('not_configured');
        $effective = $policy;
        $default = null;
        if ($policy->online_mode === 'disabled') return $deny('disabled');
        if ($policy->online_mode === 'inherit') {
            if ($purpose === 'default') return $deny('not_configured');
            $default = $this->policy($tenantId, 'default', $lock, $mode);
            if (! $default) return $deny('not_configured');
            if ($default->online_mode === 'disabled') return $deny('disabled');
            $effective = $default;
        }
        if ($effective->online_mode !== 'enabled' || ! $effective->connection_id) return $deny('not_configured');
        if (! in_array($capability, $this->capabilities($policy), true)
            || ! in_array($capability, $this->capabilities($effective), true)) return $deny('unsupported_capability');
        $query = IntegrationConnection::where('tenant_id', $tenantId)->whereKey($effective->connection_id)
            ->where('mode', $mode)->where('status', 'ready');
        $connection = ($lock ? $query->lockForUpdate() : $query)->first();
        if (! $connection || ($mode === 'sandbox' && !in_array($connection->provider, \App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::PROVIDERS, true))) return $deny('connection_unavailable');
        $catalog = app(IntegrationCatalog::class)->all()[$connection->provider] ?? null;
        if (! $catalog || $catalog['category'] !== 'payments' || ! in_array($capability, $catalog['capabilities'], true)) return $deny('connection_capability_unavailable');
        $accountId = null;
        $externalAccountId = null;
        if (Schema::connection('clubunio')->hasTable('clubora.integration_payment_accounts')) {
            $accounts = DB::connection('clubunio')->table('clubora.integration_payment_accounts')
                ->where('tenant_id', $tenantId)->where('connection_id', $connection->id)->where('mode', $mode);
            if ((clone $accounts)->exists()) {
                $ready = (clone $accounts)->where('status', 'ready')->limit(2);
                $rows = ($lock ? $ready->lockForUpdate() : $ready)->get();
                if ($rows->count() !== 1 || $rows->first()->provider !== $connection->provider
                    || ! is_string($rows->first()->external_account_id) || $rows->first()->external_account_id === '') {
                    return $deny('account_unavailable');
                }
                $accountId = (int) $rows->first()->id;
                $externalAccountId = $rows->first()->external_account_id;
            }
        }
        if ($mode === 'sandbox' && $accountId === null) return $deny('account_unavailable');
        $binding = ['tenant_id' => $tenantId, 'purpose' => $purpose, 'mode' => $mode,
            'capability' => $capability, 'currency' => $currency,
            'policy_id' => (int) $policy->id, 'policy_revision' => (int) $policy->revision,
            'default_policy_id' => $default ? (int) $default->id : null,
            'default_policy_revision' => $default ? (int) $default->revision : null,
            'connection_id' => (int) $connection->id, 'connection_revision' => (int) $connection->revision,
            'provider' => $connection->provider,
            'account_id' => $accountId, 'external_account_id' => $externalAccountId];

        return ['allowed' => true, 'reason' => null, 'purpose' => $purpose, 'connection' => $connection, 'binding' => $binding];
    }

    private function policy(int $tenantId, string $purpose, bool $lock = false, string $mode = 'simulation'): ?object
    {
        $query = DB::connection('clubunio')->table('clubora.integration_payment_policies')
            ->where('tenant_id', $tenantId)->where('mode', $mode)->where('purpose', $purpose);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function capabilities(object $row): array
    {
        try { $value = json_decode($row->capabilities, true, 16, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { return []; }

        return is_array($value) && array_is_list($value) ? $value : [];
    }

    private function values(string $purpose, ?object $row): array
    {
        return ['purpose' => $purpose, 'online_mode' => $row->online_mode ?? 'disabled',
            'connection_id' => $row?->connection_id ? (int) $row->connection_id : null,
            'capabilities' => $row ? $this->capabilities($row) : ['payment.checkout.create'],
            'revision' => $row ? (int) $row->revision : 0];
    }
}
