<!doctype html>
<html lang="{{ $locale }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ trans('account_privacy.public_title', [], $locale) }} · ClubUnio</title>
<link rel="stylesheet" href="/css/clubunio-marketing.css?v=20261124"></head>
<body><main class="wrap section privacy-page"><p>ClubUnio</p>
<h1>{{ trans('account_privacy.public_title', [], $locale) }}</h1>
@foreach(['public_steps','public_scope','public_retention'] as $key)<p>{{ trans('account_privacy.'.$key, [], $locale) }}</p>@endforeach
<a href="mailto:info@clubunio.com">{{ trans('account_privacy.public_contact', [], $locale) }} · info@clubunio.com</a>
</main></body></html>
