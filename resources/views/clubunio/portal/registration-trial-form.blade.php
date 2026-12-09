<form method="post" class="registration-form" action="{{ route('clubunio.portal.registration.process.write', ['tenant'=>$tenant->slug, 'registration'=>$facts['registration_id'], 'operation'=>'trials']) }}">
@csrf
<input type="hidden" name="revision" value="{{ $facts['process']['revision'] }}">
<input type="hidden" name="registration_revision" value="{{ $facts['registration_revision'] }}">
@if($trial)
<input type="hidden" name="trial_id" value="{{ $trial['id'] }}">
<input type="hidden" name="trial_revision" value="{{ $trial['revision'] }}">
<input type="hidden" name="team_event_id" value="{{ $trial['team_event_id'] }}">
@endif
@foreach(['starts_at', 'ends_at'] as $field)
<label>{{ trans('registration_process.'.$field) }}<input type="datetime-local" name="{{ $field }}" step="1" required value="{{ $trial ? \Carbon\CarbonImmutable::parse($trial[$field])->tz('Europe/Zurich')->format('Y-m-d\TH:i:s') : '' }}"></label>
@endforeach
<label>{{ trans('registration_process.trial_state') }}<select name="state" required>@foreach($facts['options']['trial'] ?? [] as $code=>$label)<option value="{{ $code }}" @selected($code === ($trial['state'] ?? 'scheduled'))>{{ $label }}</option>@endforeach</select></label>
<label>{{ trans('registration_process.notes') }}<textarea name="notes" maxlength="2000">{{ $trial['notes'] ?? '' }}</textarea></label>
<p>{{ trans('registration_process.date_timezone') }}</p>
<label class="full-width">{{ trans('registration_process.reason') }}<textarea name="reason" required minlength="10" maxlength="1000"></textarea></label>
<button type="submit">{{ trans('Speichern') }}</button>
</form>
