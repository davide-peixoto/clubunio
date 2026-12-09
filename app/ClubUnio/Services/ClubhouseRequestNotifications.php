<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Mobile\{MobileAccess, MobilePushOutbox, MobileReadContext};
use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\DB;

/** Durable IDs-only intent; no mail, queue dependency, or provider calls. */
class ClubhouseRequestNotifications
{
    public const OPERATIONS = ['created', 'claim', 'reply', 'request_information', 'confirm', 'reject', 'cancel'];
    private const OWNER_OPERATIONS = ['claim', 'reply', 'request_information', 'confirm', 'reject', 'cancel'];

    public function recordInTransaction(int $tenantId, int $requestId, string $operation, ?int $actorId, int $eventId): void
    {
        $db = DB::connection('clubunio');
        if ($db->transactionLevel() < 1) throw new \LogicException('Clubhouse notification intent requires business transaction');
        $event = $db->table('clubora.clubhouse_request_events')->where('tenant_id', $tenantId)->where('request_id', $requestId)
            ->where('id', $eventId)->firstOrFail();
        if (! in_array($operation, self::OPERATIONS, true) || $event->operation !== $operation
            || ($event->actor_id === null ? null : (int) $event->actor_id) !== $actorId) {
            throw new \LogicException('Clubhouse source identity mismatch');
        }
        $request = $db->table('clubora.clubhouse_requests')->where('tenant_id', $tenantId)->where('id', $requestId)->firstOrFail();
        $db->table('clubora.clubhouse_notification_intents')->insertOrIgnore([
            'tenant_id' => $tenantId, 'request_id' => $requestId, 'source_event_id' => $eventId,
            'operation' => $operation, 'owner_account_id' => $request->owner_account_id,
            'created_at' => $event->created_at,
        ]);
    }

    /** Compatibility hook only: the source transaction is the queue; fanout belongs to the worker. */
    public function changed(int $tenantId, int $requestId, string $operation, ?int $actorId): void
    {
        if ($tenantId < 1 || $requestId < 1 || ! in_array($operation, self::OPERATIONS, true)) {
            throw new \InvalidArgumentException('Invalid clubhouse notification scope');
        }
    }

