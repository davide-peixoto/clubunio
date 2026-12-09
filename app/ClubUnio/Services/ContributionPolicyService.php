<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\ContributionPolicy;
use App\ClubUnio\Models\ContributionPrimaryTeam;
use App\ClubUnio\Models\ContributionTeamRate;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\TeamPlayer;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContributionPolicyService
{
    public function save(Account $actor, Tenant $tenant, string $model, ?int $id, array $input)
    {
        abort_unless(in_array($model, [ContributionPolicy::class, ContributionTeamRate::class, ContributionPrimaryTeam::class], true), 403);
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'contributions', $id ? 'update' : 'create');

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $model, $id, $input) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $record = $id ? $model::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id) : new $model;
            if ($id && (int) ($input['revision'] ?? 0) !== (int) $record->revision) {
                // Keep the revision error machine-readable and visible beside the season selector.
                throw ValidationException::withMessages([
                    'revision' => trans('contribution_basis.conflict'),
                    'season_id' => trans('contribution_basis.conflict'),
                ]);
            }
            $exists = fn (string $table) => Rule::exists('clubunio.clubora.'.$table, 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true));
            $rules = ['season_id' => ['required', 'integer', $exists('seasons')], 'active' => 'required|boolean',
                'revision' => $id ? 'required|integer|min:1' : 'nullable|integer|min:1'];
            if ($model === ContributionPolicy::class) {
                $rules += ['basis' => ['required', Rule::in(['birth_year', 'team'])],
                    'multiple_teams' => ['nullable', Rule::in(['primary_team', 'highest_contribution'])]];
            } else {
                $rules['team_season_id'] = ['required', 'integer', $exists('team_seasons')];
                $rules += $model === ContributionTeamRate::class
                    ? ['price_id' => ['required', 'integer', $exists('contribution_prices')]]
                    : ['member_id' => ['required', 'integer', Rule::exists('clubunio.clubora.members', 'id')
                        ->where(fn ($q) => $q->where('tenant_id', $tenant->id)->whereNull('archived_at'))]];
            }
            if (array_diff(array_keys($input), array_keys($rules))) {
                $this->fail('contribution', 'protected_fields');
            }
            $data = Validator::make($input, $rules, ['*' => trans('contribution_basis.invalid')])->validate();
            if ($id && (int) $record->season_id !== (int) $data['season_id']) {
                $this->fail('season_id', 'identity');
            }
            $identity = ['season_id' => $data['season_id']];
            if ($model !== ContributionPolicy::class) {
                TeamSeason::where('tenant_id', $tenant->id)->where('active', true)->where('season_id', $data['season_id'])->findOrFail($data['team_season_id']);
                $key = $model === ContributionTeamRate::class ? 'team_season_id' : 'member_id';
                $identity[$key] = $data[$key];
                if ($id && (int) $record->$key !== (int) $data[$key]) {
                    $this->fail($key, 'identity');
                }
                if ($model === ContributionPrimaryTeam::class && $data['active'] && ! TeamPlayer::where('tenant_id', $tenant->id)
                    ->where('member_id', $data['member_id'])->where('team_season_id', $data['team_season_id'])->where('active', true)->exists()) {
                    $this->fail('team_season_id', 'primary_missing');
                }
            }
            if ($model::where('tenant_id', $tenant->id)->where($identity)->where('id', '!=', $id ?? 0)->exists()) {
                $this->fail('season_id', 'duplicate');
            }
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'contributions', $id ? 'update' : 'create');
            if ((! $id && ! $data['active']) || ($id && (bool) $record->active !== (bool) $data['active'])) {
                app(ModulePermissionService::class)->authorize($actor, $tenant, 'contributions', $data['active'] ? 'restore' : 'deactivate');
            }
            unset($data['revision']);
            $before = $id ? $record->only(array_keys($data)) : null;
            $record->forceFill($data + ['tenant_id' => $tenant->id, 'revision' => $id ? $record->revision + 1 : 1])->save();
            DB::connection('clubunio')->table('clubora.object_changes')->insert([
                'tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => str($record->getTable())->afterLast('.')->toString(), 'object_id' => $record->id,
                'before_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
                'after_value' => json_encode($data, JSON_THROW_ON_ERROR),
            ]);

            return $record;
        });
    }

    public function snapshot(Tenant $tenant, int $seasonId, array $memberIds): array
    {
        $policy = ContributionPolicy::where('tenant_id', $tenant->id)->where('season_id', $seasonId)->where('active', true)->first();
        $team = $policy?->basis === 'team';

        return ['policy' => $policy,
            'rates' => $team ? ContributionTeamRate::where('tenant_id', $tenant->id)->where('season_id', $seasonId)->where('active', true)
                ->with(['price' => fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true), 'teamSeason.team'])->get() : collect(),
            'primaries' => $team ? ContributionPrimaryTeam::where('tenant_id', $tenant->id)->where('season_id', $seasonId)->where('active', true)
                ->whereIn('member_id', $memberIds)->get()->groupBy('member_id') : collect()];
    }

    public function teamBasis(Member $member, Collection $players, array $snapshot): array
    {
        $policy = $snapshot['policy'];
        if ($policy?->basis !== 'team') {
            return [];
        }
        $teams = $players->pluck('team_season_id')->unique()->sort()->values();
        if ($teams->isEmpty()) {
            $this->fail('contribution', 'no_players');
        }
        if ($teams->count() > 1 && ! in_array($policy->multiple_teams, ['primary_team', 'highest_contribution'], true)) {
            $this->fail('contribution', 'multiple_missing');
        }
        $selected = null;
        $primary = null;
        if ($teams->count() > 1 && $policy->multiple_teams === 'primary_team') {
            $primaries = $snapshot['primaries']->get($member->id, collect());
            if ($primaries->count() !== 1 || ! $teams->contains((int) $primaries->first()->team_season_id)) {
                $this->fail('contribution', 'primary_missing');
            }
            $primary = $primaries->sole();
            $selected = (int) $primary->team_season_id;
        }
        $candidates = collect();
        foreach ($selected !== null ? [$selected] : $teams as $teamId) {
            $matches = $snapshot['rates']->where('team_season_id', $teamId);
            if ($matches->count() !== 1 || ! $matches->first()->price) {
                $this->fail('contribution', 'rate_missing');
            }
            $candidates->push($matches->sole());
        }
        // Highest raw decimal tariff, stable team ID tie-break; exactly one invoice line.
        $amounts = $candidates->mapWithKeys(fn ($r) => [$r->id => $this->units((string) $r->price->amount)]);
        $rate = $candidates->sort(fn ($a, $b) => ($amounts[$b->id] <=> $amounts[$a->id])
            ?: ((int) $a->team_season_id <=> (int) $b->team_season_id))->first();

        return ['rule' => (object) ['id' => null, 'price_id' => $rate->price_id, 'price' => $rate->price],
            'metadata' => ['basis' => 'team', 'policy_id' => $policy->id, 'policy_revision' => $policy->revision,
                'multiple_teams' => $policy->multiple_teams, 'team_season_id' => $rate->team_season_id,
                'team_label' => $rate->teamSeason?->team?->name.' / '.$rate->teamSeason?->label,
                'team_rate_id' => $rate->id, 'team_rate_revision' => $rate->revision, 'teams' => $teams->all(),
                'primary_id' => $primary?->id, 'primary_revision' => $primary?->revision,
                'candidates' => $candidates->sortBy('team_season_id')->map(fn ($r) => [
                    $r->id, $r->revision, $r->team_season_id, $r->price_id, $r->price->revision,
                    (string) $r->price->amount, $r->price->bexio_article_id,
                ])->values()->all()]];
    }

    private function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => trans('contribution_basis.'.$key)]);
    }

    private function units(string $amount): int
    {
        if (! preg_match('/^(\d{1,12})(?:\.(\d{1,4}))?$/', $amount, $matches)) {
            $this->fail('contribution', 'invalid_amount');
        }

        return (int) $matches[1] * 10000 + (int) str_pad($matches[2] ?? '', 4, '0');
    }
}
