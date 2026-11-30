<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="same-origin">
<title>@yield('title', __('Plattformverwaltung · ClubUnio'))</title><link rel="icon" href="{{ asset('brand/blue-v1/clubunio-symbol.svg') }}">
<link rel="stylesheet" href="{{ asset('css/clubunio-portal.css') }}"><link rel="stylesheet" href="{{ asset('css/clubunio-platform.css') }}"><link rel="stylesheet" href="{{ asset('css/clubunio-owner.css') }}?v=1">@stack('head')</head>
<body><header class="platform-header"><a href="{{ route('clubunio.platform.index') }}"><img src="{{ asset('brand/blue-v1/clubunio-logo-horizontal.svg') }}" alt="{{ __('ClubUnio') }}" width="180" height="40"></a>
<nav aria-label="{{ __('Plattform') }}">@isset($actor)<a href="{{ route('clubunio.platform.index') }}">{{ __('Vereine') }}</a><a href="{{ route('clubunio.platform.users') }}">{{ __('platform_users.title') }}</a><a href="{{ url('/') }}">{{ __('Vereinsverwaltung') }}</a>@if(config('clubunio-support.enabled'))<a href="{{ route('clubunio.platform.support') }}" @if(request()->routeIs('clubunio.platform.support*')) aria-current="page" @endif>{{ trans('support.title') }}</a>@endif @endisset</nav>
@isset($actor)<span>{{ $actor->display_name }}</span><a class="icon-button" href="{{ route('clubunio.platform.profile') }}" title="{{ trans('account-security.profile_title') }}" aria-label="{{ trans('account-security.profile_title') }}" @if(request()->routeIs('clubunio.platform.profile')) aria-current="page" @endif>@svg('heroicon-o-user-circle')</a><form method="post" action="{{ route('clubunio.platform.logout') }}">@csrf<button class="icon-button" title="{{ __('Abmelden') }}" aria-label="{{ __('Abmelden') }}">@svg('heroicon-o-arrow-right-on-rectangle')</button></form>@endisset</header>
<main class="platform-main">
@isset($actor)<form method="post" action="{{ route('clubunio.platform.language') }}" class="owner-language">@csrf<label>{{ trans('platform_owner.language') }} <select name="locale" aria-label="{{ trans('platform_owner.language') }}">@foreach(config('clubunio-languages.enabled') as $locale=>$label)<option value="{{ $locale }}" @selected(app()->getLocale()===$locale)>{{ $label }}</option>@endforeach</select></label><button>{{ trans('platform_owner.save_language') }}</button></form>@endisset
@isset($actor)<nav class="platform-tabs" aria-label="{{ trans('platform_owner.title') }}"><a href="{{ route('clubunio.platform.owner') }}" @if(request()->routeIs('clubunio.platform.owner')) aria-current="page" @endif>{{ trans('platform_owner.overview') }}</a><a href="{{ route('clubunio.platform.operations') }}" @if(request()->routeIs('clubunio.platform.operations*')) aria-current="page" @endif>{{ trans('platform_owner.operations') }}</a>@if(\Illuminate\Support\Facades\Route::has('clubunio.platform.subscriptions'))<a href="{{ route('clubunio.platform.subscriptions') }}">{{ trans('platform_owner.billing_link') }}</a>@endif</nav>@endisset
@if(session('notice'))<div class="notice" role="status">{{ session('notice') }}</div>@endif
@if($errors->any())<div class="errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('content')
</main>
@isset($actor)
    @include('clubunio.support.launcher', ['supportPlatform' => true])
@endisset
</body></html>
