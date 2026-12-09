<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\PlatformReactPresentation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RenderPlatformReact
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (!$request->is('platform','platform/*') || !config('clubunio-platform-ui.react_enabled', true)) return $response;
        $requested = $request->header('X-ClubUnio-Platform') === '1';
        $presentation = app(PlatformReactPresentation::class);
        // Keep authentication transitions and all exports native. No new access grants.
        if ($requested && $response->isRedirect()) {
            $target = $response->headers->get('Location');
            return response()->json(['redirect'=>$target, 'native'=>!$presentation->sameOrigin($target, $request)
                || !preg_match('~^/platform(?:/|$)~', parse_url($target, PHP_URL_PATH) ?? '')
                || preg_match('~^/platform/(?:login|logout|oidc)(?:/|$)~', parse_url($target, PHP_URL_PATH) ?? '') === 1])
                ->header('Cache-Control','private, no-store')->header('Vary','X-ClubUnio-Platform');
        }
        if ($response->getStatusCode() !== 200 || !str_contains($response->headers->get('Content-Type',''), 'text/html')
            || $response->headers->has('Content-Disposition')) return $response;
        $html = $response->getContent();
        if (!is_string($html) || !str_contains($html,'cu-platform-authenticated') || !str_contains($html,'id="platform-content"')) return $response;
        try {
            $page = $presentation->page($html, $request);
        } catch (\RuntimeException $error) {
            if ($error->getMessage() !== 'PLATFORM_PRESENTATION_LIMIT') throw $error;
            // Exceptionally large legacy documents remain usable as native HTML.
            return $response;
        }
        if ($requested) {
            $json = response()->json($page);
            foreach (['Content-Language','X-Frame-Options','Referrer-Policy'] as $header) {
                if ($response->headers->has($header)) $json->headers->set($header,$response->headers->get($header));
            }
            return $json->header('Cache-Control','private, no-store')->header('Vary','X-ClubUnio-Platform')->header('X-ClubUnio-React','1');
        }
        $encoded = json_encode($page, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
        $html = preg_replace_callback('~(<body\b[^>]*>)(.*)(</body>)~s', fn($match)=>$match[1]
            .'<div id="cu-platform-app">'.preg_replace('~<script\b[^>]*>.*?</script>~is','',$match[2]).'</div><script id="cu-platform-boot" type="application/json">'.$encoded.'</script>'.$match[3], $html, 1);
        $response->setContent($html);
        $response->headers->set('Cache-Control','private, no-store');
        $response->headers->set('Vary','X-ClubUnio-Platform',false);
        return $response;
    }
}
