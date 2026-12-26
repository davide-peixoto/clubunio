<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $portalTitle ?? __('ClubUnio · Vereinsportal') }}</title>
    <link rel="stylesheet" href="{{ asset('css/clubunio-portal.css').'?v=blue-v1' }}">
    @isset($portalModule)
        <link rel="stylesheet" href="{{ asset('css/clubunio-planning.css').'?v=blue-v1' }}">
    @endisset
    @isset($tenant)
        <link rel="stylesheet" href="{{ asset('css/clubunio-portal-shell.css').'?v=3' }}">
        <script src="{{ asset('js/clubunio-portal-shell.js').'?v=1' }}" defer></script>
    @endisset
    @stack('head')
@include('clubunio.brand.head')</head>
<body>
    @php
        $portalHelp = config('clubunio-support.enabled')
            ? app(\App\ClubUnio\Services\SupportModuleContext::class)->link(
                isset($tenant) ? route('clubunio.support.center', ['club' => $tenant->id]) : url('/help')
            ) : null;
    @endphp
    @isset($tenant)
        @include('clubunio.portal.shell')
    @else
        <header class="portal-header">@include('clubunio.brand.logo')</header>
        <main>@yield('content')</main>
    @endisset
    @if($portalHelp && !isset($portalModule))
        <script src="{{ asset('js/clubunio-help-widget.js').'?v=workspace-1' }}"
            data-close-label="{{ trans('support.close_panel') }}"
            data-support-url="{{ $portalHelp['url'] }}"
            data-support-label="{{ $portalHelp['label'] }}"></script>
    @endif
@include('clubunio.session-activity')
</body>
</html>
