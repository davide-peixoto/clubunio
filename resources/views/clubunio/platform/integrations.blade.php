@extends('clubunio.platform.layout')
@push('head')
<link rel="stylesheet" href="{{ asset('css/clubunio-integrations.css') }}?v={{ filemtime(public_path('css/clubunio-integrations.css')) }}">
<script type="module" src="{{ asset('js/clubunio-payment-routing.js') }}?v={{ filemtime(public_path('js/clubunio-payment-routing.js')) }}"></script>
@endpush
@section('content')
<div class="cu-integrations">
<div class="platform-heading cu-platform-hero cu-integrations-hero"><div><span class="platform-eyebrow">{{ $tenant->name }}</span><h1>{{ trans('integrations.title') }}</h1><p>{{ trans(($simulationAvailable ?? false) ? 'integrations.intro' : 'accounting_integrations.intro') }}</p></div><a href="{{ route('clubunio.platform.show', $tenant->id) }}">{{ trans('integrations.back') }}</a></div>
@if($simulationAvailable ?? false)<p class="cu-integrations-notice" role="status">{{ trans('integrations.simulation_only') }}</p>@elseif($accountingAvailable ?? false)<p class="cu-integrations-notice" role="status">{{ trans('accounting_integrations.notice') }}</p>@endif
@if(session('accounting_result'))<p class="cu-integrations-feedback" role="status">{{ trans('accounting_integrations.results.'.session('accounting_result')) }}</p>@endif
@if(session('sandbox_saved'))<p class="cu-integrations-feedback" role="status">{{ trans('payment_sandbox.saved') }}</p>@endif
@if($simulationAvailable ?? false)
@if(session('integration_saved'))<p class="cu-integrations-feedback" role="status">{{ trans('integrations.saved') }}</p>@endif
@if(session('payment_routing_saved'))<p class="cu-integrations-feedback" role="status">{{ trans('payment_routing.saved') }}</p>@endif
@if(session('payment_event_replayed'))<p class="cu-integrations-feedback" role="status">{{ trans('integrations.events.replayed') }}</p>@endif
@if($eventPreview = session('payment_events_preview'))
<p class="cu-integrations-feedback" role="status">{{ trans('integrations.events.result', ['provider' => $providers[$eventPreview['provider']]['name'], 'scenario' => trans('integrations.events.scenarios.'.$eventPreview['scenario'])]) }}
{{ trans('integrations.events.result_counts', ['events' => $eventPreview['event_count'], 'deliveries' => $eventPreview['delivery_count'], 'status' => trans('integrations.events.states.'.$eventPreview['event_status'])]) }}</p>
@endif
@if($preview = session('integration_preview'))
<p class="cu-integrations-feedback" role="status">{{ trans('integrations.preview_result', ['status' => trans('integrations.scenarios.'.$preview['scenario'])]) }}</p>
@endif
@if($saferpayPreview = session('saferpay_preview'))
<p class="cu-integrations-feedback" role="status">{{ trans('integrations.saferpay_preview.result', ['status' => trans('integrations.saferpay_preview.scenarios.'.$saferpayPreview['scenario'])]) }} {{ trans('integrations.saferpay_preview.steps', ['count' => $saferpayPreview['step_count']]) }}</p>
@endif
@endif
@if($accountingAvailable ?? false)
<section class="cu-integrations-section" aria-labelledby="canonical-accounting-title" data-accounting-connections>
<header class="cu-integrations-section-heading"><h2 id="canonical-accounting-title">{{ trans('accounting_integrations.title') }}</h2><p>{{ trans('accounting_integrations.description') }}</p></header>
@if(!$accountingInstalled)
<p role="status">{{ trans('accounting_integrations.migration_required') }}</p>
@else
<div class="cu-integrations-list">
@foreach($accountingConnections as $accountingProvider => $accountingConnection)
<details class="cu-integrations-item cu-integrations-provider" @if($errors->any() && old('_accounting_form') && $accountingConnection['selected']) open @endif>
<summary class="cu-integrations-summary"><strong class="cu-integrations-label">{{ $providers[$accountingProvider]['name'] }}</strong><span class="cu-integrations-value">{{ trans('accounting_integrations.statuses.'.$accountingConnection['status']) }}@if($accountingConnection['selected']) · {{ trans('accounting_integrations.selected') }}@endif</span><span class="cu-integrations-edit">{{ trans('accounting_integrations.details') }}</span></summary>
<div class="cu-integrations-body">
<p>{{ trans('accounting_integrations.source_managed') }}</p>
<p>{{ trans('accounting_integrations.source_availability.'.($accountingConnection['source_available'] ? 'available' : 'missing')) }}</p>
<p>{{ trans('accounting_integrations.adoption.'.($accountingConnection['adopted'] ? 'adopted' : 'not_adopted')) }}</p>
<p>{{ trans('accounting_integrations.verification') }}</p>
<p>{{ trans('accounting_integrations.reference_state.'.($accountingConnection['reference_valid'] ? 'valid' : 'invalid')) }}</p>
<p>{{ trans('accounting_integrations.revision', ['revision' => $accountingConnection['revision']]) }}</p>
@if(in_array($accountingConnection['status'], ['stale','invalid'], true))<p>{{ trans('accounting_integrations.binding_review') }}</p>@endif
</div></details>
@endforeach
</div>
@if(collect($accountingConnections)->contains(fn ($row) => $row['selected']))
<form method="post" action="{{ route('clubunio.platform.integrations.accounting-adopt', $tenant->id) }}" class="platform-form cu-integrations-form" data-accounting-adopt>
@csrf
<p>{{ trans('accounting_integrations.action_help') }}</p>
<label class="cu-integrations-reason">{{ trans('integrations.reason') }}<input name="reason" value="{{ old('_accounting_form') ? old('reason') : '' }}" required minlength="10" maxlength="500"></label>
<div class="cu-integrations-actions"><button class="primary">{{ trans('accounting_integrations.adopt_or_check') }}</button></div>
</form>
@else<p>{{ trans('accounting_integrations.no_selected_provider') }}</p>@endif
@endif
</section>
@if($platformAccounting ?? null)
<section class="cu-integrations-section" aria-labelledby="platform-accounting-title" data-accounting-platform-scope>
<header class="cu-integrations-section-heading"><h2 id="platform-accounting-title">{{ trans('accounting_integrations.platform.title') }}</h2><p>{{ trans('accounting_integrations.platform.description') }}</p></header>
<details class="cu-integrations-item cu-integrations-provider">
<summary class="cu-integrations-summary"><strong class="cu-integrations-label">{{ $providers['erpnext']['name'] }}</strong><span class="cu-integrations-value">{{ trans('accounting_integrations.platform.'.(!$platformAccounting['enabled'] ? 'disabled' : ($platformAccounting['configured'] ? 'configured' : 'unconfigured'))) }}</span><span class="cu-integrations-edit">{{ trans('accounting_integrations.details') }}</span></summary>
<div class="cu-integrations-body">
<p>{{ trans('accounting_integrations.platform.local_only') }}</p>
@if($platformAccounting['origin'])<p>{{ trans('accounting_integrations.platform.origin', ['origin' => $platformAccounting['origin']]) }}</p>@endif
@if($platformAccounting['namespace'])<p>{{ trans('accounting_integrations.platform.namespace', ['namespace' => $platformAccounting['namespace']]) }}</p>@endif
<p>{{ trans('accounting_integrations.platform.'.($platformAccounting['credential_present'] ? 'credentials_present' : 'credentials_missing')) }}</p>
</div></details>
</section>
@endif
@endif
@if(!($simulationAvailable ?? false) && !($accountingAvailable ?? false) && !($sandboxAvailable ?? false))<p role="status">{{ trans('accounting_integrations.unavailable') }}</p>@endif
@if($simulationAvailable ?? false)
@if(!$installed)
<p role="status">{{ trans('integrations.migration_required') }}</p>
@else
<section class="cu-integrations-section" aria-labelledby="payment-routing-title">
<header class="cu-integrations-section-heading"><h2 id="payment-routing-title">{{ trans('payment_routing.title') }}</h2><p>{{ trans('payment_routing.description') }}</p></header>
@if(!$paymentRouting['installed'])
<p role="status">{{ trans('payment_routing.migration_required') }}</p>
@else
<div class="cu-integrations-list">
@foreach($paymentRouting['policies'] as $purpose => $policy)
@php
    $submitted = old('purpose') === $purpose && old('mode', 'simulation') === 'simulation';
    $selectedMode = $submitted ? old('online_mode', $policy['online_mode']) : $policy['online_mode'];
    $selectedConnection = $submitted ? old('connection_id', $policy['connection_id']) : $policy['connection_id'];
    $preview = $policy['preview'];
    $summaryState = in_array($preview['reason'], ['disabled', 'not_configured', 'unavailable'], true) ? $preview['reason'] : 'review';
