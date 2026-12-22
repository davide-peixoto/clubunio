@php
    $t = fn (string $key) => trans('marketing.'.$key);
    $privacy = fn (string $key) => trans('marketing_privacy.'.$key);
@endphp
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $t('privacy_title') }} · ClubUnio</title>
    <link rel="icon" type="image/svg+xml" href="/brand/blue-v1/clubunio-symbol.svg?v=3">
    <link rel="stylesheet" href="/css/clubunio-marketing.css?v=20261124">
    @foreach($languages as $code => $name)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ route('clubunio.marketing.privacy', ['locale' => $code]) }}">
    @endforeach
</head>
<body>
<header class="header">
    <a href="{{ route('clubunio.marketing', ['locale' => $locale]) }}">{{ $t('back') }}</a>
    <nav class="languages" aria-label="{{ $t('language') }}">
        @foreach($languages as $code => $name)
            <a href="{{ route('clubunio.marketing.privacy', ['locale' => $code]) }}" lang="{{ $code }}" @if($code === $locale) aria-current="page" @endif>{{ $name }}</a>
        @endforeach
    </nav>
</header>
<main class="wrap section privacy-page">
    <h1>{{ $t('privacy_title') }}</h1>
    <p>{{ $privacy('updated') }}</p>
    <p>{{ $privacy('privacy_intro') }}</p>
    <p><a href="{{ route('clubunio.marketing.legal', ['locale' => $locale]) }}">{{ trans('marketing_legal.title') }}</a></p>
    @foreach(['controller', 'website', 'appdata', 'ai', 'wallet', 'permissions', 'hosting', 'security', 'retention', 'rights', 'stores'] as $section)
        <section id="{{ $section }}">
            <h3>{{ $privacy($section.'_title') }}</h3>
            <p>{{ $privacy($section.'_text') }}</p>
            @if(in_array($section, ['controller', 'rights'], true))
                <address>{{ $privacy('controller_name') }}<br>{{ $privacy('controller_owner') }}<br>Hofstettenweg 13<br>CH-4450 Sissach<br><a href="mailto:{{ $contact }}">{{ $contact }}</a></address>
            @endif
        </section>
    @endforeach
    <section id="social">
        <h3>{{ trans('marketing_legal.social_title') }}</h3>
        <p>{{ trans('marketing_legal.social_text') }}</p>
        <p>{{ trans('marketing_legal.insights_text') }}</p>
        <p>{{ trans('marketing_legal.retention_text') }}</p>
        <p><a href="https://www.facebook.com/privacy/policy/">{{ trans('marketing_legal.meta_privacy') }}</a><br><a href="https://www.facebook.com/legal/terms/page_controller_addendum">{{ trans('marketing_legal.meta_insights') }}</a></p>
    </section>
</main>
</body>
</html>
