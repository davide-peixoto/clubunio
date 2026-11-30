<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\MemberAccessService;
use Illuminate\Support\Facades\{Crypt, DB, Schema, Validator};

/** Group policy/metadata only. Messages and all message objects stay in ChatService. */
final class ChatGroups
{
    public const SYSTEMS = ['all_staff', 'sporting_leadership', 'board'];

    public function available(?Tenant $tenant = null): bool
    {
        return config('clubunio-chat-groups.enabled', false)
            && ($tenant === null || in_array((int) $tenant->id, array_map('intval', config('clubunio-chat-groups.tenant_ids', [])), true))
            && Schema::connection('clubunio')->hasTable('clubora.chat_groups');
    }

    private function table(Tenant $tenant, string $name = 'chat_groups')
    {
        return app(ChatService::class)->table($tenant, $name);
    }

    public function systemAllowed(Account $actor, Tenant $tenant, string $key): bool
    {
        if (!in_array($key, self::SYSTEMS, true)) return false;
        $role = $this->table($tenant, 'tenant_accounts')->where('account_id', $actor->id)->value('role');
        if (!$role) return false;
        if ($key !== 'board' && in_array($role, ['admin', 'office'], true)) return true;
        // Only approved SELF links, never a child's function through a parent login.
        $members = app(MemberAccessService::class)->currentMembers()->where('tenant_id', $tenant->id)
            ->whereIn('clubora.members.id', $this->table($tenant, 'account_member_links')->where('account_id', $actor->id)
                ->where('kind', 'self')->where('state', 'approved')->select('member_id'))->select('clubora.members.id');
        if ($key === 'board') {
            return $this->table($tenant, 'member_functions')->where('active', true)->whereIn('member_id', $members)
                ->whereIn('club_function_id', $this->table($tenant, 'chat_board_functions')->select('club_function_id'))
                ->whereIn('club_function_id', $this->table($tenant, 'club_functions')->where('active', true)->select('id'))->exists();
        }
        // Do not reuse a previously memoized season when proving a send or a push.
        foreach (array_keys(request()->attributes->all()) as $attribute) {
            if (str_starts_with($attribute, 'mobile.current_season.'.$tenant->id.'.')) request()->attributes->remove($attribute);
        }
        foreach ($key === 'all_staff' ? ['team_staff', 'technical_leads'] : ['technical_leads'] as $table) {
            $query = DB::connection('clubunio')->table('clubora.'.$table.' as assignment')
                ->join('clubora.team_seasons as ts', fn ($j) => $j->on('ts.tenant_id', '=', 'assignment.tenant_id')->on('ts.id', '=', 'assignment.team_season_id'))
                ->join('clubora.teams as t', fn ($j) => $j->on('t.tenant_id', '=', 'ts.tenant_id')->on('t.id', '=', 'ts.team_id'))
                ->where('assignment.tenant_id', $tenant->id)->where('assignment.active', true)
                ->where('ts.active', true)->where('t.active', true)->whereIn('assignment.member_id', $members);
            if ($table === 'team_staff') $query->where(fn ($q) => $q->whereNull('assignment.staff_function_id')
                ->orWhereIn('assignment.staff_function_id', $this->table($tenant, 'staff_functions')->where('active', true)->select('id')));
            if (app(MobileSeasonScope::class)->teams($query, $tenant, 'ts.season_id')->exists()) return true;
        }
        return false;
    }

    public function provision(Account $actor, Tenant $tenant): array
    {
        if (!$this->available($tenant)) return [];
        $ids = [];
        foreach (self::SYSTEMS as $key) {
            if (!$this->systemAllowed($actor, $tenant, $key)) continue;
            $chat = app(ChatService::class)->ensure($tenant, 'system', key: 'system:'.$key);
            $this->table($tenant)->insertOrIgnore(['tenant_id' => $tenant->id, 'conversation_id' => $chat->id, 'system_key' => $key]);
            $ids[] = (int) $chat->id;
        }
        return $ids;
    }

