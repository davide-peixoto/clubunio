<?php

namespace App\ClubUnio\Integrations\Payments;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/** Durable minimal hints for isolated simulation and verified sandbox connections. */
final class PaymentEventInbox
{
    public const MAX_ATTEMPTS = 5;

    public const LEASE_SECONDS = 60;

    public function __construct(private PaymentIdentityStore $identities) {}

    public function enqueue(array $scope, int $accountId, array $envelope): array
    {
        $keys = ['provider', 'event_key', 'event_type', 'object_kind', 'object_id', 'semantic_hash'];
        $actual = array_keys($envelope);
        sort($keys);
        sort($actual);
        if ($actual !== $keys || ! in_array($envelope['provider'] ?? null, ($scope['mode'] ?? null) === 'sandbox' ? ['stripe', 'sumup', 'saferpay'] : ['stripe', 'payrexx'], true) || ! in_array($envelope['object_kind'] ?? null, ($scope['mode'] ?? null) === 'sandbox' ? ['checkout', 'payment', 'transaction'] : ['checkout', 'payment'], true) || ! is_string($envelope['semantic_hash'] ?? null) || ! preg_match('/\A[a-f0-9]{64}\z/D', $envelope['semantic_hash'])) {
            throw new InvalidArgumentException('invalid_payment_event_envelope');
        }
        foreach (['event_key' => 160, 'event_type' => 100, 'object_id' => 160] as $field => $max) {
            PaymentIdentityStore::identifier($envelope[$field] ?? null, $max);
        }
        ksort($envelope);
        $canonical = json_encode($envelope, JSON_THROW_ON_ERROR);
        $hash = hash('sha256', $canonical);

        return $this->identities->withAccount($scope, $accountId, function ($account) use ($scope, $accountId, $envelope, $canonical, $hash) {
            if ($account->provider !== $envelope['provider']) {
                throw new LogicException('payment_event_provider_mismatch');
            }
            $db = DB::connection('clubunio');
            $table = $db->table('clubora.integration_payment_events');
            $key = ['account_id' => $accountId, 'event_key' => $envelope['event_key']];
            $inserted = $table->insertOrIgnore($key + ['tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'provider' => $account->provider, 'mode' => $scope['mode'], 'event_type' => $envelope['event_type'], 'object_kind' => $envelope['object_kind'], 'object_id' => $envelope['object_id'], 'envelope' => Crypt::encryptString($canonical), 'envelope_hash' => $hash, 'status' => 'pending', 'attempts' => 0, 'delivery_count' => 1, 'recheck_requested' => false, 'available_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $row = $db->table('clubora.integration_payment_events')->where($key)->lockForUpdate()->first();
            if (! $row || ! hash_equals($row->envelope_hash, $hash)) {
                throw new LogicException('payment_event_receipt_conflict');
            }
            if (! $inserted) {
                $updates = ['delivery_count' => (int) $row->delivery_count + 1, 'updated_at' => now()];
                if ($this->coalesces($row)) {
                    if ($row->status === 'processed' || ($row->mode === 'sandbox' && $row->status === 'review')) {
                        $updates += ['status' => 'pending', 'attempts' => 0, 'available_at' => now(), 'processed_at' => null, 'last_error_code' => null];
                    } elseif ($row->status === 'processing') {
                        $updates['recheck_requested'] = true;
                    }
                }
                $db->table('clubora.integration_payment_events')->where('id', $row->id)->update($updates);
                $row = $this->event($scope, (int) $row->id);
            }

            return $this->decode($row) + ['duplicate' => ! $inserted];
        });
    }

    public function claim(array $scope, int $accountId, ?int $eventId = null, int $leaseSeconds = self::LEASE_SECONDS): ?array
    {
        if (($eventId !== null && $eventId < 1) || $leaseSeconds < self::LEASE_SECONDS || $leaseSeconds > 300) {
            throw new InvalidArgumentException('invalid_payment_event_id');
        }

        return $this->identities->withAccount($scope, $accountId, function () use ($scope, $accountId, $eventId, $leaseSeconds) {
            $db = DB::connection('clubunio');
            $query = $db->table('clubora.integration_payment_events')->where(['tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'account_id' => $accountId, 'mode' => $scope['mode']]);
            if ($eventId !== null) {
                $query->where('id', $eventId);
            }
            $rows = $query->where(function ($q) {
                $q->where(function ($q) {
                    $q->whereIn('status', ['pending', 'retry'])->where('available_at', '<=', now());
                })->orWhere(function ($q) {
                    $q->where('status', 'processing')->where('lease_expires_at', '<=', now());
                });
            })->orderBy('id')->limit(100)->lockForUpdate()->get();
            foreach ($rows as $row) {
                $freshHint = $row->mode === 'sandbox' && $this->coalesces($row)
                    && (int) $row->attempts >= self::MAX_ATTEMPTS && (bool) $row->recheck_requested;
                if ((int) $row->attempts >= self::MAX_ATTEMPTS && ! $freshHint) {
                    $db->table('clubora.integration_payment_events')->where('id', $row->id)->update(['status' => 'review', 'lease_token' => null, 'lease_expires_at' => null, 'last_error_code' => 'attempt_limit', 'updated_at' => now()]);

                    continue;
                }
                $updates = ['status' => 'processing', 'attempts' => $freshHint ? 1 : (int) $row->attempts + 1,
                    'lease_token' => Str::random(64), 'lease_expires_at' => now()->addSeconds($leaseSeconds), 'updated_at' => now()];
                if ($row->mode === 'sandbox' && $this->coalesces($row) && (bool) $row->recheck_requested) {
                    $updates['recheck_requested'] = false;
                }
                if ($freshHint) $updates['last_error_code'] = null;
                $db->table('clubora.integration_payment_events')->where('id', $row->id)->update($updates);

                return $this->decode($this->event($scope, (int) $row->id));
            }

            return null;
        });
    }

    public function withLease(array $scope, int $eventId, #[\SensitiveParameter] string $token, callable $action): mixed
    {
        return $this->identities->scoped($scope, function () use ($scope, $eventId, $token, $action) {
            $row = $this->event($scope, $eventId);

            return $this->identities->withAccount($scope, (int) $row->account_id, function () use ($scope, $eventId, $token, $action) {
                $this->lease($this->event($scope, $eventId), $token);

                return $action();
            });
        });
    }

    public function finish(array $scope, int $id, #[\SensitiveParameter] string $token): array
    {
        return $this->change($scope, $id, $token, function ($row) {
            $recheck = $this->coalesces($row) && (bool) $row->recheck_requested;

            return ['status' => $recheck ? 'pending' : 'processed', 'attempts' => $recheck ? 0 : (int) $row->attempts, 'recheck_requested' => false, 'available_at' => now(), 'processed_at' => $recheck ? null : now(), 'last_error_code' => null];
        });
    }

    public function retry(array $scope, int $id, #[\SensitiveParameter] string $token, string $errorCode, int $delaySeconds = 60): array
    {
        $this->errorCode($errorCode);
        if ($delaySeconds < 1 || $delaySeconds > 3600) {
            throw new InvalidArgumentException('invalid_payment_retry_delay');
        }

        return $this->change($scope, $id, $token, function ($row) use ($errorCode, $delaySeconds) {
            // A verified fresh callback received during the last provider read
            // must survive exhaustion of the previous hint's retry budget.
            if ($row->mode === 'sandbox' && $this->coalesces($row)
                && (int) $row->attempts >= self::MAX_ATTEMPTS && (bool) $row->recheck_requested) {
                return ['status' => 'pending', 'attempts' => 0, 'recheck_requested' => false,
                    'available_at' => now(), 'processed_at' => null, 'last_error_code' => null];
            }

            $updates = ['status' => (int) $row->attempts >= self::MAX_ATTEMPTS ? 'review' : 'retry',
                'available_at' => now()->addSeconds($delaySeconds), 'last_error_code' => $errorCode];
            // The already scheduled read consumes an earlier hint; it must not
            // remain dirty and later grant an unrelated extra retry cycle.
            if ($row->mode === 'sandbox' && $this->coalesces($row)) $updates['recheck_requested'] = false;

            return $updates;
        });
    }

    public function review(array $scope, int $id, #[\SensitiveParameter] string $token, string $errorCode): array
    {
        $this->errorCode($errorCode);

        return $this->change($scope, $id, $token, fn () => ['status' => 'review', 'last_error_code' => $errorCode]);
    }

    /** Internal operator-triggered replay; callers must authorize and audit the operator action. */
    public function replay(array $scope, int $id): array
    {
        return $this->identities->scoped($scope, function () use ($scope, $id) {
            $row = $this->event($scope, $id);

            return $this->identities->withAccount($scope, (int) $row->account_id, function () use ($scope, $id, $row) {
                if ($row->status === 'processing') {
                    throw new LogicException('payment_event_processing');
                }
                DB::connection('clubunio')->table('clubora.integration_payment_events')->where('id', $id)->update(['status' => 'pending', 'attempts' => 0, 'available_at' => now(), 'lease_token' => null, 'lease_expires_at' => null, 'processed_at' => null, 'last_error_code' => 'manual_replay', 'recheck_requested' => false, 'updated_at' => now()]);

                return $this->decode($this->event($scope, $id));
            });
        });
    }

    private function change(array $scope, int $id, #[\SensitiveParameter] string $token, callable $updates): array
    {
        return $this->withLease($scope, $id, $token, function () use ($scope, $id, $updates) {
            $row = $this->event($scope, $id);
            DB::connection('clubunio')->table('clubora.integration_payment_events')->where('id', $id)->update($updates($row) + ['lease_token' => null, 'lease_expires_at' => null, 'updated_at' => now()]);

            return $this->decode($this->event($scope, $id));
        });
    }

    private function event(array $scope, int $id): object
    {
        $row = DB::connection('clubunio')->table('clubora.integration_payment_events')->where(['id' => $id, 'tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'mode' => $scope['mode']])->lockForUpdate()->first();
        if (! $row) {
            throw new LogicException('payment_event_unavailable');
        }

        return $row;
    }

    private function lease(object $row, #[\SensitiveParameter] string $token): void
    {
        if ($row->status !== 'processing' || ! is_string($row->lease_token) || ! hash_equals($row->lease_token, $token) || ! $row->lease_expires_at || CarbonImmutable::parse($row->lease_expires_at)->lte(now())) {
            throw new LogicException('payment_event_lease_lost');
        }
    }

    private function decode(object $row): array
    {
        $data = (array) $row;
        foreach (['id', 'account_id', 'tenant_id', 'connection_id', 'attempts', 'delivery_count'] as $key) {
            $data[$key] = (int) $data[$key];
        }$data['recheck_requested'] = (bool) $data['recheck_requested'];
        try {
            $data['envelope'] = json_decode(Crypt::decryptString($row->envelope), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new LogicException('payment_event_decode_failed');
        }

        return $data;
    }

    private function coalesces(object $row): bool
    {
        return $row->provider === 'payrexx'
            || ($row->mode === 'sandbox' && in_array($row->event_type, ['sandbox.browser_return', 'sandbox.notification'], true));
    }

    private function errorCode(string $code): void
    {
        if (! preg_match('/\A[a-z][a-z0-9_]{0,79}\z/D', $code)) {
            throw new InvalidArgumentException('invalid_payment_error_code');
        }
    }
}
