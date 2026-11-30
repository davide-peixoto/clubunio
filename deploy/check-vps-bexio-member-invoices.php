<?php

declare(strict_types=1);

// Usage: php deploy/check-vps-bexio-member-invoices.php stage|prod [release-root]
// Synthetic rows only, always rolled back; existing tenant/account rights stay intact.
// No HTTP, Mail, Queue, Event or Notification effects: all are blocked/faked.
// No migrations, flags, workers or import run(): paged imports forbid an outer transaction.
use App\ClubUnio\Mobile\MobileSeasonScope;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioInvoiceImportClient;
use App\ClubUnio\Services\BexioInvoiceImportService;
use App\ClubUnio\Services\BexioInvoiceImportWorkService;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use App\ClubUnio\Services\InvoiceAccessService;
use App\ClubUnio\Services\MemberService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

ini_set('display_errors', '0');
$step = 'release-root';
$db = null;
$exit = 0;
$checks = 0;
$started = false;
$tenantId = null;
$httpAttempts = 0;
$require = static function (bool $condition): void {
    if (! $condition) {
        throw new RuntimeException('Check failed');
    }
};
$check = static function (string $name, callable $test) use (&$step, &$checks): void {
    $step = $name;
    $test();
    $checks++;
    echo 'PASS '.$name."\n";
};