@endphp
<details class="cu-integrations-item cu-integrations-routing" @if($errors->any() && $submitted) open @endif>
<summary class="cu-integrations-summary">
<strong class="cu-integrations-label" id="payment-routing-{{ $purpose }}">{{ trans('payment_routing.purposes.'.$purpose) }}</strong>
<span class="cu-integrations-value">@if($preview['allowed']){{ $providers[$preview['provider']]['name'] }}@if($policy['online_mode'] === 'inherit') <span class="cu-integrations-mode">{{ trans('payment_routing.purposes.default') }}</span>@endif @else{{ trans('payment_routing.summary_states.'.$summaryState) }}@endif</span>
<span class="cu-integrations-edit">{{ trans('integrations.edit') }}</span>
</summary>
<div class="cu-integrations-body">
<p class="cu-integrations-effective">{{ trans('payment_routing.effective') }}:
@if($preview['allowed']){{ trans('payment_routing.effective_provider', ['provider' => $providers[$preview['provider']]['name'], 'id' => $preview['connection_id']]) }}@else{{ trans('payment_routing.reasons.'.$preview['reason']) }}@endif
</p>
<form method="post" action="{{ route('clubunio.platform.integrations.payment-routing', $tenant->id) }}" class="platform-form cu-integrations-form" data-payment-routing-form>
@csrf
<input type="hidden" name="purpose" value="{{ $purpose }}"><input type="hidden" name="revision" value="{{ $policy['revision'] }}">
<label>{{ trans('payment_routing.online_payment') }}<select name="online_mode">
@foreach($purpose === 'default' ? ['disabled','enabled'] : ['disabled','enabled','inherit'] as $onlineMode)
<option value="{{ $onlineMode }}" @selected($selectedMode === $onlineMode)>{{ trans('payment_routing.modes.'.$onlineMode) }}</option>
@endforeach
</select></label>
<label>{{ trans('payment_routing.connection') }}<select name="connection_id">
<option value="">{{ trans('payment_routing.no_connection') }}</option>
@foreach($paymentRouting['connections'] as $routingConnection)
@if(in_array('payment.checkout.create', $routingConnection['capabilities'], true))
<option value="{{ $routingConnection['id'] }}" @selected((string)$selectedConnection === (string)$routingConnection['id']) @disabled($routingConnection['status'] !== 'ready')>{{ trans('payment_routing.connection_option', ['provider' => $routingConnection['name'], 'id' => $routingConnection['id'], 'status' => trans('integrations.'.$routingConnection['status'])]) }}</option>
@endif
@endforeach
</select></label>
<label class="cu-integrations-reason">{{ trans('integrations.reason') }}<input name="reason" value="{{ $submitted ? old('reason') : '' }}" required minlength="10" maxlength="500"></label>
<div class="cu-integrations-actions"><button class="primary">{{ trans('payment_routing.save') }}</button></div>
</form>
</div></details>
@endforeach
</div>
@endif
</section>
<div class="cu-integrations-connections">
@foreach(['payments','accounting'] as $category)
<section class="cu-integrations-section" aria-labelledby="integrations-{{ $category }}">
<header class="cu-integrations-section-heading"><h2 id="integrations-{{ $category }}">{{ trans('integrations.connection_groups.'.$category) }}</h2></header>
<div class="cu-integrations-list">
@foreach($providers as $provider => $definition)
@continue($definition['category'] !== $category)
@php
    $connection = $connections->get($provider);
    $providerSubmitted = old('provider') === $provider && !old('purpose') && old('mode', 'simulation') === 'simulation';
    $providerStatus = $connection?->status ?? 'disabled';
    $selectedStatus = $providerSubmitted ? old('status', $providerStatus) : $providerStatus;
    $hasEvents = $paymentEventsInstalled && in_array($provider, ['stripe','payrexx'], true);
    $hasPreview = $providerStatus === 'ready' && in_array($provider, ['raisenow','saferpay'], true);
    $diagnosticFallback = $errors->any() && !old('purpose') && !old('provider') && old('mode', 'simulation') === 'simulation' && ($hasEvents || $hasPreview);
