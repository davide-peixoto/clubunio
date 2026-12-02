<?php

namespace App\ClubUnio\Services;

use Illuminate\Http\Request;

/** Renew only an already validated web session; credentials remain server-side. */
final class KeycloakWebActivity
{
    public static function remember(Request $request, string $guard, #[\SensitiveParameter] ?array $tokens): void
    {
        if (!config('clubunio-web-sso.enabled', false)) return;
        if ($tokens !== null && config('session.driver') !== 'cookie') {
            $tokens['refresh'] = \Illuminate\Support\Facades\Crypt::encryptString($tokens['refresh']);
            $request->session()->put($guard.'.oidc.refresh', $tokens);
        }
    }

    public static function touch(Request $request): void
    {
        if (!config('clubunio-web-sso.enabled', false)) return;
        if (!$request->routeIs('clubunio.auth.activity') && ($request->expectsJson() || $request->ajax() || $request->hasHeader('X-Livewire'))) return;
        foreach (['platform', 'clubunio', 'portal'] as $guard) {
            $proof = $request->session()->get($guard.'.oidc.assurance');
            $actor = $request->user($guard);
            if (!$request->isSecure()) continue;
            if (!$actor || !KeycloakWebAssurance::acceptsSession($actor, $proof, $guard === 'platform')) continue;
            $tokens = $request->session()->get($guard.'.oidc.refresh');
            if (!is_array($tokens)) continue; // Pre-release sessions retain their existing deadline.
            if (($tokens['last_refreshed'] ?? 0) < time() - 300) {
                $config = config($guard === 'platform' ? 'clubunio-platform-oidc' : 'clubunio-verein-oidc');
                if ($guard !== 'platform' && $domain = app(VereinOidcDomain::class)->configuration($request)) {
                    $config = array_replace($config, $domain);
                }
                try {
                    $tokens['refresh'] = \Illuminate\Support\Facades\Crypt::decryptString($tokens['refresh']);
                    $tokens = app(KeycloakCodeExchange::class)->refreshWeb($config, $tokens);
                    $tokens['refresh'] = \Illuminate\Support\Facades\Crypt::encryptString($tokens['refresh']);
                } catch (\Throwable) {
                    $request->session()->forget([$guard.'.oidc.assurance', $guard.'.oidc.refresh']);
                    abort(401);
                }
                $request->session()->put($guard.'.oidc.refresh', $tokens);
            }
            $proof['last_seen'] = time();
            $request->session()->put($guard.'.oidc.assurance', $proof);
            $request->session()->put($guard.'.oidc.expires', time() + 3600);
            if ($guard === 'portal' && $request->session()->has('clubunio.federated.portal')) {
                $request->session()->put('clubunio.federated.portal.expires', time() + 3600);
            }
        }
    }
}
