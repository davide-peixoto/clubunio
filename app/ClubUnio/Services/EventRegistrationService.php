<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, ClubEvent, EventGuest, Tenant};
use Illuminate\Support\Facades\{DB, Validator};

/** Personal registrations reuse current representation rights, not bespoke guardian rules. */
final class EventRegistrationService
{
    public function register(Account $actor, Tenant $tenant, int $eventId, array $input): EventGuest
    {
        abort_unless(app(EventEligibility::class)->enabledFor((int) $tenant->id), 503);
        $data = Validator::make($input, ['member_id' => 'required|integer|min:1',
            'event_revision' => 'required|integer|min:0', 'revision' => 'required|integer|min:0'])->validate();
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $eventId, $data) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $actor = Account::whereKey($actor->id)->where('active', true)->where('api_only', false)->sharedLock()->firstOrFail();
            $access = app(MemberAccessService::class);
            abort_unless($access->canEnter($actor, $tenant), 403);
            $event = ClubEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->lockForUpdate()->findOrFail($eventId);
            abort_unless((int) $event->revision === (int) $data['event_revision'], 409, trans('event_eligibility.revision_conflict'));
            $member = $access->represented($actor, $tenant, false, 'schedule')->whereKey($data['member_id'])->lockForUpdate()->firstOrFail();
            app(EventEligibility::class)->assertEligible($event, $member);
            $row = EventGuest::where('tenant_id', $tenant->id)->where('club_event_id', $eventId)->where('member_id', $member->id)
                ->orderByDesc('active')->orderBy('id')->lockForUpdate()->first();
            if ($row?->active) return $row;
            abort_unless((int) ($row?->revision ?? 0) === (int) $data['revision'], 409, trans('event_eligibility.revision_conflict'));
            $before = $row?->only(['active', 'revision']);
            $row ??= new EventGuest;
            $row->forceFill(['tenant_id' => $tenant->id, 'club_event_id' => $eventId, 'member_id' => $member->id,
                'active' => true, 'revision' => (int) ($row->revision ?? 0) + 1])->save();
            DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'event_guests', 'object_id' => $row->id, 'before_value' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
                'after_value' => json_encode($row->only(['member_id', 'club_event_id', 'active', 'revision']), JSON_THROW_ON_ERROR)]);
            return $row;
        });
    }
}
