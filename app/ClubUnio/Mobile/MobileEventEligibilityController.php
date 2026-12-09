<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Services\{EventRegistrationService, LanguagePreferences};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MobileEventEligibilityController
{
    public function register(Request $request)
    {
        try {
            $row = DB::connection('clubunio')->transaction(function () use ($request) {
                $tenant = $request->attributes->get('mobile.tenant');
                abort_unless($tenant, 404);
                \App\ClubUnio\Models\Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $actor = app(MobileSessions::class)->authenticate($request);
                app(MobileAccess::class)->enter($actor, $tenant);
                app()->setLocale(app(LanguagePreferences::class)->resolve($actor->preferred_locale,
                    $request->getPreferredLanguage(array_keys(app(LanguagePreferences::class)->enabled())), $tenant->default_locale));
                return app(EventRegistrationService::class)->register($actor, $tenant, (int) $request->route('event'), $request->all());
            });
            $response = response()->json(['data' => $row->only(['id', 'member_id', 'club_event_id', 'active', 'revision'])]);
        } catch (\Throwable $error) {
            $response = app(\App\ClubUnio\Api\ApiErrors::class)->render($error, $request);
        }
        return $response->header('Cache-Control', 'private, no-store')->header('Content-Language', app()->getLocale());
    }
}
