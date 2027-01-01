@extends('clubunio.platform.layout')
@section('title', trans('platform_product.title').' · ClubUnio')
@push('head')
<link rel="stylesheet" href="{{ asset('css/clubunio-product.css') }}?v={{ filemtime(public_path('css/clubunio-product.css')) }}">
@endpush
@section('content')
@if(!empty($unavailable))
    <section class="platform-section" role="alert"><h1>{{ trans('platform_product.title') }}</h1><p>{{ trans('platform_product.unavailable') }}</p></section>
@else
@php
    $copy = trans('platform_product');
    $link = static fn(array $params = []) => route('clubunio.platform.product', array_filter($params, static fn($value) => $value !== '' && $value !== null));
    $icons = ['tasks'=>'clipboard-document-check','modules'=>'squares-2x2','roadmap'=>'map','licenses'=>'key'];
@endphp
<div class="product">
    <header class="pt-cover">
        <div class="pt-id"><span>ClubUnio</span> · {{ $copy['internal'] }}</div>
        <h1>{{ $copy['title'] }}</h1>
        <p>{{ $copy['updated'] }} {{ $date }}
            @if($checked) · {{ $copy['sync'] }} {{ \Carbon\CarbonImmutable::createFromTimestamp($checked, 'Europe/Zurich')->format('d.m. H:i') }}@endif
        </p>
        <nav aria-label="{{ $copy['title'] }}" class="pt-nav">
            @foreach($icons as $key=>$icon)
                <a href="{{ $link(['tab'=>$key]) }}" @if($tab===$key) aria-current="page" @endif>
                    @svg('heroicon-o-'.$icon)
                    <span>{{ $copy[$key] }}</span>
                    @if($stats[$key] !== null)<b>{{ $stats[$key] }}</b>@endif
                </a>
            @endforeach
        </nav>
    </header>
    @if(isset($project))
        <div class="pt-links">
            <a target="_self" href="{{ route('clubunio.platform.product.board') }}">@svg('heroicon-o-view-columns') {{ trans('platform_board.title') }} @svg('heroicon-o-arrow-right')</a>
            <a target="_self" href="{{ route('clubunio.platform.product.board',['focus'=>'decision']) }}">{{ trans('platform_board.decisions') }}</a>
            <a target="_self" href="{{ route('clubunio.platform.product.board',['focus'=>'overdue']) }}">{{ trans('platform_board.overdue') }}</a>
        </div>
    @elseif(!empty($boardOffline))
        <p class="pt-warning" role="alert">{{ trans('platform_board.snapshot') }}</p>
    @endif
    @if(!$checked || $checked < now()->subDay()->timestamp)
        <p class="pt-warning">{{ $copy['stale'] }}</p>
    @endif
    @if(app()->getLocale() !== 'de')<p class="pt-caption">{{ $copy['language'] }}</p>@endif
    @if($tab === 'roadmap')
        @include('clubunio.platform.product.roadmap')
    @else
        @if($tab==='tasks')
            <div class="pt-pills">
                @foreach(['P0','P1','P2','P3'] as $p)
                    <a class="pt-{{ $p }}" aria-pressed="{{ $priority===$p && $state==='open' ? 'true':'false' }}"
                       href="{{ $link(['priority'=>$priority===$p && $state==='open' ? null : $p]) }}">
                        <i></i>{{ $p }} <span>{{ $copy[$p] }}</span><b>{{ $priorities[$p] ?? 0 }}</b>
                    </a>
                @endforeach
                <a href="{{ $link(['state'=>$state==='done' ? 'open':'done']) }}" aria-pressed="{{ $state==='done' ? 'true':'false' }}">
                    @svg('heroicon-o-check-circle') {{ $copy['states']['done'] }} <b>{{ $doneCount }}</b>
                </a>
            </div>
        @elseif($tab==='modules')
            <p class="pt-caption">{{ $copy['catalog'] }} {{ $catalogDate }} · {{ array_sum(array_column($modules,'expected')) }} {{ $copy['features'] }}. {{ $copy['scope'] }}</p>
        @else
            <p class="pt-caption">{{ $copy['licensing'] }}</p>
        @endif
        <details class="pt-filters" @if($module || $q !== '' || $stage || $phase || $group || $package || !in_array($state,['open','done'])) open @endif>
        <summary>{{ $copy['filters'] }} @svg('heroicon-o-chevron-down','pt-toggle')</summary>
        <form method="get" action="{{ $link() }}" class="pt-form">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="pt-search">{{ $copy['search'] }}<input name="q" type="search" value="{{ $q }}" maxlength="100" placeholder="{{ $copy['find_'.$tab] }}"></label>
            <label>{{ $copy['module'] }}<select name="module">
                <option value="">{{ $copy['all'] }}</option>
                @foreach($modules as $id=>$item)<option value="{{ $id }}" @selected($module===(string)$id)>{{ $id }} · {{ $item['title'] }}</option>@endforeach
            </select></label>
            @if($tab==='tasks')
                <label>{{ $copy['status'] }}<select name="state">
                    @foreach(['open','all',...$states] as $key)<option value="{{ $key }}" @selected($key===$state)>{{ $copy['states'][$key] }}</option>@endforeach
                </select></label>
                <label>{{ $copy['priority'] }}<select name="priority"><option value="">{{ $copy['all'] }}</option>
                    @foreach(['P0','P1','P2','P3'] as $p)<option value="{{ $p }}" @selected($priority===$p)>{{ $p }}</option>@endforeach
                </select></label>
                <label>{{ $copy['area'] }}<select name="group"><option value="">{{ $copy['all'] }}</option>
                    @foreach($groups as $slug=>$name)<option value="{{ $slug }}" @selected($group===$slug)>{{ $name }}</option>@endforeach
                </select></label>
            @elseif($tab==='modules')
                <label>{{ $copy['phase'] }}<select name="phase"><option value="">{{ $copy['all'] }}</option>
                    @foreach($phases as $number=>$row)<option value="{{ $number }}" @selected($phase===(string)$number)>{{ $row[0] }}</option>@endforeach
                </select></label>
                <label>{{ $copy['development'] }}<select name="stage"><option value="">{{ $copy['all'] }}</option>
                    @foreach($stages as $key)<option value="{{ $key }}" @selected($key===$stage)>{{ $copy['stages'][$key] }}</option>@endforeach
                </select></label>
            @else
                <label>{{ trans('platform_metrics.license') }}<select name="plan"><option value="">{{ $copy['all'] }}</option>
                    @foreach([...array_keys($plans),'unassigned'] as $key)<option value="{{ $key }}" @selected($key===$package)>{{ trans('platform_metrics.plans.'.$key) }}</option>@endforeach
                </select></label>
            @endif
            <button type="submit">{{ $copy['filter'] }}</button>
        </form>
        </details>
        <div class="pt-head"><h2>{{ $copy['list_'.$tab] }} <small>{{ count($rows) }}</small></h2>
            <a href="{{ $link(['tab'=>$tab]) }}">{{ $copy['reset'] }}</a>
        </div>
        @if(!$rows)<p class="pt-empty">{{ $copy['empty'] }}</p>@endif
        @include('clubunio.platform.product.'.$tab)
    @endif
</div>
@endif
@endsection
