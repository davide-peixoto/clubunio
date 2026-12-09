<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Tenant;

/** CLI backfills create planning records and audits without publishing messages. */
final class SilentTeamPlanningService extends TeamPlanningService
{
    public function message(Tenant $tenant, object $event, string $key): bool
    {
        return false;
    }
}
