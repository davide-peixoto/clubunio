@php
$t = fn ($key, $replace = []) => trans('marketing.'.$key, $replace);
$screenRoot = '/images/marketing/2026-12-03/'.$locale.'/';
$worlds = ['teams' => 'planning', 'people' => 'members', 'organisation' => 'expenses'];
@endphp
<!doctype html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $t('page_title') }}</title><meta name="description" content="{{ $t('refresh_description') }}">
<meta name="theme-color" content="#164b8a"><meta property="og:title" content="{{ $t('page_title') }}"><meta property="og:description" content="{{ $t('refresh_description') }}"><meta property="og:type" content="website">
<link rel="canonical" href="{{ route('clubunio.marketing', ['locale' => $locale]) }}">
@foreach($languages as $code => $name)<link rel="alternate" hreflang="{{ $code }}" href="{{ route('clubunio.marketing', ['locale' => $code]) }}">@endforeach
<link rel="icon" type="image/svg+xml" href="/brand/blue-v1/clubunio-symbol.svg?v=3">
<link rel="stylesheet" href="/css/clubunio-marketing.css?v=20261207"><link rel="stylesheet" href="/css/clubunio-relaunch.css?v=20261224-refresh">
<script src="/js/clubunio-marketing.js?v=20261207" defer></script><script src="/js/clubunio-website-crm.js?v=1" defer></script>
</head>
<body class="relaunch refresh">
<a class="skip" href="#main">{{ $t('skip') }}</a>
<header class="header wrap">
<a class="brand" href="{{ route('clubunio.marketing', ['locale' => $locale]) }}"><img src="/brand/blue-v1/clubunio-logo-horizontal.svg" alt="{{ __('ClubUnio') }}" width="156" height="44"></a>
<nav aria-label="{{ $t('nav') }}"><a href="#features">{{ $t('club_product') }}</a><a href="#about">{{ $t('club_why') }}</a></nav>
<div class="header-actions"><div class="languages" aria-label="{{ $t('language') }}">@foreach($languages as $code => $name)<a lang="{{ $code }}" hreflang="{{ $code }}" href="{{ route('clubunio.marketing', ['locale' => $code]) }}" @if($code === $locale) aria-current="page" @endif>{{ strtoupper($code) }}</a>@endforeach</div><a class="login" href="https://app.clubunio.com">{{ $t('login') }}</a><a class="button nav-demo" href="#inquiry">{{ $t('club_demo_short') }}</a></div></header>
<main id="main">
<section class="hero wrap" aria-labelledby="hero-title">
<div class="hero-copy"><p class="eyebrow origin-pill">{{ $t('club_eyebrow') }}</p><h1 id="hero-title">{{ $t('club_hero_first') }}<span>{{ $t('club_hero_end') }}</span></h1><p class="lead">{{ $t('club_hero_lead') }}<br>{{ $t('club_hero_people') }}</p><div class="buttons"><a class="button" href="#inquiry">{{ $t('club_demo') }}</a><a class="button button-outline" href="#features">{{ $t('club_explore') }}</a></div></div>
<div class="product-stage">
<figure class="stage-web"><div class="browser-label">ClubUnio / {{ $t('club_my_club') }}</div><a href="{{ $screenRoot }}dashboard.jpg" data-lightbox aria-label="{{ $t('enlarge') }} – {{ $t('screen_dashboard') }}"><img src="{{ $screenRoot }}dashboard.jpg" alt="{{ $t('screenshot', ['feature' => $t('screen_dashboard')]) }}" width="2289" height="1063" fetchpriority="high"></a></figure>
<figure class="stage-phone" id="app"><a href="/images/marketing/clubunio-app-demo.png" data-lightbox aria-label="{{ $t('enlarge') }} – {{ $t('screen_app_home') }}"><img src="/images/marketing/clubunio-app-demo.png" alt="{{ $t('screenshot', ['feature' => $t('screen_app_home')]) }}" width="961" height="1637"></a><figcaption>{{ $t('club_app_caption') }}@if($locale !== 'de')<small>{{ $t('club_app_language') }}</small>@endif</figcaption></figure>
</div><p class="demo-caption">{{ $t('club_demo_data') }}</p></section>
<div class="wrap trust-strip"><strong>{{ $t('club_swiss') }}</strong><span>{{ $t('club_web_app') }}</span><span>{{ $t('club_trust') }}</span></div>
<section class="wrap section daily-section" id="features" aria-labelledby="features-title">
<p class="eyebrow">{{ $t('club_daily_eyebrow') }}</p><div class="daily-heading"><h2 id="features-title"><span class="desktop-title">{{ $t('club_daily_first') }}<br>{{ $t('club_daily_end') }}</span><span class="mobile-title">{{ $t('club_daily_mobile') }}</span></h2><div class="world-tabs" aria-label="{{ $t('refresh_choose_world') }}">@foreach($worlds as $world => $screen)<a id="world-tab-{{ $world }}" href="#world-{{ $world }}">{{ $t('club_tab_'.$world) }}</a>@endforeach</div></div>
<div class="world-panels">@foreach($worlds as $world => $screen)
<section class="world-panel" id="world-{{ $world }}" aria-labelledby="world-tab-{{ $world }}">
<div class="world-copy"><h3>{{ $t('refresh_'.$world.'_title') }}</h3><p>{{ $t('club_'.$world.'_body') }}</p><ul class="world-benefits">@foreach(explode('|', $t('club_'.$world.'_benefits')) as $benefit)<li>{{ $benefit }}</li>@endforeach</ul>
@if($world === 'organisation')<details class="finance-details" id="club-finance"><summary>{{ $t('finance_summary') }}</summary><ul>@foreach(['invoices', 'contacts', 'expenses', 'handover', 'status', 'reports'] as $capability)<li><strong>{{ $t('finance_'.$capability.'_title') }}</strong><span>{{ $t('finance_'.$capability.'_text') }}</span></li>@endforeach</ul><p class="small-note">{{ $t('finance_scope') }}</p></details>@endif
<a class="text-link" href="{{ $screenRoot.$screen }}.jpg" data-lightbox data-preview-label="{{ $t('screen_'.$screen) }}">{{ $t('club_enlarge') }} ↗</a></div>
<div class="world-preview">@include('clubunio.marketing-screenshot', ['screen' => $screen])</div>
</section>@endforeach</div>
<details class="more-possibilities"><summary>{{ $t('club_more') }}</summary><div><p>{{ $t('refresh_communication_text') }}</p><p>{{ $t('refresh_app_ai_text') }}</p><div class="preview-links">@foreach(['veo', 'social', 'signage', 'material', 'clubhouse'] as $screen)<a href="{{ $screenRoot.$screen }}.jpg" data-lightbox data-preview-label="{{ $t('screen_'.$screen) }}">{{ $t('screen_'.$screen) }} ↗</a>@endforeach<a href="/images/marketing/2026-11-24/{{ $locale }}/app-chat.png" data-lightbox data-preview-label="{{ $t('screen_app_chat') }}">{{ $t('screen_app_chat') }} ↗</a></div></div></details>
</section>
<section class="story-band" id="about"><div class="wrap story"><div><p class="eyebrow">{{ $t('refresh_eyebrow') }}</p><h2><span class="desktop-title">{{ $t('club_story_first') }}<br>{{ $t('club_story_end') }}</span><span class="mobile-title">{{ $t('club_story_mobile') }}</span></h2><p>{{ $t('club_story_body') }}</p></div><div class="story-proof" id="references"><dl><div><dt>25</dt><dd>{{ $t('club_years_club') }}</dd></div><div><dt>22</dt><dd>{{ $t('club_years_coach') }}</dd></div></dl><p>{{ $t('club_reference') }}</p></div></div></section>
<section class="wrap section scope-section" id="scope" aria-labelledby="scope-title"><p class="eyebrow">{{ $t('club_scope_label') }}</p><h2 id="scope-title">{{ $t('club_scope_title') }}</h2><p class="scope-intro">{{ $t('club_scope_intro') }}</p><div class="scope-grid">
@foreach(['erp', 'website'] as $area)<details><summary>{{ $t('club_scope_'.$area.'_title') }}</summary><p>{{ $t('club_scope_'.$area.'_intro') }}</p><dl>@foreach(['one', 'two', 'three', 'four'] as $item)<div><dt>{{ $t('club_scope_'.$area.'_'.$item.'_title') }}</dt><dd>{{ $t('club_scope_'.$area.'_'.$item.'_text') }}</dd></div>@endforeach</dl></details>@endforeach
<details id="online-payments">
<summary>{{ $t('club_payments_title') }}</summary>
<p>{{ $t('club_payments_text') }}</p>
<dl><div><dt>{{ $t('club_payments_providers') }}</dt><dd>Stripe · SumUp · Worldline Saferpay</dd>
<dd>{{ $t('club_payments_options') }}</dd></div></dl>
</details>
@foreach(['assistant', 'login', 'support'] as $topic)
<details><summary>{{ $t('club_'.$topic.'_title') }}</summary><p>{{ $t('club_'.$topic.'_text') }}</p></details>
@endforeach
</div><p class="small-note">{{ $t('club_scope_offer') }}</p></section>
<section class="wrap section connections" id="integrations" aria-labelledby="connections-title"><h2 id="connections-title">{{ $t('club_connections') }}</h2><div class="provider-links"><details><summary>{{ $t('inquiry_bexio') }}</summary><p>{{ $t('refresh_bexio') }}</p></details><details><summary>SFV / ASF</summary><p>{{ $t('refresh_sfv') }}</p></details><details><summary>{{ $t('club_mail') }}</summary><p>{{ $t('refresh_smtp') }}</p></details><details id="extras"><summary>{{ $t('club_custom') }}</summary><p>{{ $t('refresh_extras') }}</p></details></div>
<details class="security-summary" id="security"><summary>{{ $t('club_security') }}</summary><div class="security-grid">@foreach(['access', 'data', 'cloudflare'] as $topic)<div><h3>{{ $t('security_'.$topic.'_title') }}</h3><p>{{ $t('security_'.$topic.'_text') }}</p></div>@endforeach</div></details><p class="small-note">{{ $t('club_provider_note') }}</p></section>
<section class="demo-section" id="pricing"><div class="wrap demo-layout"><div class="demo-copy"><p class="eyebrow">{{ $t('club_demo_eyebrow') }}</p><h2>{{ $t('club_demo_club') }}<br>{{ $t('club_demo_yours') }}</h2><p class="demo-lead">{{ $t('club_demo_body') }}</p><ol>@foreach(explode('|', $t('club_demo_steps')) as $step)<li>{{ $step }}</li>@endforeach</ol><details class="plan-options"><summary>{{ $t('club_offer') }}</summary><p>{{ $t('refresh_offer_text') }}</p><div class="offer-options">@foreach($plans as $plan)<a href="#inquiry" data-inquiry-kind="quote" data-inquiry-plan="{{ $plan['key'] }}">{{ $t('up_to', ['count' => number_format($plan['members'], 0, '.', $locale === 'de' ? '’' : ',')]) }} ↗</a>@endforeach</div><p>{{ $t('club_offer_included') }}</p><p class="small-note">{{ $t('club_offer_limits') }}</p></details></div><div class="inquiry-body" id="inquiry">@include('clubunio.marketing-inquiry')</div></div></section>
</main>
<footer class="wrap"><a href="{{ route('clubunio.marketing', ['locale' => $locale]) }}"><img src="/brand/blue-v1/clubunio-logo-horizontal.svg" width="130" height="37" alt="{{ __('ClubUnio') }}"></a><div><a href="mailto:{{ $contact }}">{{ $contact }}</a><a class="footer-login" href="https://app.clubunio.com">{{ $t('login') }}</a><a href="{{ route('clubunio.marketing.privacy', ['locale' => $locale]) }}">{{ $t('privacy') }}</a><a href="{{ route('clubunio.marketing.legal', ['locale' => $locale]) }}">{{ trans('marketing_legal.title') }}</a><small>© {{ date('Y') }} ClubUnio</small></div></footer>
<dialog id="marketing-lightbox" class="marketing-lightbox" aria-label="{{ $t('enlarge') }}"><button type="button" aria-label="{{ $t('lightbox_close') }}" autofocus>×</button><img alt=""><p></p></dialog>
</body></html>