try {
    $step = 'vps-target-arguments';
    $require($argc >= 2 && $argc <= 3);
    $environment = $argv[1];
    $require(in_array($environment, ['stage', 'prod'], true));
    $expectedRoot = '/home/runcloud/webapps/'.($environment === 'stage' ? 'ClubUnioStage' : 'ClubUnioProd');
    $expectedDatabase = 'clubunio_'.$environment;
    $expectedUser = $expectedDatabase.'_app';
    $expectedOrigin = $environment === 'stage' ? 'https://stage.clubunio.com' : 'https://app.clubunio.com';
    $step = 'release-root';
    $root = realpath($argv[2] ?? $expectedRoot);
    $require($root === $expectedRoot);
    $require(is_file($root.'/vendor/autoload.php') && is_file($root.'/bootstrap/app.php'));
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    Http::preventStrayRequests();
    // Fail on every attempted HTTP request, including methods not used by this test.
    Http::fake(static function () use (&$httpAttempts) {
        $httpAttempts++;
        throw new RuntimeException('HTTP forbidden');
    });
    Mail::fake();
    Queue::fake();
    Notification::fake();
    Event::fake();

    $check('vps-target-and-capture-guards', static function () use (&$db, $require, $expectedOrigin, $expectedDatabase, $expectedUser): void {
        $require(config('app.url') === $expectedOrigin);
        $db = DB::connection('clubunio');
        $require($db->getDriverName() === 'pgsql' && $db->getDatabaseName() === $expectedDatabase);
        $require($db->getConfig('username') === $expectedUser);
        $identity = $db->selectOne('SELECT current_database() AS name, current_user AS role, session_user AS session_role, current_schema() AS schema');
        $require($identity->name === $expectedDatabase && $identity->role === $expectedUser);
        $require($identity->session_role === $expectedUser && $identity->schema === 'clubunio');
        $require((new Member)->getTable() === 'clubunio.members');
        $require((new Account)->getConnectionName() === 'clubunio');
        $require($db->transactionLevel() === 0);
        // Do not enable capture or change any runtime flag for acceptance.
        $require((bool) config('clubunio-bexio-contacts.enabled'));
    });

    $db->beginTransaction();
    $started = true;
    $db->statement("SET LOCAL lock_timeout = '3s'");
    $db->statement("SET LOCAL statement_timeout = '15s'");

    $check('native-schema-columns-and-validated-constraints', static function () use ($db, $require): void {
        $columns = [
            'bexio_contact_operations' => ['tenant_id', 'member_id', 'work_item_id', 'connection_hash', 'projection_hash', 'state', 'remote_id', 'original_contact_id', 'payload_encrypted'],
            'bexio_invoice_import_cursors' => ['tenant_id', 'connection_hash', 'offset', 'version'],
            'bexio_invoice_import_runs' => ['tenant_id', 'actor_id', 'connection_hash', 'state', 'cursor', 'summary', 'error_code'],
            'bexio_invoice_imports' => ['tenant_id', 'connection_hash', 'remote_id', 'invoice_id', 'member_id', 'run_id', 'provider_owned', 'state', 'attention_code', 'contact_id', 'contact_number', 'document_nr', 'remote_status', 'currency', 'source_hash', 'total_cents', 'paid_cents', 'credit_cents', 'remaining_cents', 'overpaid_cents', 'issued_on', 'due_on', 'positions', 'observed_at'],
        ];
        foreach ($columns as $table => $expected) {
            $actual = $db->getSchemaBuilder()->getColumnListing('clubunio.'.$table);
            $require(array_diff([...$expected, 'id', 'created_at', 'updated_at'], $actual) === []);
            $constraints = $db->select('SELECT c.contype, c.convalidated FROM pg_constraint c JOIN pg_class t ON t.oid=c.conrelid JOIN pg_namespace n ON n.oid=t.relnamespace WHERE n.nspname=? AND t.relname=?', ['clubunio', $table]);
            $types = array_column($constraints, 'contype');
            foreach (['p', 'u', 'f'] as $type) {
                $require(in_array($type, $types, true));
            }
            foreach ($constraints as $constraint) {
                $require((bool) $constraint->convalidated);
            }
            if (in_array($table, ['bexio_contact_operations', 'bexio_invoice_imports'], true)) {
                $require(in_array('c', $types, true));
            }
        }
    });

    $step = 'synthetic-fixtures';
    $suffix = bin2hex(random_bytes(12));
    $tenant = Tenant::create(['slug' => 'bexio-accept-'.$suffix, 'name' => 'Synthetic acceptance', 'accounting_provider' => 'bexio']);
    $tenantId = (int) $tenant->id;
    $actor = new Account;
    $actor->forceFill(['username' => 'accept-'.$suffix.'@example.invalid', 'display_name' => 'Synthetic acceptance',
        'password' => password_hash($suffix, PASSWORD_BCRYPT), 'active' => true, 'api_only' => false])->saveOrFail();
    // Only this new account receives a membership in this new, uncommitted tenant.
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenantId, 'account_id' => $actor->id, 'role' => 'admin']);
    $lookup = static fn (string $table, array $extra = []): int => (int) $db->table('clubunio.'.$table)->insertGetId(
        $extra + ['tenant_id' => $tenantId, 'code' => 'synthetic', 'name' => 'Synthetic', 'active' => true]);
    $statusId = $lookup('member_statuses', ['restores_membership' => true]);
    $typeId = $lookup('member_types');
    $recipientId = $lookup('billing_recipients', ['email_field' => 'mother_email']);
    $db->table('clubunio.tenant_settings')->insert(['tenant_id' => $tenantId, 'area' => 'bexio', 'key' => 'BEXIO_ACTIVE',
        'label' => 'Synthetic', 'value_type' => 'boolean', 'enabled' => true, 'encrypted_value' => Crypt::encryptString('true')]);

    $binding = new class extends BexioSandboxFixtureService
    {
        public int $tenantId;

        public string $hash;

        public bool $fail = false;

        public function optionalConnectionHash(Tenant $tenant): ?string
        {
            if ((int) $tenant->id !== $this->tenantId || $this->fail) {
                throw new LogicException('Synthetic capture failure');
            }

            return $this->hash;
        }

        public function connectionHash(Tenant $tenant): string
        {
            return $this->optionalConnectionHash($tenant);
        }
    };
    $binding->tenantId = $tenantId;
    $binding->hash = hash('sha256', $suffix);
    $app->instance(BexioSandboxFixtureService::class, $binding);
    $service = app(MemberService::class);
    $input = ['first_name' => 'Synthetic', 'last_name' => 'Member', 'company' => null, 'status_id' => $statusId,
        'type_id' => $typeId, 'billing_recipient_id' => $recipientId, 'mother_email' => 'guardian@example.invalid'];
    $work = static fn () => $db->table('clubunio.sync_work_items')->where('tenant_id', $tenantId);
    $audits = static fn () => $db->table('clubunio.object_changes')->where('tenant_id', $tenantId);
    $member = null;
    $check('member-create-encrypted-capture', static function () use ($service, $actor, $tenant, $input, &$member, $work, $require, $binding): void {
        $member = $service->create($actor, $tenant, $input);
        $row = $work()->sole();
        $payload = json_decode(Crypt::decryptString($row->encrypted_payload), true, flags: JSON_THROW_ON_ERROR);
        $require($row->operation === 'member_contact' && (int) $row->object_id === (int) $member->id);
        $require($row->connection_hash === $binding->hash && (int) $row->created_by === (int) $actor->id);
        $require(isset($payload['projection'], $payload['mutation']) && strlen($payload['projection']) === 64);
        $require(! str_contains($row->encrypted_payload, 'guardian@example.invalid'));
    });
    $check('member-mutation-noop-unrelated-field', static function () use ($service, $actor, $tenant, $member, $work, $require): void {
        $update = static function (array $changes) use ($service, $actor, $tenant, $member): void {
            $service->update($actor, $tenant, $member->id, $changes + ['_version' => MemberService::version($member->fresh())]);
        };
        $update(['city' => 'Synthetic city']);
        $require($work()->count() === 2);
        $update(['city' => 'Synthetic city']);
        $require($work()->count() === 2);
        $update(['honorary' => true]);
        $require($work()->count() === 2 && $member->fresh()->city === 'Synthetic city');
    });
    $check('capture-failure-rolls-back-create-and-update', static function () use ($service, $actor, $tenant, $input, $member, $binding, $work, $audits, $require): void {
        $before = [Member::where('tenant_id', $tenant->id)->count(), $work()->count(), $audits()->count()];
        $binding->fail = true;
        try {
            foreach ([null, $member->id] as $id) {
                $caught = false;
                try {
                    if ($id === null) {
                        $service->create($actor, $tenant, $input);
                    } else {
                        $service->update($actor, $tenant, $id, ['city' => 'Must roll back', '_version' => MemberService::version($member->fresh())]);
                    }
                } catch (LogicException $error) {
                    $caught = $error->getMessage() === 'Synthetic capture failure';
                }
                $require($caught);
            }
        } finally {
            $binding->fail = false;
        }
        $require($before === [Member::where('tenant_id', $tenant->id)->count(), $work()->count(), $audits()->count()]);
        $require($member->fresh()->city === 'Synthetic city');
    });

    // Each rejected statement needs its own savepoint: PostgreSQL aborts the subtransaction.
    $reject = static function (string $sqlState, callable $write) use ($db, $require): void {
        $level = $db->transactionLevel();
        $db->beginTransaction();
        $caught = false;
        try {
            $write();
        } catch (QueryException $error) {
            $caught = ($error->errorInfo[0] ?? null) === $sqlState;
        } finally {
            $db->rollBack($level);
        }
        $require($caught);
    };
    $step = 'synthetic-invoice-fixtures';
    $invoice = new Invoice;
    $invoice->forceFill(['tenant_id' => $tenantId, 'member_id' => $member->id, 'active' => true,
        'bexio_invoice_id' => '991', 'tax_mode' => 'exempt', 'cash_rounding' => false, 'rounding_cents' => 0])->saveOrFail();
    $runId = $db->table('clubunio.bexio_invoice_import_runs')->insertGetId(['tenant_id' => $tenantId, 'actor_id' => $actor->id,
        'connection_hash' => $binding->hash, 'state' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
    $mirror = ['tenant_id' => $tenantId, 'connection_hash' => $binding->hash, 'remote_id' => '991', 'invoice_id' => $invoice->id,
        'member_id' => $member->id, 'run_id' => $runId, 'provider_owned' => true, 'state' => 'mirrored',
        'document_nr' => '<img src=x onerror=alert(1)>SYNTHETIC', 'currency' => 'CHF', 'total_cents' => 10000, 'remaining_cents' => 7500,
        'positions' => json_encode([['text' => '<script>alert(1)</script>SOURCE', 'amount' => '1.234567']], JSON_THROW_ON_ERROR),
        'created_at' => now(), 'updated_at' => now()];
    $mirrorId = $db->table('clubunio.bexio_invoice_imports')->insertGetId($mirror);
    $check('postgres-unique-check-and-composite-foreign-keys', static function () use ($db, $reject, $mirror, $tenantId, $member, $work, $binding, $actor): void {
        $reject('23505', static fn () => $db->table('clubunio.bexio_invoice_imports')->insert($mirror));
        $reject('23514', static fn () => $db->table('clubunio.bexio_invoice_imports')->insert(array_replace($mirror, ['remote_id' => '992', 'invoice_id' => null])));
        $other = Tenant::create(['slug' => 'bexio-other-'.bin2hex(random_bytes(8)), 'name' => 'Synthetic other']);
        $otherMember = new Member;
        $otherMember->forceFill(['tenant_id' => $other->id, 'first_name' => 'Synthetic', 'last_name' => 'Other'])->saveOrFail();
        $otherInvoice = new Invoice;
        $otherInvoice->forceFill(['tenant_id' => $other->id, 'member_id' => $otherMember->id])->saveOrFail();
        $otherRun = $db->table('clubunio.bexio_invoice_import_runs')->insertGetId(['tenant_id' => $other->id,
            'actor_id' => $actor->id,
            'connection_hash' => $binding->hash, 'state' => 'completed']);
        foreach (['member_id' => $otherMember->id, 'invoice_id' => $otherInvoice->id, 'run_id' => $otherRun] as $foreign => $id) {
            // Only one reference is foreign, so another FK cannot mask a missing constraint.
            $row = array_replace($mirror, ['remote_id' => '993', $foreign => $id]);
            $reject('23503', static fn () => $db->table('clubunio.bexio_invoice_imports')->insert($row));
        }
        $operation = ['tenant_id' => $tenantId, 'member_id' => $member->id, 'work_item_id' => $work()->first()->id,
            'connection_hash' => $binding->hash, 'projection_hash' => hash('sha256', 'synthetic'), 'payload_encrypted' => Crypt::encryptString('{}')];
        $db->table('clubunio.bexio_contact_operations')->insert($operation);
        $reject('23505', static fn () => $db->table('clubunio.bexio_contact_operations')->insert($operation));
        $reject('23514', static fn () => $db->table('clubunio.bexio_contact_operations')->where('tenant_id', $tenantId)->update(['state' => 'invalid']));
        $reject('23514', static fn () => $db->table('clubunio.bexio_contact_operations')->where('tenant_id', $tenantId)->update(['remote_id' => 0]));
        $reject('23503', static fn () => $db->table('clubunio.bexio_contact_operations')->where('tenant_id', $tenantId)->update(['member_id' => $otherMember->id]));
        $foreignWork = $db->table('clubunio.sync_work_items')->insertGetId(['tenant_id' => $other->id,
            'operation' => 'member_contact', 'object_id' => $otherMember->id, 'deduplication_key' => hash('sha256', 'foreign-synthetic'),
            'encrypted_payload' => Crypt::encryptString('{}'), 'created_by' => $actor->id]);
        $reject('23503', static fn () => $db->table('clubunio.bexio_contact_operations')->where('tenant_id', $tenantId)->update(['work_item_id' => $foreignWork]));
        $cursor = ['tenant_id' => $tenantId, 'connection_hash' => $binding->hash];
        $db->table('clubunio.bexio_invoice_import_cursors')->insert($cursor);
        $reject('23505', static fn () => $db->table('clubunio.bexio_invoice_import_cursors')->insert($cursor));
    });

    $client = new class extends BexioInvoiceImportClient
    {
        public int $tenantId;

        public string $hash;

        public int $calls = 0;

        public function pdf(Tenant $tenant, string $hash, string $id): string
        {
            $this->assertConnection($tenant, $hash);
            abort_unless((int) $tenant->id === $this->tenantId && hash_equals($this->hash, $hash) && $id === '991', 409);
            $this->calls++;

            return '%PDF-1.7 synthetic';
        }
    };
    $client->tenantId = $tenantId;
    $client->hash = $binding->hash;
    $import = new BexioInvoiceImportService($client);
    $app->instance(BexioInvoiceImportService::class, $import);
    $sourceService = app(BexioInvoiceImportWorkService::class);
    $check('mirror-metadata-source-pdf-and-readonly', static function () use ($import, $sourceService, $actor, $tenant, $invoice, $require): void {
        $require($import->listMetadata($tenant, [$invoice->id])->count() === 1);
        $require($sourceService->source($actor, $tenant, $invoice->id)?->remaining_cents === 7500);
        $require($import->pdf($actor, $tenant, $invoice->id) === '%PDF-1.7 synthetic');
        $denied = false;
        try {
            $import->assertWritable($tenant, $invoice->id);
        } catch (HttpExceptionInterface $error) {
            $denied = $error->getStatusCode() === 403;
        }
        $require($denied);
    });
    $check('connection-attention-and-owner-fail-closed', static function () use ($db, $import, $sourceService, $actor, $tenant, $invoice, $binding, $client, $mirrorId, $require): void {
        $original = $binding->hash;
        $binding->hash = hash('sha256', 'different-synthetic');
        $require($import->listMetadata($tenant, [$invoice->id])->isEmpty());
        $require($sourceService->source($actor, $tenant, $invoice->id) === null);
        try {
            $import->pdf($actor, $tenant, $invoice->id);
            $require(false);
        } catch (HttpExceptionInterface $error) {
            $require($error->getStatusCode() === 409);
        }
        $binding->hash = $original;
        $db->table('clubunio.bexio_invoice_imports')->where('id', $mirrorId)->update(['state' => 'attention']);
        $require($import->providerOwned($tenant, $invoice->id));
        try {
            $import->assertWritable($tenant, $invoice->id);
            $require(false);
        } catch (HttpExceptionInterface $error) {
            $require($error->getStatusCode() === 403);
        }
        $require($import->listMetadata($tenant, [$invoice->id])->isEmpty());
        $require($sourceService->source($actor, $tenant, $invoice->id) === null);
        try {
            $import->pdf($actor, $tenant, $invoice->id);
            $require(false);
        } catch (HttpExceptionInterface $error) {
            $require($error->getStatusCode() === 409);
        }
        $db->table('clubunio.bexio_invoice_imports')->where('id', $mirrorId)->update(['state' => 'mirrored']);
        $invoice->forceFill(['bexio_invoice_id' => '994'])->saveOrFail();
        $require($import->listMetadata($tenant, [$invoice->id])->isEmpty());
        $require($sourceService->source($actor, $tenant, $invoice->id) === null);
        $invoice->forceFill(['bexio_invoice_id' => '991'])->saveOrFail();
        $require($client->calls === 1);
    });
    $check('unaffiliated-actor-source-and-pdf-denied', static function () use ($sourceService, $import, $tenant, $invoice, $require, $suffix): void {
        $outsider = new Account;
        $outsider->forceFill(['username' => 'outsider-'.$suffix.'@example.invalid', 'display_name' => 'Synthetic outsider',
            'password' => password_hash($suffix, PASSWORD_BCRYPT), 'active' => true, 'api_only' => false])->saveOrFail();
        foreach ([
            static fn () => $sourceService->source($outsider, $tenant, $invoice->id),
            static fn () => $import->pdf($outsider, $tenant, $invoice->id),
        ] as $read) {
            $denied = false;
            try {
                $read();
            } catch (ModelNotFoundException) {
                $denied = true;
            } catch (HttpExceptionInterface $error) {
                $denied = in_array($error->getStatusCode(), [403, 404], true);
            }
            $require($denied);
        }
    });
    $check('mobile-current-open-and-paid-history-scopes', static function () use ($db, $tenant, $actor, $member, $require): void {
        $current = $db->table('clubunio.seasons')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Synthetic current']);
        $old = $db->table('clubunio.seasons')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Synthetic old']);
        $ids = [];
        foreach ([[$current, 0], [$old, 0], [$old, 7500]] as [$seasonId, $remaining]) {
            $row = new Invoice;
            $row->forceFill(['tenant_id' => $tenant->id, 'member_id' => $member->id, 'season_id' => $seasonId, 'active' => true])->saveOrFail();
            $ids[] = (int) $row->id;
            $db->table('clubunio.bexio_balances')->insert(['tenant_id' => $tenant->id, 'object_type' => 'invoice',
                'object_id' => $row->id, 'remote_id' => (string) $row->id, 'remote_status' => '8',
                'total_cents' => 10000, 'paid_cents' => 10000 - $remaining, 'credit_cents' => 0,
                'remaining_cents' => $remaining, 'overpaid_cents' => 0, 'observed_at' => now()]);
        }
        $request = request();
        $request->attributes->set('mobile.season_scope', true);
        $request->attributes->set('mobile.current_season.'.$tenant->id.'.'.now('Europe/Zurich')->toDateString(), (object) ['id' => $current]);
        $scope = app(MobileSeasonScope::class);
        $query = static fn () => app(InvoiceAccessService::class)->visible($actor, $tenant)->whereIn('id', $ids);
        $visible = $scope->invoices($query(), $tenant)->orderBy('id')->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $require($visible === [$ids[0], $ids[2]]);
        $require($scope->invoices($query(), $tenant, true)->count() === 3);
        $request->attributes->remove('mobile.season_scope');
    });
    $check('source-render-de-en-escaping', static function () use ($sourceService, $actor, $tenant, $invoice, $require, $app): void {
        $source = $sourceService->source($actor, $tenant, $invoice->id);
        foreach (array_keys(config('clubunio-languages.enabled')) as $locale) {
            $app->setLocale($locale);
            $html = view('clubunio.invoices.import-source', compact('source'))->render();
            $require(! str_contains($html, '<img') && ! str_contains($html, '<script'));
            $require(str_contains($html, 'SYNTHETIC') && str_contains($html, '1.234567'));
            $require(! str_contains($html, 'bexio_invoice_import.'));
        }
    });
    $check('no-external-effects-and-transaction-intact', static function () use ($db, $require, &$httpAttempts): void {
        $require($httpAttempts === 0 && Http::recorded()->isEmpty());
        // Collection APIs work with composer --no-dev, without PHPUnit assertions.
        $require(Mail::sent(Mailable::class)->isEmpty());
        $require(Mail::queued(Mailable::class)->isEmpty());
        $require(Queue::pushedJobs() === []);
        $require(Notification::sentNotifications() === []);
        $require($db->transactionLevel() === 1);
    });
} catch (Throwable $error) {
    // Never print exception messages, SQL, bindings, paths or provider responses.
    fwrite(STDERR, 'FAIL '.$step.' ['.get_class($error)."]\n");
    $exit = 1;
} finally {
    if ($started) {
        try {
            $db->rollBack(0);
            $require($db->transactionLevel() === 0);
            if ($tenantId !== null) {
                $require(! $db->table('clubunio.tenants')->where('id', $tenantId)->exists());
            }
            echo "PASS rollback-confirmed\n";
        } catch (Throwable) {
            fwrite(STDERR, "FAIL rollback-confirmation\n");
            $exit = 1;
        }
    }
}
echo ($exit === 0 ? 'PASS' : 'FAIL').' summary checks='.$checks."; paged-import/provider acceptance not executed\n";
exit($exit);
