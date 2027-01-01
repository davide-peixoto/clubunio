<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="same-origin">
<title>@yield('title', trans('platform_redesign.workspace').' · ClubUnio')</title>
<link rel="icon" href="{{ asset('brand/blue-v1/clubunio-symbol.svg') }}">
<link rel="stylesheet" href="{{ asset('css/clubunio-portal.css') }}"><link rel="stylesheet" href="{{ asset('css/clubunio-platform.css') }}">
<link rel="stylesheet" href="{{ asset('css/clubunio-help-widget.css') }}?v=workspace-2">
<link rel="stylesheet" href="{{ asset('css/clubunio-owner.css') }}?v={{ filemtime(public_path('css/clubunio-owner.css')) }}">
<script type="module" src="{{ asset('js/clubunio-owner.js') }}?v={{ filemtime(public_path('js/clubunio-owner.js')) }}"></script>
@include('clubunio.session-activity')
@stack('head')</head>
<body class="cu-platform-body @isset($actor) cu-platform-authenticated @endisset">
<noscript><style>.platform-dialog{display:block;position:static;margin:24px auto}.cu-platform-hero{overflow:visible}.cu-platform-hero-actions{max-width:none}</style></noscript>
<a class="cu-platform-skip" href="#platform-content">{{ trans('platform_redesign.skip') }}</a>
@isset($actor)
<aside class="cu-platform-sidebar" id="platform-navigation">
<a class="cu-platform-logo" href="{{ route('clubunio.platform.owner') }}"><img src="{{ asset('brand/blue-v1/clubunio-logo-horizontal-white.svg') }}" alt="{{ __('ClubUnio') }}" width="180" height="40"></a>
<span class="cu-platform-sidebar-label">{{ trans('platform_redesign.owner') }}</span>
<nav aria-label="{{ trans('platform_redesign.navigation') }}">
@php($navigation = [
['clubunio.platform.owner', 'platform_redesign.overview', 'heroicon-o-squares-2x2', request()->routeIs('clubunio.platform.owner')],
['clubunio.platform.ai-workspace', 'ai_platform.title', 'heroicon-o-sparkles', request()->routeIs('clubunio.platform.ai-workspace','clubunio.platform.ai-policy','clubunio.platform.ai-billing*')],
['clubunio.platform.index', 'platform_redesign.clubs', 'heroicon-o-building-office-2', request()->routeIs('clubunio.platform.index','clubunio.platform.show','clubunio.platform.onboarding*','clubunio.platform.smtp*','clubunio.platform.subscription','clubunio.platform.ai*','clubunio.platform.provisioning')],
['clubunio.platform.subscriptions', 'platform_redesign.billing', 'heroicon-o-credit-card', request()->routeIs('clubunio.platform.subscriptions*')],
['clubunio.platform.erpnext', 'owner_erpnext.title', 'heroicon-o-building-office', request()->routeIs('clubunio.platform.erpnext')],
['clubunio.platform.operations', 'platform_redesign.operations', 'heroicon-o-signal', request()->routeIs('clubunio.platform.operations*')],
['clubunio.platform.monitoring', 'platform_monitoring.title', 'heroicon-o-chart-bar', request()->routeIs('clubunio.platform.monitoring*')],
])
@foreach($navigation as [$route, $label, $icon, $active])
@if(\Illuminate\Support\Facades\Route::has($route))<a href="{{ route($route) }}" @if($active) aria-current="page" @endif>@svg($icon)<span>{{ trans($label) }}</span>@if($active)<i aria-hidden="true"></i>@endif</a>@endif
@if($route === 'clubunio.platform.owner' && \Illuminate\Support\Facades\Route::has('clubunio.platform.product'))
<a href="{{ route('clubunio.platform.product') }}" @if(request()->routeIs('clubunio.platform.product')) aria-current="page" @endif>@svg('heroicon-o-rectangle-stack')<span>{{ trans('platform_product.title') }}</span></a>
@endif
@endforeach
@if(config('clubunio-support.enabled'))<a href="{{ route('clubunio.platform.support') }}" @if(request()->routeIs('clubunio.platform.support*')) aria-current="page" @endif>@svg('heroicon-o-lifebuoy')<span>{{ trans('support.title') }}</span></a>@endif
<a href="{{ route('clubunio.platform.users') }}" @if(request()->routeIs('clubunio.platform.users*')) aria-current="page" @endif>@svg('heroicon-o-users')<span>{{ trans('platform_redesign.accounts') }}</span></a>
</nav>
<div class="cu-platform-sidebar-footer"><a href="{{ url('/') }}">@svg('heroicon-o-arrow-top-right-on-square') {{ trans('platform_redesign.club_admin') }}</a><span>ClubUnio</span></div>
</aside>
<button type="button" class="cu-platform-scrim" data-platform-menu-close aria-label="{{ trans('platform_redesign.close') }}" hidden></button>
@endisset
<div class="cu-platform-shell"><header class="cu-platform-topbar">
@isset($actor)
<button type="button" class="icon-button cu-platform-menu" data-platform-menu aria-controls="platform-navigation" aria-expanded="false" aria-label="{{ trans('platform_redesign.menu') }}">@svg('heroicon-o-bars-3')</button>
<div class="cu-platform-location"><span>ClubUnio</span><span aria-hidden="true">/</span><strong>{{ trans('platform_redesign.workspace') }}</strong></div>
<div class="cu-platform-topbar-actions"><details class="cu-platform-account"><summary>@svg('heroicon-o-user-circle')<span>{{ $actor->display_name }}</span>@svg('heroicon-o-chevron-down')</summary><div class="cu-platform-account-menu">
<a href="{{ route('clubunio.platform.profile') }}">@svg('heroicon-o-user-circle') {{ trans('account-security.profile_title') }}</a>
<form method="post" action="{{ route('clubunio.platform.language') }}" class="owner-language">@csrf<label>{{ trans('platform_owner.language') }}<select name="locale">@foreach(config('clubunio-languages.enabled') as $locale=>$label)<option value="{{ $locale }}" @selected(app()->getLocale()===$locale)>{{ $label }}</option>@endforeach</select></label><button>{{ trans('platform_owner.save_language') }}</button></form>
<form method="post" action="{{ route('clubunio.platform.logout') }}">@csrf<button>@svg('heroicon-o-arrow-right-on-rectangle') {{ __('Abmelden') }}</button></form>
</div></details></div>
@else
<a href="{{ route('clubunio.platform.index') }}"><img src="{{ asset('brand/blue-v1/clubunio-logo-horizontal.svg') }}" alt="{{ __('ClubUnio') }}" width="160" height="40"></a>
@endisset
</header>
<main class="platform-main" id="platform-content" tabindex="-1">
@if(session('notice'))<div class="notice" role="status">{{ session('notice') }}</div>@endif
@if($errors->any())<div class="errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('content')
</main></div>
@isset($actor)@include('clubunio.support.launcher', ['supportPlatform' => true])@endisset
</body></html>
