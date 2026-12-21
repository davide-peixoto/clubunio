<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Assistant\AssistantBexioCompanyClient;
use App\ClubUnio\Assistant\AssistantBexioEnvironment;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Expense;
use App\ClubUnio\Models\ExpenseStatus;
use App\ClubUnio\Models\Tenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ExpenseAccountingWork
{
    private static function table(): Builder
    {
        return DB::connection('clubunio')->table('clubora.expense_accounting_work');
    }

    private static function available(): bool
    {
        return DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.expense_accounting_work');
    }

    public static function claims(Tenant $tenant, int $id): bool
    {
        return self::available() && self::table()->where('tenant_id', $tenant->id)->where('expense_id', $id)->exists();
    }

    public static function hasPending(Tenant $tenant, string $provider): bool
    {
        return self::available() && self::table()->where('tenant_id', $tenant->id)->where('provider', $provider)
            ->whereNull('linked_at')->whereIn('state', ['queued', 'sending', 'checking', 'attention'])->exists();
    }

    public static function status(Tenant $tenant, int $id): ?string
    {
        return self::available()
            ? self::table()->where('tenant_id', $tenant->id)->where('expense_id', $id)->value('state')
            : null;
    }

    public function enqueuePreviouslyApproved(string $slug, int $id): bool
    {
        return DB::connection('clubunio')->transaction(function () use ($slug, $id) {
            $tenant = Tenant::where('slug', $slug)->lockForUpdate()->sole();
            $expense = Expense::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id);
            $approver = Account::where('username', $expense->payment_released_by)->sole();
            abort_unless(ErpNextExpenseTransferService::approved($expense, AccountingProvider::current($tenant) === AccountingProvider::BEXIO)
                && ! $expense->bexio_bill_id, 409);
            $this->enqueue($approver, $tenant, $expense);

            return self::claims($tenant, $id);
        });
    }

    public function enqueue(Account $actor, Tenant $tenant, Expense $expense): void
    {
        if (! config('clubunio-expense-accounting.enabled') || filled($expense->bexio_bill_id)) {
            return;
        }
        $provider = AccountingProvider::current($tenant);
        if (! in_array($provider, [AccountingProvider::BEXIO, AccountingProvider::ERPNEXT], true)
            || ! ErpNextExpenseTransferService::approved($expense, $provider === AccountingProvider::BEXIO)) {
            return;
        }
        self::table()->insertOrIgnore([
            'tenant_id' => $tenant->id, 'expense_id' => $expense->id, 'actor_id' => $actor->id,
            'provider' => $provider, 'source_revision' => $expense->revision, 'state' => 'queued',
        ]);
    }

    public function run(int $limit): int
    {
        if (! config('clubunio-expense-accounting.enabled')) {
            return 0;
        }
        $rows = self::table()->whereIn('state', ['queued', 'sending', 'checking', 'attention'])
            ->where(fn ($query) => $query->whereNull('attempted_at')->orWhere('attempted_at', '<=', now()->subMinutes(5)))
            ->orderByRaw('CASE WHEN attempted_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('attempted_at')->orderBy('expense_id')->limit(max(1, min(10, $limit)))->get();
        foreach ($rows as $row) {
            $this->process($row);
        }

        return $rows->count();
    }

    private function process(object $row): void
    {
        $query = self::table()->where('tenant_id', $row->tenant_id)->where('expense_id', $row->expense_id);
        $create = $row->state === 'queued';
        if (! (clone $query)->where('state', $row->state)->where('attempted_at', $row->attempted_at)
            ->update(['state' => $create ? 'sending' : 'checking', 'attempted_at' => now()])) {
            return;
        }
        try {
            $tenant = Tenant::findOrFail($row->tenant_id);
            AccountingProvider::require($tenant, $row->provider);
            $actor = Account::findOrFail($row->actor_id);
            $expense = Expense::where('tenant_id', $tenant->id)->where('active', true)->findOrFail($row->expense_id);
            if ($expense->status?->code === 'B') {
                $query->update(['state' => 'paid']);

                return;
            }
            if ($create) {
                abort_unless(ErpNextExpenseTransferService::approved($expense, $row->provider === AccountingProvider::BEXIO)
                    && (int) $expense->revision === (int) $row->source_revision, 409);
            }
            if ($row->provider === AccountingProvider::ERPNEXT) {
                $service = app(ErpNextExpenseTransferService::class);
                $remote = $create
                    ? $service->transfer($actor, $tenant, $expense->id, (int) $row->source_revision, true)
                    : $service->refreshApprovedExpense($actor, $tenant, $expense->id);
                $query->update(['remote_id' => $remote->remote_id, 'linked_at' => $row->linked_at ?? now(),
                    'state' => $expense->fresh()->status?->code === 'B' ? 'paid' : 'checking']);

                return;
            }
            $this->bexio($actor, $tenant, $expense, $row, $query, $create);
        } catch (\Throwable $error) {
            $query->update(['state' => 'attention']);
            Log::warning('clubunio.expense_accounting.failed', [
                'tenant_id' => $row->tenant_id, 'expense_id' => $row->expense_id,
                'provider' => $row->provider, 'code' => (int) $error->getCode(),
            ]);
        }
    }

    private function bexio(Account $actor, Tenant $tenant, Expense $expense, object $row, Builder $query, bool $create): void
    {
        abort_if(ErpNextExpenseTransferService::query($tenant)->where('expense_id', $expense->id)->exists()
            || DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')
                ->where('tenant_id', $tenant->id)->where('expense_id', $expense->id)->exists(), 409);
        $environment = app(AssistantBexioEnvironment::class);
        $environment->authorize($tenant);
        $client = $environment->client($tenant);
        if (! $client instanceof AssistantBexioCompanyClient) {
            $fixture = DB::connection('clubunio')->table('clubora.bexio_sandbox_fixtures')->where('tenant_id', $tenant->id)->first();
            abort_unless($fixture && (int) $fixture->supplier_id === (int) $expense->member_id
                && hash_equals($fixture->connection_hash, app(BexioSandboxFixtureService::class)->connectionHash($tenant)), 403);
        }
        $token = app(BexioConnectionService::class)->accessToken($tenant);
        $client->verify($token);
        $reference = 'clubunio:'.$tenant->id.':expense:'.$expense->id;
        $references = $expense->legacy_id === null ? [$reference] : [$reference, '#'.$expense->legacy_id];
        $remoteId = $row->remote_id ?: $expense->bexio_bill_id;
        if (! $remoteId) {
            $matches = [];
            foreach ($references as $candidate) {
                $result = $client->get($token, '/4.0/purchase/bills', ['vendor_ref' => $candidate, 'limit' => 100]);
                $items = $result['data'] ?? null;
                abort_unless(is_array($items) && (int) ($result['paging']['page_count'] ?? 1) <= 1 && count($items) < 100, 409);
                array_push($matches, ...array_filter($items, fn ($bill) => ($bill['vendor_ref'] ?? null) === $candidate));
            }
            abort_if(count($matches) > 1, 409);
            $remoteId = $matches[0]['id'] ?? null;
        }
        if (! $remoteId && $create) {
            $remoteId = $this->createBexio($client, $token, $actor, $tenant, $expense, $query);
        }
        abort_unless(is_string($remoteId) && Str::isUuid($remoteId), 409);
        $query->update(['remote_id' => $remoteId, 'state' => 'checking']);
        $bill = $client->get($token, '/4.0/purchase/bills/'.$remoteId);
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $expense, $query, $references, $remoteId, $bill) {
            app(ExpenseMatchIntegrity::class)->lock($tenant);
            AccountingProvider::require($tenant, AccountingProvider::BEXIO);
            $current = Expense::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($expense->id);
            $expected = app(BexioBalanceService::class)->cents((string) $current->activeLines()->sum('amount'));
            $balance = app(BexioBalanceService::class)->normalize('expense', $bill, $expected);
            $attachments = json_decode($query->value('attachment_ids'), true, flags: JSON_THROW_ON_ERROR);
            abort_unless(($bill['id'] ?? null) === $remoteId && in_array($bill['vendor_ref'] ?? null, $references, true)
                && (int) ($bill['supplier_id'] ?? 0) > 0
                && (int) $bill['supplier_id'] === (int) $current->member?->bexio_contact_id
                && ! array_diff($attachments, $bill['attachment_ids'] ?? [])
                && (! $current->bexio_bill_id || $current->bexio_bill_id === $remoteId), 409);
            if (! $current->bexio_bill_id) {
                $current->bexio_bill_id = $remoteId;
                $current->revision++;
                $current->save();
            }
            $query->update(['linked_at' => $query->value('linked_at') ?? now()]);
            DB::connection('clubunio')->table('clubora.bexio_balances')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'object_type' => 'expense', 'object_id' => $current->id],
                $balance + ['remote_id' => $remoteId, 'remote_status' => $bill['status'], 'observed_at' => now()->toIso8601String()],
            );
            if (($bill['status'] ?? null) === 'PAID') {
                $this->markPaid($actor, $tenant, $current, AccountingProvider::BEXIO, $remoteId);
                $query->update(['state' => 'paid']);
            }
        });
    }

    private function createBexio(BexioSandboxClient $client, string $token, Account $actor, Tenant $tenant, Expense $expense, Builder $query): string
    {
        $prepared = app(BexioDispatchTrialService::class)->expenseSnapshot($actor, $tenant, $expense->id);
        $bill = $prepared['_request']['payload'];
        foreach ($prepared['_attachments']['files'] ?? [] as $file) {
            $bytes = app(TenantDocumentStorage::class)->readExpense($tenant, $file['source']);
            abort_unless(strlen($bytes) === $file['size'] && hash_equals($file['sha256'], hash('sha256', $bytes)), 409);
            $upload = $client->uploadExpenseReceipt($token, $bytes, $file['filename'], $file['mime']);
            abort_unless($upload['state'] === 'accepted', 409);
            $bill['attachment_ids'][] = $upload['id'];
            $query->update(['attachment_ids' => json_encode($bill['attachment_ids'], JSON_THROW_ON_ERROR)]);
        }
        return DB::connection('clubunio')->transaction(function () use ($client, $token, $tenant, $expense, $bill, $query) {
            app(ExpenseMatchIntegrity::class)->lock($tenant);
            AccountingProvider::require($tenant, AccountingProvider::BEXIO);
            $current = Expense::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($expense->id);
            abort_unless(ErpNextExpenseTransferService::approved($current, true) && ! $current->bexio_bill_id
                && (int) $current->revision === (int) $expense->revision, 409);
            $result = $client->sendExpenseDocument($token, $bill);
            abort_unless($result['state'] === 'accepted', 409);
            $query->update(['remote_id' => $result['id']]);

            return $result['id'];
        });
    }

    /** Called under the tenant and expense locks after verification of the provider document. */
    public function markPaid(Account $actor, Tenant $tenant, Expense $expense, string $provider, string $remoteId): void
    {
        if ($expense->status?->code !== 'Z') {
            return;
        }
        $status = ExpenseStatus::where('tenant_id', $tenant->id)->where('active', true)->where('code', 'B')->sole();
        $before = $expense->only(['status_id', 'revision', 'paid_on', 'paid_by']);
        $expense->forceFill(['status_id' => $status->id, 'revision' => $expense->revision + 1,
            'paid_on' => now('Europe/Zurich')->toDateString(), 'paid_by' => $provider])->save();
        app(ExpenseMatchIntegrity::class)->sync($tenant, $expense);
        DB::connection('clubunio')->table('clubora.object_changes')->insert([
            'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'expenses', 'object_id' => $expense->id,
            'before_value' => json_encode($before, JSON_THROW_ON_ERROR),
            'after_value' => json_encode($expense->only(array_keys($before)) + ['provider' => $provider, 'remote_id' => $remoteId], JSON_THROW_ON_ERROR),
        ]);
        app(ExpenseMessageService::class)->record($tenant, $expense->fresh(['status', 'member', 'season', 'round', 'teamSeason.team']));
    }
}
