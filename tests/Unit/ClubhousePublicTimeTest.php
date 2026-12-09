<?php

namespace Tests\Unit;

use App\ClubUnio\Http\ClubhousePublicRequestController;
use PHPUnit\Framework\TestCase;

class ClubhousePublicTimeTest extends TestCase
{
    public function test_local_time_uses_the_club_timezone(): void
    {
        $this->assertSame('2026-12-15T19:30:00+01:00', (new ClubhousePublicRequestController)->localInstant('2026-12-15T19:30', 'Europe/Zurich'));
        $this->assertSame('2026-07-15T19:30:00+02:00', (new ClubhousePublicRequestController)->localInstant('2026-07-15T19:30', 'Europe/Zurich'));
    }
}
