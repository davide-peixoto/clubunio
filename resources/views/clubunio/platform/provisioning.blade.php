@extends('clubunio.platform.layout')
@section('title', trans('platform_provisioning.title').' · ClubUnio')
@section('content')
<header class="platform-heading cu-platform-hero"><div><a class="cu-platform-back" href="{{ route('clubunio.platform.show',['id'=>$tenant->id,'section'=>'infrastructure']) }}">@svg('heroicon-o-arrow-left') {{ $tenant->name }}</a><h1>{{ trans('platform_provisioning.title') }}</h1><p>{{ trans('platform_provisioning.intro') }}</p></div></header>
<section class="platform-section"><h2>{{ trans('platform_provisioning.acceptance') }}</h2><div class="cu-platform-grid">
@foreach($state['providers'] as $kind=>$provider)
<article class="owner-card"><h3>{{ trans('platform_provisioning.providers.'.$kind) }}</h3><span class="cu-platform-badge">{{ trans('platform_provisioning.states.'.$provider['state']) }}</span><p>{{ trans('platform_provisioning.codes.'.$provider['code']) }}</p>
@if($provider['checked_at'])<p>{{ trans('platform_provisioning.checked_at') }}: {{ \Carbon\Carbon::parse($provider['checked_at'])->timezone('Europe/Zurich')->format('d.m.Y H:i') }}</p>@endif
@if($kind==='smtp')<a class="secondary" href="{{ route('clubunio.platform.smtp',$tenant->id) }}">{{ trans('platform_provisioning.configure_smtp') }}</a>@endif
@if($kind==='openai' && \Illuminate\Support\Facades\Route::has('clubunio.platform.ai'))<a class="secondary" href="{{ route('clubunio.platform.ai',$tenant->id) }}">{{ trans('platform_provisioning.configure_openai') }}</a>@endif
@if($kind==='domain')<a class="secondary" href="#domain-plans">{{ trans('platform_provisioning.domain_plans') }}</a>@endif
<details class="cu-platform-disclosure" @if($errors->any() && old('kind')===$kind) open @endif><summary>{{ trans('platform_provisioning.check_connection') }}</summary><p>{{ trans('platform_provisioning.probe_help.'.$kind) }}</p>
<form method="post" action="{{ route('clubunio.platform.provider-checks',$tenant->id) }}" class="platform-form">@csrf<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="configuration_revision" value="{{ $provider['configuration_revision'] }}">
<label class="platform-check"><input type="checkbox" name="confirmed" value="1" required>{{ trans('platform_provisioning.confirm_probe') }}</label>
@if($kind==='openai')<label class="platform-check"><input type="checkbox" name="allow_cost" value="1" required>{{ trans('platform_provisioning.cost_consent') }}</label>@endif
<div class="platform-actions"><button class="primary" @disabled(!$state['capabilities']['probes'])>{{ trans('platform_provisioning.run_probe') }}</button></div></form>
@unless($state['capabilities']['probes'])<p>{{ trans('platform_provisioning.probes_disabled') }}</p>@endunless
</details>
@if($provider['evidence'])<details class="cu-platform-disclosure"><summary>{{ trans('platform_provisioning.evidence') }}</summary>
@if(!empty($provider['evidence']['auth_verified']))<p>{{ trans('platform_provisioning.smtp_evidence') }}</p>@endif
@if(!empty($provider['evidence']['synthetic_headers_only']))<p>{{ trans('platform_provisioning.openai_evidence') }}</p>@endif
@foreach($provider['evidence']['domains']??[] as $observed)<p><strong>{{ $observed['host'] }}</strong> · {{ trans('platform_provisioning.tls_valid_until') }} {{ \Carbon\Carbon::parse($observed['tls_valid_until'])->format('d.m.Y H:i') }}</p><p>{{ trans('platform_provisioning.dns_provider') }}: {{ trans('platform_provisioning.dns_providers.'.$observed['dns_provider']) }}</p><p>{{ implode(', ',$observed['nameservers']) }}</p><p>{{ trans('platform_provisioning.automation.'.$observed['dns_automation']) }}</p>@endforeach
</details>@endif
</article>@endforeach
</div></section>
<section id="domain-plans" class="platform-section"><h2>{{ trans('platform_provisioning.domain_plans') }}</h2><p>{{ trans('platform_provisioning.no_provider_migration') }}</p>
<details class="cu-platform-disclosure" @if($errors->any() && session()->hasOldInput('host')) open @endif><summary>{{ trans('platform_provisioning.new_domain') }}</summary><form method="post" action="{{ route('clubunio.platform.domain-plans.create',$tenant->id) }}" class="platform-form">@csrf
<label>{{ trans('platform_provisioning.host') }}<input name="host" required maxlength="253" value="{{ old('host') }}" autocomplete="off" placeholder="club.example.org"></label><label>{{ trans('platform_provisioning.reason') }}<input name="reason" required minlength="10" maxlength="500" value="{{ session()->hasOldInput('host')?old('reason'):'' }}"></label><div class="platform-actions"><button class="primary">{{ trans('platform_provisioning.create_plan') }}</button></div></form></details>
@forelse($state['domains'] as $plan)
<article class="owner-card"><h3>{{ $plan['host'] }}</h3><p>{{ trans('platform_provisioning.plan_states.'.$plan['state']) }}</p>
@unless($plan['configuration_current'])<p role="status">{{ trans('platform_provisioning.configuration_changed') }}</p>@endunless
<h4>{{ trans('platform_provisioning.dns_records') }}</h4><div class="table-scroll"><table><thead><tr><th scope="col">{{ trans('platform_provisioning.record_type') }}</th><th scope="col">{{ trans('platform_provisioning.record_name') }}</th><th scope="col">{{ trans('platform_provisioning.record_value') }}</th></tr></thead><tbody><tr><td>TXT</td><td><code>{{ $plan['challenge']['name'] }}</code></td><td><code>{{ $plan['challenge']['value'] }}</code></td></tr>@foreach($plan['records'] as $record)<tr><td>{{ $record['type'] }}</td><td><code>{{ $record['name'] }}</code></td><td><code>{{ $record['value'] }}</code></td></tr>@endforeach</tbody></table></div>
@if(!$plan['records'])<p>{{ trans('platform_provisioning.target_unconfigured') }}</p>@endif
<p>{{ trans('platform_provisioning.challenge_expires') }}: {{ \Carbon\Carbon::parse($plan['challenge']['expires_at'])->timezone('Europe/Zurich')->format('d.m.Y H:i') }}</p>
<dl>@foreach(['ownership','dns','tls','binding'] as $kind)<div><dt>{{ trans('platform_provisioning.checks.'.$kind) }}</dt><dd>{{ trans('platform_provisioning.states.'.($plan['checks'][$kind]['state']??'pending')) }}</dd></div>@endforeach</dl>
<details class="cu-platform-disclosure" @if($errors->any() && old('plan_id')===$plan['id']) open @endif><summary>{{ trans('platform_provisioning.next_step') }}</summary><p>{{ trans('platform_provisioning.step_help') }}</p><form method="post" action="{{ route('clubunio.platform.domain-plans.step',['id'=>$tenant->id,'plan'=>$plan['id']]) }}" class="platform-form">@csrf<input type="hidden" name="plan_id" value="{{ $plan['id'] }}"><input type="hidden" name="revision" value="{{ $plan['revision'] }}"><input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
<label>{{ trans('platform_provisioning.action') }}<select name="action">@foreach($state['actions'] as $action)<option value="{{ $action }}" @selected(old('plan_id')===$plan['id'] && old('action')===$action)>{{ trans('platform_provisioning.actions.'.$action) }}</option>@endforeach</select></label><label>{{ trans('platform_provisioning.reason') }}<input name="reason" required minlength="10" maxlength="500" value="{{ old('plan_id')===$plan['id']?old('reason'):'' }}"></label><label class="platform-check"><input type="checkbox" name="confirmed" value="1" required>{{ trans('platform_provisioning.confirm_step') }}</label><div class="platform-actions"><button class="primary">{{ trans('platform_provisioning.run_step') }}</button></div></form></details>
@if(count($plan['jobs']))<details class="cu-platform-disclosure"><summary>{{ trans('platform_provisioning.job_history') }}</summary><div class="table-scroll"><table><thead><tr><th>{{ trans('platform_provisioning.action') }}</th><th>{{ trans('platform_provisioning.status') }}</th><th>{{ trans('platform_provisioning.result') }}</th></tr></thead><tbody>@foreach($plan['jobs'] as $job)<tr><td>{{ trans('platform_provisioning.actions.'.$job->action) }}</td><td>{{ trans('platform_provisioning.job_states.'.$job->state) }}</td><td>{{ trans('platform_provisioning.codes.'.$job->code) }}</td></tr>@endforeach</tbody></table></div></details>@endif
</article>@empty<p>{{ trans('platform_provisioning.no_plans') }}</p>@endforelse
</section>
@endsection
