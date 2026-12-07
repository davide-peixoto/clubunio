@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading cu-platform-hero"><div><span class="platform-eyebrow">{{ $tenant->name }}</span><h1>{{ trans('integrations.title') }}</h1><p>{{ trans('integrations.intro') }}</p></div><a href="{{ route('clubunio.platform.show', $tenant->id) }}">{{ trans('integrations.back') }}</a></div>
<p role="status">{{ trans('integrations.simulation_only') }}</p>
@if(session('integration_saved'))<p role="status">{{ trans('integrations.saved') }}</p>@endif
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
