<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Expense;
use App\ClubUnio\Models\ExpenseLine;
use App\ClubUnio\Models\ExpenseStatus;
use App\ClubUnio\Models\ExpenseType;
use App\ClubUnio\Models\MemberBankAccount;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    /** Read-only DTO projection for one page. Never reuse these facts for mutations. */
    public function readCapabilities(Account $actor, Tenant $tenant, iterable $expenses): array
    {
        $closed = ['CanManagePositions' => false, 'CanAddPosition' => false,
            'CanDeletePosition' => false, 'AllowedStatusCodes' => []];
        $rows = []; $result = [];
        foreach ($expenses as $expense) {
            if (! $expense instanceof Expense || ! $expense->exists) { continue; }
            $id = (int) $expense->id;
            $result[$id] = $closed;
            if ((int) $expense->tenant_id === (int) $tenant->id) { $rows[$id] = $expense; }
        }
        $fresh = app(\App\ClubUnio\Mobile\MobileReadContext::class)->freshActor($actor);
        if (! $rows || ! $fresh?->active) { return $result; }
        $actor = $fresh;
        $permissions = app(ModulePermissionService::class);
        $allowed = [];
        foreach (['view', 'update', 'create', 'deactivate', 'send', 'approve', 'cancel'] as $function) {
            $allowed[$function] = $permissions->allows($actor, $tenant, 'expenses', $function);
        }
        $office = $allowed['view'];
        $portal = $this->portalAllowed($actor, $tenant);
        $access = app(MemberAccessService::class);
        $own = $portal ? $access->represented($actor, $tenant, true)->pluck('clubora.members.id')->map(fn ($id) => (int) $id)->all() : [];
        $role = ! $office && $portal ? $access->membership($actor, $tenant)?->role : null;
        $teams = $role === 'technical_lead' ? array_map('intval', $access->responsibleTeams($actor, $tenant)) : [];

        // Same visible() policy, using the fresh facts above once for this invocation.
        // Keeping it local avoids giving any mutating call a cached authorization result.
        $visible = Expense::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->whereKey(array_keys($rows));
        app(\App\ClubUnio\Mobile\MobileSeasonScope::class)->finance($visible, $tenant);
        if (! $office) {
            if (! $portal) { return $result; }
            $visible->where(fn ($q) => $q->whereIn('member_id', $own)->when($role === 'technical_lead', fn ($q) => $q->orWhereIn('team_season_id', $teams)));
        }
        $ids = array_fill_keys($visible->pluck('clubora.expenses.id')->map(fn ($id) => (int) $id)->all(), true);
        (new \Illuminate\Database\Eloquent\Collection(array_values($rows)))->loadMissing('status');
        $own = array_fill_keys($own, true); $teams = array_fill_keys($teams, true);
        foreach ($rows as $id => $expense) {
            if (! isset($ids[$id])) { continue; }
            $status = $expense->status?->code;
            $personal = $portal && isset($own[(int) $expense->member_id]);
            foreach (['CanManagePositions' => 'update', 'CanAddPosition' => 'create', 'CanDeletePosition' => 'deactivate'] as $key => $function) {
                $result[$id][$key] = $status === 'O' && ($allowed[$function] || $personal);
            }
            if ($office) {
                $targets = match ($status) {
                    'O' => ['F', 'R'], 'F' => ['O', 'Z', 'R'], 'Z' => ['B'], 'R' => ['O'], default => [],
                };
                $result[$id]['AllowedStatusCodes'] = array_values(array_filter($targets,
                    fn ($code) => $code !== 'B' && $allowed[$this->transitionFunction($code)]));
            } elseif ($portal && $status === 'O' && $personal) {
                $result[$id]['AllowedStatusCodes'] = ['F'];
            } elseif ($portal && $status === 'F' && $role === 'technical_lead' && isset($teams[(int) $expense->team_season_id])) {
                $result[$id]['AllowedStatusCodes'] = ['Z', 'R'];
            }
        }
        return $result;
    }

    public function portalAllowed(Account $actor, Tenant $tenant): bool
    {
        if (app(ModulePermissionService::class)->isProfile($actor, $tenant)) {
            return false;
        }
        $fresh = app(PortalReadContext::class)->freshAccessActor($actor);

        return $fresh && $fresh->active && app(MemberAccessService::class)->canEnter($fresh, $tenant);
    }

    public function visible(Account $actor, Tenant $tenant): Builder
    {
        $q = Expense::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true);
        app(\App\ClubUnio\Mobile\MobileSeasonScope::class)->finance($q, $tenant);
        $scope = app(TrainerWebSeasonScope::class);
        $scope->seasonRecords($q, $actor, $tenant);
        $scope->teamRecords($q, $actor, $tenant);
        if (app(ModulePermissionService::class)->allows($actor, $tenant, 'expenses', 'view')) {
            return $q;
        }
        $access = app(MemberAccessService::class);
        if (! $this->portalAllowed($actor, $tenant)) {
            return $q->whereRaw('1=0');
        }

        return $q->where(function ($q) use ($access, $actor, $tenant) {
            $q->whereIn('member_id', $access->represented($actor, $tenant, true)->select('clubora.members.id'));
            if ($access->membership($actor, $tenant)?->role === 'technical_lead') {
                $q->orWhereIn('team_season_id', $access->responsibleTeams($actor, $tenant));
            }
        });
    }

    public function targets(Account $actor, Tenant $tenant, Expense $expense): array
    {
        if (! $this->visible($actor, $tenant)->whereKey($expense->id)->exists()) {
            return [];
        }
        $old = $expense->status?->code;
        $office = app(ModulePermissionService::class)->allows($actor, $tenant, 'expenses', 'view');
        if ($office) {
            $targets = match ($old) {
                'O' => ['F', 'R'], 'F' => ['O', 'Z', 'R'], 'Z' => ['B'], 'R' => ['O'], default => [],
            };
            return array_values(array_filter($targets, fn ($code) => app(ModulePermissionService::class)
                ->allows($actor, $tenant, 'expenses', $this->transitionFunction($code))));
        }
        if (! $this->portalAllowed($actor, $tenant)) {
            return [];
        }
        $access = app(MemberAccessService::class);
        if ($old === 'O' && $access->represented($actor, $tenant, true)->whereKey($expense->member_id)->exists()) {
            return ['F'];
        }
        if ($old === 'F' && $access->membership($actor, $tenant)?->role === 'technical_lead'
            && in_array($expense->team_season_id, $access->responsibleTeams($actor, $tenant))) {
            return ['Z', 'R'];
        }

        return [];
    }

    public function transition(Account $actor, Tenant $tenant, int $id, array $input): Expense
    {
        $this->fields($input, ['revision', 'status_id', 'reason']);
        $data = Validator::make($input, ['revision' => 'required|integer|min:1', 'status_id' => 'required|integer', 'reason' => 'nullable|string|max:500'])->validate();

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $data) {
            app(ExpenseMatchIntegrity::class)->lock($tenant);
            $expense = $this->visible($actor, $tenant)->lockForUpdate()->findOrFail($id);
            $this->revision($expense, $data['revision']);
            $status = ExpenseStatus::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->findOrFail($data['status_id']);
            if ($status->code === 'R') {
                Validator::make($data, ['reason' => 'required|string|min:10|max:500'])->validate();
            }
            if ((int) $expense->status_id === (int) $status->id) {
                return $expense;
            }
            abort_unless(in_array($status->code, $this->targets($actor, $tenant, $expense), true), 403);
            $paymentApproval = $status->code === 'Z' && $expense->status?->code === 'F';
            if (in_array($status->code, ['O', 'F', 'Z'], true)) {
                // Check before native lifecycle triggers reacquire claims, for a useful conflict response.
                app(ExpenseMatchIntegrity::class)->validateLines($tenant, $expense, $paymentApproval);
            }
            if (in_array($status->code, ['F', 'Z'], true)) {
                if (app(DocumentUploadService::class)->table()->where('tenant_id', $tenant->id)->where('kind', 'expense')->where('state', 'pending')
                    ->whereIn('object_id', $expense->activeLines()->select('id'))->exists()) {
                    throw ValidationException::withMessages(['status_id' => __('Receipts are pending transfer. Check Synchronisation first.')]);
                }
                if (! $expense->activeLines()->exists() || $expense->activeLines()->where(fn ($q) => $q->whereNull('amount')->orWhere('amount', '<=', 0))->exists()) {
                    throw ValidationException::withMessages(['status_id' => __('Der Beleg benötigt gültige Positionen mit positivem Betrag.')]);
                }
                if (! MemberBankAccount::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('member_id', $expense->member_id)->where('active', true)->whereKey($expense->bank_account_id)->exists()) {
                    throw ValidationException::withMessages(['status_id' => __('Bitte ein aktives eigenes Bankkonto hinterlegen.')]);
                }
                if ($expense->activeLines()->whereHas('expenseType', fn ($q) => $q->where('receipt_required', true))->where(fn ($q) => $q->whereNull('storage_reference')->orWhere('storage_reference', ''))->exists()) {
                    throw ValidationException::withMessages(['status_id' => __('Für eine Position fehlt der erforderliche Beleg.')]);
                }
            }
            $before = $expense->only(['status_id', 'revision']);
            $today = now('Europe/Zurich')->toDateString();
            $values = ['status_id' => $status->id, 'revision' => $expense->revision + 1];
            if (in_array($status->code, ['O', 'R'], true)) {
                foreach (['released_on', 'released_by', 'payment_released_on', 'payment_released_by', 'paid_on', 'paid_by'] as $field) {
                    $values[$field] = null;
                }
            } elseif ($status->code === 'F') {
                $values += ['released_on' => $today, 'released_by' => $actor->username];
            } elseif ($status->code === 'Z') {
                $values += ['payment_released_on' => $today, 'payment_released_by' => $actor->username];
            } elseif ($status->code === 'B') {
                $values += ['paid_on' => $today, 'paid_by' => $actor->username];
            }
            $expense->forceFill($values)->save();
            app(ExpenseMatchIntegrity::class)->sync($tenant, $expense, in_array($status->code, ['O', 'F', 'Z'], true), $paymentApproval);
            $this->audit($actor, $tenant, 'expenses', $expense->id, $before, $values + ['reason' => $data['reason'] ?? null]);
            if ($paymentApproval) {
                app(ExpenseAccountingWork::class)->enqueue($actor, $tenant, $expense->fresh());
            }
            app(ExpenseMessageService::class)->record($tenant, $expense->fresh(['status', 'member', 'season', 'round', 'teamSeason.team']));

            return $expense->refresh();
        });
    }

    private function transitionFunction(string $code): string
    {
        return match ($code) {
            'F' => 'send', 'Z', 'B' => 'approve', 'R' => 'cancel', 'O' => 'update', default => abort(403),
        };
    }

    public function editable(Account $actor, Tenant $tenant, Expense $expense, string $function = 'update'): bool
    {
        if ($expense->status?->code !== 'O' || ! $this->visible($actor, $tenant)->whereKey($expense->id)->exists()) {
            return false;
        }

        return app(ModulePermissionService::class)->allows($actor, $tenant, 'expenses', $function)
            || ($this->portalAllowed($actor, $tenant) && app(MemberAccessService::class)->represented($actor, $tenant, true)->whereKey($expense->member_id)->exists());
    }

    public function save(Account $actor, Tenant $tenant, ?int $id, array $input): Expense
    {
        $this->fields($input, ['revision', 'member_id', 'team_season_id', 'bank_account_id', 'round_id', 'notes']);

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $input) {
            app(ExpenseMatchIntegrity::class)->lock($tenant);
            $e = $id ? $this->visible($actor, $tenant)->lockForUpdate()->findOrFail($id) : new Expense;
            if ($id) {
                abort_unless($this->editable($actor, $tenant, $e), 403);
                $this->revision($e, $input['revision'] ?? 0);
            } else {
                abort_unless(app(ModulePermissionService::class)->allows($actor, $tenant, 'expenses', 'create') || $this->portalAllowed($actor, $tenant), 403);
            }
            $values = array_replace($id ? $e->only(['member_id', 'team_season_id', 'bank_account_id', 'round_id', 'notes']) : [], $input);
            $data = Validator::make($values, [
                'member_id' => 'required|integer', 'team_season_id' => 'required|integer', 'bank_account_id' => 'required|integer',
                'round_id' => ['required', 'integer', Rule::exists('clubunio.clubora.expense_rounds', 'id')->where(fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true))],
                'notes' => 'nullable|string|max:4000',
            ])->validate();
            $access = app(MemberAccessService::class);
            if (! app(ModulePermissionService::class)->allows($actor, $tenant, 'expenses', $id ? 'update' : 'create')) {
                abort_unless($this->portalAllowed($actor, $tenant), 403);
                abort_unless($access->represented($actor, $tenant, true)->whereKey($data['member_id'])->exists(), 403);
                // Personal claims only for a team on which the member is active staff.
                abort_unless(DB::connection('clubunio')->table('clubora.team_staff')->where('tenant_id', $tenant->id)->where('active', true)->where('member_id', $data['member_id'])->where('team_season_id', $data['team_season_id'])->exists(), 403);
            }
            $teamQuery = TeamSeason::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->whereHas('team', fn ($q) => $q->where('active', true));
            app(\App\ClubUnio\Mobile\MobileSeasonScope::class)->finance($teamQuery, $tenant);
            app(TrainerWebSeasonScope::class)->seasonRecords($teamQuery, $actor, $tenant);
            $team = $teamQuery->findOrFail($data['team_season_id']);
            if (! $access->activeMembers($tenant)->whereKey($data['member_id'])->exists()) {
                throw ValidationException::withMessages(['member_id' => __('Bitte ein aktives Mitglied wählen.')]);
            }
            if (! MemberBankAccount::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('member_id', $data['member_id'])->where('active', true)->whereKey($data['bank_account_id'])->exists()) {
                throw ValidationException::withMessages(['bank_account_id' => __('Das Konto gehört nicht zu diesem Mitglied.')]);
            }
            if ($id && $e->lines()->exists() && ((int) $e->member_id !== (int) $data['member_id'] || (int) $e->team_season_id !== (int) $data['team_season_id'])) {
                throw ValidationException::withMessages(['team_season_id' => __('Beleginhaber und Mannschaft können bei vorhandenen Positionen nicht geändert werden.')]);
            }
            $before = $id ? $e->only(array_keys($data)) : null;
            if (! $id) {
                $status = ExpenseStatus::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('code', 'O')->where('active', true)->firstOrFail();
                $data += ['status_id' => $status->id];
            }
            $e->forceFill($data + ['tenant_id' => $tenant->id, 'season_id' => $team->season_id, 'revision' => $id ? $e->revision + 1 : 1, 'active' => true])->save();
            $this->audit($actor, $tenant, 'expenses', $e->id, $before, $data);

            return $e;
        });
    }

    public function suggestion(Tenant $tenant, Expense $expense, int $type): ?string
    {
        $t = ExpenseType::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->findOrFail($type);
        if ($t->amount_source !== 'team_laundry') {
            return null;
        }

        return $expense->teamSeason?->team?->laundry_allowance;
    }

    public function saveLine(Account $actor, Tenant $tenant, int $expenseId, ?int $id, array $input): ExpenseLine
    {
        $this->fields($input, ['revision', 'expense_revision', 'expense_type_id', 'game_type_id', 'opponent', 'amount', 'notes', 'active', ...ExpenseMatchIntegrity::FIELDS]);

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $expenseId, $id, $input) {
            app(ExpenseMatchIntegrity::class)->lock($tenant);
            $e = $this->visible($actor, $tenant)->lockForUpdate()->findOrFail($expenseId);
            abort_unless($this->editable($actor, $tenant, $e, $id ? 'update' : 'create'), 403);
            $this->revision($e, $input['expense_revision'] ?? 0);
            $line = $id ? ExpenseLine::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('expense_id', $e->id)->lockForUpdate()->findOrFail($id) : new ExpenseLine;
            if ($id) {
                $this->revision($line, $input['revision'] ?? 0);
            }
            $fields = ['expense_type_id', 'game_type_id', 'opponent', 'amount', 'notes', 'active', ...ExpenseMatchIntegrity::FIELDS];
            $values = array_replace($id ? $line->only($fields) : ['active' => true], array_intersect_key($input, array_flip($fields)));
            $rules = ['expense_type_id' => ['required', 'integer', Rule::exists('clubunio.clubora.expense_types', 'id')->where(fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true))],
                'game_type_id' => ['nullable', 'integer', Rule::exists('clubunio.clubora.game_types', 'id')->where(fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true))],
                'amount' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,4})?$/'], 'opponent' => 'nullable|string|max:255', 'notes' => 'nullable|string|max:4000', 'active' => 'required|boolean',
                'sfv_match_id' => 'nullable|integer|min:1', 'match_exception_kind' => 'nullable|in:tournament,other', 'match_exception_label' => 'nullable|string|max:255', 'match_exception_reason' => 'nullable|string|max:1000'];
            $data = Validator::make($values, $rules)->validate();
            if ($id && (bool) $line->active !== (bool) $data['active']) {
                abort_unless($this->editable($actor, $tenant, $e, $data['active'] ? 'restore' : 'deactivate'), 403);
            }
            $data = app(ExpenseMatchIntegrity::class)->prepare($tenant, $e, $data, $id ? $line : null);
            $changed = ! $id || (int) $line->expense_type_id !== (int) $data['expense_type_id'];
            $suggested = $changed ? $this->suggestion($tenant, $e, $data['expense_type_id']) : $line->suggested_amount;
            if (($data['amount'] ?? null) === null && $suggested !== null) {
                $data['amount'] = $suggested;
            }
            if ($this->units($data['amount'] ?? '0') <= 0) {
                throw ValidationException::withMessages(['amount' => __('Bitte einen positiven Betrag erfassen.')]);
            }
            $before = $id ? $line->only($fields) : null;
            $data += ['suggested_amount' => $suggested, 'suggestion_accepted' => $suggested === null || $this->units($data['amount']) === $this->units($suggested)];
            $line->forceFill($data + ['tenant_id' => $tenant->id, 'expense_id' => $e->id, 'revision' => $id ? $line->revision + 1 : 1])->save();
            app(ExpenseMatchIntegrity::class)->sync($tenant, $e);
            $e->forceFill(['revision' => $e->revision + 1])->save();
            $this->audit($actor, $tenant, 'expense_lines', $line->id, $before, $data);

            return $line;
        });
    }

    private function units(string $amount): int
    {
        [$whole,$fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 10000 + (int) str_pad(substr($fraction, 0, 4), 4, '0');
    }

    private function revision($record, $revision): void
    {
        if ((int) $record->revision !== (int) $revision) {
            throw ValidationException::withMessages(['revision' => __('Der Datensatz wurde inzwischen geändert. Bitte erneut öffnen.')]);
        }
    }

    private function fields(array $input, array $allowed): void
    {
        if (array_diff(array_keys($input), $allowed)) {
            throw ValidationException::withMessages(['revision' => __('Nicht erlaubte Eingabefelder.')]);
        }
    }

    private function audit(Account $actor, Tenant $tenant, string $type, int $id, ?array $before, array $after): void
    {
        DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => $type, 'object_id' => $id,
            'before_value' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null, 'after_value' => json_encode($after, JSON_THROW_ON_ERROR)]);
    }
}
