@extends('clubunio.portal.layout')
@section('content')
<div class="page-heading"><h1>{{ $member->display_name }} — {{ trans('association.dossier') }}</h1>
<a class="icon-button" href="{{ route('clubunio.portal.members', $tenant->slug) }}" title="{{ __('Mitglieder') }}" aria-label="{{ __('Mitglieder') }}">@svg('heroicon-o-arrow-left')</a></div>
<dl class="card">
    <dt>{{ __('Geburtsdatum') }}</dt><dd>{{ $member->birth_date?->format('d.m.Y') ?: '–' }}</dd>
    <dt>{{ trans('association.ahv') }}</dt><dd>{{ $ahv ?: trans('association.missing') }}</dd>
    <dt>{{ trans('association.js_number') }}</dt><dd>{{ $member->js_number ?: '–' }}</dd>
    <dt>{{ trans('association.person_id') }}</dt><dd>{{ $member->sfv_person_id ?: '–' }}</dd>
    <dt>{{ __('Passnummer') }}</dt><dd>{{ $member->pass_number ?: '–' }}</dd>
</dl>
@endsection
