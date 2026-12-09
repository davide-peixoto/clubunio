<?php

/** Operator-only, synthetic FC Horizon ledger probe. No invoice/member/accounting writes.
 * stdin: {tenant_id:19490,actor_id:<platform-admin>,provider:stripe|sumup|saferpay,
 *         case:success|decline|cancel|3ds,request_id:<uuid>}
 * stdout includes a private checkout URL: redirect it to a root-protected receipt.
 */
final class ClubUnioPaymentSandboxFixture
{
    public static function create(array $input): array
    {
        if (PHP_SAPI !== 'cli' || array_diff(array_keys($input), ['tenant_id', 'actor_id', 'provider', 'case', 'request_id'])
            || ($input['tenant_id'] ?? null) !== 19490 || !is_int($input['actor_id'] ?? null)
            || !in_array($input['provider'] ?? null, ['stripe', 'sumup', 'saferpay'], true)
            || !in_array($input['case'] ?? null, ['success', 'decline', 'cancel', '3ds'], true)
            || !is_string($input['request_id'] ?? null) || !Illuminate\Support\Str::isUuid($input['request_id'])) {
            throw new LogicException('invalid_sandbox_probe');
        }
        self::gate();
        $actor = App\ClubUnio\Models\Account::findOrFail($input['actor_id']);
        app(App\ClubUnio\Services\PlatformAdministrationService::class)->authorize($actor);
        $tenant = App\ClubUnio\Models\Tenant::findOrFail(19490);
        if ($tenant->slug !== 'fc-horizon-demo'
            || !preg_match('/\AFC\s+Horizon(?:\s*[·–-]\s*DEMO)?\z/iuD', trim($tenant->name))) throw new LogicException('sandbox_probe_tenant_mismatch');
        $connection = App\ClubUnio\Integrations\IntegrationConnection::where('tenant_id', 19490)->where('provider', $input['provider'])
            ->where('mode', 'sandbox')->where('status', 'ready')->firstOrFail();
        $scope = ['tenant_id' => 19490, 'connection_id' => (int) $connection->id, 'mode' => 'sandbox'];
        $store = app(App\ClubUnio\Integrations\Payments\PaymentIdentityStore::class);
        $account = $store->activeAccount($scope);
        if (!$account) throw new LogicException('sandbox_probe_account_missing');
        $credentials = $connection->credentials;
        $expectedAccount = match ($input['provider']) {
            'stripe' => $credentials['account_id'] ?? null,
            'sumup' => $credentials['merchant_code'] ?? null,
            'saferpay' => ($credentials['customer_id'] ?? '').':'.($credentials['terminal_id'] ?? ''),
        };
        if ($account['external_account_id'] !== $expectedAccount) throw new LogicException('sandbox_probe_account_mismatch');
        $amount = $input['case'] === 'decline' ? 1100 : 1000;
        $binding = ['marker' => 'clubunio-platform-sandbox-probe-v1', 'purpose' => 'platform_sandbox_probe', 'case' => $input['case'],
            'tenant_id' => 19490, 'provider' => $input['provider'], 'connection_id' => (int) $connection->id,
            'connection_revision' => (int) $connection->revision, 'account_id' => $account['id'], 'external_account_id' => $account['external_account_id']];
        $fingerprint = hash('sha256', json_encode($connection->getAttributes(), JSON_THROW_ON_ERROR));
        $activeKey = hash('sha256', 'clubunio-platform-sandbox-probe-v1:19490:'.$input['provider'].':'.$input['case']);
        $lease = bin2hex(random_bytes(32));
        $context = $store->scoped($scope, function ($fresh) use ($store, $scope, $account, $actor, $input, $amount, $binding, $activeKey, $lease, $fingerprint) {
            self::gate();
            if (!hash_equals($fingerprint, hash('sha256', json_encode($fresh->getAttributes(), JSON_THROW_ON_ERROR)))) throw new LogicException('sandbox_probe_connection_changed');
            app(App\ClubUnio\Services\PlatformAdministrationService::class)->authorize($actor, true);
            App\ClubUnio\Models\Tenant::whereKey(19490)->lockForUpdate()->firstOrFail();
            $table = Illuminate\Support\Facades\DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts');
            $existing = (clone $table)->where('tenant_id', 19490)->where(function ($q) use ($input, $activeKey) {
                $q->where('client_request_id', $input['request_id'])->orWhere('active_key', $activeKey);
            })->lockForUpdate()->first();
            if ($existing) {
                if ($existing->purpose !== 'platform_sandbox_probe' || $existing->invoice_id !== null
                    || (int) $existing->amount_minor !== $amount || (int) $existing->account_id !== $account['id']
                    || json_decode(Illuminate\Support\Facades\Crypt::decryptString($existing->binding_encrypted), true, 16, JSON_THROW_ON_ERROR) !== $binding) {
                    throw new LogicException('sandbox_probe_binding_changed');
                }
                return ['row' => $existing, 'claimed' => false];
            }
            $reference = 'cu-probe-'.bin2hex(random_bytes(16));
            $tx = $store->reserveTransaction($scope, $account['id'], ['reference' => $reference, 'amount_minor' => $amount, 'currency' => 'CHF']);
            $nonce = bin2hex(random_bytes(32));
            $id = $table->insertGetId(['tenant_id' => 19490, 'connection_id' => $scope['connection_id'], 'account_id' => $account['id'],
                'payment_transaction_id' => $tx['id'], 'invoice_id' => null, 'invoice_revision' => null, 'purpose' => 'platform_sandbox_probe',
                'client_request_id' => $input['request_id'], 'reference' => $reference, 'amount_minor' => $amount, 'currency' => 'CHF',
                'binding_encrypted' => Illuminate\Support\Facades\Crypt::encryptString(json_encode($binding, JSON_THROW_ON_ERROR)),
                'active_key' => $activeKey, 'state' => 'creating', 'callback_token_encrypted' => Illuminate\Support\Facades\Crypt::encryptString($nonce),
                'callback_token_hash' => hash('sha256', $nonce), 'callback_expires_at' => now()->addDays(7),
                'creation_request_id' => bin2hex(random_bytes(16)), 'creation_lease_token' => $lease, 'creation_lease_expires_at' => now()->addMinutes(4),
                'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            return ['row' => (clone $table)->where('id', $id)->first(), 'claimed' => true];
        });
        $row = $context['row'];
        if ($context['claimed']) {
            try {
                self::gate();
                app(App\ClubUnio\Services\PlatformAdministrationService::class)->authorize($actor);
                $created = app(App\ClubUnio\Integrations\Payments\Sandbox\SandboxProviderTransport::class)->create($connection,
                    app(App\ClubUnio\Integrations\Payments\Sandbox\SandboxCheckoutService::class)->transportAttempt($row));
                $store->scoped($scope, function ($fresh) use ($store, $scope, $row, $created, $fingerprint, $lease, $actor) {
                    self::gate();
                    app(App\ClubUnio\Services\PlatformAdministrationService::class)->authorize($actor, true);
                    if (!hash_equals($fingerprint, hash('sha256', json_encode($fresh->getAttributes(), JSON_THROW_ON_ERROR)))) throw new LogicException('sandbox_probe_connection_changed');
                    $table = Illuminate\Support\Facades\DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts');
                    $locked = (clone $table)->where('id', $row->id)->lockForUpdate()->first();
                    if (!hash_equals($lease, (string) $locked->creation_lease_token) || !Carbon\CarbonImmutable::parse($locked->creation_lease_expires_at)->isFuture()) throw new LogicException('sandbox_probe_lease_expired');
                    $store->bindExternalIds($scope, (int) $row->payment_transaction_id, $created['external_checkout_id'], $created['external_payment_id']);
                    $table->where('id', $row->id)->update(['state' => 'pending', 'checkout_url_encrypted' => Illuminate\Support\Facades\Crypt::encryptString($created['checkout_url']),
                        'creation_lease_token' => null, 'creation_lease_expires_at' => null, 'updated_at' => now()]);
                });
            } catch (Throwable $error) {
                try {
                    self::gate();
                    $store->scoped($scope, function () use ($row, $lease, $actor) {
                        app(App\ClubUnio\Services\PlatformAdministrationService::class)->authorize($actor, true);
                        Illuminate\Support\Facades\DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->where('id', $row->id)->where('creation_lease_token', $lease)
                            ->update(['state' => 'review', 'last_error_code' => 'sandbox_probe_create_uncertain', 'creation_lease_token' => null, 'creation_lease_expires_at' => null, 'updated_at' => now()]);
                    });
                } catch (Throwable) { /* Keep the intent for operator recovery after revocation. */ }
            }
        }
        $row = Illuminate\Support\Facades\DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->where('id', $row->id)->first();
        $result = app(App\ClubUnio\Integrations\Payments\Sandbox\SandboxCheckoutService::class)->dto($row, true);
        return ['probe' => true, 'tenant_id' => 19490, 'payment_transaction_id' => (int) $row->payment_transaction_id] + $result;
    }

    private static function gate(): void
    {
        $expected = ['dev' => 'https://dev.clubunio.ch', 'stage' => 'https://stage.clubunio.com'][config('clubunio-payment-sandbox.deployment')] ?? null;
        if ($expected === null || rtrim((string) config('app.url'), '/') !== $expected
            || !app(App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled()) throw new LogicException('sandbox_probe_unavailable');
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require __DIR__.'/../vendor/autoload.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    try {
        $input = json_decode(stream_get_contents(STDIN, 8192), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($input)) throw new LogicException('invalid_sandbox_probe');
        echo json_encode(ClubUnioPaymentSandboxFixture::create($input), JSON_THROW_ON_ERROR).PHP_EOL;
    } catch (Throwable $error) {
        $safeCode = $error instanceof LogicException && preg_match('/\A(?:invalid_sandbox_probe|sandbox_probe_[a-z_]+)\z/D', $error->getMessage())
            ? $error->getMessage() : ($error instanceof Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? 'http_'.$error->getStatusCode() : 'sandbox_probe_rejected');
        fwrite(STDERR, json_encode(['error_class' => get_class($error), 'error_code' => $safeCode], JSON_THROW_ON_ERROR).PHP_EOL);
        exit(1);
    }
}
