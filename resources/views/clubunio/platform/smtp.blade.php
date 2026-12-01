@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading"><div><span class="platform-eyebrow">{{ $tenant->name }}</span><h1>{{ trans('platform_smtp.title') }}</h1><p class="cu-platform-muted">{{ trans('platform_smtp.intro') }}</p></div><a href="{{ route('clubunio.platform.show',$tenant->id) }}">{{ trans('platform_smtp.back') }}</a></div>
@if(!$ready)<p role="status">{{ trans('platform_smtp.migration_required') }}</p>@else
<section class="platform-section"><div class="cu-platform-grid"><article class="cu-platform-card"><h2>{{ trans('platform_smtp.delivery') }}</h2><p><strong>{{ trans($smtp['enabled'] ? 'platform_smtp.active' : 'platform_smtp.default_transport') }}</strong></p><p class="cu-platform-muted">{{ $smtp['from_address'] ?: '—' }}</p></article><article class="cu-platform-card"><h2>{{ trans('platform_smtp.connection') }}</h2><p><strong>{{ $smtp['host'] ?: '—' }}</strong></p>@if($smtp['host'])<p class="cu-platform-muted">{{ $smtp['port']===465 ? trans('platform_smtp.tls_implicit') : trans('platform_smtp.tls_start') }}</p>@endif</article></div></section>
<details id="smtp-edit" class="cu-platform-disclosure" @if(!$smtp['revision'] || $errors->any()) open @endif><summary>{{ trans($smtp['revision'] ? 'platform_smtp.edit' : 'platform_smtp.setup') }}</summary>
<form method="post" action="{{ route('clubunio.platform.smtp.save',$tenant->id) }}" class="platform-form">@csrf
<input type="hidden" name="revision" value="{{ $smtp['revision'] }}"><input type="hidden" name="enabled" value="0">
<label><input type="checkbox" name="enabled" value="1" @checked(old('enabled',$smtp['enabled']))>{{ trans('platform_smtp.enabled') }}</label>
<fieldset><legend>{{ trans('platform_smtp.connection') }}</legend><div class="platform-form">
@foreach(['host','username','from_address'] as $field)<label>{{ trans('platform_smtp.'.$field) }}<input type="{{ $field==='from_address' ? 'email' : 'text' }}" name="{{ $field }}" maxlength="{{ $field==='host'?253:254 }}" required value="{{ old($field,$smtp[$field]) }}" autocomplete="off"></label>@endforeach
<label>{{ trans('platform_smtp.port') }}<select name="port">@foreach([465,587] as $port)<option value="{{ $port }}" @selected((int)old('port',$smtp['port'])===$port)>{{ $port===465 ? trans('platform_smtp.tls_implicit') : trans('platform_smtp.tls_start') }}</option>@endforeach</select></label>
<label>{{ trans('platform_smtp.password') }}<input type="password" name="password" maxlength="1024" autocomplete="new-password" @required(!$smtp['has_password'])></label>
@if($smtp['has_password'])<p class="cu-platform-muted">{{ trans('platform_smtp.password_kept') }}</p>@endif
</div></fieldset><label>{{ trans('platform_smtp.reason') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label><div class="platform-actions"><button class="primary">{{ trans('platform_smtp.save') }}</button></div>
</form></details>@endif
<details class="cu-platform-disclosure"><summary>{{ trans('platform_smtp.delivery_scope') }}</summary><p class="cu-platform-muted">{{ trans('platform_smtp.hint') }}</p></details>
@endsection
