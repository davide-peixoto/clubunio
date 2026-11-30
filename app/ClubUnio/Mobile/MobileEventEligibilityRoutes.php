<?php

namespace App\ClubUnio\Mobile;

use Illuminate\Support\Facades\Route;

final class MobileEventEligibilityRoutes
{
    /** Integrate only within the existing authenticated, tenant-bound mobile route group. */
    public static function tenant(): void
    {
        Route::post('events/{event}/registrations', [MobileEventEligibilityController::class, 'register'])
            ->whereNumber('event')->name('event-eligibility.register');
    }
}