@endphp
<details class="cu-integrations-item cu-integrations-provider" @if(($errors->any() && $providerSubmitted) || $diagnosticFallback) open @endif>
<summary class="cu-integrations-summary"><strong class="cu-integrations-label">{{ $definition['name'] }}</strong><span class="cu-integrations-value">{{ trans('integrations.connection_states.'.$providerStatus) }}</span><span class="cu-integrations-edit">{{ trans('integrations.edit') }}</span></summary>
<div class="cu-integrations-body">
<p class="cu-integrations-capabilities">{{ trans('integrations.capabilities') }}: @foreach($definition['capabilities'] as $capability){{ trans('integrations.features.'.str_replace('.', '_', $capability)) }}@if(!$loop->last), @endif @endforeach</p>
<form method="post" action="{{ route('clubunio.platform.integrations', $tenant->id) }}" class="platform-form cu-integrations-form">@csrf
<input type="hidden" name="provider" value="{{ $provider }}"><input type="hidden" name="mode" value="simulation"><input type="hidden" name="revision" value="{{ $connection?->revision ?? 0 }}">
<label>{{ trans('integrations.status') }}<select name="status">@foreach(['disabled','ready'] as $status)<option value="{{ $status }}" @selected($selectedStatus === $status)>{{ trans('integrations.'.$status) }}</option>@endforeach</select></label>
<label class="cu-integrations-reason">{{ trans('integrations.reason') }}<input name="reason" value="{{ $providerSubmitted ? old('reason') : '' }}" required minlength="10" maxlength="500"></label><div class="cu-integrations-actions"><button class="primary">{{ trans('integrations.save') }}</button></div>
</form>
@if($hasEvents || $hasPreview)
<details class="cu-integrations-diagnostics" @if(($errors->any() && $providerSubmitted && old('scenario') !== null) || $diagnosticFallback) open @endif><summary>{{ trans('integrations.diagnostics') }}</summary><div class="cu-integrations-diagnostics-body">
@if($hasEvents)
<p>{{ trans('integrations.events.overview', ['total' => $paymentEventCounts[$provider]['total'], 'pending' => $paymentEventCounts[$provider]['pending'], 'review' => $paymentEventCounts[$provider]['review']]) }}</p>
@if($paymentEventRows[$provider]->isNotEmpty())
<details class="cu-integrations-event-history" @if($diagnosticFallback) open @endif><summary>{{ trans('integrations.events.recent') }}</summary><ul>
@foreach($paymentEventRows[$provider] as $eventRow)
<li><p>{{ trans('integrations.events.row', ['id' => $eventRow->id, 'status' => trans('integrations.events.states.'.$eventRow->status), 'attempts' => $eventRow->attempts]) }}</p>
@if($connection?->status === 'ready' && in_array($eventRow->status, ['retry','review'], true))
<form method="post" action="{{ route('clubunio.platform.integrations.events-replay', [$tenant->id, $eventRow->id]) }}" class="platform-form">@csrf
<label>{{ trans('integrations.events.replay_reason') }}<input name="reason" required minlength="10" maxlength="500"></label><button>{{ trans('integrations.events.replay') }}</button>
</form>
@endif
</li>
@endforeach
</ul></details>
@endif
@if($connection?->status === 'ready')
<form method="post" action="{{ route('clubunio.platform.integrations.events-simulation', $tenant->id) }}" class="platform-form cu-integrations-test-form">@csrf
<input type="hidden" name="provider" value="{{ $provider }}"><h3>{{ trans('integrations.events.title') }}</h3>
<label>{{ trans('integrations.events.scenario') }}<select name="scenario">
@foreach(\App\ClubUnio\Integrations\Payments\PaymentEventsDevelopmentSimulation::SCENARIOS as $scenario)<option value="{{ $scenario }}">{{ trans('integrations.events.scenarios.'.$scenario) }}</option>@endforeach
</select></label><button class="primary">{{ trans('integrations.events.start') }}</button>
</form>
@endif
@endif
@if($provider === 'raisenow' && $connection?->status === 'ready')
<form method="post" action="{{ route('clubunio.platform.integrations.raisenow-simulation', $tenant->id) }}" class="platform-form cu-integrations-test-form">@csrf
<h3>{{ trans('integrations.preview_title') }}</h3><label>{{ trans('integrations.preview_scenario') }}<select name="scenario">
@foreach(['pending','redirect','succeeded','failed'] as $scenario)<option value="{{ $scenario }}">{{ trans('integrations.scenarios.'.$scenario) }}</option>@endforeach
</select></label><button class="primary">{{ trans('integrations.preview_start') }}</button>
</form>
@endif
@if($provider === 'saferpay' && $connection?->status === 'ready')
<form method="post" action="{{ route('clubunio.platform.integrations.saferpay-simulation', $tenant->id) }}" class="platform-form cu-integrations-test-form">@csrf
<h3>{{ trans('integrations.saferpay_preview.title') }}</h3><label>{{ trans('integrations.saferpay_preview.scenario') }}<select name="scenario">
@foreach(\App\ClubUnio\Integrations\Payments\SaferpayPaymentSimulation::SCENARIOS as $scenario)<option value="{{ $scenario }}">{{ trans('integrations.saferpay_preview.scenarios.'.$scenario) }}</option>@endforeach
</select></label><button class="primary">{{ trans('integrations.saferpay_preview.start') }}</button>
</form>
@endif
</div></details>
@endif
</div></details>
@endforeach
</div></section>
@endforeach
</div>
@endif
@endif
@if($sandboxAvailable ?? false)
<details class="cu-integrations-item cu-integrations-sandbox" @if($errors->any() && old('mode') === 'sandbox') open @endif>
<summary class="cu-integrations-summary cu-integrations-sandbox-heading"><strong class="cu-integrations-label" id="sandbox-connections-title">{{ trans('payment_sandbox.title') }}</strong><span class="cu-integrations-value">{{ trans('integrations.connection_groups.payments') }}</span><span class="cu-integrations-edit">{{ trans('integrations.edit') }}</span></summary>
<div class="cu-integrations-body">
<p>{{ trans('payment_sandbox.description') }}</p><p>{{ trans('payment_sandbox.notice') }}</p>
<div class="cu-integrations-list">
@foreach($sandboxConnections as $sandboxProvider => $sandboxConnection)
@php
    $sandboxProviderSubmitted = old('mode') === 'sandbox' && old('provider') === $sandboxProvider && !old('purpose');
    $sandboxSelectedStatus = $sandboxProviderSubmitted ? old('status', $sandboxConnection['status']) : $sandboxConnection['status'];
