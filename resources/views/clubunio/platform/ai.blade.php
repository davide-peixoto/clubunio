@extends('clubunio.platform.layout')
@push('head')<link rel="stylesheet" href="{{ asset('css/clubunio-ai-workspace.css') }}">@endpush
@section('content')
<div class="cu-ai-workspace">
<div class="platform-heading"><h1>{{ trans('tenant_ai.title') }}: {{ $tenant->name }}</h1><a class="icon-button" href="{{ route('clubunio.platform.show',$tenant->id) }}" title="{{ trans('tenant_ai.actions.back') }}" aria-label="{{ trans('tenant_ai.actions.back') }}">@svg('heroicon-o-arrow-left')</a></div>
<section class="cu-ai-card"><p>{{ trans('ai_platform.project_hint') }}</p><p>{{ trans('ai_platform.mode') }}: {{ trans('tenant_ai.modes.'.$configuration['mode']) }}</p>
<form method="post" class="platform-form">@csrf
<input type="hidden" name="revision" value="{{ $configuration['revision'] }}">
<label>{{ trans('tenant_ai.fields.project_id') }}<input name="project_id" value="{{ $configuration['project_id'] }}" maxlength="100" @readonly($configuration['revision'] > 0 && $configuration['mode'] === 'own')></label>
@unless($configuration['revision'] > 0 && $configuration['mode'] === 'own')<label>{{ trans('tenant_ai.fields.api_key') }}<input name="api_key" type="password" autocomplete="new-password" maxlength="1024"></label>@endunless
<label>{{ trans('tenant_ai.fields.monthly_limit_usd') }}<input name="monthly_limit_usd" type="number" min="0.01" max="1000" step="0.01" value="{{ $configuration['monthly_limit_microusd']/1000000 }}" required></label>
<label><input name="privacy_reviewed" type="checkbox" value="1" @checked($configuration['privacy_reviewed'])>{{ trans('tenant_ai.fields.privacy_reviewed') }}</label>
<label><input name="enabled" type="checkbox" value="1" @checked($configuration['enabled'])>{{ trans('tenant_ai.fields.enabled') }}</label>
<div class="platform-actions"><button name="operation" value="save" class="primary">@svg('heroicon-o-check') {{ trans('tenant_ai.actions.configure') }}</button></div>
</form>
<form method="post">@csrf<button name="operation" value="verify">@svg('heroicon-o-check-badge') {{ trans('tenant_ai.actions.verify') }}</button></form>
</section>
<section class="cu-ai-card"><h2>{{ trans('tenant_ai.sections.storage') }}</h2><p>{{ trans('ai_platform.knowledge_hint') }}</p><div class="table-scroll"><table><caption class="sr-only">{{ trans('tenant_ai.sections.storage') }}</caption><thead><tr>@foreach(['name','purpose','remote_id','state','usage_bytes'] as $field)<th scope="col">{{ trans('tenant_ai.fields.'.$field) }}</th>@endforeach</tr></thead><tbody>
@forelse($stores as $store)<tr><td>{{ $store->name }}</td><td>{{ trans('tenant_ai.purposes.'.$store->purpose) }}</td><td class="cu-ai-id">{{ $store->remote_id }}</td><td>{{ trans('tenant_ai.states.'.$store->state) }}</td><td>{{ number_format($store->usage_bytes) }}</td></tr>@empty<tr><td colspan="5">{{ trans('tenant_ai.empty.stores') }}</td></tr>@endforelse
</tbody></table></div>
@if($configuration['mode'] === 'clubunio')
<form method="post" class="cu-ai-form-grid">@csrf
<label>{{ trans('tenant_ai.fields.name') }}<input name="name" maxlength="160" required></label><label>{{ trans('tenant_ai.fields.purpose') }}<select name="purpose"><option value="training">{{ trans('tenant_ai.purposes.training') }}</option><option value="club">{{ trans('tenant_ai.purposes.club') }}</option></select></label>
<label class="cu-ai-span">{{ trans('tenant_ai.fields.remote_id') }}<input name="remote_id" maxlength="100" pattern="vs_[A-Za-z0-9_-]+"></label>
<div class="platform-actions"><button name="operation" value="create_store">{{ trans('tenant_ai.actions.create_store') }}</button><button name="operation" value="attach_store">{{ trans('tenant_ai.actions.attach_store') }}</button></div></form>
@endif
</section></div>
@endsection
