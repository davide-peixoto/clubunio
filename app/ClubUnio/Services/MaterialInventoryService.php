<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, MaterialReceipt, Member, TeamSeason, Tenant};
use Illuminate\Support\Facades\{DB, Schema, Validator};

/** Tenant-serialized custody ledger; balances are projections, movements and receipts are evidence. */
class MaterialInventoryService
{
    public function table(Tenant $tenant, string $table)
    {
        return DB::connection('clubunio')->table('clubora.inventory_'.$table)->where('tenant_id', $tenant->id);
    }

    public function workspace(Account $actor, Tenant $tenant, array $filters = []): array
    {
        $access = app(MaterialInventoryAccess::class);
        $caps = $access->capabilities($actor, $tenant);
        abort_unless($caps['view'], 403);
        $locations = $this->table($tenant, 'locations')->whereIn('id', $access->locationIds($actor, $tenant))
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('id', $id))
            ->when($filters['team_season_id'] ?? null, fn ($q, $id) => $q->where('team_season_id', $id))
            ->when($filters['member_id'] ?? null, fn ($q, $id) => $q->where('member_id', $id))->get();
        $ids = $locations->pluck('id')->all();
        $balances = $this->table($tenant, 'balances')->whereIn('location_id', $ids)
            ->when($filters['article_id'] ?? null, fn ($q, $id) => $q->where('article_id', $id))->get();
        $global = $access->capabilities($actor, $tenant, false)['view'];
        $articles = $this->table($tenant, 'articles')->when(! $global, fn ($q) => $q->whereIn('id', $balances->pluck('article_id')))->orderBy('name')->get();
        $sets = $this->table($tenant, 'dress_sets')->when(! $global, fn ($q) => $q->whereIn('id', $articles->pluck('dress_set_id')->filter()))->orderBy('name')->get();
        $page = max(1, min(100000, (int) ($filters['page'] ?? 1)));
        $movements = $this->table($tenant, 'movements')->where(fn ($q) => $q->whereIn('from_location_id', $ids)->orWhereIn('to_location_id', $ids))
            ->when($filters['article_id'] ?? null, fn ($q, $id) => $q->where('article_id', $id))->orderByDesc('id')->offset(($page - 1) * 50)->limit(51)->get();
        $commandKeys = $this->table($tenant, 'commands')->whereIn('id', $movements->pluck('command_id'))->pluck('command_key', 'id');
        $teamIds = $locations->pluck('team_season_id')->filter()->all();
        $staffTeamIds = $global ? [] : app(TeamMaterialAccess::class)->teams($actor, $tenant)->pluck('id')->all();
        if (! $global) $teamIds = array_unique(array_merge($teamIds, $staffTeamIds));
        $teams = TeamSeason::where('tenant_id', $tenant->id)->when(! $global, fn ($q) => $q->whereIn('id', $teamIds))->get();
        $memberIds = $locations->pluck('member_id')->merge($locations->pluck('accountable_member_id'))->filter()->all();
        if (! $global) {
            $memberIds = array_merge($memberIds, $access->representedDocuments($actor, $tenant)->pluck('id')->all());
            foreach ($staffTeamIds as $team) $memberIds = array_merge($memberIds, app(TeamMaterialAccess::class)->members($tenant, $team)->pluck('id')->all());
        }
        $members = Member::where('tenant_id', $tenant->id)->whereNull('archived_at')->when(! $global, fn ($q) => $q->whereIn('id', $memberIds))->get();
        $lookups = [];
        $lookupRows = $this->table($tenant, 'lookups')->orderBy('id')->get()->groupBy('kind');
        foreach (['kinds','groups','conditions','dress_variants'] as $kind) {
            $lookups[$kind] = ($lookupRows[$kind] ?? collect())->map(fn ($v) =>
                ['id' => (int) $v->id, 'revision' => (int) $v->revision, 'kind' => $v->kind, 'code' => $v->code, 'name' => (app()->getLocale() === 'en' ? $v->name_en : $v->name_de) ?: $v->name_de,
                    'name_de' => $v->name_de, 'name_en' => $v->name_en, 'active' => (bool) $v->active])->all();
        }
        return ['capabilities' => $caps, 'articles' => $articles->map(fn ($r) => $this->dto($r))->all(),
            'dress_sets' => $sets->map(fn ($r) => $this->dto($r))->all(), 'locations' => $locations->map(fn ($r) => $this->dto($r))->all(),
            'balances' => $balances->map(fn ($r) => $this->dto($r))->all(),
            'movements' => $movements->take(50)->map(fn ($r) => $this->movementDto($r, $ids, $commandKeys[$r->command_id] ?? null))->all(),
            'legacy_review' => $caps['chief'] ? $this->table($tenant, 'legacy_reviews')->orderBy('id')->get()->map(fn ($r) => $this->dto($r))->all() : [],
            'lookups' => $lookups, 'members' => $members->map(fn ($m) => ['id' => $m->id, 'name' => $m->display_name])->all(),
            'teams' => $teams->map(fn ($t) => ['id' => $t->id, 'name' => $t->label, 'season_id' => $t->season_id])->all(),
            'historical_receipts' => $this->historicalReceipts($actor, $tenant),
            'pagination' => ['page' => $page, 'has_more' => $movements->count() > 50]];
    }

    public function saveLookup(Account $actor, Tenant $tenant, ?int $id, array $input): array
    {
        return $this->command($actor, $tenant, 'lookup', $input, function ($command) use ($tenant, $id, $input) {
            $data = Validator::make($input, ['kind' => 'required|in:kinds,groups,conditions,dress_variants',
                'code' => ['required','string','max:60','regex:/^[a-z][a-z0-9_]*$/D'], 'name_de' => 'required|string|max:150',
                'name_en' => 'required|string|max:150', 'active' => 'sometimes|boolean'])->validate();
            $data += ['active' => true];
            if ($data['kind'] === 'conditions' && ! $data['active']) {
                abort_if($this->table($tenant, 'balances')->where('condition_code', $data['code'])->where('quantity', '>', 0)->exists(),
                    409, trans('material_inventory.condition_in_use'));
            }
            if ($id) {
                $before = $this->row($tenant, 'lookups', $id);
                abort_unless($before->kind === $data['kind'] && $before->code === $data['code'], 409);
            }
            abort_if($this->table($tenant, 'lookups')->where('kind', $data['kind'])->where('code', $data['code'])
                ->when($id, fn ($q) => $q->where('id', '<>', $id))->exists(), 409);
            return $this->save($tenant, 'lookups', $id, $input['revision'], $data);
        }, 'manage', ['id' => $id]);
    }

    public function saveArticle(Account $actor, Tenant $tenant, ?int $id, array $input): array
    {
        $rules = ['name' => 'required|string|max:200', 'kind_code' => 'required|string|max:60', 'group_code' => 'required|string|max:60',
            'size' => 'nullable|string|max:50', 'number' => 'nullable|string|max:50', 'unit' => 'sometimes|string|max:50',
            'tracking' => 'required|in:quantity,individual', 'dress_set_id' => 'nullable|integer|min:1', 'print_overrides' => 'sometimes|array', 'active' => 'sometimes|boolean'];
        return $this->command($actor, $tenant, 'article', $input, function ($command) use ($actor, $tenant, $id, $input, $rules) {
            $data = Validator::make($input, $rules)->validate();
            $this->lookup($tenant, 'kinds', $data['kind_code']); $this->lookup($tenant, 'groups', $data['group_code']);
            if ($data['dress_set_id'] ?? null) $this->row($tenant, 'dress_sets', $data['dress_set_id']);
            $data += ['size' => '', 'number' => '', 'unit' => 'piece', 'dress_set_id' => null, 'active' => true];
            foreach (['size','number'] as $key) $data[$key] ??= '';
            $data['print_overrides'] = json_encode($this->prints($data['print_overrides'] ?? []), JSON_THROW_ON_ERROR);
            if ($id) {
                $before = $this->row($tenant, 'articles', $id);
                if ($before->tracking !== $data['tracking']) abort_if($this->table($tenant, 'balances')->where('article_id', $id)->where('quantity', '>', 0)->exists(), 409);
            }
            return $this->save($tenant, 'articles', $id, $input['revision'], $data);
        }, 'manage', ['id' => $id]);
    }

    public function saveDressSet(Account $actor, Tenant $tenant, ?int $id, array $input): array
    {
        return $this->command($actor, $tenant, 'dress_set', $input, function ($command) use ($tenant, $id, $input) {
            $data = Validator::make($input, ['name' => 'required|string|max:200', 'team_season_id' => 'nullable|integer|min:1',
                'variant_code' => 'required|string|max:60', 'color' => 'nullable|string|max:150', 'manufacturer' => 'nullable|string|max:150',
                'edition' => 'nullable|string|max:150', 'prints' => 'sometimes|array', 'active' => 'sometimes|boolean'])->validate();
            $this->lookup($tenant, 'dress_variants', $data['variant_code']);
            if ($data['team_season_id'] ?? null) TeamSeason::where('tenant_id', $tenant->id)->findOrFail($data['team_season_id']);
            $data += ['team_season_id' => null, 'color' => '', 'manufacturer' => '', 'edition' => '', 'active' => true];
            foreach (['color','manufacturer','edition'] as $key) $data[$key] ??= '';
            $data['prints'] = json_encode($this->prints($data['prints'] ?? []), JSON_THROW_ON_ERROR);
            return $this->save($tenant, 'dress_sets', $id, $input['revision'], $data);
        }, 'manage', ['id' => $id]);
    }

    public function saveLocation(Account $actor, Tenant $tenant, ?int $id, array $input): array
    {
        return $this->command($actor, $tenant, 'location', $input, function ($command) use ($actor, $tenant, $id, $input) {
            $data = Validator::make($input, ['name' => 'required|string|max:200', 'kind' => 'required|in:warehouse,team,member,repair',
                'team_season_id' => 'nullable|integer|min:1', 'member_id' => 'nullable|integer|min:1',
                'accountable_member_id' => 'nullable|integer|min:1', 'active' => 'sometimes|boolean'])->validate();
            $data += ['team_season_id' => null, 'member_id' => null, 'accountable_member_id' => null, 'active' => true];
            if ($data['kind'] === 'team') {
                abort_unless($data['team_season_id'] && $data['accountable_member_id'] && ! $data['member_id'], 422);
            } elseif ($data['kind'] === 'member') {
                abort_unless($data['member_id'] && ! $data['accountable_member_id'], 422);
            } else abort_if($data['team_season_id'] || $data['member_id'] || $data['accountable_member_id'], 422);
            if ($data['team_season_id']) TeamSeason::where('tenant_id', $tenant->id)->findOrFail($data['team_season_id']);
            foreach (['member_id','accountable_member_id'] as $key) if ($data[$key]) Member::where('tenant_id', $tenant->id)->whereNull('archived_at')->findOrFail($data[$key]);
            if ($data['kind'] === 'member' && $data['team_season_id']) abort_unless(app(TeamMaterialAccess::class)->members($tenant, $data['team_season_id'])->whereKey($data['member_id'])->exists(), 422);
            if (! app(MaterialInventoryAccess::class)->capabilities($actor, $tenant, false)['manage']) {
                abort_unless($data['kind'] === 'member' && $data['team_season_id'], 403);
                app(TeamMaterialAccess::class)->authorize($actor, $tenant, $data['team_season_id'], 'issue');
                abort_if($id !== null, 403);
            }
            if ($id) {
                $before = $this->row($tenant, 'locations', $id);
                foreach (['kind','team_season_id','member_id','accountable_member_id'] as $key) abort_unless((string) $before->$key === (string) $data[$key], 409);
            }
            return $this->save($tenant, 'locations', $id, $input['revision'], $data);
        }, null, ['id' => $id]);
    }

    public function receive(Account $actor, Tenant $tenant, array $input): array
    {
        return $this->command($actor, $tenant, 'receive', $input, function ($command) use ($actor, $tenant, $input) {
            $data = $this->movementInput($input);
            $to = $this->row($tenant, 'locations', (int) ($input['to_location_id'] ?? 0));
            abort_unless($to->kind === 'warehouse', 422);
            return $this->move($actor, $tenant, $command, 'receive', $data, null, $to);
        }, 'manage');
    }

    public function transfer(Account $actor, Tenant $tenant, array $input): array
    {
        if (array_key_exists('items', $input)) return $this->transferBundle($actor, $tenant, $input);
        return $this->transferOperation($actor, $tenant, $input, 'transfer');
    }

    /** One atomic multi-size dress handover, one shared acknowledgement, no copied stock. */
    public function transferBundle(Account $actor, Tenant $tenant, array $input): array
    {
        $operation = isset($input['dress_set_id']) ? 'dress_transfer' : 'transfer_bundle';
        return $this->command($actor, $tenant, $operation, $input, function ($command) use ($actor, $tenant, $input, $operation) {
            $data = Validator::make($input, ['items' => 'required|array|min:1|max:100',
                'items.*' => 'array:article_id,quantity,condition_code,to_condition_code',
                'items.*.article_id' => 'required|integer|min:1', 'items.*.quantity' => 'required|integer|min:1|max:10000',
                'items.*.condition_code' => 'required|string|max:60', 'items.*.to_condition_code' => 'sometimes|string|max:60',
                'note' => 'nullable|string|max:3000'])->validate();
            $buckets = [];
            foreach ($data['items'] as $index => $item) {
                $bucket = json_encode([(int) $item['article_id'], $item['condition_code']], JSON_THROW_ON_ERROR);
                if (isset($buckets[$bucket])) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items.'.$index.'.condition_code' => trans('material_inventory.duplicate_bucket'),
                    ]);
                }
                $buckets[$bucket] = true;
            }
            $from = $this->row($tenant, 'locations', (int) ($input['from_location_id'] ?? 0));
            $to = $this->row($tenant, 'locations', (int) ($input['to_location_id'] ?? 0));
            $ids = []; $balanceIds = [];
            if (isset($input['dress_set_id'])) {
                Validator::make($input, ['dress_set_id' => 'required|integer|min:1'])->validate();
                $set = $this->row($tenant, 'dress_sets', $input['dress_set_id']);
                abort_unless($set->active, 409);
            }
            foreach ($data['items'] as $item) {
                if (isset($input['dress_set_id'])) abort_unless((int) $this->row($tenant, 'articles', $item['article_id'])->dress_set_id === (int) $input['dress_set_id'], 422);
                $result = $this->move($actor, $tenant, $command, 'transfer', $item + ['note' => $data['note'] ?? ''], $from, $to, false);
                $ids[] = $result['id']; $balanceIds = array_merge($balanceIds, $result['balance_ids']);
            }
            $receipt = null;
            if (in_array($to->kind, ['member','team'], true)) {
                $scope = new MaterialInventoryReceiptScope($ids[0]);
                $record = app(MaterialReceiptService::class)->save($actor, $tenant, null, $scope->payload($tenant), $scope);
                $this->table($tenant, 'movements')->whereIn('id', $ids)->update(['receipt_id' => $record->id]);
                $receipt = app(MaterialReceiptService::class)->transition($actor, $tenant, $record->id, $record->revision, 'issue', [], $scope)->id;
            }
            return ['id' => $command, 'operation' => $operation, 'revision' => 1, 'receipt_id' => $receipt,
                'movement_ids' => $ids, 'balance_ids' => array_values(array_unique($balanceIds))];
        });
    }

    public function transferDressSet(Account $actor, Tenant $tenant, array $input): array
    {
        Validator::make($input, ['dress_set_id' => 'required|integer|min:1', 'lines' => 'required|array|min:1|max:100'])->validate();
        $input['items'] = $input['lines'];
        unset($input['lines']);
        return $this->transferBundle($actor, $tenant, $input);
    }

    public function returnMaterial(Account $actor, Tenant $tenant, array $input): array
    {
        return $this->transferOperation($actor, $tenant, $input, 'return');
    }

    private function transferOperation(Account $actor, Tenant $tenant, array $input, string $operation): array
    {
        return $this->command($actor, $tenant, $operation, $input, function ($command) use ($actor, $tenant, $input, $operation) {
            $data = $this->movementInput($input);
            $from = $this->row($tenant, 'locations', (int) ($input['from_location_id'] ?? 0));
            $to = $this->row($tenant, 'locations', (int) ($input['to_location_id'] ?? 0));
            if ($operation === 'return') abort_unless(in_array($to->kind, ['warehouse','repair','team'], true), 422);
            return $this->move($actor, $tenant, $command, $operation, $data, $from, $to);
        });
    }

    public function dispose(Account $actor, Tenant $tenant, array $input): array
    {
        return $this->command($actor, $tenant, 'dispose', $input, function ($command) use ($actor, $tenant, $input) {
            $extra = Validator::make($input, ['disposition' => 'required|in:write_off,destroy,lost', 'reason' => 'required|string|min:3|max:3000'])->validate();
            $data = $this->movementInput($input); $data['note'] = $extra['reason'];
            return $this->move($actor, $tenant, $command, $extra['disposition'], $data, $this->row($tenant, 'locations', (int) ($input['from_location_id'] ?? 0)), null);
        }, 'dispose');
    }

    public function stocktake(Account $actor, Tenant $tenant, array $input): array
    {
        return $this->command($actor, $tenant, 'stocktake', $input, function ($command) use ($actor, $tenant, $input) {
            $data = Validator::make($input, ['article_id' => 'required|integer|min:1', 'location_id' => 'required|integer|min:1',
                'condition_code' => 'required|string|max:60', 'counted_quantity' => 'required|integer|min:0|max:1000000',
                'balance_revision' => 'required|integer|min:0', 'reason' => 'required|string|min:3|max:3000'])->validate();
            $this->lookup($tenant, 'conditions', $data['condition_code']);
            $this->row($tenant, 'articles', $data['article_id']);
            $location = $this->row($tenant, 'locations', $data['location_id']);
            $this->openLocation($tenant, $location);
            $balance = $this->table($tenant, 'balances')->where('article_id', $data['article_id'])->where('location_id', $location->id)->where('condition_code', $data['condition_code'])->lockForUpdate()->first();
            abort_unless((int) ($balance->revision ?? 0) === (int) $data['balance_revision'], 409, trans('material_inventory.stale'));
            $diff = (int) $data['counted_quantity'] - (int) ($balance->quantity ?? 0);
            if (! $diff) return ['id' => $command, 'operation' => 'stocktake', 'revision' => 1, 'receipt_id' => null, 'balance_ids' => $balance ? [(int) $balance->id] : []];
            return $this->move($actor, $tenant, $command, $diff > 0 ? 'stocktake_in' : 'stocktake_out',
                $data + ['quantity' => abs($diff), 'note' => $data['reason']], $diff < 0 ? $location : null, $diff > 0 ? $location : null);
        }, 'inventory');
    }

    public function closeSeason(Account $actor, Tenant $tenant, array $input): array
    {
        return $this->command($actor, $tenant, 'season_close', $input, function ($command) use ($actor, $tenant, $input) {
            $data = Validator::make($input, ['season_id' => 'required|integer|min:1', 'target_season_id' => 'nullable|integer|min:1|different:season_id',
                'transfers' => 'sometimes|array|max:500', 'transfers.*.from_location_id' => 'required|integer|min:1|distinct',
                'transfers.*.to_location_id' => 'required|integer|min:1', 'reason' => 'required|string|min:3|max:3000'])->validate();
            $db = DB::connection('clubunio');
            $db->table('clubora.seasons')->where('tenant_id', $tenant->id)->where('id', $data['season_id'])->firstOrFail();
            if ($data['target_season_id'] ?? null) $db->table('clubora.seasons')->where('tenant_id', $tenant->id)->where('id', $data['target_season_id'])->firstOrFail();
            abort_if($this->table($tenant, 'season_closures')->where('season_id', $data['season_id'])->exists(), 409);
            $movements = [];
            foreach ($data['transfers'] ?? [] as $transfer) {
                $from = $this->row($tenant, 'locations', $transfer['from_location_id']);
                $to = $this->row($tenant, 'locations', $transfer['to_location_id']);
                abort_unless((int) $from->team_season_id > 0, 422);
                $team = TeamSeason::where('tenant_id', $tenant->id)->findOrFail($from->team_season_id);
                abort_unless((int) $team->season_id === (int) $data['season_id'], 422);
                if ($to->kind !== 'warehouse') {
                    abort_unless($to->team_season_id && ($data['target_season_id'] ?? null), 422);
                    $target = TeamSeason::where('tenant_id', $tenant->id)->findOrFail($to->team_season_id);
                    abort_unless((int) $target->season_id === (int) $data['target_season_id'] && (int) $target->team_id === (int) $team->team_id, 422);
                    abort_unless($to->kind === $from->kind && (int) $to->member_id === (int) $from->member_id, 422);
                }
                foreach ($this->table($tenant, 'balances')->where('location_id', $from->id)->where('quantity', '>', 0)->get() as $balance) {
                    $result = $this->move($actor, $tenant, $command, 'season_transfer', (array) $balance + ['note' => $data['reason']], $from, $to);
                    $movements[] = $result['id'];
                }
            }
            $sourceTeams = TeamSeason::where('tenant_id', $tenant->id)->where('season_id', $data['season_id'])->pluck('id');
            $sourceLocations = $this->table($tenant, 'locations')->whereIn('team_season_id', $sourceTeams)->pluck('id');
            abort_if($this->table($tenant, 'balances')->whereIn('location_id', $sourceLocations)->where('quantity', '>', 0)->exists(), 409, trans('material_inventory.outstanding'));
            $id = $this->table($tenant, 'season_closures')->insertGetId(['tenant_id' => $tenant->id, 'season_id' => $data['season_id'],
                'target_season_id' => $data['target_season_id'] ?? null, 'command_id' => $command, 'reason' => $data['reason']]);
            return ['id' => $id, 'operation' => 'season_close', 'revision' => 1, 'movement_ids' => $movements];
        }, 'season_close');
    }

    public function command(Account $actor, Tenant $tenant, string $operation, array $input, callable $work, ?string $right = null, array $binding = []): array
    {
        Validator::make($input, ['command_key' => 'required|uuid', 'revision' => 'required|integer|min:0'])->validate();
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $operation, $input, $work, $right, $binding) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            return app(MaterialInventoryAccess::class)->fresh(function () use ($actor, $tenant, $operation, $input, $work, $right, $binding) {
                $access = app(MaterialInventoryAccess::class);
                $caps = $access->capabilities($actor, $tenant);
                abort_unless($caps['view'] && ! request()->attributes->has('clubunio_impersonation'), 403);
                if ($right) abort_unless($caps[$right] ?? false, 403);
                if ($operation === 'reconcile') abort_unless($caps['chief'], 403);
                if ($operation === 'confirm_receipt') {
                    $receipt = $this->receipt($actor, $tenant, (int) $binding['receipt_id']);
                    abort_unless($access->documentSigners($actor->fresh(), $tenant)
                        ->whereKey($receipt['snapshot']['member_id'])->exists(), 403);
                }
                if (in_array($operation, ['transfer','transfer_bundle','dress_transfer','return'], true)) $access->authorizeTransfer($actor, $tenant,
                    $this->row($tenant, 'locations', (int) ($input['from_location_id'] ?? 0)), $this->row($tenant, 'locations', (int) ($input['to_location_id'] ?? 0)));
                if ($operation === 'location' && ! $caps['manage']) {
                    abort_unless(($input['kind'] ?? null) === 'member' && ($input['team_season_id'] ?? null) && ! ($binding['id'] ?? null), 403);
                    app(TeamMaterialAccess::class)->authorize($actor, $tenant, $input['team_season_id'], 'issue');
                }
                if (! in_array($operation, ['article','dress_set','location','lookup','reconcile','confirm_receipt'], true)) abort_unless((int) $input['revision'] === 0, 409);
                $hash = hash('sha256', json_encode($this->canonical([$input, $binding]), JSON_THROW_ON_ERROR));
                $existing = $this->table($tenant, 'commands')->where('command_key', $input['command_key'])->first();
                if ($existing) {
                    abort_unless((int) $existing->actor_id === (int) $actor->id && $existing->operation === $operation && hash_equals($existing->payload_hash, $hash) && $existing->result, 409);
                    return json_decode($existing->result, true, flags: JSON_THROW_ON_ERROR);
                }
                $command = $this->table($tenant, 'commands')->insertGetId(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                    'command_key' => $input['command_key'], 'operation' => $operation, 'payload_hash' => $hash]);
                $result = $work($command);
                $this->table($tenant, 'commands')->where('id', $command)->update(['result' => json_encode($result, JSON_THROW_ON_ERROR)]);
                return $result;
            });
        });
    }

    private function canonical(array $data): array
    {
        if (! array_is_list($data)) ksort($data);
        foreach ($data as &$value) if (is_array($value)) $value = $this->canonical($value);
        return $data;
    }

    public function row(Tenant $tenant, string $table, int $id): object
    {
        return $this->table($tenant, $table)->where('id', $id)->lockForUpdate()->firstOrFail();
    }

    private function lookup(Tenant $tenant, string $kind, string $code): void
    {
        abort_unless($this->table($tenant, 'lookups')->where('kind', $kind)->where('code', $code)->where('active', true)->exists(), 422, trans('material_inventory.lookup'));
    }

    private function prints(array $prints): array
    {
        $rules = [];
        foreach (['front','back','sleeve','shorts'] as $position) {
            $rules[$position] = 'sometimes|array:sponsor,text,color,edition';
            foreach (['sponsor','text','color','edition'] as $field) $rules[$position.'.'.$field] = 'sometimes|nullable|string|max:200';
        }
        abort_if(array_diff(array_keys($prints), ['front','back','sleeve','shorts']) !== [], 422);
        return Validator::make($prints, $rules)->validate();
    }

    private function save(Tenant $tenant, string $table, ?int $id, int $revision, array $data): array
    {
        if ($id) {
            $record = $this->row($tenant, $table, $id);
            abort_unless((int) $record->revision === $revision, 409, trans('material_inventory.stale'));
            $this->table($tenant, $table)->where('id', $id)->update($data + ['revision' => $revision + 1]);
        } else {
            abort_unless($revision === 0, 409);
            $id = $this->table($tenant, $table)->insertGetId($data + ['tenant_id' => $tenant->id, 'revision' => 1]);
        }
        return $this->dto($this->row($tenant, $table, $id));
    }

    private function movementInput(array $input): array
    {
        return Validator::make($input, ['article_id' => 'required|integer|min:1', 'quantity' => 'required|integer|min:1|max:1000000',
            'condition_code' => 'required|string|max:60', 'to_condition_code' => 'sometimes|string|max:60', 'note' => 'nullable|string|max:3000'])->validate();
    }

    private function openLocation(Tenant $tenant, object $location): void
    {
        abort_unless($location->active, 409);
        if ($location->team_season_id) {
            $team = TeamSeason::where('tenant_id', $tenant->id)->findOrFail($location->team_season_id);
            abort_if($this->table($tenant, 'season_closures')->where('season_id', $team->season_id)->exists(), 409, trans('material_inventory.closed'));
        }
    }

    public function move(Account $actor, Tenant $tenant, int $command, string $operation, array $data, ?object $from, ?object $to, bool $createReceipt = true): array
    {
        abort_unless(DB::connection('clubunio')->transactionLevel() > 0, 409);
        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        $journal = $this->row($tenant, 'commands', $command);
        abort_unless((int) $journal->actor_id === (int) $actor->id && $journal->result === null, 403);
        $caps = app(MaterialInventoryAccess::class)->capabilities($actor, $tenant);
        $right = match ($operation) {
            'receive' => 'manage', 'write_off','destroy','lost' => 'dispose',
            'stocktake_in','stocktake_out','reconcile' => 'inventory', 'season_transfer' => 'season_close', default => null,
        };
        if ($right) abort_unless($caps[$right] ?? false, 403);
        else { abort_unless($from && $to, 403); app(MaterialInventoryAccess::class)->authorizeTransfer($actor, $tenant, $from, $to); }
        abort_unless($caps['view'] && ! request()->attributes->has('clubunio_impersonation'), 403);
        $article = $this->row($tenant, 'articles', $data['article_id']);
        abort_unless($article->active && (int) $data['quantity'] > 0, 409);
        if ($from) $this->openLocation($tenant, $from);
        if ($to) $this->openLocation($tenant, $to);
        abort_if($from && $to && (int) $from->id === (int) $to->id, 422);
        $this->lookup($tenant, 'conditions', $data['condition_code']);
        $targetCondition = $data['to_condition_code'] ?? $data['condition_code'];
        $this->lookup($tenant, 'conditions', $targetCondition);
        $balanceIds = [];
        if ($from) $balanceIds[] = $this->adjust($tenant, $article->id, $from->id, $data['condition_code'], -$data['quantity']);
        if ($article->tracking === 'individual') {
            abort_unless((int) $data['quantity'] === 1, 422);
            if ($to) abort_if($this->table($tenant, 'balances')->where('article_id', $article->id)->sum('quantity') > 0, 409, trans('material_inventory.individual'));
        }
        if ($to) $balanceIds[] = $this->adjust($tenant, $article->id, $to->id, $targetCondition, $data['quantity']);
        $set = $article->dress_set_id ? $this->dto($this->row($tenant, 'dress_sets', $article->dress_set_id)) : null;
        $articleDto = $this->dto($article);
        $snapshot = ['article' => $articleDto, 'dress_set' => $set, 'effective_prints' => array_replace_recursive($set['prints'] ?? [], $articleDto['print_overrides']),
            'from' => $from ? $this->dto($from) : null, 'to' => $to ? $this->dto($to) : null,
            'condition_code' => $data['condition_code'], 'to_condition_code' => $targetCondition, 'note' => $data['note'] ?? '',
            'actor_id' => $actor->id, 'quantity' => (int) $data['quantity']];
        $id = $this->table($tenant, 'movements')->insertGetId(['tenant_id' => $tenant->id, 'command_id' => $command,
            'operation' => $operation, 'article_id' => $article->id, 'quantity' => $data['quantity'], 'from_location_id' => $from?->id,
            'to_location_id' => $to?->id, 'condition_code' => $data['condition_code'], 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
        $receipt = null;
        if ($createReceipt && $to && in_array($to->kind, ['team','member'], true) && in_array($operation, ['transfer','season_transfer'], true)) {
            $scope = new MaterialInventoryReceiptScope($id);
            $payload = $scope->payload($tenant);
            $service = app(MaterialReceiptService::class);
            $record = $service->save($actor, $tenant, null, $payload, $scope);
            $this->table($tenant, 'movements')->where('id', $id)->update(['receipt_id' => $record->id]);
            $receipt = $service->transition($actor, $tenant, $record->id, $record->revision, 'issue', [], $scope)->id;
        }
        return ['id' => $id, 'operation' => $operation, 'revision' => 1, 'receipt_id' => $receipt, 'balance_ids' => $balanceIds];
    }

    private function adjust(Tenant $tenant, int $article, int $location, string $condition, int $delta): int
    {
        $query = $this->table($tenant, 'balances')->where('article_id', $article)->where('location_id', $location)->where('condition_code', $condition);
        $row = $query->lockForUpdate()->first();
        $quantity = (int) ($row->quantity ?? 0) + $delta;
        abort_if($quantity < 0 || $quantity > 1000000, 409, trans('material_inventory.stock'));
        if ($row) {
            $query->update(['quantity' => $quantity, 'revision' => (int) $row->revision + 1]);
            return (int) $row->id;
        }
        return $query->insertGetId(['tenant_id' => $tenant->id, 'article_id' => $article, 'location_id' => $location,
            'condition_code' => $condition, 'quantity' => $quantity, 'revision' => 1]);
    }

    public function dto(object $row): array
    {
        $data = (array) $row;
        foreach (['prints','print_overrides','snapshot','details'] as $key) if (isset($data[$key]) && is_string($data[$key])) $data[$key] = json_decode($data[$key], true, flags: JSON_THROW_ON_ERROR);
        foreach (['id','revision','article_id','dress_set_id','team_season_id','member_id','accountable_member_id','location_id','quantity','from_location_id','to_location_id','receipt_id','source_id'] as $key) if (isset($data[$key])) $data[$key] = (int) $data[$key];
        if (isset($data['active'])) $data['active'] = (bool) $data['active'];
        unset($data['tenant_id'], $data['command_id']);
        return $data;
    }

    private function movementDto(object $row, array $visibleLocations, ?string $commandKey): array
    {
        $data = $this->dto($row);
        $data['command_key'] = $commandKey;
        // A personal recipient can see their copy of the evidence, not another custody owner's identity.
        foreach (['from','to'] as $side) {
            if (isset($data['snapshot'][$side]['id']) && ! in_array((int) $data['snapshot'][$side]['id'], array_map('intval', $visibleLocations), true)) $data['snapshot'][$side] = null;
        }
        unset($data['snapshot']['actor_id']);
        return $data;
    }

    public function receiptIds(Account $actor, Tenant $tenant): array
    {
        if (! app(MaterialInventoryAccess::class)->canEnter($actor, $tenant)) return [];
        $ids = app(MaterialInventoryAccess::class)->locationIds($actor, $tenant);
        $new = $this->table($tenant, 'movements')->whereNotNull('receipt_id')->whereIn('to_location_id', $ids)->distinct()->pluck('receipt_id')->map(fn ($id) => (int) $id)->all();
        return array_values(array_unique(array_merge($new, $this->historicalReceiptIds($actor, $tenant))));
    }

    public function historicalReceiptIds(Account $actor, Tenant $tenant, string $source = 'receipt'): array
    {
        $access = app(MaterialInventoryAccess::class);
        abort_unless(in_array($source, ['receipt','legacy'], true), 422);
        $table = $source === 'legacy' ? 'legacy_material_receipts' : 'material_receipts';
        if (! Schema::connection('clubunio')->hasTable('clubora.'.$table)) return [];
        if (! $access->canEnter($actor, $tenant)) return [];
        $query = DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id', $tenant->id);
        if ($source === 'receipt') $query->whereNotIn('id', $this->table($tenant, 'movements')->whereNotNull('receipt_id')->select('receipt_id'));
        if (! $access->capabilities($actor, $tenant, false)['view']) {
            $members = $access->representedDocuments($actor, $tenant)->pluck('id')->all();
            $receipts = [];
            if ($source === 'receipt' && Schema::connection('clubunio')->hasTable('clubora.team_material_handovers')) {
                $teams = app(TeamMaterialAccess::class)->teams($actor, $tenant)->pluck('id')->all();
                $receipts = DB::connection('clubunio')->table('clubora.team_material_handovers as h')
                    ->join('clubora.team_materials as m', fn ($j) => $j->on('m.id','h.team_material_id')->on('m.tenant_id','h.tenant_id'))
                    ->where('h.tenant_id', $tenant->id)->whereIn('m.team_season_id', $teams)->whereNotNull('h.receipt_id')->pluck('h.receipt_id')->all();
            }
            $query->where(fn ($q) => $q->whereIn('member_id', $members)->orWhereIn('id', $receipts));
        }
        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function historicalReceipts(Account $actor, Tenant $tenant): array
    {
        $rows = [];
        foreach (['receipt' => 'material_receipts','legacy' => 'legacy_material_receipts'] as $source => $table) {
            $ids = $this->historicalReceiptIds($actor, $tenant, $source);
            if (! $ids) continue;
            foreach (DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id', $tenant->id)->whereIn('id', $ids)->orderByDesc('id')->get() as $record) {
                $rows[] = ['id' => (int) $record->id, 'source' => $source, 'title' => $record->title,
                    'member_id' => (int) $record->member_id, 'state' => $source === 'legacy' ? $record->source_state : $record->state,
                    'revision' => $source === 'legacy' ? null : (int) $record->revision, 'pdf_available' => $source === 'legacy' || $record->snapshot !== null];
            }
        }
        return $rows;
    }

    public function historicalReceiptPdf(Account $actor, Tenant $tenant, string $source, int $id, bool $original = false)
    {
        abort_unless(in_array($id, $this->historicalReceiptIds($actor, $tenant, $source), true), 404);
        if ($source === 'legacy') return app(LegacyMaterialReceiptService::class)->pdf($actor, $tenant, $id, true, $original);
        return app(MaterialReceiptService::class)->pdf($actor, $tenant, $id, true);
    }

    public function receipt(Account $actor, Tenant $tenant, int $id): array
    {
        abort_unless(in_array($id, $this->receiptIds($actor, $tenant), true), 404);
        $receipt = MaterialReceipt::where('tenant_id', $tenant->id)->findOrFail($id);
        $can = $receipt->state === 'issued' && app(MaterialInventoryAccess::class)->documentSigners($actor->fresh(), $tenant)->whereKey($receipt->member_id)->exists();
        return ['id' => $receipt->id, 'revision' => $receipt->revision, 'state' => $receipt->state, 'snapshot' => $receipt->snapshot,
            'snapshot_hash' => $receipt->snapshot_hash, 'confirmed_at' => $receipt->confirmed_at?->toIso8601String(), 'can_confirm' => $can];
    }

    public function receiptPdf(Account $actor, Tenant $tenant, int $id)
    {
        $this->receipt($actor, $tenant, $id);
        return app(MaterialReceiptService::class)->pdf($actor, $tenant, $id, true);
    }

    public function confirmReceipt(Account $actor, Tenant $tenant, int $id, array $input): array
    {
        return $this->command($actor, $tenant, 'confirm_receipt', $input, function ($command) use ($actor, $tenant, $id, $input) {
            $record = $this->receipt($actor, $tenant, $id);
            abort_unless($record['can_confirm'], 403);
            app(MaterialReceiptService::class)->transition($actor, $tenant, $id, (int) $input['revision'], 'confirm', $input);
            return $this->receipt($actor, $tenant, $id);
        }, null, ['receipt_id' => $id]);
    }
}
