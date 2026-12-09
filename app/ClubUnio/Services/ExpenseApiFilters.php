<?php

namespace App\ClubUnio\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Opt-in integration for the shared /api/v1 workflow registry; no new endpoint or grants. */
final class ExpenseApiFilters
{
    public function apply(Builder $authorized, int $tenant, array $input): Builder
    {
        $allowed = ['member_id', 'team_season_id', 'team_id', 'season_id', 'status_id', 'active'];
        $data = Validator::make($input, ['filters' => 'sometimes|array', 'search' => 'nullable|string|max:200'])->validate();
        $filters = $data['filters'] ?? [];
        if (array_diff(array_keys($filters), $allowed)) {
            throw ValidationException::withMessages(['filters' => trans('expense_filters.invalid')]);
        }
        $filters = Validator::make($filters, array_fill_keys(array_diff($allowed, ['active']), 'sometimes|required|integer|min:1')
            + ['active' => 'sometimes|required|boolean'])->validate();
        $query = app(ExpenseFilters::class)->apply($authorized, $tenant, $filters + ['q' => $data['search'] ?? '']);
        foreach (['status_id', 'active'] as $field) {
            if (array_key_exists($field, $filters)) $query->where($query->getModel()->qualifyColumn($field), $filters[$field]);
        }

        return $query;
    }
}
