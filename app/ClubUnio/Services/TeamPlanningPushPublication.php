<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable;

final class TeamPlanningPushPublication
{
    public function __construct(private TeamPlanningService $planning) {}

    public function notification(Tenant $tenant, object $row, string $locale): ?array
    {
        if (! preg_match('/^team-(event|guest):([1-9][0-9]*)$/D', $row->event_key, $match)) return null;
        $event = $this->planning->table($tenant, 'team_events')->where('id', $row->object_id)->first();
        if (! $event) return null;

        if ($match[1] === 'guest') return $this->guest($tenant, $event, $row, (int) $match[2], $locale);

        $messages = $this->planning->table($tenant, 'team_planning_messages')->where('event_id', $event->id);
        $source = (clone $messages)->where('id', (int) $match[2])->first();
        if (! $source || ! $this->planning->notificationRecipients($tenant, $event)->where('a.id', $row->account_id)->exists()) return null;
        if ($source->event_key === 'team.cancelled') {
            if ($event->status !== 'ABGESAGT' || (clone $messages)->where('event_key', 'team.cancelled')->where('id', '>', $source->id)->exists()) return null;
        } elseif ($event->status !== 'AKTIV' || (int) $source->revision !== (int) $event->revision
            || CarbonImmutable::parse($event->starts_at)->isPast()
            || ($source->event_key === 'team.deadline' && (! $event->deadline_at || CarbonImmutable::parse($event->deadline_at)->isPast()))) {
            return null;
        }

        return app(MessageTemplateService::class)->renderForAccount($tenant, $source->event_key, 'push',
            $this->planning->notificationValues($tenant, $event), (int) $row->account_id);
    }

    private function guest(Tenant $tenant, object $event, object $row, int $auditId, string $locale): ?array
    {
        if ($event->status !== 'AKTIV' || CarbonImmutable::parse($event->starts_at)->isPast()) return null;
        $audit = $this->planning->table($tenant, 'object_changes')
            ->where('object_type', 'team_invitations')->where('object_id', $event->id);
        $source = (clone $audit)->where('id', $auditId)->value('after_value');
        $payload = json_decode($source ?? '', true);
        $member = $payload['member_id'] ?? 0;
        if (! $member || ($payload['operation'] ?? null) !== 'invited'
            || ! $this->planning->table($tenant, 'team_invitations')->where('event_id', $event->id)->where('member_id', $member)->exists()
            || ! $this->planning->notificationRecipients($tenant, $event, $member)->where('a.id', $row->account_id)->exists()) return null;

        foreach ($audit->where('id', '>', $auditId)->pluck('after_value') as $later) {
            if ((json_decode($later ?? '', true)['member_id'] ?? null) === $member) return null;
        }

        return [
            'title' => trans('mobile_push.team_guest_title', [], $locale),
            'body' => trans('mobile_push.team_guest_body', ['date' => $this->planning->notificationValues($tenant, $event)['datum']], $locale),
        ];
    }
}
