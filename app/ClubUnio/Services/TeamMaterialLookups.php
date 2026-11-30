<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\TeamMaterialCategory;
use App\ClubUnio\Models\TeamMaterialCondition;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class TeamMaterialLookups
{
    public function model(string $kind): string
    {
        abort_unless(in_array($kind, ['category', 'condition'], true), 422);

        return $kind === 'category' ? TeamMaterialCategory::class : TeamMaterialCondition::class;
    }

    public function label($row): string
    {
        return app()->getLocale() === 'en' ? $row->name_en : $row->name_de;
    }

    public function options(Tenant $tenant, string $kind): array
    {
        return $this->model($kind)::where('tenant_id', $tenant->id)->where('active', true)->orderBy('name_de')->get()
            ->mapWithKeys(fn ($row) => [$row->id => $this->label($row)])->all();
    }

    public function allows(Account $actor, Tenant $tenant): bool
    {
        return config('clubunio-team-material.enabled') && in_array((int) $tenant->id, config('clubunio-team-material.tenant_ids', []), true)
            && $actor->fresh()?->active && ! $actor->api_only && ! request()->attributes->has('clubunio_impersonation')
            && app(ModulePermissionService::class)->allows($actor, $tenant, 'team_material', 'catalogs');
    }

    public function save(Account $actor, Tenant $tenant, string $kind, ?int $id, array $input): int
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $kind, $id, $input) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $kind, $id, $input) {
                abort_unless($this->allows($actor, $tenant), 403);
                $data = Validator::make($input, ['revision' => 'required|integer|min:0', 'code' => 'required|string|max:80|regex:/^[a-z][a-z0-9_]*$/D',
                    'name_de' => 'required|string|max:100', 'name_en' => 'required|string|max:100', 'active' => 'required|boolean'],
                    attributes: collect(['revision', 'code', 'name_de', 'name_en', 'active'])->mapWithKeys(fn ($k) => [$k => trans('team_material.'.$k)])->all())->validate();
                $model = $this->model($kind);
                $row = $id ? $model::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id) : new $model;
                if (($id ? $row->revision : 0) !== (int) $data['revision']) {
                    throw ValidationException::withMessages(['revision' => trans('team_material.stale')]);
                }
                if ($id) {
                    abort_unless($row->code === $data['code'], 409);
                }
                if ($model::where('tenant_id', $tenant->id)->where('code', $data['code'])->when($id, fn ($q) => $q->where('id', '<>', $id))->exists()) {
                    throw ValidationException::withMessages(['code' => trans('team_material.duplicate')]);
                }
                $before = $row->getAttributes();
                $row->forceFill(array_replace($data, ['tenant_id' => $tenant->id, 'revision' => (int) $data['revision'] + 1]))->save();
                DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                    'object_type' => 'team_material_'.$kind, 'object_id' => $row->id,
                    'before_value' => json_encode($before, JSON_THROW_ON_ERROR), 'after_value' => json_encode($row->getAttributes(), JSON_THROW_ON_ERROR)]);

                return $row->id;
            });
        });
    }
}