    public function allowed(Account $actor, Tenant $tenant, object $chat): bool
    {
        if (!$this->available($tenant)) return false;
        $group = $this->table($tenant)->where('conversation_id', $chat->id)->first();
        if (!$group) return false;
        if ($chat->kind === 'system') return $group->system_key && $this->systemAllowed($actor, $tenant, $group->system_key);
        return $group->system_key === null && $this->table($tenant, 'chat_memberships')->where('conversation_id', $chat->id)
            ->where('account_id', $actor->id)->whereNull('left_at')->exists();
    }

    public function writable(Tenant $tenant, object $chat): bool
    {
        return !in_array($chat->kind, ['group', 'system'], true)
            || $this->table($tenant)->where('conversation_id', $chat->id)->whereNull('archived_at')->exists();
    }

    public function moderator(Account $actor, Tenant $tenant, object $chat): bool
    {
        return $chat->kind === 'group' && $this->allowed($actor, $tenant, $chat)
            && $this->table($tenant, 'chat_memberships')->where('conversation_id', $chat->id)->where('account_id', $actor->id)
                ->whereNull('left_at')->where('group_moderator', true)->exists();
    }

    public function metadata(Account $actor, Tenant $tenant, object $chat): array
    {
        $row = $this->table($tenant)->where('conversation_id', $chat->id)->firstOrFail();
        return ['system_key' => $row->system_key, 'name' => $row->name, 'description' => $row->description,
            'image_attachment_id' => $row->image_attachment_id, 'revision' => (int) $row->revision,
            'archived' => $row->archived_at !== null,
            'can_download_image' => (bool) config('clubunio-mobile.uploads_enabled') && app(ChatAccess::class)->allows($actor, $tenant, 'download'),
            'can_upload_image' => $row->archived_at === null && (bool) config('clubunio-mobile.uploads_enabled')
                && app(ChatAccess::class)->allows($actor, $tenant, 'upload') && app(ChatAccess::class)->allows($actor, $tenant, 'send'),
            'can_manage' => $row->archived_at === null && $this->moderator($actor, $tenant, $chat)
                && app(ChatAccess::class)->allows($actor, $tenant, 'send')];
    }

    public function details(Account $actor, Tenant $tenant, int $id): array
    {
        $chat = app(ChatService::class)->chat($actor, $tenant, $id);
        abort_unless(in_array($chat->kind, ['system', 'group'], true), 404);
        $meta = $this->metadata($actor, $tenant, $chat);
        // No arbitrary account lookup or stale removed-member names in this projection.
        $people = $this->table($tenant, 'chat_memberships')->where('conversation_id', $id)->whereNull('left_at')->orderBy('account_id')->get();
        $accounts = Account::whereIn('id', $people->pluck('account_id'))->get()->keyBy('id');
        $meta['participants'] = [];
        foreach ($people as $person) {
            $candidate = $accounts[$person->account_id] ?? null;
            if (!$candidate || !app(ChatService::class)->allowed($candidate, $tenant, $chat)) continue;
            $meta['participants'][] = ['id' => (int) $candidate->id, 'name' => $candidate->display_name,
                'moderator' => (bool) $person->group_moderator];
        }
        return $meta;
    }

    public function contacts(Account $actor, Tenant $tenant, string $search = '', ?int $id = null): array
    {
        if ($id === null) app(ChatAccess::class)->authorize($actor, $tenant, 'create_group');
        else {
            $chat = app(ChatService::class)->chat($actor, $tenant, $id);
            abort_unless($this->moderator($actor, $tenant, $chat) && $this->writable($tenant, $chat), 403);
        }
        return app(ChatAccess::class)->contacts($actor, $tenant, $search);
    }

    private function participants(Account $actor, Tenant $tenant, array $ids): array
    {
        $accounts = Account::whereIn('id', $ids)->get()->keyBy('id');
        foreach ($ids as $id) {
            $candidate = $accounts[$id] ?? null;
            abort_unless($candidate && (int) $id !== (int) $actor->id
                && app(ChatAccess::class)->canContact($actor, $candidate, $tenant)
                && in_array((int) $id, array_column(app(ChatAccess::class)->contacts($actor, $tenant, $candidate->display_name), 'id'), true), 404);
            app(ChatAccess::class)->enter($candidate, $tenant);
        }
        return array_map('intval', $ids);
    }

