@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading cu-platform-hero"><div><span class="platform-eyebrow">{{ $tenant->name }}</span><h1>{{ trans('integrations.title') }}</h1><p>{{ trans('integrations.intro') }}</p></div><a href="{{ route('clubunio.platform.show', $tenant->id) }}">{{ trans('integrations.back') }}</a></div>
<p role="status">{{ trans('integrations.simulation_only') }}</p>
@if(session('integration_saved'))<p role="status">{{ trans('integrations.saved') }}</p>@endif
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
