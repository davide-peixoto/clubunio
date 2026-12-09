<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\{KeycloakWebAssurance, RegistrationApplicantService};
use Illuminate\Http\Request;

final class RegistrationApplicantController
{
    public function status(Request $request, RegistrationApplicantService $service)
    {
        $actor = $request->user('portal');
        $domain = app(\App\ClubUnio\Services\VereinOidcDomain::class)->configuration($request);
        $origin = $domain['origin'] ?? config('clubunio-verein-oidc.origin');
        $subject = $request->session()->get('portal.oidc.subject');
        abort_unless($actor && $request->session()->get('portal.oidc.expires', 0) > time()
            && $request->isSecure() && $request->getSchemeAndHttpHost() === $origin
            && $request->session()->get('portal.oidc.origin') === $origin
            && $request->session()->get('portal.oidc.account') === (int) $actor->id
            && is_string($subject) && app(\App\ClubUnio\Services\KeycloakAccountLinks::class)->accountId(
                config('clubunio-verein-oidc.issuer'), $subject) === (int) $actor->id
            && KeycloakWebAssurance::acceptsSession($actor, $request->session()->get('portal.oidc.assurance')), 403);
        $bound = $domain['tenant'] ?? null;
        $applications = $service->applications($actor, $bound);
        abort_unless($applications, 403);

        return response()->view('clubunio.applicant-status', compact('applications'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