    /** All group changes share tenant->conversation lock order with sends/delivery. */
    public function command(Account $actor, Tenant $tenant, string $action, array $input, ?int $id = null): array
    {
        abort_unless($this->available($tenant), 503);
        app(ChatAccess::class)->authorizeWrite($actor, $tenant, 'send');
        abort_unless(in_array($action, ['create', 'update', 'add', 'remove', 'moderator', 'leave', 'archive'], true), 404);
        if ($action === 'create') app(ChatAccess::class)->authorizeWrite($actor, $tenant, 'create_group');
        $data = Validator::make($input, ['command_id' => 'required|uuid', 'revision' => 'sometimes|required|integer|min:1',
            'name' => ($action === 'create' ? 'required' : 'sometimes|required').'|string|max:120',
            'description' => 'sometimes|nullable|string|max:1000', 'image_attachment_id' => 'sometimes|nullable|uuid',
            'participants' => ($action === 'create' || $action === 'add' ? 'required' : 'sometimes').'|array|min:1|max:100',
            'participants.*' => 'required|integer|min:1|distinct', 'account_id' => 'sometimes|required|integer|min:1',
            'moderator' => 'sometimes|required|boolean'], [], [])->validate();
        // Creation has no revision; all other commands require one independent of untrusted input.action.
        if ($action !== 'create') Validator::make($input, ['revision' => 'required|integer|min:1'])->validate();
        if ($action === 'create') abort_if(!empty($data['image_attachment_id']), 422);
        if (isset($data['name'])) abort_if(trim($data['name']) === '', 422, trans('club_chat_groups.invalid_name'));
        $hash = hash('sha256', json_encode([$action, $id, $data], JSON_THROW_ON_ERROR));
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $action, $data, $id, $hash) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(ChatAccess::class)->authorizeWrite($actor, $tenant, 'send');
            if ($action === 'create') app(ChatAccess::class)->authorizeWrite($actor, $tenant, 'create_group');
            $old = $this->table($tenant, 'chat_group_commands')->where('account_id', $actor->id)->where('command_id', $data['command_id'])->first();
            if ($old) {
                abort_unless($old->action === $action && hash_equals($old->content_hash, $hash), 409);
                // A retry may acknowledge a leave/remove without returning any private metadata.
                return ['id' => (int) $old->conversation_id, 'revision' => (int) $old->result_revision, 'replayed' => true];
            }
            if ($action === 'create') {
                $participants = $this->participants($actor, $tenant, $data['participants']);
                $chat = app(ChatService::class)->ensure($tenant, 'group', key: 'group:'.$actor->id.':'.$data['command_id']);
                $id = (int) $chat->id;
                $this->table($tenant)->insert(['tenant_id' => $tenant->id, 'conversation_id' => $id,
                    'name' => $data['name'], 'description' => $data['description'] ?? null, 'created_by' => $actor->id]);
                $this->join($tenant, $id, (int) $actor->id, true);
                foreach ($participants as $participant) $this->join($tenant, $id, $participant);
                $revision = 1;
            } else {
                $chat = app(ChatService::class)->chat($actor, $tenant, $id);
                abort_unless($chat->kind === 'group', 404);
                $group = $this->table($tenant)->where('conversation_id', $id)->lockForUpdate()->firstOrFail();
                abort_unless((int) $group->revision === (int) $data['revision'], 409, trans('club_chat_groups.conflict'));
                abort_if($group->archived_at && $action !== 'leave', 409, trans('club_chat_groups.archived'));
                if ($action !== 'leave') abort_unless($this->moderator($actor, $tenant, $chat), 403);
                $members = $this->table($tenant, 'chat_memberships')->where('conversation_id', $id)->whereNull('left_at');
                if ($action === 'add') {
                    $participants = $this->participants($actor, $tenant, $data['participants']);
                    $active = (clone $members)->pluck('account_id')->map(fn ($v) => (int) $v)->all();
                    abort_if(count(array_unique([...$active, ...$participants])) > 101, 422);
                    foreach ($participants as $participant) $this->join($tenant, $id, $participant);
                }
                if (in_array($action, ['remove', 'moderator', 'leave'], true)) {
                    $target = $action === 'leave' ? (int) $actor->id : (int) ($data['account_id'] ?? 0);
                    $person = (clone $members)->where('account_id', $target)->first();
                    abort_unless($person, 404);
                    if ($action === 'moderator') Validator::make($data, ['moderator' => 'required|boolean'])->validate();
                    $promote = $action === 'moderator' && $data['moderator'];
                    if ($promote) {
                        $candidate = Account::find($target);
                        abort_unless($candidate && app(ChatService::class)->allowed($candidate, $tenant, $chat)
                            && app(ChatAccess::class)->allows($candidate, $tenant, 'send'), 403);
                    }
                    if ($person->group_moderator && !$promote && !$group->archived_at) {
                        $others = (clone $members)->where('account_id', '<>', $target)->where('group_moderator', true)->pluck('account_id');
                        $valid = Account::whereIn('id', $others)->get()->contains(fn ($a) => app(ChatService::class)->allowed($a, $tenant, $chat)
                            && app(ChatAccess::class)->allows($a, $tenant, 'send'));
                        abort_unless($valid, 409, trans('club_chat_groups.last_moderator'));
                    }
                    (clone $members)->where('account_id', $target)->update($action === 'moderator'
                        ? ['group_moderator' => $promote] : ['left_at' => now()->toIso8601String(), 'group_moderator' => false]);
                }
                $changes = ['revision' => $revision = (int) $group->revision + 1];
                if ($action === 'update') foreach (['name', 'description', 'image_attachment_id'] as $field) {
                    if (!array_key_exists($field, $data)) continue;
                    if ($field === 'image_attachment_id' && $data[$field] !== null) {
                        app(ChatAttachments::class)->readyGroupImage($actor, $tenant, $id, $data[$field]);
                    }
                    $changes[$field] = $data[$field];
                }
                if ($action === 'archive') $changes['archived_at'] = now()->toIso8601String();
                $this->table($tenant)->where('conversation_id', $id)->update($changes);
                if (array_key_exists('image_attachment_id', $changes) && $group->image_attachment_id !== null
                    && $group->image_attachment_id !== $changes['image_attachment_id']) {
                    app(ChatAttachments::class)->releaseGroupImage($tenant, $id, $group->image_attachment_id);
                }
            }
            $this->table($tenant, 'chat_group_commands')->insert(['tenant_id' => $tenant->id, 'account_id' => $actor->id,
                'command_id' => $data['command_id'], 'conversation_id' => $id, 'action' => $action,
                'content_hash' => $hash, 'payload_encrypted' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)), 'result_revision' => $revision]);
            return ['id' => $id, 'revision' => $revision, 'replayed' => false];
        });
    }

    private function join(Tenant $tenant, int $chat, int $account, bool $moderator = false): void
    {
        $q = $this->table($tenant, 'chat_memberships')->where('conversation_id', $chat)->where('account_id', $account);
        if ((clone $q)->whereNull('left_at')->exists()) return;
        $latest = (int) ($this->table($tenant, 'chat_messages')->where('conversation_id', $chat)->max('id') ?? 0);
        $q->updateOrInsert(['tenant_id' => $tenant->id, 'conversation_id' => $chat, 'account_id' => $account],
            ['left_at' => null, 'joined_after' => $latest, 'read_message_id' => $latest, 'muted' => false, 'group_moderator' => $moderator]);
    }

    public function image(Account $actor, Tenant $tenant, int $id, bool $json = false)
    {
        abort_unless(config('clubunio-mobile.uploads_enabled'), 503);
        app(ChatAccess::class)->authorize($actor, $tenant, 'download');
        $chat = app(ChatService::class)->chat($actor, $tenant, $id);
        $imageId = $this->table($tenant)->where('conversation_id', $chat->id)->value('image_attachment_id');
        $row = $this->table($tenant, 'chat_attachments')->where('conversation_id', $id)->where('id', $imageId)
            ->where('state', 'clean')->where('mime_type', 'like', 'image/%')->firstOrFail();
        $bytes = Crypt::decryptString($row->bytes_encrypted);
        abort_unless(hash_equals($row->sha256, hash('sha256', $bytes)), 409);
        if ($json) return response()->json(['data' => ['mime' => $row->mime_type, 'bytes_base64' => base64_encode($bytes)]])->header('Cache-Control', 'private, no-store');
        return response($bytes)->header('Content-Type', $row->mime_type)->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff')->header('Content-Security-Policy', "sandbox; default-src 'none'");
    }
}
