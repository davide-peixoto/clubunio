<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Http\PlatformOidcController;
use App\ClubUnio\Models\Account;
use Illuminate\Http\Request;

/** Keycloak-authenticated, request-scoped access to two internal Wiki drafts. */
final class PlatformWiki
{
    private const CLIENTS = [
        'clubunio-platform-dev' => ['dev', 'https://dev.clubunio.ch'],
        'clubunio-platform-stage' => ['stage', 'https://stage.clubunio.com'],
    ];

    public function read(Request $request, Account $actor, string $language): ?array
    {
        $cfg = config('clubunio-platform-oidc');
        $client = $cfg['client'] ?? '';
        if (!isset(self::CLIENTS[$client])) return null;
        [$env, $origin] = self::CLIENTS[$client];
        $proof = $request->hasSession() ? $request->session()->get('platform.oidc.assurance') : null;
        if (!$request->routeIs('clubunio.platform.support') || !$request->isMethod('GET')
            || $request->expectsJson() || !$request->isSecure() || !$cfg['enabled']
            || $cfg['origin'] !== $origin || $request->getSchemeAndHttpHost() !== $origin
            || $cfg['issuer'] !== 'https://auth.clubunio.com/realms/clubunio'
            || !PlatformOidcController::required() || !is_array($proof)
            || (int) $request->session()->get('platform.oidc.expires') <= time()
            || !$request->user('platform')?->is($actor)
            || ($proof['level'] ?? null) !== KeycloakWebAssurance::level(true)
            || !KeycloakWebAssurance::acceptsSession($actor, $proof, true)
            || !in_array($language, ['de','en'], true)) return null;

        app(SupportAccess::class)->platform($request, $actor);
        $subjects = array_keys($cfg['subjects'] ?? [], (int) $actor->id, true);
        if (count($subjects) !== 1 || !is_string($subjects[0]) || $subjects[0] === '') return null;
        try {
            return app(PlatformWikiReader::class)->fetch($env, $language, $subjects[0]);
        } catch (\Throwable) {
            // Keep local help available without exposing upstream errors.
            return [];
        }
    }
}
