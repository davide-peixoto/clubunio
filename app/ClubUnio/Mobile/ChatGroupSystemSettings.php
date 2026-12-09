<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\{DB, Schema, Validator};

/** Explicit system-group mapping, never an implicit membership or profile grant. */
final class ChatGroupSystemSettings
{
    public function canConfigure(Account $actor, Tenant $tenant): bool
    {
        try {
            $this->authorize($actor, $tenant);
            return Schema::connection('clubunio')->hasTable('clubora.chat_board_functions');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return false;
        }
    }

    private function authorize(Account $actor, Tenant $tenant): void
    {
        abort_if(request()->attributes->has('clubunio_impersonation'), 403);
        $fresh = Account::whereKey($actor->id)->where('active', true)->where('api_only', false)->first();
        abort_unless($fresh, 403);
        $role = DB::connection('clubunio')->table('clubora.tenant_accounts')
            ->where('tenant_id', $tenant->id)->where('account_id', $fresh->id)->value('role');
        abort_unless(in_array($role, ['admin', 'office'], true), 403);
        app(ChatAccess::class)->enter($fresh, $tenant);
    }

    private function ready(): void
    {
        // Configuration must be possible BEFORE the tenant chat-group opt-in.
        abort_unless(Schema::connection('clubunio')->hasTable('clubora.chat_board_functions'), 503);
    }

    private function ids(Tenant $tenant): array
    {
        return DB::connection('clubunio')->table('clubora.chat_board_functions')->where('tenant_id', $tenant->id)
            ->orderBy('club_function_id')->pluck('club_function_id')->map(fn ($id) => (int) $id)->all();
    }

    private function fingerprint(Tenant $tenant, array $ids): string
    {
        return hash('sha256', json_encode([(int) $tenant->id, $ids], JSON_THROW_ON_ERROR));
    }

    private function projection(Tenant $tenant, array $ids): array
    {
        $choices = DB::connection('clubunio')->table('clubora.club_functions')
            ->where('tenant_id', $tenant->id)->where('active', true)->orderBy('name')->orderBy('id')
            ->get(['id', 'name'])->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name])->all();
        return ['function_ids' => $ids, 'choices' => $choices, 'fingerprint' => $this->fingerprint($tenant, $ids)];
    }

    public function snapshot(Account $actor, Tenant $tenant): array
    {
        $this->authorize($actor, $tenant);
        $this->ready();
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant) {
            Tenant::whereKey($tenant->id)->sharedLock()->firstOrFail();
            $this->authorize($actor, $tenant);
            return $this->projection($tenant, $this->ids($tenant));
        });
    }

    public function save(Account $actor, Tenant $tenant, array $input): array
    {
        $this->authorize($actor, $tenant);
        $this->ready();
        $data = Validator::make($input, [
            'fingerprint' => 'required|string|regex:/^[0-9a-f]{64}$/D',
            'function_ids' => 'present|array|max:500', 'function_ids.*' => 'required|integer|min:1|distinct',
        ])->validate();
        $selected = array_map('intval', $data['function_ids']);
        sort($selected, SORT_NUMERIC);
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $data, $selected) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Account::whereKey($actor->id)->sharedLock()->firstOrFail();
            app(ChatAccess::class)->authorizeWrite($actor, $tenant, 'view');
            $this->authorize($actor, $tenant);
            $db = DB::connection('clubunio');
            $db->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)
                ->where('account_id', $actor->id)->sharedLock()->firstOrFail();
            // Re-prove the role after obtaining its lock as well as the tenant lock.
            $this->authorize($actor, $tenant);
            $before = $this->ids($tenant);
            abort_unless($selected === $before || hash_equals($this->fingerprint($tenant, $before), $data['fingerprint']), 409,
                trans('club_chat_groups.settings_conflict'));
            $valid = $db->table('clubora.club_functions')->where('tenant_id', $tenant->id)
                ->where('active', true)->whereIn('id', $selected)->count();
            abort_unless($valid === count($selected), 422, trans('club_chat_groups.invalid_functions'));
            if ($selected === $before) return $this->projection($tenant, $before) + ['changed' => false];
            $db->table('clubora.chat_board_functions')->where('tenant_id', $tenant->id)->delete();
            if ($selected) $db->table('clubora.chat_board_functions')->insert(array_map(fn ($id) => [
                'tenant_id' => $tenant->id, 'club_function_id' => $id,
            ], $selected));
            $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'chat_board_functions', 'object_id' => $tenant->id,
                'before_value' => json_encode(['function_ids' => $before], JSON_THROW_ON_ERROR),
                'after_value' => json_encode(['function_ids' => $selected], JSON_THROW_ON_ERROR)]);
            return $this->projection($tenant, $selected) + ['changed' => true];
        });
    }
}
