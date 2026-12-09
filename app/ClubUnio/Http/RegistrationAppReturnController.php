<?php

namespace App\ClubUnio\Http;

use Illuminate\Http\Request;

/** Navigation only: a return link is never identity verification or a session. */
final class RegistrationAppReturnController
{
    public function __invoke(Request $request)
    {
        abort_unless($request->hasValidRelativeSignature(), 403);
        $origin = config('clubunio-verein-oidc.origin');
        abort_unless(is_string($origin) && $request->getSchemeAndHttpHost() === $origin, 404);
        $data = $request->validate(['locale'=>'required|string', 'club'=>'required|integer|min:1']);
        abort_unless(array_key_exists($data['locale'], config('clubunio-languages.enabled', [])), 404);
        $scheme = config('clubunio-registration-onboarding.app_return_scheme', 'com-my-clubunio-core-event');
        abort_unless(is_string($scheme) && preg_match('/\A[a-z][a-z0-9-]{2,100}\z/D', $scheme), 503);
        $appLink = $scheme.'://registration?'.http_build_query(['origin'=>$origin, 'club'=>(int) $data['club']], '', '&', PHP_QUERY_RFC3986);
        $nonce = base64_encode(random_bytes(24));
        return response()->view('clubunio.registration-app-return', ['locale'=>$data['locale'], 'appLink'=>$appLink, 'nonce'=>$nonce])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'self'; script-src 'nonce-$nonce'; base-uri 'none'; frame-ancestors 'none'");
    }
}
