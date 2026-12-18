<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Expense, ExpenseLine, ExpenseType, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};

/** Shared by native, portal and office writes. No claim is scoped to its submitter. */
class ExpenseMatchIntegrity
{
    public const FIELDS = ['sfv_match_id', 'match_exception_kind', 'match_exception_label', 'match_exception_reason'];

    public function available(): bool
    {
        return DB::connection('clubunio')->getSchemaBuilder()->hasColumn('clubora.expense_lines', 'sfv_match_id');
    }

    public function lock(Tenant $tenant): void
    {
        // All expense writers take this lock before locking their individual header.
        Tenant::withoutGlobalScopes()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
    }

    public function category(Tenant $tenant, int $typeId, ?ExpenseLine $line = null): ?string
    {
        $type = ExpenseType::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->findOrFail($typeId);
        // A later catalogue edit must never remove an existing line's uniqueness guard.
        return $line?->match_category ?: ($type->match_category ?: ($type->amount_source === 'team_laundry' ? 'laundry' : null));
    }

    public function prepare(Tenant $tenant, Expense $expense, array $data, ?ExpenseLine $line): array
    {
        if (! $this->available()) {
            if (array_filter(array_intersect_key($data, array_flip(self::FIELDS)))) {
                throw ExpenseMatchValidationException::forCode('expense_match_unavailable', trans('expense_match.unavailable'));
            }
            return array_diff_key($data, array_flip(self::FIELDS));
        }
        $category = $this->category($tenant, (int) $data['expense_type_id'], $line);
        $data['match_category'] = $category;
        foreach (self::FIELDS as $field) {
            $data[$field] = $data[$field] ?? null;
            if (is_string($data[$field])) $data[$field] = trim($data[$field]) ?: null;
        }
        if (! $category) {
            foreach (self::FIELDS as $field) $data[$field] = null;
            return $data;
        }
        if (! $data['active']) return $data;
        $valid = Validator::make($data, [
            'sfv_match_id' => 'nullable|integer|min:1',
            'match_exception_kind' => 'nullable|in:tournament,other',
            'match_exception_label' => 'nullable|string|max:255',
            'match_exception_reason' => 'nullable|string|max:1000',
        ])->validate();
        if (! empty($valid['sfv_match_id'])) {
            if (! empty($valid['match_exception_kind']) || ! empty($valid['match_exception_label']) || ! empty($valid['match_exception_reason'])) {
                throw ExpenseMatchValidationException::forCode('expense_match_required', trans('expense_match.exclusive'));
            }
            [$matches] = $this->scopedMatches($tenant, $expense);
            if (! $matches->where('m.match_id', $valid['sfv_match_id'])->exists()) {
                throw ExpenseMatchValidationException::forCode('expense_match_required', trans('expense_match.invalid_match'));
            }
            $duplicate = $this->claims($tenant)->where('sfv_match_id', $valid['sfv_match_id'])->where('category', $category);
            if ($line?->exists) $duplicate->where('expense_line_id', '<>', $line->id);
            if ($duplicate->exists()) $this->duplicate();
        } else {
            if (empty($valid['match_exception_kind']) || empty($valid['match_exception_label']) || mb_strlen($valid['match_exception_reason'] ?? '') < 10) {
                throw ExpenseMatchValidationException::forCode('expense_match_required', trans('expense_match.required'));
            }
        }
        return $data;
    }

    public function sync(Tenant $tenant, Expense $expense, bool $validate = false, bool $paymentApproval = false): void
    {
        DB::connection('clubunio')->transaction(function () use ($tenant, $expense, $validate, $paymentApproval) {
            $this->lock($tenant);
            $this->syncLocked($tenant, $expense, $validate, $paymentApproval);
        });
    }

    private function unchangedLegacyLine(Expense $expense, ExpenseLine $line): bool
    {
        // SFV claims were introduced on 7 December. Never infer a fixture for an earlier import.
        return $expense->released_on && $expense->released_on->toDateString() < '2026-12-07'
            && $line->legacy_id !== null && (int) $line->revision === 1
            && $line->created_at && $line->created_at->toDateString() < '2026-12-07'
            && $line->getRawOriginal('created_at') === $line->getRawOriginal('updated_at')
            && $line->match_category === null && $line->sfv_match_id === null
            && $line->match_exception_kind === null && $line->match_exception_label === null
            && $line->match_exception_reason === null;
    }

