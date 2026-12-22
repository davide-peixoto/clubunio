@php
$t = fn ($key, $replace = []) => trans('marketing.'.$key, $replace);
$screenRoot = '/images/marketing/2026-12-03/'.$locale.'/';
$worlds = ['teams' => ['planning','veo'], 'people' => ['members','app_profile'], 'organisation' => ['expenses','material','clubhouse'], 'communication' => ['app_chat','social','signage']];
@endphp
<!doctype html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $t('page_title') }}</title><meta name="description" content="{{ $t('refresh_description') }}">
<meta name="theme-color" content="#164b8a"><meta property="og:title" content="{{ $t('page_title') }}"><meta property="og:description" content="{{ $t('refresh_description') }}"><meta property="og:type" content="website">
<link rel="canonical" href="{{ route('clubunio.marketing', ['locale' => $locale]) }}">
@foreach($languages as $code => $name)<link rel="alternate" hreflang="{{ $code }}" href="{{ route('clubunio.marketing', ['locale' => $code]) }}">@endforeach
<link rel="icon" type="image/svg+xml" href="/brand/blue-v1/clubunio-symbol.svg?v=3"><link rel="stylesheet" href="/css/clubunio-marketing.css?v=20261207">
<link rel="stylesheet" href="/css/clubunio-relaunch.css?v=20261222-finance">
<script src="/js/clubunio-marketing.js?v=20261207" defer></script>
<script src="/js/clubunio-website-crm.js?v=1" defer></script>
</head>
<body class="relaunch">
<a class="skip" href="#main">{{ $t('skip') }}</a>
<header class="header wrap"><a class="brand" href="{{ route('clubunio.marketing', ['locale' => $locale]) }}"><img src="/brand/blue-v1/clubunio-logo-horizontal.svg" alt="{{ __('ClubUnio') }}" width="164" height="46"></a>
<nav aria-label="{{ $t('nav') }}"><a href="#features">{{ $t('refresh_possibilities') }}</a><a href="#integrations">{{ $t('refresh_connections') }}</a><a href="#about">{{ $t('about') }}</a><a href="#pricing">{{ $t('refresh_offer') }}</a></nav>
<div class="header-actions"><div class="languages" aria-label="{{ $t('language') }}">@foreach($languages as $code => $name)<a lang="{{ $code }}" hreflang="{{ $code }}" href="{{ route('clubunio.marketing', ['locale' => $code]) }}" @if($code === $locale) aria-current="page" @endif>{{ strtoupper($code) }}</a>@endforeach</div><a class="login" href="https://app.clubunio.com">{{ $t('login') }} ↗</a></div></header>
<main id="main">
<section class="hero wrap"><div class="hero-copy"><p class="eyebrow">{{ $t('refresh_eyebrow') }}</p><h1>{{ $t('hero_a') }}<br>{{ $t('refresh_hero_end') }}</h1><p class="lead">{{ $t('refresh_hero_text') }}</p><div class="buttons"><a class="button" href="#inquiry">{{ $t('refresh_demo') }} ↗</a><a class="text-link" href="#features">{{ $t('explore') }} ↓</a></div><p class="hero-note">{{ $t('origin') }}</p></div>
<div class="club-world" aria-label="{{ $t('refresh_illustration') }}"><div class="world-topline"><span class="live-dot" aria-hidden="true"></span>{{ $t('refresh_your_club') }}<button type="button" class="motion-toggle" hidden aria-pressed="false" data-play-label="{{ $t('refresh_motion_play') }}" data-pause-label="{{ $t('refresh_motion_pause') }}">{{ $t('refresh_motion_pause') }}</button></div>
<div class="world-card world-card-main"><span class="mini-mark" aria-hidden="true">U</span><div><strong>{{ $t('refresh_today') }}</strong><p>{{ $t('refresh_today_text') }}</p></div><span class="card-check" aria-hidden="true">✓</span></div>
<div class="world-card-pair"><div class="world-card"><span class="card-symbol" aria-hidden="true">↗</span><strong>{{ $t('refresh_plan') }}</strong><p>{{ $t('refresh_plan_text') }}</p><div class="week-bars" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div></div><div class="world-card"><span class="card-symbol" aria-hidden="true">◎</span><strong>{{ $t('refresh_connect') }}</strong><p>{{ $t('refresh_connect_text') }}</p><div class="people-dots" aria-hidden="true"><i></i><i></i><i></i><i>+</i></div></div></div>
<div class="world-card world-card-bottom"><strong>{{ $t('refresh_joy') }}</strong><p>{{ $t('refresh_together') }}</p><div class="connection-line" aria-hidden="true"></div></div></div></section>
<section class="wrap proof-strip" aria-label="{{ $t('gallery_title') }}">
    <div class="proof-gallery">
        @foreach(['dashboard', 'planning', 'app_home'] as $screen)
            @include('clubunio.marketing-screenshot', ['screen' => $screen])
        @endforeach
    </div>
    <p class="small-note">{{ $t('refresh_demo_data') }}</p>
