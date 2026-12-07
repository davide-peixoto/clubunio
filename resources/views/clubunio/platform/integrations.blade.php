@extends('clubunio.platform.layout')
@push('head')
<script type="module" src="{{ asset('js/clubunio-payment-routing.js') }}?v={{ filemtime(public_path('js/clubunio-payment-routing.js')) }}"></script>
@endpush
@section('content')
<div class="platform-heading cu-platform-hero"><div><span class="platform-eyebrow">{{ $tenant->name }}</span><h1>{{ trans('integrations.title') }}</h1><p>{{ trans('integrations.intro') }}</p></div><a href="{{ route('clubunio.platform.show', $tenant->id) }}">{{ trans('integrations.back') }}</a></div>
<p role="status">{{ trans('integrations.simulation_only') }}</p>
@if(session('integration_saved'))<p role="status">{{ trans('integrations.saved') }}</p>@endif
@if(session('payment_routing_saved'))<p role="status">{{ trans('payment_routing.saved') }}</p>@endif
@if(session('payment_event_replayed'))<p role="status">{{ trans('integrations.events.replayed') }}</p>@endif
@if($eventPreview = session('payment_events_preview'))
<p role="status">{{ trans('integrations.events.result', ['provider' => $providers[$eventPreview['provider']]['name'], 'scenario' => trans('integrations.events.scenarios.'.$eventPreview['scenario'])]) }}
{{ trans('integrations.events.result_counts', ['events' => $eventPreview['event_count'], 'deliveries' => $eventPreview['delivery_count'], 'status' => trans('integrations.events.states.'.$eventPreview['event_status'])]) }}</p>
@endif
@if($preview = session('integration_preview'))
<p role="status">{{ trans('integrations.preview_result', ['status' => trans('integrations.scenarios.'.$preview['scenario'])]) }}</p>
@endif
@if($saferpayPreview = session('saferpay_preview'))
<p role="status">{{ trans('integrations.saferpay_preview.result', ['status' => trans('integrations.saferpay_preview.scenarios.'.$saferpayPreview['scenario'])]) }} {{ trans('integrations.saferpay_preview.steps', ['count' => $saferpayPreview['step_count']]) }}</p>
@endif
@if(!$installed)<p role="status">{{ trans('integrations.migration_required') }}</p>@else
<section class="platform-section" aria-labelledby="payment-routing-title">
<h2 id="payment-routing-title">{{ trans('payment_routing.title') }}</h2>
<p>{{ trans('payment_routing.description') }}</p>
<p>{{ trans('payment_routing.accounting_independent') }}</p>
@if(!$paymentRouting['installed'])
<p role="status">{{ trans('payment_routing.migration_required') }}</p>
@else
<div class="cu-platform-grid">
@foreach($paymentRouting['policies'] as $purpose => $policy)
@php
    $submitted = old('purpose') === $purpose;
    $selectedMode = $submitted ? old('online_mode', $policy['online_mode']) : $policy['online_mode'];
    $selectedConnection = $submitted ? old('connection_id', $policy['connection_id']) : $policy['connection_id'];
    $preview = $policy['preview'];
