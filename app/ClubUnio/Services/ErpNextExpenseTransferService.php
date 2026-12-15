<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Expense;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ErpNextExpenseTransferService
{
    public function __construct(
        private ErpNextConfiguration $configuration,
        private ErpNextClient $client,
        private ErpNextMemberSyncService $members,
    ) {}

    public static function query(Tenant $tenant): Builder
    {
        return DB::connection('clubunio')->table('clubora.erpnext_expense_transfers')->where('tenant_id', $tenant->id);
    }

    public static function approved(Expense $expense): bool
    {
        $status = $expense->status;

        return $expense->active && $expense->legacy_id === null && $expense->payment_released_on && ! $expense->paid_on
            && $status?->active && $status->code === 'Z' && (int) $status->tenant_id === (int) $expense->tenant_id;
    }

    public function transfer(Account $actor, Tenant $tenant, int $id, int $revision): object
    {
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $revision) {
            $expense = $this->lockExpense($actor, $tenant, $id, 'approve');
            if (self::query($tenant)->where('expense_id', $id)->exists()) {
                return;
            }
            $this->ensureApproved($expense, $revision);
            $bexio = DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')
                ->where('tenant_id', $tenant->id)->where('kind', 'expense')->where('expense_id', $id)->exists();
            abort_if($bexio || $expense->bexio_bill_id, 409, trans('erpnext.errors.expense_already_linked'));
            $config = $this->configuration->verifiedConnection($tenant);
            $this->ensureMapping($config);
            $this->payee($tenant, $expense);
            [, $total] = $this->items($expense, $config);
            self::query($tenant)->insert([
                'tenant_id' => $tenant->id,
                'expense_id' => $id,
                'source_revision' => $revision,
                'reference' => $this->configuration->reference($tenant, 'expense', $id),
                'origin' => $config['origin'],
                'total_cents' => $total,
            ]);
        });

        return $this->sync($actor, $tenant, $id, true);
    }

    public function refresh(Account $actor, Tenant $tenant, int $id): object
    {
        return $this->sync($actor, $tenant, $id, false);
    }

    public function attachReceipts(Account $actor, Tenant $tenant, int $id, int $revision): int
    {
        $db = DB::connection('clubunio');

        return $db->transaction(function () use ($db, $actor, $tenant, $id, $revision): int {
            $expense = $this->lockExpense($actor, $tenant, $id, 'approve');
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'expenses', 'download');
            $this->ensureApproved($expense, $revision);
            $bexio = $db->table('clubora.bexio_sandbox_dispatches')
                ->where('tenant_id', $tenant->id)->where('kind', 'expense')->where('expense_id', $id)->exists();
            abort_if($bexio || $expense->bexio_bill_id, 409, trans('erpnext.errors.expense_already_linked'));
            $config = $this->configuration->verifiedConnection($tenant);
            abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));
            $this->ensureMapping($config);
            $row = self::query($tenant)->where('expense_id', $id)->lockForUpdate()->first() ?? abort(404);
            abort_unless($row->remote_id && (int) $row->source_revision === $revision, 409, trans('erpnext.errors.expense_approved'));
            abort_unless($row->reference === $this->configuration->reference($tenant, 'expense', $id)
                && in_array($row->state, ['draft', 'open'], true), 409, trans('erpnext.errors.action_state'));
            [, $total] = $this->items($expense, $config);
            abort_unless($total === (int) $row->total_cents, 409, trans('erpnext.errors.expense_amount'));
            $current = $this->syncLocked($config, $tenant, $expense, $row);
            abort_unless(in_array($current->state, ['draft', 'open'], true), 409, trans('erpnext.errors.action_state'));

            $lines = $expense->activeLines()->where('tenant_id', $tenant->id)->with('expenseType')->orderBy('id')->get();
            $source = app(BexioAttachmentService::class);
            try {
                $plan = $source->plan($tenant, $lines);
                $files = iterator_to_array($source->verifiedFiles($tenant, $id, $plan), false);
            } catch (ValidationException) {
                abort(422, trans('erpnext.errors.expense_attachments'));
            }
            abort_if($files === [], 422, trans('erpnext.errors.expense_no_attachments'));
            $supplier = $this->payee($tenant, $expense);
            $files = array_column($files, null, 'sha256');
            foreach ($files as $digest => $file) {
                $result = $this->client->expenseAttachment($config, [
                    'document' => $row->remote_id, 'reference' => $row->reference,
                    'company' => $config['company'], 'total_cents' => (string) $total,
                    'supplier_reference' => $this->configuration->reference($tenant, 'supplier', (int) $supplier->id),
                    'expense_account' => $config['expense_account'], 'digest' => $digest,
                ], $file);
                abort_unless(($result['document'] ?? null) === $row->remote_id && ($result['reference'] ?? null) === $row->reference
                    && ($result['sha256'] ?? null) === $digest && ($result['private'] ?? null) === true,
                    409, trans('erpnext.errors.identity'));
            }
            $db->table('clubora.object_changes')->insert([
                'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'expenses', 'object_id' => $id,
                'after_value' => json_encode(['action' => 'erpnext_receipts_confirmed', 'reference' => $row->reference,
                    'sha256' => array_keys($files)], JSON_THROW_ON_ERROR),
            ]);

            return count($files);
        });
    }

    public function act(Account $actor, Tenant $tenant, int $id, int $revision, string $operation): object
    {
        [$permission, $from, $to, $docstatus] = match ($operation) {
            'issue' => ['approve', 'draft', 'open', 1],
            'cancel' => ['cancel', 'open', 'cancelled', 2],
            default => abort(422),
        };
        $db = DB::connection('clubunio');

        return $db->transaction(function () use ($db, $actor, $tenant, $id, $revision, $operation, $permission, $from, $to, $docstatus) {
            $expense = $this->lockExpense($actor, $tenant, $id, $permission);
            $this->ensureApproved($expense, $revision);
            $bexio = $db->table('clubora.bexio_sandbox_dispatches')
                ->where('tenant_id', $tenant->id)->where('kind', 'expense')->where('expense_id', $id)->exists();
            abort_if($bexio || $expense->bexio_bill_id, 409, trans('erpnext.errors.expense_already_linked'));
            $config = $this->configuration->verifiedConnection($tenant);
            abort_unless(isset($config['site_id']), 409, trans('erpnext.errors.destination'));
            $this->ensureMapping($config);
            $query = self::query($tenant)->where('expense_id', $id);
            $row = (clone $query)->lockForUpdate()->first() ?? abort(404);
            abort_unless($row->remote_id && (int) $row->source_revision === $revision, 409, trans('erpnext.errors.expense_approved'));
            abort_unless(in_array($row->state, [$from, $to], true), 409, trans('erpnext.errors.action_state'));
            abort_if(($row->credit_requested_on ?? null) !== null, 409, trans('erpnext.errors.expense_credit_state'));
            [, $total] = $this->items($expense, $config);
            abort_unless($total === (int) $row->total_cents, 409, trans('erpnext.errors.expense_amount'));

            $confirmed = $this->syncLocked($config, $tenant, $expense, $row);
            abort_unless(in_array($confirmed->state, [$from, $to], true), 409, trans('erpnext.errors.action_state'));
            if ($confirmed->state === $from) {
                $supplier = $this->payee($tenant, $expense);
                $result = $this->client->expenseAction($config, [
                    'operation' => $operation,
                    'document' => $row->remote_id,
                    'reference' => $row->reference,
                    'company' => $config['company'],
                    'total_cents' => $total,
                    'supplier_reference' => $this->configuration->reference($tenant, 'supplier', (int) $supplier->id),
                    'expense_account' => $config['expense_account'],
                ]);
                abort_unless(($result['document'] ?? null) === $row->remote_id && ($result['reference'] ?? null) === $row->reference
                    && ($result['docstatus'] ?? null) === $docstatus, 409, trans('erpnext.errors.identity'));
                $confirmed = $this->syncLocked($config, $tenant, $expense, $row);
            }
            abort_unless($confirmed->state === $to, 409, trans('erpnext.errors.action_state'));
            if ($row->state !== $to) {
                $db->table('clubora.object_changes')->insert([
                    'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'expenses', 'object_id' => $id,
                    'before_value' => json_encode(['erpnext_state' => $row->state], JSON_THROW_ON_ERROR),
                    'after_value' => json_encode(['erpnext_state' => $to, 'reference' => $row->reference], JSON_THROW_ON_ERROR),
                ]);
            }

            return $confirmed;
        });
    }

    public function credit(Account $actor, Tenant $tenant, int $id, int $revision): object
    {
        $db = DB::connection('clubunio');
        $db->transaction(function () use ($actor, $tenant, $id, $revision): void {
            [$config, $expense, $row] = $this->creditContext($actor, $tenant, $id, $revision);
            if ($row->credit_requested_on !== null) {
                return;
            }
            abort_unless($this->syncLocked($config, $tenant, $expense, $row)->state === 'open',
                409, trans('erpnext.errors.expense_credit_state'));
            self::query($tenant)->where('expense_id', $id)->update(['credit_requested_on' => now('Europe/Zurich')->toDateString()]);
        });

        return $db->transaction(function () use ($db, $actor, $tenant, $id, $revision): object {
            [$config, $expense, $row] = $this->creditContext($actor, $tenant, $id, $revision);
            $reference = $this->configuration->reference($tenant, 'expense-credit', $id);
            $supplier = $this->payee($tenant, $expense);
            $result = $this->client->expenseCredit($config, [
                'document' => $row->remote_id, 'reference' => $row->reference, 'credit_reference' => $reference,
                'company' => $config['company'], 'total_cents' => (int) $row->total_cents,
                'posting_date' => $row->credit_requested_on, 'expense_account' => $config['expense_account'],
                'supplier_reference' => $this->configuration->reference($tenant, 'supplier', (int) $supplier->id),
            ]);
            $noteId = $result['document'] ?? null;
            abort_unless(($result['reference'] ?? null) === $reference && ($result['original_document'] ?? null) === $row->remote_id
                && ($result['docstatus'] ?? null) === 1 && ($result['outstanding_cents'] ?? null) === 0
                && ($result['total_cents'] ?? null) === (int) $row->total_cents
                && is_string($noteId) && preg_match('/\A[A-Za-z0-9_.-]{1,140}\z/D', $noteId)
                && ! in_array($noteId, ['.', '..', $row->remote_id], true)
                && ($row->credit_remote_id === null || $row->credit_remote_id === $noteId),
                409, trans('erpnext.errors.expense_credit_state'));
            $row->credit_remote_id = $noteId;
            $confirmed = $this->syncLocked($config, $tenant, $expense, $row);
            if ($row->state !== 'credited') {
                $db->table('clubora.object_changes')->insert([
                    'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'expenses', 'object_id' => $id,
                    'before_value' => json_encode(['erpnext_state' => $row->state], JSON_THROW_ON_ERROR),
                    'after_value' => json_encode(['erpnext_state' => 'credited', 'reference' => $reference,
                        'document' => $noteId, 'total_cents' => (int) $row->total_cents], JSON_THROW_ON_ERROR),
                ]);
            }

            return $confirmed;
        });
    }

    private function creditContext(Account $actor, Tenant $tenant, int $id, int $revision): array
    {
        $expense = $this->lockExpense($actor, $tenant, $id, 'cancel');
        $this->ensureApproved($expense, $revision);
        $bexio = DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')
            ->where('tenant_id', $tenant->id)->where('kind', 'expense')->where('expense_id', $id)->exists();
        abort_if($bexio || $expense->bexio_bill_id, 409, trans('erpnext.errors.expense_already_linked'));
        $config = $this->configuration->verifiedConnection($tenant);
        $this->ensureMapping($config);
        $row = self::query($tenant)->where('expense_id', $id)->lockForUpdate()->first() ?? abort(404);
        abort_unless(isset($config['site_id']) && $row->origin === $config['origin'] && $row->remote_id
            && $row->reference === $this->configuration->reference($tenant, 'expense', $id)
            && (int) $row->source_revision === $revision && in_array($row->state, ['open', 'credited'], true)
            && (($row->credit_remote_id ?? null) === null || ($row->credit_requested_on ?? null) !== null),
            409, trans('erpnext.errors.expense_credit_state'));
        [, $total] = $this->items($expense, $config);
        abort_unless($total === (int) $row->total_cents, 409, trans('erpnext.errors.expense_amount'));

        return [$config, $expense, $row];
    }

    private function sync(Account $actor, Tenant $tenant, int $id, bool $create): object
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $create) {
            $expense = $this->lockExpense($actor, $tenant, $id, $create ? 'approve' : 'view');
            $row = self::query($tenant)->where('expense_id', $id)->first() ?? abort(404);

            return $this->syncLocked($this->configuration->verifiedConnection($tenant), $tenant, $expense, $row, $create);
        });
    }

    private function syncLocked(array $config, Tenant $tenant, Expense $expense, object $row, bool $create = false): object
    {
        $query = self::query($tenant)->where('expense_id', $expense->id);
        abort_unless($config['origin'] === $row->origin, 409, trans('erpnext.errors.destination'));
        $remote = $row->remote_id
            ? $this->client->get($config, 'Purchase Invoice', $row->remote_id)
            : $this->client->find($config, 'Purchase Invoice', $row->reference);
        if ($remote === null && $create) {
            $this->ensureApproved($expense, (int) $row->source_revision);
            $this->ensureMapping($config);
            $remote = $this->client->create($config, 'Purchase Invoice', $this->payload($config, $tenant, $expense, $row));
            abort_unless((string) ($remote['docstatus'] ?? '') === '0' && (int) ($remote['is_paid'] ?? 0) === 0
                && (int) ($remote['update_stock'] ?? 0) === 0, 409, trans('erpnext.errors.identity'));
        }
        abort_unless($remote !== null, 409, trans('erpnext.errors.pending'));
        $remoteId = $remote['name'] ?? '';
        abort_unless(is_string($remoteId) && $remoteId !== '' && strlen($remoteId) <= 140
            && ($row->remote_id === null || $row->remote_id === $remoteId)
            && ($remote['company'] ?? null) === $config['company']
            && ($remote['custom_clubunio_reference'] ?? null) === $row->reference
            && ($remote['currency'] ?? null) === 'CHF'
            && (int) ($remote['is_return'] ?? 0) === 0, 409, trans('erpnext.errors.identity'));
        $total = ErpNextClient::moneyCents(($remote['rounded_total'] ?? null) ?: ($remote['grand_total'] ?? null));
        abort_unless($total === (int) $row->total_cents, 409, trans('erpnext.errors.expense_amount'));
        abort_unless(ErpNextClient::moneyCents($remote['total_taxes_and_charges'] ?? 0) === 0, 409, trans('erpnext.errors.expense_tax'));
        $status = ErpNextClient::documentState($remote, $total);
        $credit = [];
        if (($creditId = $row->credit_remote_id ?? null) !== null) {
            $note = $this->client->get($config, 'Purchase Invoice', $creditId);
            $reference = $this->configuration->reference($tenant, 'expense-credit', $expense->id);
            abort_unless($status === 'paid' && ErpNextClient::moneyCents($remote['outstanding_amount'] ?? null) === 0
                && ($note['name'] ?? null) === $creditId && (int) ($note['docstatus'] ?? 0) === 1
                && (int) ($note['is_return'] ?? 0) === 1 && ($note['return_against'] ?? null) === $remoteId
                && ($note['supplier'] ?? null) && $note['supplier'] === ($remote['supplier'] ?? null)
                && ($note['credit_to'] ?? null) && $note['credit_to'] === ($remote['credit_to'] ?? null)
                && ($note['company'] ?? null) === $config['company'] && ($note['currency'] ?? null) === 'CHF'
                && ($note['custom_clubunio_reference'] ?? null) === $reference && ($note['bill_no'] ?? null) === $reference
                && ($note['posting_date'] ?? null) === $row->credit_requested_on
                && (int) ($note['update_stock'] ?? 0) === 0 && (int) ($note['is_paid'] ?? 0) === 0
                && (int) ($note['update_outstanding_for_self'] ?? 0) === 0
                && ErpNextClient::moneyCents($note['grand_total'] ?? null) === -$total
                && ErpNextClient::moneyCents($note['total_taxes_and_charges'] ?? null) === 0
                && ErpNextClient::moneyCents($note['outstanding_amount'] ?? null) === 0,
                409, trans('erpnext.errors.expense_credit_state'));
            $status = 'credited';
            $credit['credit_remote_id'] = $creditId;
        } else {
            abort_if(($remote['status'] ?? null) === 'Debit Note Issued'
                || (($row->credit_requested_on ?? null) !== null && $status !== 'open'),
                409, trans('erpnext.errors.expense_credit_state'));
        }
        (clone $query)->update([
            'remote_id' => $remoteId,
            'state' => $status,
            'updated_at' => now(),
        ] + $credit + app(AccountingBalances::class)->verifiedErpObservation($remote, $status, $total));

        return $query->first();
    }

    private function lockExpense(Account $actor, Tenant $tenant, int $id, string $ability): Expense
    {
        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        $permissions = app(ModulePermissionService::class);
        $permissions->authorize($actor, $tenant, 'expenses', 'view');
        if ($ability !== 'view') {
            $permissions->authorize($actor, $tenant, 'expenses', $ability);
        }
        AccountingProvider::require($tenant, AccountingProvider::ERPNEXT);

        return app(ExpenseService::class)->visible($actor, $tenant)->lockForUpdate()->findOrFail($id);
    }

    private function ensureApproved(Expense $expense, int $revision): void
    {
        abort_unless(self::approved($expense) && (int) $expense->revision === $revision, 409, trans('erpnext.errors.expense_approved'));
    }

    private function ensureMapping(array $config): void
    {
        abort_unless(! empty($config['supplier_group']) && ! empty($config['expense_item_code']) && ! empty($config['expense_account']),
            422, trans('erpnext.errors.expense_mapping'));
    }

    private function payload(array $config, Tenant $tenant, Expense $expense, object $row): array
    {
        [$items, $total] = $this->items($expense, $config);
        abort_unless($total === (int) $row->total_cents, 409, trans('erpnext.errors.expense_amount'));
        $supplier = $this->members->supplierForExpense($config, $tenant, $this->payee($tenant, $expense));
        $posted = CarbonImmutable::parse($row->created_at)->setTimezone('Europe/Zurich');

        return array_filter([
            'docstatus' => 0,
            'is_paid' => 0,
            'update_stock' => 0,
            'custom_clubunio_reference' => $row->reference,
            'bill_no' => $row->reference,
            'company' => $config['company'],
            'billing_address' => $config['company_address'],
            'supplier' => $supplier['supplier'],
            'supplier_address' => $supplier['supplier_address'],
            'currency' => 'CHF',
            'conversion_rate' => 1,
            'posting_date' => $posted->toDateString(),
            'due_date' => $posted->addDays((int) $config['due_days'])->toDateString(),
            'ignore_pricing_rule' => 1,
            'disable_rounded_total' => 1,
            'taxes_and_charges' => '',
            'taxes' => [],
            'items' => $items,
        ], fn ($value) => $value !== null);
    }

    private function payee(Tenant $tenant, Expense $expense): Member
    {
        $member = $expense->member;
        abort_unless($member && (int) $member->tenant_id === (int) $tenant->id
            && trim((string) ($member->company ?: ($member->first_name.' '.$member->last_name))) !== '',
            409, trans('erpnext.errors.identity'));

        return $member;
    }

    private function items(Expense $expense, array $config): array
    {
        $lines = $expense->activeLines()->where('tenant_id', $expense->tenant_id)->with('expenseType')->orderBy('id')->get();
        abort_if($lines->isEmpty(), 422, trans('erpnext.errors.expense_amount'));
        $money = app(InvoiceWorkflowService::class);
        $items = [];
        $running = BigDecimal::zero();
        $total = 0;
        foreach ($lines as $line) {
            abort_unless($line->amount !== null, 422, trans('erpnext.errors.expense_amount'));
            $running = $running->plus($line->amount);
            $rounded = ErpNextClient::moneyCents((string) $running);
            $cents = $rounded - $total;
            abort_unless($cents > 0, 422, trans('erpnext.errors.expense_amount'));
            $total = $rounded;
            $type = $line->expenseType;
            $description = $type && (int) $type->tenant_id === (int) $expense->tenant_id
                ? $type->name : trans('erpnext.expense_item');
            $items[] = [
                'item_code' => $config['expense_item_code'],
                'description' => e($description),
                'expense_account' => $config['expense_account'],
                'qty' => 1,
                'rate' => $money->decimal($cents),
            ];
        }

        return [$items, $total];
    }
}
