@extends('clubunio.portal.layout')
@push('head')<link rel="stylesheet" href="{{ asset('css/clubunio-workflows.css') }}?v=admissions-20261203-2">@endpush
@section('content')
<header class="page-heading"><div><a href="{{ route('clubunio.portal.registrations', ['tenant'=>$tenant->slug]) }}">{{ trans('Anmeldungen') }}</a><h1>{{ trans('registration_process.title') }}</h1></div></header>
@if(session('saved'))<p role="status">{{ trans('registration_process.saved') }}</p>@endif
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@include('clubunio.registration-process')
@if($facts['process'])
@php($p = $facts['process'])
<div class="cu-workflow cu-admission">
@if(!in_array($p['stage'], ['accepted','rejected','withdrawn'], true))
@foreach(['trial','recommend','repeat_trial','consent'] as $action)
@continue(!in_array($action, $facts['allowed_actions'], true))
@continue($action === 'trial' && !in_array($p['stage'], ['trial','sport_review'], true))
<details class="cu-admission-section"><summary>{{ trans('registration_process.actions.'.$action) }}</summary>
@if($action === 'trial')
@include('clubunio.portal.registration-trial-form', ['trial'=>null])
@else
<form method="post" class="registration-form" action="{{ route('clubunio.portal.registration.process.write',['tenant'=>$tenant->slug,'registration'=>$facts['registration_id'],'operation'=>$action==='trial'?'trials':'transition']) }}">
@csrf<input type="hidden" name="revision" value="{{ $p['revision'] }}"><input type="hidden" name="registration_revision" value="{{ $facts['registration_revision'] }}">
@if($action !== 'trial')<input type="hidden" name="action" value="{{ $action }}">@endif
@if($action === 'consent')
<p class="full-width">{{ trans('registration_process.consent_offline_help') }}</p>
<label>{{ trans('registration_process.consent_label') }}<select name="applicant_consent" required>@foreach(['confirmed','declined'] as $code)<option value="{{ $code }}">{{ $facts['options']['consent'][$code] ?? trans('registration_process.consent.'.$code) }}</option>@endforeach</select></label>
<label>{{ trans('registration_process.consent_source') }}<select name="consent_source" required><option value="applicant">{{ trans('registration_process.applicant') }}</option><option value="representative">{{ trans('representatives.title') }}</option></select></label>
<label>{{ trans('representatives.title') }}<select name="consent_representative_key"><option value="">{{ trans('Bitte wählen') }}</option>@foreach($facts['consent_representatives'] ?? [] as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
@endif
<label class="full-width">{{ trans($action === 'consent' ? 'registration_process.consent_evidence' : 'registration_process.reason') }}<textarea name="reason" required minlength="10" maxlength="1000"></textarea></label><button type="submit">{{ trans('Speichern') }}</button>
</form>
@endif
</details>
@endforeach
@if(in_array('trial', $facts['allowed_actions'], true))
@foreach($facts['trials'] as $trial)
@continue((int)$trial['team_season_id'] !== (int)$facts['team_season_id'])
<details class="cu-admission-section"><summary>{{ trans('registration_process.actions.trial') }} · {{ \Carbon\CarbonImmutable::parse($trial['starts_at'])->tz('Europe/Zurich')->format('d.m.Y H:i') }}</summary>
@include('clubunio.portal.registration-trial-form', ['trial'=>$trial])
</details>
@endforeach
@endif
@if(in_array('feedback',$facts['allowed_actions'],true) && $p['stage'] === 'trial')
@foreach($facts['trials'] as $trial)
@continue($trial['state'] !== 'attended' || (int)$trial['team_season_id'] !== (int)$facts['team_season_id'])
@php($own = collect($trial['feedback'])->firstWhere('account_id', auth('portal')->id()))
<details class="cu-admission-section"><summary>{{ trans('registration_process.actions.feedback') }} · {{ \Carbon\CarbonImmutable::parse($trial['starts_at'])->tz('Europe/Zurich')->format('d.m.Y H:i') }}</summary>
<form method="post" class="registration-form" action="{{ route('clubunio.portal.registration.process.write',['tenant'=>$tenant->slug,'registration'=>$facts['registration_id'],'operation'=>'feedback']) }}">@csrf
@foreach(['revision'=>$p['revision'],'registration_revision'=>$facts['registration_revision'],'trial_id'=>$trial['id'],'trial_revision'=>$trial['revision'],'feedback_revision'=>$own['revision']??0] as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
<label>{{ trans('registration_process.outcome') }}<select name="outcome" required>@foreach($facts['options']['feedback'] ?? [] as $code=>$label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</select></label>
<label>{{ trans('registration_process.feedback_note') }}<textarea name="note" required minlength="10" maxlength="2000">{{ $own['note'] ?? '' }}</textarea></label><button type="submit">{{ trans('Speichern') }}</button></form></details>
@endforeach
@endif
@endif
</div>
@endif
@endsection