@endphp
<section class="platform-section cu-platform-card" aria-labelledby="payment-routing-{{ $purpose }}">
<h3 id="payment-routing-{{ $purpose }}">{{ trans('payment_routing.purposes.'.$purpose) }}</h3>
<p>{{ trans('payment_routing.effective') }}:
@if($preview['allowed'])
{{ trans('payment_routing.effective_provider', ['provider' => $providers[$preview['provider']]['name'], 'id' => $preview['connection_id']]) }}
@else
{{ trans('payment_routing.reasons.'.$preview['reason']) }}
@endif
</p>
<form method="post" action="{{ route('clubunio.platform.integrations.payment-routing', $tenant->id) }}" class="platform-form" data-payment-routing-form>
@csrf
<input type="hidden" name="purpose" value="{{ $purpose }}">
<input type="hidden" name="revision" value="{{ $policy['revision'] }}">
<label>{{ trans('payment_routing.online_payment') }}
<select name="online_mode">
@foreach($purpose === 'default' ? ['disabled','enabled'] : ['disabled','enabled','inherit'] as $onlineMode)
<option value="{{ $onlineMode }}" @selected($selectedMode === $onlineMode)>{{ trans('payment_routing.modes.'.$onlineMode) }}</option>
@endforeach
</select></label>
<label>{{ trans('payment_routing.connection') }}
<select name="connection_id">
<option value="">{{ trans('payment_routing.no_connection') }}</option>
@foreach($paymentRouting['connections'] as $routingConnection)
@if(in_array('payment.checkout.create', $routingConnection['capabilities'], true))
<option value="{{ $routingConnection['id'] }}" @selected((string)$selectedConnection === (string)$routingConnection['id']) @disabled($routingConnection['status'] !== 'ready')>{{ trans('payment_routing.connection_option', ['provider' => $routingConnection['name'], 'id' => $routingConnection['id'], 'status' => trans('integrations.'.$routingConnection['status'])]) }}</option>
@endif
@endforeach
</select></label>
<p>{{ trans('payment_routing.connection_help') }}</p>
<label>{{ trans('integrations.reason') }}<input name="reason" value="{{ $submitted ? old('reason') : '' }}" required minlength="10" maxlength="500"></label>
<button class="primary">{{ trans('payment_routing.save') }}</button>
</form>
</section>
@endforeach
</div>
<p>{{ trans('payment_routing.existing_attempts') }}</p>
@endif
</section>
<div class="cu-platform-grid">
@foreach($providers as $provider => $definition)
@php($connection = $connections->get($provider))
<section class="platform-section cu-platform-card"><h2>{{ $definition['name'] }}</h2><p>{{ trans('integrations.'.$definition['category']) }}</p><p>{{ trans('integrations.'.($connection?->status ?? 'disabled')) }}</p>
<p>{{ trans('integrations.capabilities') }}: @foreach($definition['capabilities'] as $capability){{ trans('integrations.features.'.str_replace('.', '_', $capability)) }}@if(!$loop->last), @endif @endforeach</p>
<form method="post" action="{{ route('clubunio.platform.integrations', $tenant->id) }}" class="platform-form">@csrf
<input type="hidden" name="provider" value="{{ $provider }}"><input type="hidden" name="mode" value="simulation"><input type="hidden" name="revision" value="{{ $connection?->revision ?? 0 }}">
<label>{{ trans('integrations.status') }}<select name="status">@foreach(['disabled','ready'] as $status)<option value="{{ $status }}" @selected(($connection?->status ?? 'disabled')===$status)>{{ trans('integrations.'.$status) }}</option>@endforeach</select></label>
<label>{{ trans('integrations.reason') }}<input name="reason" required minlength="10" maxlength="500"></label><button class="primary">{{ trans('integrations.save') }}</button>
</form>
@if($paymentEventsInstalled && in_array($provider, ['stripe','payrexx'], true))
<p>{{ trans('integrations.events.overview', ['total' => $paymentEventCounts[$provider]['total'], 'pending' => $paymentEventCounts[$provider]['pending'], 'review' => $paymentEventCounts[$provider]['review']]) }}</p>
@if($paymentEventRows[$provider]->isNotEmpty())
<details><summary>{{ trans('integrations.events.recent') }}</summary><ul>
@foreach($paymentEventRows[$provider] as $eventRow)
<li><p>{{ trans('integrations.events.row', ['id' => $eventRow->id, 'status' => trans('integrations.events.states.'.$eventRow->status), 'attempts' => $eventRow->attempts]) }}</p>
@if($connection?->status === 'ready' && in_array($eventRow->status, ['retry','review'], true))
<form method="post" action="{{ route('clubunio.platform.integrations.events-replay', [$tenant->id, $eventRow->id]) }}" class="platform-form">@csrf
<label>{{ trans('integrations.events.replay_reason') }}<input name="reason" required minlength="10" maxlength="500"></label>
<button>{{ trans('integrations.events.replay') }}</button>
</form>
@endif
</li>
@endforeach
</ul></details>
@endif
@if($connection?->status === 'ready')
<form method="post" action="{{ route('clubunio.platform.integrations.events-simulation', $tenant->id) }}" class="platform-form">@csrf
<input type="hidden" name="provider" value="{{ $provider }}">
<h3>{{ trans('integrations.events.title') }}</h3><p>{{ trans('integrations.events.description') }}</p>
<label>{{ trans('integrations.events.scenario') }}<select name="scenario">
@foreach(\App\ClubUnio\Integrations\Payments\PaymentEventsDevelopmentSimulation::SCENARIOS as $scenario)<option value="{{ $scenario }}">{{ trans('integrations.events.scenarios.'.$scenario) }}</option>@endforeach
</select></label><button class="primary">{{ trans('integrations.events.start') }}</button>
</form>
@endif
@endif
@if($provider === 'raisenow' && $connection?->status === 'ready')
<form method="post" action="{{ route('clubunio.platform.integrations.raisenow-simulation', $tenant->id) }}" class="platform-form">@csrf
<h3>{{ trans('integrations.preview_title') }}</h3><p>{{ trans('integrations.preview_description') }}</p>
<label>{{ trans('integrations.preview_scenario') }}<select name="scenario">
@foreach(['pending','redirect','succeeded','failed'] as $scenario)<option value="{{ $scenario }}">{{ trans('integrations.scenarios.'.$scenario) }}</option>@endforeach
</select></label><button class="primary">{{ trans('integrations.preview_start') }}</button>
</form>
@endif
@if($provider === 'saferpay' && $connection?->status === 'ready')
<form method="post" action="{{ route('clubunio.platform.integrations.saferpay-simulation', $tenant->id) }}" class="platform-form">@csrf
<h3>{{ trans('integrations.saferpay_preview.title') }}</h3><p>{{ trans('integrations.saferpay_preview.description') }}</p>
<label>{{ trans('integrations.saferpay_preview.scenario') }}<select name="scenario">
@foreach(\App\ClubUnio\Integrations\Payments\SaferpayPaymentSimulation::SCENARIOS as $scenario)<option value="{{ $scenario }}">{{ trans('integrations.saferpay_preview.scenarios.'.$scenario) }}</option>@endforeach
</select></label><button class="primary">{{ trans('integrations.saferpay_preview.start') }}</button>
</form>
@endif
</section>
@endforeach
</div>@endif
@endsection
