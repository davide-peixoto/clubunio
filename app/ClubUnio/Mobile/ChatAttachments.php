<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class ChatAttachments
{
    private function service(): ChatService { return app(ChatService::class); }
    private function enabled(): void { abort_unless(config('clubunio-mobile.uploads_enabled'), 503); }

    public function stage(Account $actor, Tenant $tenant, int $chat, string $clientId, UploadedFile $file): array
    {
        app(ChatAccess::class)->authorize($actor, $tenant, 'upload');
        app(ChatAccess::class)->authorize($actor, $tenant, 'send');
        $this->enabled(); $s = $this->service(); $s->chat($actor, $tenant, $chat, true);
        Validator::make(['client_id' => $clientId, 'file' => $file],
            ['client_id' => 'required|uuid', 'file' => 'required|file|max:5120|mimetypes:application/pdf,image/jpeg,image/png,image/webp'])->validate();
        $bytes = $file->get(); $size = strlen($bytes);
        abort_unless($size > 0 && $size <= 5242880, 422);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        abort_unless($ext, 422);
        if ($mime === 'application/pdf') {
            abort_unless(str_starts_with($bytes, '%PDF-') && str_contains(substr($bytes, -2048), '%%EOF'), 422);
        } else {
            $image = @getimagesizefromstring($bytes);
            abort_unless($image && $image[0] <= 10000 && $image[1] <= 10000 && $image[0] * $image[1] <= 25000000, 422);
        }
        $sha = hash('sha256', $bytes);
        $old = $s->table($tenant, 'chat_attachments')->where('account_id', $actor->id)->where('client_id', $clientId)->first();
        if ($old) {
            $metadata = $this->filename($old->filename_encrypted);
            abort_unless((int) $old->conversation_id === $chat
                && hash_equals($metadata['source_sha256'] ?? $old->sha256, $sha), 409);
            return ['id' => $old->id, 'state' => $old->state];
        }
        $sourceSha = $sha;
        if ($mime !== 'application/pdf') {
            $normalized = app(ChatImageCompression::class)->normalize($bytes, $mime);
            $bytes = $normalized['bytes']; $mime = $normalized['mime']; $ext = $normalized['extension'];
            $size = strlen($bytes); $sha = hash('sha256', $bytes);
            abort_unless($size <= ChatImageCompression::MAX_BYTES, 422);
        }
        $held = $s->table($tenant, 'chat_attachments')->whereNotNull('bytes_encrypted');
        abort_if((clone $held)->count() >= 100 || (int) (clone $held)->sum('byte_count') + $size > 104857600, 429);
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', $name), 0, 120);
        $name = preg_replace('/\.[^.]*$/u', '', $name).'.'.$ext;
        $id = (string) Str::uuid();
        $s->table($tenant, 'chat_attachments')->insert(['id' => $id, 'tenant_id' => $tenant->id, 'conversation_id' => $chat,
            'account_id' => $actor->id, 'client_id' => $clientId, 'filename_encrypted' => Crypt::encryptString($mime === 'application/pdf'
                ? $name : json_encode(['v' => 1, 'name' => $name, 'source_sha256' => $sourceSha], JSON_THROW_ON_ERROR)),
            'bytes_encrypted' => Crypt::encryptString($bytes), 'sha256' => $sha, 'byte_count' => $size, 'mime_type' => $mime,
            'state' => 'quarantine', 'created_at' => now()->toIso8601String()]);
        return ['id' => $id, 'state' => 'quarantine'];
    }

    public function owned(Account $actor, Tenant $tenant, string $id): object
    {
        app(ChatAccess::class)->authorize($actor, $tenant, 'upload');
        app(ChatAccess::class)->authorize($actor, $tenant, 'send');
        $this->enabled(); $s = $this->service();
        $row = $s->table($tenant, 'chat_attachments')->where('id', $id)->where('account_id', $actor->id)->firstOrFail();
        $s->chat($actor, $tenant, (int) $row->conversation_id, true);
        return $row;
    }

    public function scanBytes(object $row): array
    {
        abort_unless($row->state === 'quarantine' && $row->bytes_encrypted, 409);
        $bytes = Crypt::decryptString($row->bytes_encrypted);
        abort_unless(strlen($bytes) === (int) $row->byte_count && hash_equals($row->sha256, hash('sha256', $bytes)), 409);
        return app(MalwareScanner::class)->scan($bytes);
    }

    public function finishScan(Account $actor, Tenant $tenant, string $id, array $verdict): array
    {
        // Scanner I/O already happened outside the transaction. Re-read its state
        // under the lifecycle lock so a late verdict cannot overwrite cleanup/binding.
        return $this->duringLifecycle($tenant, function () use ($actor, $tenant, $id, $verdict) {
            $row = $this->owned($actor, $tenant, $id);
            if ($row->state !== 'quarantine') { return ['id' => $id, 'state' => $row->state]; }
            abort_unless(isset($verdict['clean'], $verdict['version']) && is_bool($verdict['clean']), 503);
            $state = $verdict['clean'] ? 'clean' : 'rejected';
            $data = ['state' => $state, 'scanner_version' => mb_substr($verdict['version'], 0, 160), 'scanned_at' => now()->toIso8601String()];
            if (! $verdict['clean']) { $data['bytes_encrypted'] = null; }
            $this->service()->table($tenant, 'chat_attachments')->where('id', $id)->update($data);
            return ['id' => $id, 'state' => $state];
        });
    }

    public function ready(Account $actor, Tenant $tenant, int $chat, string $id): object
    {
        $row = $this->cleanOwned($actor, $tenant, $chat, $id);
        abort_if($this->groupImage($tenant, $id), 409, trans('club_chat_groups.attachment_in_use'));
        return $row;
    }

    public function readyGroupImage(Account $actor, Tenant $tenant, int $chat, string $id): object
    {
        $row = $this->cleanOwned($actor, $tenant, $chat, $id);
        abort_unless(in_array($row->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true), 422);
        return $row;
    }

    private function cleanOwned(Account $actor, Tenant $tenant, int $chat, string $id): object
    {
        $row = $this->owned($actor, $tenant, $id);
        abort_unless((int) $row->conversation_id === $chat && $row->state === 'clean' && ! $row->message_id && $row->bytes_encrypted, 409);
        return $row;
    }

    private function groupImage(Tenant $tenant, string $id): bool
    {
        // Persisted references protect bytes even when the feature/tenant opt-in is off.
        return Schema::connection('clubunio')->hasTable('clubora.chat_groups')
            && $this->service()->table($tenant, 'chat_groups')->where('image_attachment_id', $id)->exists();
    }

    private function unreferenced(Tenant $tenant)
    {
        $query = $this->service()->table($tenant, 'chat_attachments');
        if (Schema::connection('clubunio')->hasTable('clubora.chat_groups')) {
            $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('clubora.chat_groups as picture')
                ->whereColumn('picture.tenant_id', 'clubora.chat_attachments.tenant_id')
                ->whereColumn('picture.image_attachment_id', 'clubora.chat_attachments.id'));
        }
        return $query;
    }

    private function duringLifecycle(Tenant $tenant, callable $operation): mixed
    {
        return DB::connection('clubunio')->transaction(function () use ($tenant, $operation) {
            // Same first lock as group commands and controller writes; sends hold a shared lock.
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            return $operation();
        });
    }

    public function removeStaged(Account $actor, Tenant $tenant, string $id): array
    {
        return $this->duringLifecycle($tenant, function () use ($actor, $tenant, $id) {
            $row = $this->owned($actor, $tenant, $id);
            abort_if($row->message_id || $this->groupImage($tenant, $id), 409, trans('club_chat_groups.attachment_in_use'));
            $this->unreferenced($tenant)->where('id', $id)->whereNull('message_id')
                ->update(['state' => 'removed', 'bytes_encrypted' => null]);
            return ['removed' => true];
        });
    }

    /** Only called after an authorized group command has detached/replaced the reference. */
    public function releaseGroupImage(Tenant $tenant, int $chat, string $id): int
    {
        return $this->duringLifecycle($tenant, fn () => $this->unreferenced($tenant)->where('id', $id)
            ->where('conversation_id', $chat)->whereNotNull('bytes_encrypted')
            ->where(fn ($q) => $q->whereNull('message_id')->orWhereIn('message_id',
                $this->service()->table($tenant, 'chat_messages')->where('conversation_id', $chat)->whereNotNull('deleted_at')->select('id')))
            ->update(['state' => 'removed', 'bytes_encrypted' => null]));
    }

    public function removeForDeletedMessage(Tenant $tenant, int $message): int
    {
        return $this->duringLifecycle($tenant, fn () => $this->unreferenced($tenant)
            ->whereIn('message_id', $this->service()->table($tenant, 'chat_messages')->where('id', $message)->whereNotNull('deleted_at')->select('id'))
            ->whereNotNull('bytes_encrypted')->update(['state' => 'removed', 'bytes_encrypted' => null]));
    }

    /** Explicit maintenance only: no scheduler, route or implicit tenant activation. */
    public function cleanupStaged(Tenant $tenant, ?CarbonInterface $before = null, int $limit = 100): int
    {
        $before ??= now()->subDay();
        if ($before->greaterThan(now()->subDay()) || $limit < 1 || $limit > 500) {
            throw new \InvalidArgumentException('Staged cleanup requires a cutoff at least 24 hours old and a limit of 1..500');
        }
        return $this->duringLifecycle($tenant, function () use ($tenant, $before, $limit) {
            $eligible = $this->unreferenced($tenant)->whereNull('message_id')->whereNotNull('bytes_encrypted')
                ->where('created_at', '<', $before->toIso8601String());
            $ids = (clone $eligible)->orderBy('created_at')->orderBy('id')->limit($limit)->pluck('id');
            if ($ids->isEmpty()) return 0;
            // Keep UUID/hash/scan metadata as an idempotency tombstone, not a reusable upload slot.
            return $eligible->whereIn('id', $ids)->update(['state' => 'removed', 'bytes_encrypted' => null]);
        });
    }

    public function forMessage(Tenant $tenant, int $message): ?array
    {
        return $this->forMessages($tenant, [$message])[$message] ?? null;
    }

    /** Metadata only: normal message pages must never materialize attachment bytes. */
    public function forMessages(Tenant $tenant, array $messages): array
    {
        if (!$messages) return [];
        $rows = $this->service()->table($tenant, 'chat_attachments')->whereIn('message_id', $messages)->where('state', 'clean')
            ->get(['id','message_id','filename_encrypted','mime_type','byte_count','sha256']);
        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->message_id] ??= ['id' => $row->id, 'name' => $this->filename($row->filename_encrypted)['name'],
                'mime' => $row->mime_type, 'bytes' => (int) $row->byte_count, 'sha256' => $row->sha256];
        }
        return $result;
    }

    /** Legacy plaintext names remain valid; only an exact private envelope carries replay proof. */
    private function filename(string $encrypted): array
    {
        $name = Crypt::decryptString($encrypted);
        $data = json_decode($name, true);
        if (is_array($data) && array_keys($data) === ['v', 'name', 'source_sha256'] && $data['v'] === 1
            && is_string($data['name']) && $data['name'] !== '' && strlen($data['name']) <= 512
            && is_string($data['source_sha256']) && preg_match('/^[0-9a-f]{64}$/D', $data['source_sha256'])) {
            return $data;
        }
        return ['name' => $name];
    }

    public function download(Account $actor, Tenant $tenant, string $id)
    {
        app(ChatAccess::class)->authorize($actor, $tenant, 'download');
        $this->enabled(); $s = $this->service();
        $row = $s->table($tenant, 'chat_attachments')->where('id', $id)->where('state', 'clean')->whereNotNull('message_id')->firstOrFail();
        $message = app(ChatControls::class)->visible($actor, $tenant, (int) $row->message_id);
        abort_if($message->deleted_at, 404);
        $bytes = Crypt::decryptString($row->bytes_encrypted);
        abort_unless(hash_equals($row->sha256, hash('sha256', $bytes)), 409);
        return response($bytes)->header('Content-Type', $row->mime_type)->header('X-Content-Type-Options', 'nosniff')
            ->header('Content-Security-Policy', "sandbox; default-src 'none'")
            ->header('Content-Disposition', 'attachment; filename="attachment"')->header('Cache-Control', 'private, no-store');
    }
}