@endphp
<details class="cu-integrations-item cu-integrations-provider cu-integrations-sandbox-provider" @if($errors->any() && $sandboxProviderSubmitted) open @endif>
<summary class="cu-integrations-summary"><strong class="cu-integrations-label" id="sandbox-provider-{{ $sandboxProvider }}">{{ $providers[$sandboxProvider]['name'] }}</strong><span class="cu-integrations-value">{{ trans('integrations.connection_states.'.$sandboxConnection['status']) }} · {{ trans('payment_sandbox.'.($sandboxConnection['configured'] ? 'configured' : 'not_configured')) }}</span><span class="cu-integrations-edit">{{ trans('integrations.edit') }}</span></summary>
<div class="cu-integrations-body">
@if($sandboxConnection['external_account_id'])<p>{{ trans('payment_sandbox.account', ['account' => $sandboxConnection['external_account_id']]) }}</p>@endif
@if($sandboxConnection['has_webhook_secret'])<p>{{ trans('payment_sandbox.webhook_configured') }}</p>@endif
<p id="sandbox-credentials-help-{{ $sandboxProvider }}">{{ trans('payment_sandbox.credentials_help') }}</p>
<form method="post" action="{{ route('clubunio.platform.integrations.sandbox', $tenant->id) }}" class="platform-form cu-integrations-form" autocomplete="off">
@csrf
<input type="hidden" name="provider" value="{{ $sandboxProvider }}"><input type="hidden" name="mode" value="sandbox"><input type="hidden" name="revision" value="{{ $sandboxConnection['revision'] }}">
@foreach(match($sandboxProvider) { 'stripe' => ['api_key','account_id','webhook_secret'], 'sumup' => ['api_key','merchant_code'], 'saferpay' => ['authorization','customer_id','terminal_id'] } as $credentialField)
<label>{{ trans('payment_sandbox.'.$credentialField) }}<input type="password" name="credentials[{{ $credentialField }}]" autocomplete="new-password" spellcheck="false" maxlength="2048" aria-describedby="sandbox-credentials-help-{{ $sandboxProvider }}"></label>
@endforeach
<label>{{ trans('integrations.status') }}<select name="status">@foreach(['disabled','ready'] as $sandboxStatus)<option value="{{ $sandboxStatus }}" @selected($sandboxSelectedStatus === $sandboxStatus)>{{ trans('integrations.connection_states.'.$sandboxStatus) }}</option>@endforeach</select></label>
<label class="cu-integrations-reason">{{ trans('integrations.reason') }}<input name="reason" value="{{ $sandboxProviderSubmitted ? old('reason') : '' }}" required minlength="10" maxlength="500"></label><div class="cu-integrations-actions"><button class="primary">{{ trans('payment_sandbox.save') }}</button></div>
</form>
</div></details>
@endforeach
</div>
@if($sandboxRouting['installed'])
<header class="cu-integrations-section-heading"><h3>{{ trans('payment_sandbox.routing_title') }}</h3><p>{{ trans('payment_sandbox.routing_description') }}</p></header>
<div class="cu-integrations-list">
@foreach($sandboxRouting['policies'] as $sandboxPurpose => $sandboxPolicy)
@php
    $sandboxSubmitted = old('mode') === 'sandbox' && old('purpose') === $sandboxPurpose;
    $sandboxSelectedMode = $sandboxSubmitted ? old('online_mode', $sandboxPolicy['online_mode']) : $sandboxPolicy['online_mode'];
    $sandboxSelectedConnection = $sandboxSubmitted ? old('connection_id', $sandboxPolicy['connection_id']) : $sandboxPolicy['connection_id'];
    $sandboxPreview = $sandboxPolicy['preview'];
    $sandboxSummaryState = in_array($sandboxPreview['reason'], ['disabled', 'not_configured', 'unavailable'], true) ? $sandboxPreview['reason'] : 'review';
