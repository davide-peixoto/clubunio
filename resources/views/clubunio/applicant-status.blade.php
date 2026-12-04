@extends('clubunio.portal.layout')
@section('content')
<header class="page-heading"><h1>{{ trans('registration_onboarding.title') }}</h1>
<form method="post" action="{{ route('clubunio.portal.logout') }}">@csrf<button type="submit">{{ __('Abmelden') }}</button></form></header>
<p>{{ trans('registration_onboarding.status_help') }}</p>
<div class="table-scroll"><table><thead><tr>
    <th>{{ trans('registration_onboarding.club') }}</th><th>{{ trans('registration_onboarding.applicant') }}</th><th>{{ trans('registration_onboarding.status') }}</th>
</tr></thead><tbody>@foreach($applications as $application)<tr>
    <td>{{ $application['club'] }}</td><td>{{ $application['applicant'] }}</td><td>{{ $application['status'] }}</td>
</tr>@endforeach</tbody></table></div>
<p>{{ trans('registration_onboarding.app_help') }}</p>
<footer>{{ trans('Powered by ClubUnio') }}</footer>
@endsection