    public function validateLines(Tenant $tenant, Expense $expense, bool $paymentApproval = false): void
    {
        if (! $this->available()) return;
        $seen = [];
        foreach ($expense->activeLines()->orderBy('id')->get() as $line) {
            if ($paymentApproval && $this->unchangedLegacyLine($expense, $line)) continue;
            $values = $this->prepare($tenant, $expense, $line->only(['expense_type_id', 'active', ...self::FIELDS]), $line);
            if (! empty($values['sfv_match_id']) && ! empty($values['match_category'])) {
                $key = $values['sfv_match_id'].':'.$values['match_category'];
                if (isset($seen[$key])) $this->duplicate();
                $seen[$key] = true;
            }
        }
    }

    private function syncLocked(Tenant $tenant, Expense $expense, bool $validate, bool $paymentApproval): void
    {
        if (! $this->available()) return;
        if (! $expense->active || $expense->fresh('status')->status?->code === 'R') {
            $this->claims($tenant)->whereIn('expense_line_id', $expense->lines()->select('id'))->delete();
            return;
        }
        $lines = $expense->activeLines()->orderBy('id')->get();
        foreach ($lines as $line) {
            if ($validate && ! ($paymentApproval && $this->unchangedLegacyLine($expense, $line))) {
                $values = $this->prepare($tenant, $expense, $line->only(['expense_type_id', 'active', ...self::FIELDS]), $line);
                if ($line->match_category !== ($values['match_category'] ?? null)) $line->forceFill(['match_category' => $values['match_category']])->save();
            }
        }
        $this->claims($tenant)->whereIn('expense_line_id', $expense->lines()->select('id'))->delete();
        foreach ($lines as $line) {
            if (! $line->sfv_match_id || ! $line->match_category) continue;
            if ($this->claims($tenant)->where('sfv_match_id', $line->sfv_match_id)->where('category', $line->match_category)->exists()) $this->duplicate();
            $this->claims($tenant)->insert(['tenant_id' => $tenant->id, 'sfv_match_id' => $line->sfv_match_id, 'category' => $line->match_category, 'expense_line_id' => $line->id]);
        }
    }

    public function games(Account $actor, Tenant $tenant, int $expenseId, ?string $q = null, int $limit = 30): array
    {
        $service = app(ExpenseService::class);
        $expense = $service->visible($actor, $tenant)->findOrFail($expenseId);
        abort_unless($service->editable($actor, $tenant, $expense) || $service->editable($actor, $tenant, $expense, 'create'), 403);
        if (! $this->available()) return ['matches' => []];
        $q = mb_substr(trim((string) $q), 0, 120);
        [$schedule, $sfvTeamId] = $this->scopedMatches($tenant, $expense);
        $matches = $schedule
            ->when($q !== '', fn ($query) => $query->where(function ($query) use ($q) {
                $query->whereRaw('LOWER(m.title) LIKE ?', ['%'.mb_strtolower(str_replace(['%', '_'], ['\\%', '\\_'], $q)).'%']);
                if (ctype_digit($q)) $query->orWhere('m.match_id', $q)->orWhere('m.match_number', $q);
            }))->orderByDesc('m.starts_at')->limit(max(1, min(100, $limit)))
            ->get(['m.match_id', 'm.match_number', 'm.title', 'm.starts_at', 'm.team_a_id', 'm.team_b_id', 'm.host_name', 'm.guest_name', 'm.match_type']);
        if ($matches->isEmpty()) return ['matches' => []];
        $gameTypes = DB::connection('clubunio')->table('clubora.game_types')
            ->where('tenant_id', $tenant->id)->where('active', true)->pluck('code')->all();
        $claims = $this->claims($tenant)->whereIn('sfv_match_id', $matches->pluck('match_id'))->get()->groupBy('sfv_match_id');
        return ['matches' => $matches->map(fn ($m) => [
            'sfv_match_id' => (int) $m->match_id,
            'match_number' => $m->match_number ? (int) $m->match_number : null,
            'match_date' => $m->starts_at ? CarbonImmutable::parse($m->starts_at)->tz('Europe/Zurich')->toDateString() : null,
            'label' => trim(($m->starts_at ? CarbonImmutable::parse($m->starts_at)->tz('Europe/Zurich')->format('d.m.Y H:i').' · ' : '').$m->title).' · #'.($m->match_number ?: $m->match_id),
            'date' => $m->starts_at ? CarbonImmutable::parse($m->starts_at)->toIso8601String() : null,
            'team_season_id' => (int) $expense->team_season_id,
            'opponent' => match (true) {
                (int) $m->team_a_id === $sfvTeamId && (int) $m->team_b_id !== $sfvTeamId => trim((string) $m->guest_name) ?: null,
                (int) $m->team_b_id === $sfvTeamId && (int) $m->team_a_id !== $sfvTeamId => trim((string) $m->host_name) ?: null,
                default => null,
            },
            'game_type_code' => $this->gameTypeCode($m->match_type, $gameTypes),
            'occupied' => ['referee' => ($claims[$m->match_id] ?? collect())->contains('category', 'referee'), 'laundry' => ($claims[$m->match_id] ?? collect())->contains('category', 'laundry')],
        ])->all()];
    }

