<?php

namespace App\ClubUnio\Services;

use Illuminate\Database\Eloquent\Builder;

/** Narrow an already authorized expense query; never grant access from filter IDs. */
final class ExpenseFilters
{
    public static function rules(): array
    {
        return ['member_id' => 'nullable|integer|min:1', 'team_season_id' => 'nullable|integer|min:1',
            'team_id' => 'nullable|integer|min:1', 'season_id' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:120'];
    }

    public function apply(Builder $query, int $tenant, array $filters): Builder
    {
        $model = $query->getModel();
        $query->where($model->qualifyColumn('tenant_id'), $tenant);
        foreach (['member_id', 'team_season_id', 'season_id'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($model->qualifyColumn($field), $filters[$field]);
            }
        }
        if (isset($filters['team_id']) && $filters['team_id'] !== '') {
            $query->whereIn($model->qualifyColumn('team_season_id'), $model->getConnection()->table('clubora.team_seasons')
                ->where('tenant_id', $tenant)->where('team_id', $filters['team_id'])->select('id'));
        }
        if (($search = trim($filters['q'] ?? '')) !== '') {
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(function (Builder $q) use ($tenant, $pattern) {
                $q->whereHas('teamSeason', fn ($t) => $t->where('tenant_id', $tenant)->whereLike('label', $pattern))
                    ->orWhereHas('member', fn ($m) => $m->where('tenant_id', $tenant)->where(fn ($names) => $names
                        ->whereLike('first_name', $pattern)->orWhereLike('last_name', $pattern)->orWhereLike('company', $pattern)));
            });
        }

        return $query;
    }

    /** Options come from the unfiltered authorized base, not editor/creation lookups. */
    public function options(Builder $visible, int $tenant): array
    {
        $model = $visible->getModel();
        $ids = fn ($field) => (clone $visible)->reorder()->select($model->qualifyColumn($field))
            ->where($model->qualifyColumn('tenant_id'), $tenant);
        $table = fn ($name) => $model->getConnection()->table('clubora.'.$name)->where('tenant_id', $tenant);
        $members = $table('members')->whereIn('id', $ids('member_id'))->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'company'])->map(fn ($m) => ['id' => (int) $m->id,
                'label' => trim($m->first_name.' '.$m->last_name) ?: (string) $m->company])->all();
        $teamSeasons = $table('team_seasons')->whereIn('id', $ids('team_season_id'))->orderBy('label')->orderBy('id')
            ->get(['id', 'label', 'team_id', 'season_id'])->map(fn ($t) => ['id' => (int) $t->id, 'label' => $t->label,
                'team_id' => (int) $t->team_id, 'season_id' => (int) $t->season_id])->all();
        $labels = fn ($rows, $table) => $rows->map(fn ($r) => ['id' => (int) $r->id,
            'label' => app(LookupTranslations::class)->label($table, $r, tenant: $tenant)])->all();

        return ['members' => $members, 'team_seasons' => $teamSeasons,
            'teams' => $labels($table('teams')->whereIn('id', array_column($teamSeasons, 'team_id'))->orderBy('name')->orderBy('id')->get(['id', 'name', 'tenant_id']), 'teams'),
            'seasons' => $labels($table('seasons')->whereIn('id', $ids('season_id'))->orderByDesc('name')->orderBy('id')->get(['id', 'name', 'tenant_id']), 'seasons'),
            'statuses' => $labels($table('expense_statuses')->whereIn('id', $ids('status_id'))->orderBy('name')->orderBy('id')->get(['id', 'name', 'tenant_id']), 'expense_statuses')];
    }
}
