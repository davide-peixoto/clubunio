<?php

namespace App\ClubUnio\Integrations\Payments;

use App\ClubUnio\Integrations\IntegrationCatalog;
use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;

/** Shared simulation/sandbox identity boundary; never reads or writes financial tables. */
final class PaymentIdentityStore
{
    public const STATES = ['pending', 'paid', 'failed', 'cancelled', 'refunded', 'partially_refunded', 'reversed', 'review'];

    public function available(): bool
    {
        return app(IntegrationConnections::class)->available() && $this->installed();
    }

    public function activeAccount(array $scope): ?array
    {
        return $this->scoped($scope, function ($connection) use ($scope) {
            $rows = DB::connection('clubunio')->table('clubora.integration_payment_accounts')->where(['tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'provider' => $connection->provider, 'mode' => $scope['mode'], 'status' => 'ready'])->limit(2)->lockForUpdate()->get();
            if ($rows->count() > 1) {
                throw new LogicException('ambiguous_payment_account');
            }

            return $rows->isEmpty() ? null : $this->accountData($rows->first());
        });
    }

    public function accountsForProcessing(?int $tenantId = null, int $limit = 100, string $mode = 'simulation'): array
    {
        if ($limit < 1 || $limit > 100 || ($tenantId !== null && $tenantId < 1) || ! in_array($mode, ['simulation', 'sandbox'], true)) {
            throw new InvalidArgumentException('invalid_payment_account_selection');
        }
        if (! $this->available() || ! $this->modeAvailable($mode)) {
            return [];
        }
        $query = DB::connection('clubunio')->table('clubora.integration_payment_accounts as a')->join('clubora.integration_connections as c', 'c.id', '=', 'a.connection_id')->where('a.mode', $mode)->where('a.status', 'ready')->where('c.mode', $mode)->where('c.status', 'ready')->whereColumn('a.tenant_id', 'c.tenant_id')->whereColumn('a.provider', 'c.provider')->whereIn('a.provider', $mode === 'sandbox' ? ['stripe', 'sumup', 'saferpay'] : IntegrationCatalog::PAYMENTS);
        $query->whereExists(function ($q) use ($mode) {
            $q->selectRaw('1')->from('clubora.integration_payment_events as e')->whereColumn('e.account_id', 'a.id')->whereColumn('e.tenant_id', 'a.tenant_id')->whereColumn('e.connection_id', 'a.connection_id')->where('e.mode', $mode)->where(function ($q) {
                $q->where(function ($q) {
                    $q->whereIn('e.status', ['pending', 'retry'])->where('e.available_at', '<=', now());
                })->orWhere(function ($q) {
                    $q->where('e.status', 'processing')->where('e.lease_expires_at', '<=', now());
                });
            });
        });
        if ($tenantId !== null) {
            $query->where('a.tenant_id', $tenantId);
        }

        return $query->orderBy('a.id')->limit($limit)->get(['a.*'])->map(fn ($row) => $this->accountData($row))->all();
    }

    public function installed(): bool
    {
        foreach (['accounts', 'transactions', 'events'] as $name) {
            if (! Schema::connection('clubunio')->hasTable('clubora.integration_payment_'.$name)) {
                return false;
            }
        }

        return app(IntegrationConnections::class)->installed();
    }

    public function scoped(array $scope, callable $action): mixed
    {
        if (! in_array($scope['mode'] ?? null, ['simulation', 'sandbox'], true) || array_diff(array_keys($scope), ['tenant_id', 'connection_id', 'mode'])) {
            throw new InvalidArgumentException('invalid_payment_scope');
        }
        foreach (['tenant_id', 'connection_id'] as $key) {
            if (! is_int($scope[$key] ?? null) || $scope[$key] < 1) {
                throw new InvalidArgumentException('invalid_payment_scope');
            }
        }
        if (! app(IntegrationConnections::class)->available() || ! $this->installed() || ! $this->modeAvailable($scope['mode'])) {
            throw new LogicException('payment_foundation_unavailable');
        }

        return DB::connection('clubunio')->transaction(function () use ($scope, $action) {
            $connection = IntegrationConnection::where('tenant_id', $scope['tenant_id'])->whereKey($scope['connection_id'])->where('mode', $scope['mode'])->where('status', 'ready')->lockForUpdate()->first();
            if (! $connection || ! in_array($connection->provider, $scope['mode'] === 'sandbox' ? ['stripe', 'sumup', 'saferpay'] : IntegrationCatalog::PAYMENTS, true)) {
                throw new LogicException('payment_connection_unavailable');
            }
            if ($scope['mode'] === 'sandbox') {
                app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->connection($connection);
            }

            return $action($connection);
        });
    }

    public function withAccount(array $scope, int $id, callable $action): mixed
    {
        return $this->scoped($scope, function ($connection) use ($scope, $id, $action) {
            $row = DB::connection('clubunio')->table('clubora.integration_payment_accounts')->where(['id' => $id, 'tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'provider' => $connection->provider, 'mode' => $scope['mode'], 'status' => 'ready'])->lockForUpdate()->first();
            if (! $row) {
                throw new LogicException('payment_account_unavailable');
            }

            return $action($row);
        });
    }

    public function account(array $scope, int $id): array
    {
        return $this->withAccount($scope, $id, fn ($row) => $this->accountData($row));
    }

    public function bindAccount(array $scope, string $externalAccount): array
    {
        self::identifier($externalAccount);

        return $this->scoped($scope, function ($connection) use ($scope, $externalAccount) {
            $db = DB::connection('clubunio');
            $key = ['provider' => $connection->provider, 'mode' => $scope['mode'], 'external_account_id' => $externalAccount];
            $db->table('clubora.integration_payment_accounts')->insertOrIgnore($key + ['tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
            $row = $db->table('clubora.integration_payment_accounts')->where($key)->lockForUpdate()->first();
            if (! $row || (int) $row->tenant_id !== $scope['tenant_id'] || (int) $row->connection_id !== $scope['connection_id'] || $row->status !== 'ready') {
                throw new LogicException('payment_account_binding_conflict');
            }

            return $this->accountData($row);
        });
    }

    public function registerTransaction(array $scope, int $accountId, array $data): array
    {
        if (array_diff(array_keys($data), ['reference', 'external_checkout_id', 'external_payment_id', 'amount_minor', 'currency', 'invoice_attempt_id', 'origin'])) {
            throw new InvalidArgumentException('invalid_payment_mapping');
        }
        self::identifier($data['reference'] ?? null, 100);
        foreach (['external_checkout_id', 'external_payment_id'] as $key) {
            if (($data[$key] ?? null) !== null) {
                self::identifier($data[$key]);
            }
        }
        $sandbox = ($scope['mode'] ?? null) === 'sandbox';
        if (empty($data['external_checkout_id']) && empty($data['external_payment_id']) && ! $sandbox) {
            throw new InvalidArgumentException('missing_payment_identity');
        }
        if (! is_int($data['amount_minor'] ?? null) || $data['amount_minor'] < 1 || $data['amount_minor'] > 999999999999 || ($data['currency'] ?? null) !== 'CHF' || ! in_array($data['origin'] ?? null, $sandbox ? ['invoice_sandbox'] : ['development_fixture', 'invoice_simulation'], true)) {
            throw new InvalidArgumentException('invalid_payment_mapping');
        }
        $data += ['external_checkout_id' => null, 'external_payment_id' => null, 'invoice_attempt_id' => null];
        if (($data['origin'] === 'invoice_simulation') !== ($data['invoice_attempt_id'] !== null)) {
            throw new InvalidArgumentException('invalid_payment_attempt_origin');
        }

        return $this->withAccount($scope, $accountId, function ($account) use ($scope, $accountId, $data, $sandbox) {
            $db = DB::connection('clubunio');
            if ($data['invoice_attempt_id'] !== null) {
                if (! is_int($data['invoice_attempt_id']) || $data['invoice_attempt_id'] < 1) {
                    throw new InvalidArgumentException('invalid_payment_attempt');
                }
                // The existing receipt is immutable for the app role (SELECT/INSERT
                // only). The connection lock coordinates writers; the FK pins existence.
                $attempt = $db->table('clubora.integration_payment_attempts')->where(['id' => $data['invoice_attempt_id'], 'tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'provider' => $account->provider, 'reference' => $data['reference'], 'amount_minor' => $data['amount_minor'], 'currency' => 'CHF'])->first();
                if (! $attempt) {
                    throw new LogicException('payment_attempt_mapping_conflict');
                }
            }
            $key = ['account_id' => $accountId, 'reference' => $data['reference']];
            $values = $data + ['account_id' => $accountId, 'tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'provider' => $account->provider, 'mode' => $scope['mode']];
            $db->table('clubora.integration_payment_transactions')->insertOrIgnore($values + ['state' => 'pending', 'snapshot_revision' => 0, 'processed_snapshot_revision' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = $db->table('clubora.integration_payment_transactions')->where($key)->lockForUpdate()->first();
            if (! $row) {
                throw new LogicException('payment_transaction_binding_conflict');
            }
            foreach ($values as $field => $value) {
                // A retry of the reservation must not erase identities obtained by
                // a completed server-to-server Initialize request in the meantime.
                if ($sandbox && in_array($field, ['external_checkout_id', 'external_payment_id'], true) && $value === null) {
                    continue;
                }
                if ((string) $row->$field !== (string) $value) {
                    throw new LogicException('payment_transaction_binding_conflict');
                }
            }

            return $this->decode($row);
        });
    }

    /** Reserve the immutable tuple before any provider call or callback can race. */
    public function reserveTransaction(array $scope, int $accountId, array $data): array
    {
        if (($scope['mode'] ?? null) !== 'sandbox' || array_intersect(array_keys($data), ['external_checkout_id', 'external_payment_id', 'invoice_attempt_id', 'origin'])) {
            throw new InvalidArgumentException('invalid_sandbox_payment_reservation');
        }

        return $this->registerTransaction($scope, $accountId, $data + ['origin' => 'invoice_sandbox']);
    }

    /** Bind only IDs returned by authenticated provider calls; never callback input. */
    public function bindExternalIds(array $scope, int $id, ?string $checkoutId, ?string $paymentId = null): array
    {
        if (($scope['mode'] ?? null) !== 'sandbox' || ($checkoutId === null && $paymentId === null)) {
            throw new InvalidArgumentException('invalid_sandbox_payment_identity');
        }
        foreach ([$checkoutId, $paymentId] as $externalId) {
            if ($externalId !== null) self::identifier($externalId);
        }

        return $this->scoped($scope, function () use ($scope, $id, $checkoutId, $paymentId) {
            $row = $this->row($scope, $id);

            return $this->withAccount($scope, (int) $row->account_id, function () use ($scope, $row, $checkoutId, $paymentId) {
                $updates = [];
                foreach (['external_checkout_id' => $checkoutId, 'external_payment_id' => $paymentId] as $field => $value) {
                    if ($value === null) continue;
                    if ($row->$field !== null && $row->$field !== $value) {
                        throw new LogicException('payment_external_identity_immutable');
                    }
                    if (DB::connection('clubunio')->table('clubora.integration_payment_transactions')
                        ->where('account_id', $row->account_id)->where($field, $value)->where('id', '!=', $row->id)->exists()) {
                        throw new LogicException('payment_external_identity_conflict');
                    }
                    $updates[$field] = $value;
                }
                DB::connection('clubunio')->table('clubora.integration_payment_transactions')->where('id', $row->id)
                    ->update($updates + ['updated_at' => now()]);

                return $this->decode($this->row($scope, (int) $row->id));
            });
        });
    }

    public function transaction(array $scope, int $id): array
    {
        return $this->scoped($scope, function () use ($scope, $id) {
            $row = $this->row($scope, $id);

            return $this->withAccount($scope, (int) $row->account_id, fn () => $this->decode($row));
        });
    }

    public function resolve(array $scope, int $accountId, string $kind, string $externalId): ?array
    {
        if (! in_array($kind, ['checkout', 'payment'], true)) {
            throw new InvalidArgumentException('invalid_payment_object_kind');
        }self::identifier($externalId);

        return $this->withAccount($scope, $accountId, function () use ($scope, $accountId, $kind, $externalId) {
            $row = DB::connection('clubunio')->table('clubora.integration_payment_transactions')->where(['tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'mode' => $scope['mode'], 'account_id' => $accountId, 'external_'.$kind.'_id' => $externalId])->lockForUpdate()->first();

            return $row ? $this->decode($row) : null;
        });
    }

    public function setFixtureSnapshot(array $scope, int $id, array $snapshot): array
    {
        if (($scope['mode'] ?? null) !== 'simulation') {
            throw new InvalidArgumentException('fixture_snapshot_requires_simulation');
        }

        return $this->writeSnapshot($scope, $id, $snapshot);
    }

    /** The sandbox worker supplies a freshly authenticated normalized provider read. */
    public function setProviderSnapshot(array $scope, int $id, array $snapshot): array
    {
        if (($scope['mode'] ?? null) !== 'sandbox') {
            throw new InvalidArgumentException('provider_snapshot_requires_sandbox');
        }

        return $this->writeSnapshot($scope, $id, $snapshot);
    }

    private function writeSnapshot(array $scope, int $id, array $snapshot): array
    {
        return $this->scoped($scope, function () use ($scope, $id, $snapshot) {
            $row = $this->row($scope, $id);

            return $this->withAccount($scope, (int) $row->account_id, function () use ($scope, $row, $snapshot) {
                $this->validateSnapshot($row, $snapshot);
                $snapshot = $this->canonical($snapshot);
                $field = $scope['mode'] === 'sandbox' ? 'provider_snapshot' : 'fixture_snapshot';
                if ($row->fixture_snapshot !== null && $this->canonical($this->decode($row)[$field]) === $snapshot) {
                    return $this->decode($row);
                }
                $stored = $scope['mode'] === 'sandbox' ? ['source' => 'provider', 'snapshot' => $snapshot] : $snapshot;
                DB::connection('clubunio')->table('clubora.integration_payment_transactions')->where('id', $row->id)->update(['fixture_snapshot' => Crypt::encryptString(json_encode($stored, JSON_THROW_ON_ERROR)), 'snapshot_revision' => (int) $row->snapshot_revision + 1, 'updated_at' => now()]);

                return $this->decode($this->row($scope, (int) $row->id));
            });
        });
    }

    public function applySnapshot(array $scope, int $id, int $revision): array
    {
        return $this->scoped($scope, function () use ($scope, $id, $revision) {
            $row = $this->row($scope, $id);

            return $this->withAccount($scope, (int) $row->account_id, function () use ($scope, $row, $revision) {
                if ($revision < 1 || $revision !== (int) $row->snapshot_revision) {
                    throw new LogicException('payment_snapshot_revision_changed');
                }
                if ($revision === (int) $row->processed_snapshot_revision) {
                    return $this->decode($row);
                }
                $snapshot = $this->decode($row)[$scope['mode'] === 'sandbox' ? 'provider_snapshot' : 'fixture_snapshot'];
                $this->validateSnapshot($row, $snapshot);
                if ((in_array($row->state, ['paid', 'partially_refunded', 'refunded', 'reversed'], true) && in_array($snapshot['status'], ['pending', 'failed', 'cancelled'], true)) || (in_array($row->state, ['refunded', 'reversed'], true) && $snapshot['status'] === 'paid')) {
                    throw new InvalidArgumentException('payment_state_regression');
                }
                DB::connection('clubunio')->table('clubora.integration_payment_transactions')->where('id', $row->id)->update(['state' => $snapshot['status'], 'processed_snapshot_revision' => $revision, 'updated_at' => now()]);

                return $this->decode($this->row($scope, (int) $row->id));
            });
        });
    }

    private function row(array $scope, int $id): object
    {
        $row = DB::connection('clubunio')->table('clubora.integration_payment_transactions')->where(['id' => $id, 'tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'mode' => ($scope['mode'] ?? 'simulation')])->lockForUpdate()->first();
        if (! $row) {
            throw new LogicException('payment_transaction_unavailable');
        }

        return $row;
    }

    private function validateSnapshot(object $row, array $snapshot): void
    {
        $keys = ['external_id', 'reference', 'amount_minor', 'currency', 'status'];
        self::identifier($snapshot['external_id'] ?? null);
        $actual = array_keys($snapshot);
        sort($keys);
        sort($actual);
        if ($keys !== $actual || ! in_array($snapshot['external_id'] ?? null, [$row->external_checkout_id, $row->external_payment_id], true) || ($snapshot['reference'] ?? null) !== $row->reference || ($snapshot['amount_minor'] ?? null) !== (int) $row->amount_minor || ($snapshot['currency'] ?? null) !== 'CHF' || ! in_array($snapshot['status'] ?? null, self::STATES, true)) {
            throw new InvalidArgumentException('invalid_payment_fixture_snapshot');
        }
    }

    private function accountData(object $row): array
    {
        $data = (array) $row;
        foreach (['id', 'tenant_id', 'connection_id'] as $key) {
            $data[$key] = (int) $data[$key];
        }

        return $data;
    }

    private function decode(object $row): array
    {
        $data = (array) $row;
        foreach (['id', 'account_id', 'tenant_id', 'connection_id', 'amount_minor', 'snapshot_revision', 'processed_snapshot_revision'] as $key) {
            $data[$key] = (int) $data[$key];
        }if ($data['invoice_attempt_id'] !== null) {
            $data['invoice_attempt_id'] = (int) $data['invoice_attempt_id'];
        }if ($row->fixture_snapshot !== null) {
            try {
                $data['fixture_snapshot'] = json_decode(Crypt::decryptString($row->fixture_snapshot), true, 16, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                throw new LogicException('payment_snapshot_decode_failed');
            }
        }

        if ($row->mode === 'sandbox') {
            $stored = $data['fixture_snapshot'];
            if ($stored !== null && (! is_array($stored) || array_keys($stored) !== ['source', 'snapshot'] || $stored['source'] !== 'provider' || ! is_array($stored['snapshot']))) {
                throw new LogicException('payment_provider_snapshot_source_invalid');
            }
            $data['provider_snapshot'] = $stored['snapshot'] ?? null;
            $data['fixture_snapshot'] = null;
        }

        return $data;
    }

    private function modeAvailable(string $mode): bool
    {
        if ($mode === 'simulation') {
            return app(IntegrationConnections::class)->simulationsAvailable();
        }

        return $mode === 'sandbox' && app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled();
    }

    private function canonical(array $data): array
    {
        ksort($data);

        return $data;
    }

    public static function identifier(mixed $value, int $max = 160): void
    {
        if (! is_string($value) || ! preg_match('/\A[A-Za-z0-9._:-]{1,'.$max.'}\z/D', $value)) {
            throw new InvalidArgumentException('invalid_payment_identifier');
        }
    }
}
