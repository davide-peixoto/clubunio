@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading"><div><span class="platform-eyebrow">{{ $tenant->name }}</span><h1>{{ trans('platform_smtp.title') }}</h1><p class="cu-platform-muted">{{ trans('platform_smtp.intro') }}</p></div><a href="{{ route('clubunio.platform.show',$tenant->id) }}">{{ trans('platform_smtp.back') }}</a></div>
@if(!$ready)<p role="status">{{ trans('platform_smtp.migration_required') }}</p>@else
<section class="platform-section"><div class="cu-platform-grid"><article class="cu-platform-card"><h2>{{ trans('platform_smtp.delivery') }}</h2><p><strong>{{ trans($smtp['enabled'] ? 'platform_smtp.active' : 'platform_smtp.default_transport') }}</strong></p><p class="cu-platform-muted">{{ $smtp['from_address'] ?: '—' }}</p></article><article class="cu-platform-card"><h2>{{ trans('platform_smtp.connection') }}</h2><p><strong>{{ $smtp['host'] ?: trans('platform_smtp.provider_'.$smtp['provider']) }}</strong></p>@if($smtp['host'])<p class="cu-platform-muted">{{ $smtp['port']===465 ? trans('platform_smtp.tls_implicit') : trans('platform_smtp.tls_start') }}</p>@endif</article></div></section>
<details id="smtp-edit" class="cu-platform-disclosure" @if(!$smtp['revision'] || $errors->any() || request()->has('provider')) open @endif><summary>{{ trans($smtp['revision'] ? 'platform_smtp.edit' : 'platform_smtp.setup') }}</summary>
<form method="post" action="{{ route('clubunio.platform.smtp.save',$tenant->id) }}" class="platform-form">@csrf
@include('clubunio.mail-transport-fields', ['providerUrl' => fn (string $provider) => route('clubunio.platform.smtp', ['id' => $tenant->id, 'provider' => $provider])])
<div class="platform-actions"><button class="primary">{{ trans('platform_smtp.save') }}</button></div>
</form></details>@endif
<details class="cu-platform-disclosure"><summary>{{ trans('platform_smtp.delivery_scope') }}</summary><p class="cu-platform-muted">{{ trans('platform_smtp.hint') }}</p></details>
@endsection
