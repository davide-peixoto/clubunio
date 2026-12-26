@extends('clubunio.platform.layout')
@section('title', trans('platform_wiki.title').' · ClubUnio')
@push('head')
<link rel="stylesheet" href="{{ asset('css/clubunio-support-platform.css') }}?v=2">
@endpush
@section('content')
<section class="sp-reading">
    <h1>{{ trans('platform_wiki.'.$draft['scope']) }} · {{ trans('platform_wiki.'.$draft['locale']) }}</h1>
    <p role="alert">{{ trans('platform_wiki.'.$status) }}</p>
    <p>{{ trans('platform_wiki.copy') }}</p>
    <div class="sp-composer">
        <label>{{ trans('platform_wiki.headline') }}<input readonly value="{{ $draft['title'] }}"></label>
        <label>{{ trans('support.body') }}<textarea readonly rows="14">{{ $draft['body'] }}</textarea></label>
    </div>
    <a class="sp-button" href="{{ $target }}">{{ trans('platform_wiki.reload') }}</a>
</section>
@endsection
