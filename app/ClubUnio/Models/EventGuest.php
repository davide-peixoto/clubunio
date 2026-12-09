<?php

namespace App\ClubUnio\Models;

class EventGuest extends CatalogModel
{
    public function save(array $options = [])
    {
        return $this->getConnection()->transaction(function () use ($options) {
            if ($this->active ?? true) {
                app(\App\ClubUnio\Services\EventEligibility::class)->assertRegistration(
                    (int) $this->tenant_id, (int) $this->club_event_id, (int) $this->member_id);
            }
            return parent::save($options);
        });
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function clubEvent()
    {
        return $this->belongsTo(ClubEvent::class);
    }
}