</section>
<section class="wrap section" id="features"><p class="eyebrow">{{ $t('refresh_worlds_label') }}</p><div class="section-heading"><h2>{{ $t('refresh_worlds_title') }}</h2><p>{{ $t('refresh_worlds_intro') }}</p></div>
<div class="world-tabs" aria-label="{{ $t('refresh_choose_world') }}">@foreach($worlds as $world => $screens)<a id="world-tab-{{ $world }}" href="#world-{{ $world }}">{{ $t('refresh_'.$world.'_label') }}</a>@endforeach</div>
<div class="world-panels">@foreach($worlds as $world => $screens)@include('clubunio.marketing-world')@endforeach</div>
<div class="smart-strip" id="app"><span class="smart-label">{{ $t('refresh_app_ai') }}</span><p>{{ $t('refresh_app_ai_text') }}</p><a href="#inquiry">{{ $t('refresh_discuss') }} ↗</a></div></section>
<section class="connection-section" id="integrations"><div class="wrap section connection-content"><div><p class="eyebrow">{{ $t('refresh_connections_label') }}</p><h2>{{ $t('refresh_connections_title') }}</h2></div><div><div class="provider-links"><details><summary>bexio</summary><p>{{ $t('refresh_bexio') }}</p></details><details><summary>SFV / ASF</summary><p>{{ $t('refresh_sfv') }}</p></details><details><summary>{{ $t('smtp_title') }}</summary><p>{{ $t('refresh_smtp') }}</p></details></div><p class="small-note">{{ $t('refresh_provider_note') }}</p></div></div></section>
<section class="wrap section security-section" id="security" aria-labelledby="security-title">
<p class="eyebrow">{{ $t('security_label') }}</p><div class="section-heading"><h2 id="security-title">{{ $t('security_title') }}</h2><p>{{ $t('security_intro') }}</p></div>
<div class="security-grid">@foreach(['access', 'data', 'cloudflare'] as $topic)<details @if($topic === 'cloudflare') open @endif><summary>{{ $t('security_'.$topic.'_title') }}</summary><p>{{ $t('security_'.$topic.'_text') }}</p></details>@endforeach</div>
</section>
<section class="wrap section story" id="about"><div><p class="eyebrow">{{ $t('about') }}</p><h2>{{ $t('refresh_story_title') }}</h2><p>{{ $t('refresh_story_text') }}</p><details><summary>{{ $t('refresh_story_more') }}</summary><p>{{ $t('refresh_story_more_text') }}</p></details></div><div class="reference-card" id="references"><p class="eyebrow">{{ $t('references') }}</p><h3>SV Sissach</h3><p>{{ $t('refresh_reference') }}</p><div class="trust-badges"><span>{{ $t('refresh_swiss') }}</span><span>{{ $t('hosting') }}</span></div></div></section>
<section class="offer-section" id="pricing"><div class="wrap section"><div class="section-heading"><div><p class="eyebrow">{{ $t('refresh_offer') }}</p><h2>{{ $t('refresh_offer_title') }}</h2></div><p>{{ $t('refresh_offer_text') }}</p></div><div class="offer-options" aria-label="{{ $t('inquiry_count') }}">@foreach($plans as $plan)<a href="#inquiry" data-inquiry-kind="quote" data-inquiry-plan="{{ $plan['key'] }}">{{ $t('up_to', ['count' => number_format($plan['members'], 0, '.', $locale === 'de' ? '’' : ',')]) }} <span aria-hidden="true">↗</span></a>@endforeach</div><p class="offer-extras" id="extras">{{ $t('refresh_extras') }}</p>
<details class="inquiry-disclosure" id="inquiry" @if(session('marketing_inquiry_sent') || session('errors')?->has('inquiry')) open @endif><summary>{{ $t('refresh_inquiry') }} <span aria-hidden="true">↗</span></summary><div class="inquiry-body">@include('clubunio.marketing-inquiry')</div></details></div></section>
</main><footer class="wrap"><div><img src="/brand/blue-v1/clubunio-logo-horizontal.svg" width="140" height="40" alt="{{ __('ClubUnio') }}"><p>{{ $t('origin') }}</p></div><div><a href="mailto:{{ $contact }}">{{ $contact }}</a><a href="{{ route('clubunio.marketing.privacy', ['locale' => $locale]) }}">{{ $t('privacy') }}</a><a href="{{ route('clubunio.marketing.legal', ['locale' => $locale]) }}">{{ trans('marketing_legal.title') }}</a><small>© {{ date('Y') }} {{ $t('rights') }}</small></div></footer>
<dialog id="marketing-lightbox" class="marketing-lightbox" aria-label="{{ $t('enlarge') }}"><button type="button" aria-label="{{ $t('lightbox_close') }}" autofocus>×</button><img alt=""><p></p></dialog>
</body></html>
