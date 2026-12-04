<div class="cu-workflow cu-admission">
    <header class="cu-workflow-heading"><strong>{{ $facts['name'] }}</strong><span>{{ $facts['team'] ?? trans('Nicht zugeordnet') }}</span></header>
    @if(!$facts['process'])
        <p>{{ trans($facts['enabled'] ? 'registration_process.empty' : 'registration_process.not_configured') }}</p>
    @else
        @php($p = $facts['process'])
        @if(!empty($p['completed_at']))
            <p role="status">{{ trans('registration_onboarding.historical_completed') }}</p>
        @else
        <dl class="cu-workflow-facts cu-approval-entry-facts">
            <div><dt>{{ trans('Status') }}</dt><dd>{{ $facts['options']['stage'][$p['stage']] ?? trans('registration_process.stage.'.$p['stage']) }}</dd></div>
            <div><dt>{{ trans('registration_process.consent_label') }}</dt><dd>{{ $facts['options']['consent'][$p['applicant_consent']] ?? trans('registration_process.consent.'.$p['applicant_consent']) }}</dd></div>
            <div><dt>{{ trans('registration_process.entry_on') }}</dt><dd>{{ $p['agreed_entry_on'] ? \Carbon\CarbonImmutable::parse($p['agreed_entry_on'])->format('d.m.Y') : '–' }}</dd></div>
            <div><dt>{{ trans('registration_process.license_label') }}</dt><dd>{{ $facts['options']['license'][$p['license_state']] ?? trans('registration_process.license.'.$p['license_state']) }}</dd></div>
        </dl>
        @if($p['stage'] !== 'accepted' && $facts['acceptance_blockers'])
            <section class="cu-admission-section"><h3>{{ trans('registration_process.blockers') }}</h3><ul class="cu-admission-blockers">@foreach($facts['acceptance_blockers'] as $blocker)<li>{{ trans('registration_process.errors.'.$blocker) }}</li>@endforeach</ul></section>
        @endif
        <section class="cu-admission-section"><h3>{{ trans('registration_process.trial_title') }}</h3>
            @forelse($facts['trials'] as $trial)
                <article class="cu-admission-trial"><strong>{{ \Carbon\CarbonImmutable::parse($trial['starts_at'])->tz('Europe/Zurich')->format('d.m.Y H:i') }} – {{ \Carbon\CarbonImmutable::parse($trial['ends_at'])->tz('Europe/Zurich')->format('H:i') }}</strong>
                    <p>{{ $facts['options']['trial'][$trial['state']] ?? trans('registration_process.trial.'.$trial['state']) }}</p><p>{{ $trial['notes'] }}</p>
                    @foreach($trial['feedback'] as $feedback)<p>{{ $facts['options']['feedback'][$feedback['outcome']] ?? trans('registration_process.feedback.'.$feedback['outcome']) }}: {{ $feedback['note'] }}</p>@endforeach
                </article>
            @empty<p>{{ trans('registration_process.no_trial') }}</p>@endforelse
        </section>
        @endif
        <section class="cu-admission-section"><h3>{{ trans('registration_process.history') }}</h3>
            @foreach($facts['history'] as $event)<article class="cu-admission-history"><strong>{{ trans('registration_process.actions.'.$event['operation']) }}</strong>
                <span>{{ \Carbon\CarbonImmutable::parse($event['created_at'])->tz('Europe/Zurich')->format('d.m.Y H:i') }}</span>
                @if($event['details']['reason'] ?? null)<p>{{ $event['details']['reason'] }}</p>@endif</article>@endforeach
        </section>
    @endif
</div>
