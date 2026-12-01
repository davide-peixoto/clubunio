<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\TeamMaterial;
use App\ClubUnio\Models\TeamMaterialEvent;
use App\ClubUnio\Models\TeamMaterialHandover;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class TeamMaterialService
{
    public function overview(Account $actor, Tenant $tenant, int $team): array
    {
        $access = app(TeamMaterialAccess::class);
        $assignment = $access->authorize($actor, $tenant, $team);

        return ['team_season_id' => $team, 'label' => $assignment->label,
            'lookups' => collect(['category', 'condition'])->mapWithKeys(fn ($kind) => [$kind => app(TeamMaterialLookups::class)->model($kind)::where('tenant_id', $tenant->id)->where('active', true)->get(['id', 'code', 'name_de', 'name_en'])->toArray()])->all(),
            'capabilities' => collect(TeamMaterialAccess::FUNCTIONS)->mapWithKeys(fn ($op) => [$op => $access->allows($actor, $tenant, $team, $op)])->all(),
            'members' => $access->members($tenant, $team)->orderBy('last_name')->get()->map(fn ($m) => ['id' => $m->id, 'name' => $m->display_name])->all(),
            'materials' => TeamMaterial::where('tenant_id', $tenant->id)->where('team_season_id', $team)->orderBy('category')->orderBy('article')
                ->get()->map(fn ($m) => $this->present($m))->all(),
            'carryover_targets' => TeamSeason::where('tenant_id', $tenant->id)->where('team_id', $assignment->team_id)->where('season_id', '<>', $assignment->season_id)
                ->where('active', true)->get()->filter(fn ($t) => $access->allows($actor, $tenant, $t->id, 'create'))->map(fn ($t) => ['id' => $t->id, 'name' => $t->label])->values()->all()];
    }

    public function present(TeamMaterial $material): array
    {
        $balances = $this->balances($material);

        return $material->only(['id', 'team_season_id', 'category_id', 'condition_id', 'category', 'article', 'quantity', 'size', 'number', 'condition', 'note', 'responsible_member_id', 'revision', 'copied_from_id'])
            + $balances + ['responsible_name' => $material->responsible?->display_name,
                'category_label' => $material->categoryLookup ? app(TeamMaterialLookups::class)->label($material->categoryLookup) : $material->category,
                'condition_label' => $material->conditionLookup ? app(TeamMaterialLookups::class)->label($material->conditionLookup) : $material->condition,
                'events' => TeamMaterialEvent::where('tenant_id', $material->tenant_id)->where('team_material_id', $material->id)->orderByDesc('id')->get()->toArray()];
    }

    public function balances(TeamMaterial $material): array
    {
        $events = TeamMaterialEvent::where('tenant_id', $material->tenant_id)->where('team_material_id', $material->id)->get();
        $lost = $events->where('operation', 'loss')->sum('quantity');
        $replaced = $events->where('operation', 'replacement')->sum('quantity');
        $handovers = TeamMaterialHandover::where('tenant_id', $material->tenant_id)->where('team_material_id', $material->id)->with('receipt')->get();
        $returns = DB::connection('clubunio')->table('clubora.material_returns')->where('tenant_id', $material->tenant_id)
            ->whereIn('receipt_id', $handovers->pluck('receipt_id'))->where('position', 1)->selectRaw('receipt_id, sum(quantity) as quantity')->groupBy('receipt_id')->pluck('quantity', 'receipt_id');
        $rows = $handovers->map(function ($h) use ($events, $returns) {
            $returned = (int) ($returns[$h->receipt_id] ?? 0);
            $lost = (int) $events->where('operation', 'loss')->where('handover_id', $h->id)->sum('quantity');
            $active = in_array($h->receipt?->state, ['issued', 'confirmed'], true);

            return ['id' => $h->id, 'receipt_id' => $h->receipt_id, 'member_id' => $h->member_id, 'member_name' => $h->receipt?->snapshot['member'] ?? null, 'quantity' => $h->quantity,
                'state' => $h->receipt?->state, 'returned' => $returned, 'lost' => $lost,
                'outstanding' => $active ? max(0, $h->quantity - $returned - $lost) : 0,
                'snapshot_hash' => $h->receipt?->snapshot_hash];
        });
        $effective = $material->quantity + $replaced - $lost;

        return ['effective_quantity' => $effective, 'lost' => (int) $lost, 'replaced' => (int) $replaced,
            'outstanding' => $rows->sum('outstanding'), 'available' => max(0, $effective - $rows->sum('outstanding')), 'handovers' => $rows];
    }

    public static function identity(array $data): string
    {
        return hash('sha256', json_encode(array_map(fn ($v) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $v))),
            [(string) $data['category_id'], $data['article'], $data['size'] ?? '', $data['number'] ?? '']), JSON_THROW_ON_ERROR));
    }

    private function validate(array $input, array $rules): array
    {
        return Validator::make($input, $rules, attributes: collect(array_keys($rules))->mapWithKeys(fn ($key) => [$key => trans('team_material.'.$key)])->all())->validate();
    }

    private function revision(TeamMaterial $material, int $revision): void
    {
        if ($material->revision !== $revision) {
            throw ValidationException::withMessages(['revision' => trans('team_material.stale')]);
        }
    }

    private function transaction(Account $actor, Tenant $tenant, int $team, string $operation, callable $callback): mixed
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $team, $operation, $callback) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(MaterialInventoryAccess::class)->guardLegacy($tenant);

            return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $team, $operation, $callback) {
                app(TeamMaterialAccess::class)->authorize($actor, $tenant, $team, $operation);

                return $callback();
            });
        });
    }

    public function save(Account $actor, Tenant $tenant, int $team, ?int $id, array $input): TeamMaterial
    {
        return $this->transaction($actor, $tenant, $team, $id ? 'update' : 'create', function () use ($actor, $tenant, $team, $id, $input) {
            $data = $this->validate($input, ['revision' => 'required|integer|min:0', 'category_id' => 'required|integer|min:1', 'condition_id' => 'required|integer|min:1', 'article' => 'required|string|max:200',
                'quantity' => 'required|integer|min:1|max:10000', 'size' => 'nullable|string|max:50', 'number' => 'nullable|string|max:50',
                'note' => 'nullable|string|max:3000', 'responsible_member_id' => 'nullable|integer|min:1']);
            $material = $id ? TeamMaterial::where('tenant_id', $tenant->id)->where('team_season_id', $team)->lockForUpdate()->findOrFail($id) : new TeamMaterial;
            if ($id) {
                $this->revision($material, (int) $data['revision']);
            } else {
                abort_unless((int) $data['revision'] === 0, 409);
                $material->forceFill(['tenant_id' => $tenant->id, 'team_season_id' => $team, 'revision' => 0]);
            }
            $before = $material->getAttributes();
            foreach (['category', 'condition'] as $kind) {
                $lookup = app(TeamMaterialLookups::class)->model($kind)::where('tenant_id', $tenant->id)->findOrFail($data[$kind.'_id']);
                abort_unless($lookup->active || ($id && (int) $material->{$kind.'_id'} === (int) $lookup->id), 409);
                $data[$kind] = $id && (int) $material->{$kind.'_id'} === (int) $lookup->id ? $material->{$kind} : $lookup->name_de;
            }
            $data['size'] = $data['size'] ?? '';
            $data['number'] = $data['number'] ?? '';
            $data['note'] = $data['note'] ?? '';
            $data['responsible_member_id'] = $data['responsible_member_id'] ?? null;
            if ($data['responsible_member_id']) {
                app(TeamMaterialAccess::class)->members($tenant, $team)->findOrFail($data['responsible_member_id']);
            }
            $identity = self::identity($data);
            if (TeamMaterial::where('tenant_id', $tenant->id)->where('team_season_id', $team)->where('identity_hash', $identity)->when($id, fn ($q) => $q->where('id', '<>', $id))->exists()) {
                throw ValidationException::withMessages(['article' => trans('team_material.duplicate')]);
            }
            if ($id && TeamMaterialEvent::where('tenant_id', $tenant->id)->where('team_material_id', $id)->whereIn('operation', ['issue', 'loss', 'damage', 'replacement', 'carryover'])->exists()) {
                abort_unless($identity === $material->identity_hash && (int) $data['quantity'] === $material->quantity && (int) $data['condition_id'] === (int) $material->condition_id, 409, trans('team_material.frozen'));
            }
            unset($data['revision']);
            $material->forceFill($data + ['identity_hash' => $identity]);
            $material->revision++;
            $material->save();
            $this->audit($actor, $tenant, $material, $id ? 'update' : 'create', ['before' => $before, 'after' => $material->getAttributes()]);

            return $material->refresh();
        });
    }

    public function act(Account $actor, Tenant $tenant, int $team, int $id, string $operation, array $input): array
    {
        abort_unless(in_array($operation, ['issue', 'return', 'loss', 'damage', 'replacement'], true), 422);

        return $this->transaction($actor, $tenant, $team, $operation, function () use ($actor, $tenant, $team, $id, $operation, $input) {
            $data = $this->validate($input, ['revision' => 'required|integer|min:1', 'command_key' => 'required|uuid', 'quantity' => 'required|integer|min:1|max:10000',
                'member_id' => ($operation === 'issue' ? 'required' : 'nullable').'|integer|min:1',
                'handover_id' => ($operation === 'return' ? 'required' : 'nullable').'|integer|min:1',
                'date' => (in_array($operation, ['issue', 'return']) ? 'required' : 'nullable').'|date_format:Y-m-d|before_or_equal:'.now('Europe/Zurich')->toDateString(),
                'condition' => ($operation === 'return' ? 'required' : 'nullable').'|string|max:500',
                'reason' => 'required|string|min:3|max:1000']);
            $material = TeamMaterial::where('tenant_id', $tenant->id)->where('team_season_id', $team)->lockForUpdate()->findOrFail($id);
            $hash = hash('sha256', json_encode([$id, $operation, $data], JSON_THROW_ON_ERROR));
            $existing = TeamMaterialEvent::where('tenant_id', $tenant->id)->where('command_key', $data['command_key'])->first();
            if ($existing) {
                abort_unless((int) $existing->actor_id === (int) $actor->id && hash_equals($existing->command_hash, $hash), 409);

                return $this->present($material);
            }
            $this->revision($material, (int) $data['revision']);
            $balances = $this->balances($material);
            $quantity = (int) $data['quantity'];
            $handover = null;
            if (! empty($data['handover_id'])) {
                $handover = TeamMaterialHandover::where('tenant_id', $tenant->id)->where('team_material_id', $id)->lockForUpdate()->findOrFail($data['handover_id']);
            }
            if ($operation === 'issue') {
                abort_unless(! $handover && $quantity <= $balances['available'], 409, trans('team_material.excess'));
                app(TeamMaterialAccess::class)->members($tenant, $team)->findOrFail($data['member_id']);
                $handover = new TeamMaterialHandover;
                $handover->forceFill(['tenant_id' => $tenant->id, 'team_material_id' => $id, 'member_id' => $data['member_id'], 'quantity' => $quantity])->save();
                $scope = new TeamMaterialReceiptScope($handover->id);
                $receipts = app(MaterialReceiptService::class);
                $receipt = $receipts->save($actor, $tenant, null, ['revision' => 0, 'member_id' => $data['member_id'],
                    'title' => $material->article, 'handover_on' => $data['date'], 'note' => $data['reason'],
                    'items' => [$scope->item($material, $quantity)]], $scope);
                $handover->forceFill(['receipt_id' => $receipt->id])->save();
                $receipts->transition($actor, $tenant, $receipt->id, $receipt->revision, 'issue', [], $scope);
            } elseif ($operation === 'return') {
                abort_unless($handover, 422);
                app(MaterialReturnService::class)->book($actor, $tenant, $handover->receipt_id, 1,
                    ['quantity' => $quantity, 'returned_on' => $data['date'], 'condition' => $data['condition']], $data['command_key'], new TeamMaterialReceiptScope($handover->id));
            } elseif (in_array($operation, ['loss', 'damage'], true)) {
                $limit = $handover ? $balances['handovers']->firstWhere('id', $handover->id)['outstanding'] : $balances['available'];
                abort_unless($quantity <= $limit, 409, trans('team_material.excess'));
            } else {
                abort_unless(! $handover && $quantity <= $balances['lost'] - $balances['replaced'], 409, trans('team_material.excess'));
            }
            $material->revision++;
            $material->save();
            $this->audit($actor, $tenant, $material, $operation, $data, $quantity, $handover?->id, $hash);

            return $this->present($material->refresh());
        });
    }

    private function audit(Account $actor, Tenant $tenant, TeamMaterial $material, string $operation, array $data, int $quantity = 0, ?int $handover = null, ?string $hash = null): void
    {
        $event = new TeamMaterialEvent;
        $event->forceFill(['tenant_id' => $tenant->id, 'team_material_id' => $material->id, 'actor_id' => $actor->id,
            'operation' => $operation, 'quantity' => $quantity, 'handover_id' => $handover, 'command_key' => $data['command_key'] ?? null,
            'command_hash' => $hash, 'data' => $data + ['revision_after' => $material->revision], 'created_at' => now()])->save();
        DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'object_type' => 'team_materials', 'object_id' => $material->id,
            'after_value' => json_encode(['event_id' => $event->id, 'operation' => $operation, 'revision' => $material->revision], JSON_THROW_ON_ERROR)]);
    }

    public function preview(Account $actor, Tenant $tenant, int $source, int $target): array
    {
        $access = app(TeamMaterialAccess::class);
        $from = $access->authorize($actor, $tenant, $source);
        $access->authorize($actor, $tenant, $source, 'carryover');
        $to = $access->authorize($actor, $tenant, $target, 'carryover');
        $access->authorize($actor, $tenant, $target, 'create');
        abort_unless((int) $from->team_id === (int) $to->team_id && (int) $from->season_id !== (int) $to->season_id, 422);
        $targets = TeamMaterial::where('tenant_id', $tenant->id)->where('team_season_id', $target)->orderBy('id')->get();
        $rows = TeamMaterial::where('tenant_id', $tenant->id)->where('team_season_id', $source)->orderBy('id')->get()->map(function ($m) use ($targets) {
            $balance = $this->balances($m);

            return ['id' => $m->id, 'article' => $m->article, 'revision' => $m->revision, 'quantity' => $balance['effective_quantity'],
                'category' => app(TeamMaterialLookups::class)->label($m->categoryLookup), 'size' => $m->size, 'number' => $m->number,
                'condition' => app(TeamMaterialLookups::class)->label($m->conditionLookup),
                'lookup_revisions' => [$m->categoryLookup->revision, $m->conditionLookup->revision],
                'blocked' => ! $m->categoryLookup->active || ! $m->conditionLookup->active ? 'inactive_lookup' : ($targets->contains('identity_hash', $m->identity_hash) ? 'duplicate' : ($balance['outstanding'] > 0 ? 'open_handovers' : ($balance['effective_quantity'] < 1 ? 'empty' : null)))];
        })->all();

        return ['source' => $source, 'target' => $target, 'rows' => $rows,
            'token' => hash('sha256', json_encode([$source, $target, $rows, $targets->map->only(['id', 'revision', 'identity_hash'])->all()], JSON_THROW_ON_ERROR))];
    }

    public function carryover(Account $actor, Tenant $tenant, int $source, int $target, string $token): array
    {
        return $this->transaction($actor, $tenant, $target, 'carryover', function () use ($actor, $tenant, $source, $target, $token) {
            $preview = $this->preview($actor, $tenant, $source, $target);
            abort_unless(hash_equals($preview['token'], $token), 409, trans('team_material.stale'));
            $created = [];
            foreach ($preview['rows'] as $row) {
                if ($row['blocked']) {
                    continue;
                }
                $original = TeamMaterial::where('tenant_id', $tenant->id)->findOrFail($row['id']);
                $values = $original->only(['category_id', 'condition_id', 'article', 'size', 'number', 'note', 'responsible_member_id']);
                if ($values['responsible_member_id'] && ! app(TeamMaterialAccess::class)->members($tenant, $target)->whereKey($values['responsible_member_id'])->exists()) {
                    $values['responsible_member_id'] = null;
                }
                $copy = $this->save($actor, $tenant, $target, null, $values + ['quantity' => $row['quantity'], 'revision' => 0]);
                $copy->forceFill(['copied_from_id' => $original->id])->save();
                $this->audit($actor, $tenant, $copy, 'carryover', ['source_id' => $original->id, 'preview_token' => $token]);
                $created[] = $copy->id;
            }

            return ['created' => $created, 'skipped' => count($preview['rows']) - count($created)];
        });
    }
}
