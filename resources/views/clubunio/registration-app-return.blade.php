<!doctype html>
<html lang="{{ $locale }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ trans('identity_registration.return_title', [], $locale) }} · ClubUnio</title>
<link rel="stylesheet" href="/css/clubunio-marketing.css?v=20261124"></head>
<body><main class="wrap section"><p>ClubUnio</p>
<h1>{{ trans('identity_registration.return_title', [], $locale) }}</h1>
<p>{{ trans('identity_registration.return_signin', [], $locale) }}</p>
<p><a id="open-app" href="{{ $appLink }}">{{ trans('identity_registration.return_open', [], $locale) }}</a></p>
<p>{{ trans('identity_registration.return_fallback', [], $locale) }}</p>
</main><script nonce="{{ $nonce }}">window.location.replace(document.getElementById('open-app').href);</script></body></html>
