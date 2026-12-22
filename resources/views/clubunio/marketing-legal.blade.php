@php
    $legal = fn (string $key) => trans('marketing_legal.'.$key);
@endphp
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $legal('title') }} · ClubUnio</title>
    <link rel="icon" type="image/svg+xml" href="/brand/blue-v1/clubunio-symbol.svg?v=3">
    <link rel="stylesheet" href="/css/clubunio-marketing.css?v=20261124">
</head>
<body>
<header class="header">
    <a href="{{ route('clubunio.marketing', ['locale' => $locale]) }}">{{ trans('marketing.back') }}</a>
    <nav class="languages" aria-label="{{ trans('marketing.language') }}">
        @foreach($languages as $code => $name)
            <a href="{{ route('clubunio.marketing.legal', ['locale' => $code]) }}" lang="{{ $code }}" @if($code === $locale) aria-current="page" @endif>{{ $name }}</a>
        @endforeach
    </nav>
</header>
<main class="wrap section privacy-page">
    <h1>{{ $legal('title') }}</h1>
    <p>{{ $legal('updated') }}</p>
    <section id="imprint">
        <h2>{{ $legal('operator') }}</h2>
        <address>ClubUnio Teixeira Peixoto<br>{{ $legal('form') }}<br>Hofstettenweg 13<br>CH-4450 Sissach, {{ $legal('country') }}</address>
        <p>{{ $legal('owner') }}: Davide Jose Teixeira Peixoto</p>
        <p>{{ $legal('activity') }}</p>
        <h2>{{ $legal('contact') }}</h2>
        <p><a href="mailto:{{ $contact }}">{{ $contact }}</a><br><a href="tel:+41793012321">+41 79 301 23 21</a><br><a href="https://www.clubunio.com">www.clubunio.com</a></p>
    </section>
    <section id="privacy">
        <h2>{{ $legal('privacy') }}</h2>
        <p><a href="{{ route('clubunio.marketing.privacy', ['locale' => $locale]) }}">{{ $legal('privacy') }}</a></p>
    </section>
    <section id="social">
        <h2>{{ $legal('social_title') }}</h2>
        <p>{{ $legal('social_text') }}</p>
        <p>{{ $legal('insights_text') }}</p>
        <p>{{ $legal('retention_text') }}</p>
        <p><a href="https://www.facebook.com/privacy/policy/">{{ $legal('meta_privacy') }}</a><br><a href="https://www.facebook.com/legal/terms/page_controller_addendum">{{ $legal('meta_insights') }}</a></p>
        <p><a href="https://www.facebook.com/clubunioch/">Facebook @clubunioch</a><br><a href="https://www.instagram.com/clubunio/">Instagram @clubunio</a></p>
    </section>
</main>
</body>
</html>