    private function gameTypeCode(?string $type, array $available): ?string
    {
        $code = match (mb_strtolower(trim((string) $type))) {
            '1', 'meisterschaft', 'meisterschaftsspiel', 'championnat', 'campionato' => 'M',
            '2', 'cup', 'cup-spiel', 'cupspiel', 'coupe', 'coppa' => 'C',
            '3', 'trainingsspiel', 'trainingsspiele', 'freundschaftsspiel', 'freundschaft', 'match amical', 'amichevole' => 'F',
            'turnier', 'tournoi', 'torneo' => 'T',
            default => null,
        };

        return in_array($code, $available, true) ? $code : null;
    }

    private function scopedMatches(Tenant $tenant, Expense $expense)
    {
        $db = DB::connection('clubunio');
        $team = $db->table('clubora.team_seasons as ts')->join('clubora.teams as t', fn ($j) => $j->on('t.id', '=', 'ts.team_id')->on('t.tenant_id', '=', 'ts.tenant_id'))
            ->join('clubora.seasons as s', fn ($j) => $j->on('s.id', '=', 'ts.season_id')->on('s.tenant_id', '=', 'ts.tenant_id'))
            ->where('ts.tenant_id', $tenant->id)->where('ts.id', $expense->team_season_id)->where('ts.season_id', $expense->season_id)
            ->where('ts.active', true)->where('t.active', true)->where('s.active', true)->first(['t.sfv_team_id', 's.starts_on', 's.ends_on']);
        $query = $db->table('clubora.sfv_schedule as m')->where('m.tenant_id', $tenant->id);
        if (! $team?->sfv_team_id || ! $team->starts_on || ! $team->ends_on) return [$query->whereRaw('1=0'), null];
        $query->where(fn ($q) => $q->where('m.team_a_id', $team->sfv_team_id)->orWhere('m.team_b_id', $team->sfv_team_id))
            ->where('m.starts_at', '>=', CarbonImmutable::parse($team->starts_on, 'Europe/Zurich')->toIso8601String())
            ->where('m.starts_at', '<', CarbonImmutable::parse($team->ends_on, 'Europe/Zurich')->addDay()->toIso8601String());
        return [$query, (int) $team->sfv_team_id];
    }

    private function claims(Tenant $tenant)
    {
        return DB::connection('clubunio')->table('clubora.expense_match_claims')->where('tenant_id', $tenant->id);
    }

    private function duplicate(): never
    {
        throw ExpenseMatchValidationException::forCode('expense_match_duplicate', trans('expense_match.duplicate'));
    }
}
