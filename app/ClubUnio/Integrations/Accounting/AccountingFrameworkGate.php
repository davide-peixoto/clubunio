<?php

namespace App\ClubUnio\Integrations\Accounting;

use App\ClubUnio\Integrations\IntegrationConnections;

final class AccountingFrameworkGate
{
    public function enabled(): bool
    {
        return app(IntegrationConnections::class)->available()
            && (bool) config('clubunio-accounting-framework.enabled', false);
    }
}