    /** Explicit local/worker reconciliation, not an automatic external send. */
    public function replay(int $tenantId, int $limit = 100, ?float $deadline = null): array
    {
        if ($tenantId < 1 || $limit < 1 || $limit > 1000) throw new \InvalidArgumentException('Invalid clubhouse replay scope');
        $events = DB::connection('clubunio')->table('clubora.clubhouse_request_events as e')->where('e.tenant_id', $tenantId)
            ->whereNotNull('e.request_id')->whereIn('e.operation', self::OPERATIONS)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('clubora.clubhouse_notification_intents as i')
                ->whereColumn('i.tenant_id', 'e.tenant_id')->whereColumn('i.source_event_id', 'e.id')->whereNotNull('i.completed_at'))
            ->orderBy('e.id')->limit($limit)->pluck('e.id');
        $result = ['completed' => 0, 'failed' => 0];
        foreach ($events as $id) {
            if ($deadline !== null && microtime(true) >= $deadline) break;
            try { $this->process($tenantId, (int) $id); $result['completed']++; }
            catch (\Throwable $e) { $result['failed']++; report($e); }
        }
        return $result;
    }

    /** Global event budget, bounded tenants, and retry fairness; no provider operations. */
    public function replayAll(int $limit = 20, int $tenantLimit = 20): array
    {
        if ($limit < 1 || $limit > 1000 || $tenantLimit < 1 || $tenantLimit > 20) throw new \InvalidArgumentException('Invalid clubhouse global budget');
        $tenants = DB::connection('clubunio')->table('clubora.clubhouse_request_events as e')
            ->leftJoinSub(DB::connection('clubunio')->table('clubora.clubhouse_notification_intents')->selectRaw('tenant_id, MAX(last_attempt_at) AS touched')->groupBy('tenant_id'),
                'progress', fn ($j) => $j->on('progress.tenant_id', '=', 'e.tenant_id'))
            ->leftJoin('clubora.clubhouse_notification_intents as i', fn ($j) => $j->on('i.tenant_id', '=', 'e.tenant_id')->on('i.source_event_id', '=', 'e.id'))
            ->whereNotNull('e.request_id')->whereIn('e.operation', self::OPERATIONS)->whereNull('i.completed_at')
            ->groupBy('e.tenant_id', 'progress.touched')->orderByRaw('COALESCE(progress.touched, MIN(e.created_at))')->orderBy('e.tenant_id')
            ->limit($tenantLimit)->pluck('e.tenant_id');
        $result = ['completed' => 0, 'failed' => 0, 'tenants' => 0];
        $deadline = microtime(true) + 45;
        foreach ($tenants as $tenantId) {
            $remaining = $limit - $result['completed'] - $result['failed'];
            if ($remaining <= 0 || microtime(true) >= $deadline) break;
            $batch = $this->replay((int) $tenantId, $remaining, $deadline);
            $result['completed'] += $batch['completed']; $result['failed'] += $batch['failed']; $result['tenants']++;
        }
        return $result;
    }

    public function processNext(int $tenantId): bool
    {
        $result = $this->replay($tenantId, 1);
        return $result['completed'] > 0 || $result['failed'] > 0;
    }

    private function process(int $tenantId, int $eventId): void
    {
        $db = DB::connection('clubunio');
        // Persist reconciliation intent separately, so a fanout failure cannot erase its evidence.
        $db->transaction(function () use ($db, $tenantId, $eventId) {
            $e = $db->table('clubora.clubhouse_request_events')->where('tenant_id', $tenantId)->where('id', $eventId)->firstOrFail();
            $this->recordInTransaction($tenantId, (int) $e->request_id, $e->operation, $e->actor_id === null ? null : (int) $e->actor_id, $eventId);
        });
        $db->table('clubora.clubhouse_notification_intents')->where('tenant_id', $tenantId)->where('source_event_id', $eventId)
            ->whereNull('completed_at')->update(['last_attempt_at' => now()->toIso8601String()]);
        try {
            $db->transaction(function () use ($db, $tenantId, $eventId) {
                $tenant = Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
                $intent = $db->table('clubora.clubhouse_notification_intents')->where('tenant_id', $tenantId)
                    ->where('source_event_id', $eventId)->lockForUpdate()->firstOrFail();
                if ($intent->completed_at !== null) return;
                $request = $db->table('clubora.clubhouse_requests')->where('tenant_id', $tenantId)->where('id', $intent->request_id)->firstOrFail();
                $accounts = Account::whereIn('id', $db->table('clubora.tenant_accounts')->where('tenant_id', $tenantId)->select('account_id'))
                    ->where('active', true)->where('api_only', false)->get();
                foreach ($accounts as $actor) {
                    $eligible = $this->fresh(function () use ($actor, $tenant, $request, $intent) {
                        return $this->staff($actor, $tenant) || (in_array($intent->operation, self::OWNER_OPERATIONS, true)
                            && (int) $intent->owner_account_id === (int) $actor->id && $this->owner($actor, $tenant, $request));
                    });
                    if (! $eligible) continue;
                    $locale = $this->locale($actor);
                    $noticeId = $db->table('clubora.notifications')->insertGetId([
                        'tenant_id' => $tenantId, 'account_id' => $actor->id, 'object_type' => 'clubhouse_request', 'object_id' => $request->id,
                        'title' => trans('clubhouse_notifications.title', [], $locale), 'body' => trans('clubhouse_notifications.body', [], $locale),
                        'created_at' => $intent->created_at,
                    ]);
                    $db->table('clubora.clubhouse_notification_recipients')->insert([
                        'tenant_id' => $tenantId, 'source_event_id' => $eventId, 'account_id' => $actor->id, 'notification_id' => $noticeId,
                    ]);
                    $key = 'notification:'.$noticeId;
                    $db->table('clubora.mobile_inbox')->insertOrIgnore(['tenant_id' => $tenantId, 'account_id' => $actor->id,
                        'kind' => 'clubhouse_request', 'object_id' => $request->id, 'event_key' => $key, 'created_at' => $intent->created_at]);
                    app(MobilePushOutbox::class)->enqueue($actor, $tenant, 'clubhouse_request', (int) $request->id, $key, $intent->created_at);
                }
                $db->table('clubora.clubhouse_notification_intents')->where('tenant_id', $tenantId)->where('source_event_id', $eventId)
                    ->update(['completed_at' => now()->toIso8601String(), 'error_code' => null]);
            });
        } catch (\Throwable $e) {
            $db->table('clubora.clubhouse_notification_intents')->where('tenant_id', $tenantId)->where('source_event_id', $eventId)
                ->whereNull('completed_at')->update(['error_code' => 'fanout_failed', 'attempts' => $db->raw('attempts + 1')]);
            throw $e;
        }
    }

    private function locale(Account $actor): string
    {
        $locale = DB::connection('clubunio')->table('clubora.mobile_preferences')->where('account_id', $actor->id)->value('language')
            ?? $actor->preferred_locale;
        return in_array($locale, ['de', 'en'], true) ? $locale : (str_starts_with((string) $locale, 'en') ? 'en' : 'de');
    }

    private function staff(Account $actor, Tenant $tenant): bool
    {
        $access = app(ClubhouseReservationAccess::class);
        return $access->allows($actor, $tenant, 'update') || $access->allows($actor, $tenant, 'approve');
    }

    private function owner(Account $actor, Tenant $tenant, object $request): bool
    {
        return $request->owner_account_id !== null && (int) $request->owner_account_id === (int) $actor->id
            && app(ClubhouseReservationAccess::class)->member($actor, $tenant);
    }

    /** Never reuse a page/GET rights snapshot at an enqueue, open, or delivery boundary. */
    private function fresh(\Closure $check): mixed
    {
        $attributes = request()->attributes;
        $saved = [];
        foreach ($attributes->all() as $key => $value) {
            if (in_array($key, [BackofficeReadContext::class, MobileReadContext::class], true) || str_starts_with($key, PortalReadContext::class.':')) {
                $saved[$key] = $value; $attributes->remove($key);
            }
        }
        try { return $check(); }
        finally { foreach ($saved as $key => $value) $attributes->set($key, $value); }
    }

    public function target(Account $actor, Tenant $tenant, int $requestId, bool $mobile = true): array
    {
        return $this->fresh(function () use ($actor, $tenant, $requestId, $mobile) {
            $fresh = $actor->fresh();
            abort_unless($fresh?->active && ! $fresh->api_only && $tenant->fresh(), 404);
            $db = DB::connection('clubunio');
            abort_unless($db->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->exists(), 404);
            $request = $db->table('clubora.clubhouse_requests')->where('tenant_id', $tenant->id)->where('id', $requestId)->firstOrFail();
            abort_unless($this->staff($fresh, $tenant) || $this->owner($fresh, $tenant, $request), 404);
            abort_unless($db->table('clubora.clubhouse_notification_recipients as r')
                ->join('clubora.clubhouse_notification_intents as i', fn ($j) => $j->on('i.tenant_id', '=', 'r.tenant_id')->on('i.source_event_id', '=', 'r.source_event_id'))
                ->where('r.tenant_id', $tenant->id)->where('r.account_id', $actor->id)->where('i.request_id', $requestId)->exists(), 404);
            if ($mobile) {
                app(MobileAccess::class)->enter($fresh, $tenant);
                abort_unless(in_array('Clubhaus', app(MobileModuleSettings::class)->visibleKeys($fresh, $tenant), true), 404);
            }
            return ['request_id' => $requestId];
        });
    }

    /** Called by the authenticated PUT push/devices hook, in its binding write transaction. */
    public function registerCapabilities(Account $actor, object $session, string $bindingId, array $supportedKinds): void
    {
        $db = DB::connection('clubunio');
        if ($db->transactionLevel() < 1) throw new \LogicException('Push capabilities require registration transaction');
        if ($supportedKinds !== [] && $supportedKinds !== ['clubhouse_request']) throw new \InvalidArgumentException('Unsupported push capability');
        $binding = $db->table('clubora.mobile_push_bindings')->where('id', $bindingId)->where('account_id', $actor->id)->lockForUpdate()->firstOrFail();
        $device = $db->table('clubora.mobile_push_devices')->where('id', $binding->device_id)->firstOrFail();
        $live = $db->table('clubora.mobile_sessions')->where('id', $binding->session_id)->where('account_id', $actor->id)
            ->whereNull('revoked_at')->where('expires_at', '>', now()->toIso8601String())->first();
        $fresh = $actor->fresh();
        abort_unless($fresh?->active && ! $fresh->api_only && $live
            && $session->id === $live->id && (int) $session->account_id === (int) $actor->id
            && $binding->revoked_at === null && $device->revoked_at === null, 403);
        $table = $db->table('clubora.clubhouse_push_capabilities')->where('binding_id', $bindingId);
        // Omitted/empty declaration also clears a previous supported-client registration.
        $table->delete();
        if ($supportedKinds === []) return;
        $db->table('clubora.clubhouse_push_capabilities')->insert([
            'binding_id' => $bindingId, 'account_id' => $actor->id, 'session_id' => $live->id,
            'device_id' => $device->id, 'device_revision' => $device->revision, 'binding_revision' => $binding->revision,
            'created_at' => now()->toIso8601String(),
        ]);
    }

    /** A compatibility hint is never an access grant or an arbitrary session JSON property. */
    public function clientSupports(object $session, ?string $bindingId = null, ?int $bindingRevision = null, ?int $deviceRevision = null): bool
    {
        if ($bindingId === null || $bindingRevision === null || $deviceRevision === null) return false;
        return DB::connection('clubunio')->table('clubora.clubhouse_push_capabilities')
            ->where('binding_id', $bindingId)->where('account_id', $session->account_id)->where('session_id', $session->id)
            ->where('binding_revision', $bindingRevision)->where('device_revision', $deviceRevision)->exists();
    }

    public function publicationCurrent(Tenant $tenant, object $row): bool
    {
        if (! preg_match('/^notification:([1-9][0-9]*)$/D', $row->event_key, $match)) return false;
        return DB::connection('clubunio')->table('clubora.clubhouse_notification_recipients as r')
            ->join('clubora.clubhouse_notification_intents as i', fn ($j) => $j->on('i.tenant_id', '=', 'r.tenant_id')->on('i.source_event_id', '=', 'r.source_event_id'))
            ->where('r.tenant_id', $tenant->id)->where('r.account_id', $row->account_id)->where('r.notification_id', $match[1])
            ->where('i.request_id', $row->object_id)->whereNotNull('i.completed_at')->exists();
    }
}
