@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading cu-platform-hero"><div><span class="platform-eyebrow">{{ __('Plattformverwaltung') }}</span><h1>{{ __('Vereine') }}</h1><p>{{ trans('platform_redesign.clubs_intro') }}</p></div><a class="primary" href="#new-club" data-platform-dialog-open="new-club">@svg('heroicon-o-plus') {{ __('Verein erstellen') }}</a></div>
<form method="get" class="platform-search"><label>{{ __('Verein suchen') }}<input type="search" name="q" value="{{ $q }}" maxlength="100"></label><button class="icon-button" title="{{ __('Suchen') }}" aria-label="{{ __('Suchen') }}">@svg('heroicon-o-magnifying-glass')</button>@if($q)<a href="{{ route('clubunio.platform.index') }}">{{ __('Zurücksetzen') }}</a>@endif</form>
<div class="cu-platform-club-grid">
@forelse($rows as $row)
@php($summary = $metrics[$row->id])
<article class="cu-platform-club-card">
<div class="cu-platform-club-title"><span class="cu-platform-club-symbol" aria-hidden="true">{{ mb_substr($row->name,0,1) }}</span><div><span class="platform-eyebrow">{{ $row->slug }}</span><h2><a href="{{ route('clubunio.platform.show',$row->id) }}">{{ $row->name }}</a></h2></div><span class="cu-platform-badge">{{ trans('platform_metrics.plans.'.($row->license_plan ?: 'unassigned')) }}</span></div>
<dl class="cu-platform-club-stats"><div><dt>{{ trans('platform_metrics.members') }}</dt><dd>@include('clubunio.platform.member-count', ['tenant'=>$row,'count'=>$summary['members']])</dd></div><div><dt>{{ trans('platform_redesign.memberships') }}</dt><dd>{{ $row->tenant_accounts_count }}</dd></div><div><dt>{{ trans('platform_redesign.errors') }}</dt><dd>{{ $summary['errors_7'] }}</dd></div></dl>
<div class="cu-platform-club-footer"><span><small>{{ trans('platform_redesign.last_sync') }}</small>{{ $summary['last_success'] ? \Illuminate\Support\Carbon::parse($summary['last_success'])->timezone('Europe/Zurich')->isoFormat('lll') : trans('platform_metrics.no_success') }}</span><a class="secondary" href="{{ route('clubunio.platform.show',$row->id) }}">{{ trans('platform_redesign.open_club') }} @svg('heroicon-o-arrow-right')</a></div>
</article>
@empty<div class="platform-section cu-platform-empty">{{ trans('platform_redesign.no_clubs') }}</div>@endforelse
</div>{{ $rows->links('pagination::simple-default') }}
<dialog id="new-club" class="platform-dialog" aria-labelledby="new-club-title" @if($errors->any() && session()->hasOldInput('slug')) data-platform-dialog-auto-open @endif><div class="platform-dialog__header"><h2 id="new-club-title">{{ __('Neuer Verein') }}</h2><button type="button" class="icon-button" data-platform-dialog-close aria-label="{{ trans('platform_redesign.close') }}">@svg('heroicon-o-x-mark')</button></div><div class="platform-dialog__body"><p>{{ trans('platform_redesign.create_intro') }}</p><form method="post" action="{{ route('clubunio.platform.create') }}" class="platform-form">@csrf
<label>{{ __('Vereinsname') }}<input name="name" required maxlength="200" value="{{ old('name') }}"></label>
<label>{{ __('Kennung') }}<input name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="100" value="{{ old('slug') }}"></label>
<label>{{ __('Bestehendes Administratorkonto') }}<input name="username" required maxlength="255" autocomplete="off" value="{{ old('username') }}"></label>
<label>{{ __('Begründung') }}<input name="reason" required minlength="10" maxlength="500" value="{{ old('reason') }}"></label>
@if(\App\ClubUnio\Integrations\Accounting\ErpNextSiteRequests::enabled())
    <fieldset>
        <legend>{{ trans('erpnext_provisioning.title') }}</legend>
        <label><input type="checkbox" name="erpnext[enabled]" value="1" @checked(old('erpnext.enabled'))>{{ trans('erpnext_provisioning.enable') }}</label>
        <p class="cu-platform-muted">{{ trans('erpnext_provisioning.instruction') }}</p>
        <label>{{ trans('erpnext_provisioning.company_abbr') }}<input name="erpnext[company_abbr]" pattern="[A-Z]{2,5}" maxlength="5" value="{{ old('erpnext.company_abbr') }}"></label>
        <label>{{ trans('erpnext_provisioning.language') }}
            <select name="erpnext[language]"><option value="de" @selected(old('erpnext.language', app()->getLocale()) === 'de')>{{ trans('erpnext_provisioning.german') }}</option><option value="en" @selected(old('erpnext.language', app()->getLocale()) === 'en')>{{ trans('erpnext_provisioning.english') }}</option></select>
        </label>
        @foreach(['fiscal_year_start', 'fiscal_year_end'] as $field)
            <label>{{ trans('erpnext_provisioning.'.$field) }}<input type="date" name="erpnext[{{ $field }}]" value="{{ old('erpnext.'.$field) }}"></label>
        @endforeach
        @foreach(['street' => 70, 'house_number' => 16, 'postal_code' => 4, 'city' => 35] as $field => $length)
            <label>{{ trans('erpnext_provisioning.'.$field) }}<input name="erpnext[{{ $field }}]" maxlength="{{ $length }}" value="{{ old('erpnext.'.$field) }}"></label>
        @endforeach
    </fieldset>
@endif
<div class="platform-actions"><button class="primary">@svg('heroicon-o-plus') {{ __('Verein erstellen') }}</button></div></form></div></dialog>
<p class="cu-platform-muted">{{ trans('platform_redesign.create_account_hint') }} <a href="#new-personal-account" data-platform-dialog-open="new-personal-account">{{ __('Neues persönliches Konto') }} @svg('heroicon-o-arrow-right')</a></p>
<dialog id="new-personal-account" class="platform-dialog" aria-labelledby="new-personal-account-title" @if($errors->any() && session()->hasOldInput('display_name')) data-platform-dialog-auto-open @endif>
<div class="platform-dialog__header"><h2 id="new-personal-account-title">{{ __('Neues persönliches Konto') }}</h2><button type="button" class="icon-button" data-platform-dialog-close aria-label="{{ trans('platform_redesign.close') }}">@svg('heroicon-o-x-mark')</button></div>
<div class="platform-dialog__body"><form method="post" action="{{ route('clubunio.platform.account.create') }}" class="platform-form">@csrf
<label>{{ __('Benutzername') }}<input name="username" required maxlength="255" autocomplete="off" value="{{ old('username') }}"></label><label>{{ __('Anzeigename') }}<input name="display_name" required maxlength="255" value="{{ old('display_name') }}"></label>
<label>{{ __('Passwort') }}<input name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label><label>{{ __('Passwort bestätigen') }}<input name="password_confirmation" type="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label><div class="platform-actions"><button class="primary">@svg('heroicon-o-user-plus') {{ __('Konto erstellen') }}</button></div></form></div></dialog>
@endsection
