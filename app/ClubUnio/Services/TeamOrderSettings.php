<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Setting, Team, Tenant};
use Illuminate\Support\Facades\{Crypt, DB, Validator};
use Illuminate\Validation\ValidationException;

final class TeamOrderSettings
{
    public const KEY = 'MY_TEAMS_DISPLAY_ORDER';

    public function canManage(?Account $actor, Tenant $tenant): bool
    {
        $actor = $actor?->fresh();
        return $actor && $actor->active && !$actor->api_only && $actor->tenants()->whereKey($tenant->id)->wherePivotIn('role', ['admin', 'office'])->exists()
            && app(ModulePermissionService::class)->allows($actor, $tenant, 'teams', 'update');
    }

    private function row(Tenant $tenant): ?Setting
    {
        return Setting::where('tenant_id', $tenant->id)->where('area', 'mobile')->where('key', self::KEY)->first();
    }

    private function ids(?Setting $row): array
    {
        if (!$row || !$row->enabled) return [];
        try { $ids = json_decode(Crypt::decryptString($row->encrypted_value), true, flags: JSON_THROW_ON_ERROR); }
        catch (\Throwable) { return []; }
        if (!is_array($ids) || !array_is_list($ids) || count($ids) > 5000
            || count(array_filter($ids, fn ($id) => is_int($id) && $id > 0)) !== count($ids)
            || count(array_unique($ids)) !== count($ids)) return [];
        return $ids;
    }

    public function positions(Tenant $tenant): array { return array_flip($this->ids($this->row($tenant))); }

    public function position(array $positions, int $teamId, string $name): int
    {
        return $positions[$teamId] ?? (count($positions) + TeamPresentationOrder::automaticTeamOrder($name));
    }

    public function snapshot(Tenant $tenant): array
    {
        $row = $this->row($tenant); $ids = $this->ids($row); $positions = array_flip($ids);
        $teams = Team::where('tenant_id', $tenant->id)->where('active', true)->orderBy('id')->get(['id', 'name']);
        $version = hash('sha256', json_encode([$row?->encrypted_value, $row?->enabled, $teams->toArray()], JSON_THROW_ON_ERROR));
        $teams = $teams->sort(function ($a, $b) use ($positions) {
            return ($this->position($positions, (int) $a->id, $a->name) <=> $this->position($positions, (int) $b->id, $b->name))
                ?: strnatcasecmp($a->name, $b->name) ?: ((int) $a->id <=> (int) $b->id);
        });
        return ['version' => $version, 'automatic' => !$ids,
            'teams' => $teams->map(fn ($team) => ['id' => (int) $team->id, 'name' => $team->name])->values()->all()];
    }

    public function save(Account $actor, Tenant $tenant, array $input): void
    {
        abort_unless($this->canManage($actor, $tenant), 403);
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $input) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canManage($actor, $tenant), 403);
            $data = Validator::make($input, ['version' => 'required|regex:/^[0-9a-f]{64}$/', 'automatic' => 'required|boolean',
                'ids' => 'present|array|max:5000', 'ids.*' => 'required|integer|min:1|distinct'])->validate();
            $before = $this->snapshot($tenant);
            abort_unless(hash_equals($before['version'], $data['version']), 409, __('Team list changed. Reload the order.'));
            $ids = array_map('intval', $data['ids']);
            $expected = array_column($before['teams'], 'id'); sort($expected); $actual = $ids; sort($actual);
            if (($data['automatic'] && $ids) || (!$data['automatic'] && $actual !== $expected)) {
                throw ValidationException::withMessages(['teams' => __('Invalid team order.')]);
            }
            $existing = $this->row($tenant);
            if (!$existing && !$ids) return;
            if ($existing && $existing->enabled) {
                try { if (Crypt::decryptString($existing->encrypted_value) === json_encode($ids, JSON_THROW_ON_ERROR)) return; }
                catch (\Throwable) { /* Repair invalid stored settings through this guarded action. */ }
            }
            $setting = $existing ?? new Setting;
            $setting->forceFill(['tenant_id' => $tenant->id, 'area' => 'mobile', 'key' => self::KEY,
                'label' => 'Team order in the app', 'value_type' => 'string', 'enabled' => true, 'is_secret' => false,
                'encrypted_value' => Crypt::encryptString(json_encode($ids, JSON_THROW_ON_ERROR))])->save();
            DB::connection('clubunio')->table('clubora.setting_changes')->insert(['tenant_id' => $tenant->id, 'setting_id' => $setting->id, 'actor_id' => $actor->id]);
        });
    }
}