@endphp
<details class="cu-integrations-item cu-integrations-routing cu-integrations-sandbox-routing" @if($errors->any() && $sandboxSubmitted) open @endif>
<summary class="cu-integrations-summary"><strong class="cu-integrations-label" id="sandbox-routing-{{ $sandboxPurpose }}">{{ trans('payment_routing.purposes.'.$sandboxPurpose) }}</strong><span class="cu-integrations-value">@if($sandboxPreview['allowed']){{ $providers[$sandboxPreview['provider']]['name'] }}@if($sandboxPolicy['online_mode'] === 'inherit') <span class="cu-integrations-mode">{{ trans('payment_routing.purposes.default') }}</span>@endif @else{{ trans('payment_routing.summary_states.'.$sandboxSummaryState) }}@endif</span><span class="cu-integrations-edit">{{ trans('integrations.edit') }}</span></summary>
<div class="cu-integrations-body">
<p class="cu-integrations-effective">{{ trans('payment_routing.effective') }}: @if($sandboxPreview['allowed']){{ $providers[$sandboxPreview['provider']]['name'] }} · {{ trans('payment_sandbox.title') }}@else{{ trans('payment_routing.reasons.'.$sandboxPreview['reason']) }}@endif</p>
<form method="post" action="{{ route('clubunio.platform.integrations.payment-routing', $tenant->id) }}" class="platform-form cu-integrations-form" data-payment-routing-form>
@csrf
<input type="hidden" name="purpose" value="{{ $sandboxPurpose }}"><input type="hidden" name="mode" value="sandbox"><input type="hidden" name="revision" value="{{ $sandboxPolicy['revision'] }}">
<label>{{ trans('payment_routing.online_payment') }}<select name="online_mode">
@foreach($sandboxPurpose === 'default' ? ['disabled','enabled'] : ['disabled','enabled','inherit'] as $sandboxOnlineMode)<option value="{{ $sandboxOnlineMode }}" @selected($sandboxSelectedMode === $sandboxOnlineMode)>{{ trans('payment_routing.modes.'.$sandboxOnlineMode) }}</option>@endforeach
</select></label>
<label>{{ trans('payment_routing.connection') }}<select name="connection_id"><option value="">{{ trans('payment_routing.no_connection') }}</option>
@foreach($sandboxRouting['connections'] as $sandboxRoutingConnection)
@if(in_array('payment.checkout.create', $sandboxRoutingConnection['capabilities'], true))
<option value="{{ $sandboxRoutingConnection['id'] }}" @selected((string)$sandboxSelectedConnection === (string)$sandboxRoutingConnection['id']) @disabled($sandboxRoutingConnection['status'] !== 'ready')>{{ trans('payment_routing.connection_option', ['provider' => $sandboxRoutingConnection['name'], 'id' => $sandboxRoutingConnection['id'], 'status' => trans('integrations.connection_states.'.$sandboxRoutingConnection['status'])]) }}</option>
@endif
@endforeach
</select></label>
<label class="cu-integrations-reason">{{ trans('integrations.reason') }}<input name="reason" value="{{ $sandboxSubmitted ? old('reason') : '' }}" required minlength="10" maxlength="500"></label><div class="cu-integrations-actions"><button class="primary">{{ trans('payment_routing.save') }}</button></div>
</form>
</div></details>
@endforeach
</div>
@endif
</div></details>
@endif
@if($simulationAvailable ?? false)
<details class="cu-integrations-help"><summary>{{ trans('integrations.help_title') }}</summary><div class="cu-integrations-body"><p>{{ trans('payment_routing.connection_help') }}</p><p>{{ trans('payment_routing.accounting_independent') }}</p><p>{{ trans('payment_routing.existing_attempts') }}</p><p>{{ trans('integrations.diagnostics_help') }}</p></div></details>
@endif
</div>
@endsection
