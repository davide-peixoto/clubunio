<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="no-referrer">
    <title>{{ trans('platform_board.title') }} · ClubUnio</title>
    <link rel="stylesheet" href="{{ asset('css/clubunio-board.css') }}?v={{ filemtime(public_path('css/clubunio-board.css')) }}">
    <script type="module" src="{{ asset('js/clubunio-board.js') }}?v={{ filemtime(public_path('js/clubunio-board.js')) }}"></script>
    @include('clubunio.session-activity')
</head>
<body>
<header>
    <a class="brand" href="{{ route('clubunio.platform.product') }}"><img src="{{ asset('brand/blue-v1/clubunio-logo-horizontal-white.svg') }}" alt="{{ __('ClubUnio') }}"></a>
    <a href="{{ route('clubunio.platform.product') }}">← {{ trans('platform_board.back') }}</a>
    @if(config('clubunio-support.enabled') && Route::has('clubunio.platform.support'))
        <a href="{{ route('clubunio.platform.support', ['tab'=>'knowledge']) }}">{{ trans('platform_board.knowledge') }}</a>
    @endif
    <a class="erp" href="https://erp.clubunio.com/desk/project/{{ rawurlencode($initial['project']) }}" target="_blank" rel="noopener noreferrer">{{ trans('platform_board.project') }} ↗</a>
    <a href="https://erp.clubunio.com/desk/task/view/kanban/ClubUnio%20Product" target="_blank" rel="noopener noreferrer">{{ trans('platform_board.native') }} ↗</a>
</header>
<main>
    <div class="heading">
        <div><small>{{ trans('platform_board.work') }}</small><h1>{{ trans('platform_board.title') }}</h1></div>
        <button id="add" class="primary">＋ {{ trans('platform_board.create') }}</button>
    </div>
    <div id="metrics"></div>
    <nav id="views" aria-label="{{ trans('platform_board.title') }}"></nav>
    <div id="filters"></div>
    <div id="message" role="status"></div>
    <div id="content"></div>
    <footer>{{ trans('platform_board.source') }} · {{ \Carbon\CarbonImmutable::createFromTimestamp($initial['checked'], 'Europe/Zurich')->format('d.m.Y H:i') }}</footer>
</main>
<dialog id="ticket" aria-labelledby="dialog-title"></dialog>
<script type="application/json" id="initial">{!! json_encode($initial, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) !!}</script>
</body></html>
