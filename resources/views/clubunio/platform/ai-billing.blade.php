@extends('clubunio.platform.layout')
@push('head')<link rel="stylesheet" href="{{ asset('css/clubunio-ai-workspace.css') }}">@endpush
@section('content')
<div class="cu-ai-workspace">
<header class="platform-heading"><div><span class="platform-eyebrow">{{ $tenant->name }}</span><h1>{{ trans('ai_platform.costs') }}</h1></div><a href="{{ route('clubunio.platform.ai-workspace') }}">{{ trans('tenant_ai.actions.back') }}</a></header>
<section class="cu-ai-card"><form method="get" class="platform-search"><label>{{ trans('ai_platform.billing.month') }}<input name="month" type="month" value="{{ $month }}" required></label><button>{{ trans('ai_platform.show') }}</button></form><p>{{ trans('ai_platform.billing.notice') }}</p>
<div class="table-scroll"><table><caption>{{ trans('ai_platform.billing.usage') }}</caption><thead><tr>@foreach(['feature','mode','requests','estimated','reserved'] as $field)<th scope="col">{{ trans(in_array($field,['feature','mode']) ? 'ai_platform.'.$field : 'ai_platform.billing.'.$field) }}</th>@endforeach</tr></thead><tbody>
@forelse($report['groups'] as $group)<tr><td>{{ $group['feature'] === 'legacy_unattributed' ? trans('ai_platform.billing.legacy_unattributed') : trans('ai_platform.features.'.$group['feature']) }}</td><td>{{ trans('tenant_ai.modes.'.$group['mode']) }}</td><td>{{ $group['requests'] }}</td><td>{{ number_format($group['estimated_microusd']/1000000,6,'.','') }}</td><td>{{ number_format($group['reserved_microusd']/1000000,6,'.','') }}</td></tr>@empty<tr><td colspan="5">{{ trans('ai_platform.empty') }}</td></tr>@endforelse
</tbody></table></div>
@foreach($report['readiness'] as $reason)<p role="status">{{ trans('ai_platform.readiness.'.$reason) }}</p>@endforeach
</section>
<section class="cu-ai-card"><h2>{{ trans('ai_platform.billing.tariff') }}</h2><form method="post" class="cu-ai-form-grid">@csrf<input type="hidden" name="operation" value="tariff"><input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="revision" value="{{ $report['tariff_revision'] ?? ($report['tariff']->revision ?? 0) }}">
<label>{{ trans('ai_platform.billing.effective_month') }}<input name="effective_month" type="month" value="{{ $month }}" required></label>
@foreach(['markup_percent','included_usd','fx_chf_per_usd'] as $field)<label>{{ trans('ai_platform.billing.'.$field) }}<input name="{{ $field }}" type="number" min="0" step="{{ $field === 'markup_percent' ? '0.01' : '0.000001' }}" required></label>@endforeach
<label>{{ trans('ai_platform.billing.fx_source') }}<input name="fx_source" minlength="3" maxlength="250" required></label><label>{{ trans('ai_platform.billing.reason') }}<input name="reason" minlength="10" maxlength="500" required></label><button class="primary cu-ai-span">{{ trans('ai_platform.billing.save_tariff') }}</button></form></section>
<section class="cu-ai-card"><h2>{{ trans('ai_platform.billing.reconciliation') }}</h2>
@if($report['reconciliation'])<p>{{ trans('ai_platform.billing.reconciled') }}: {{ number_format(($report['reconciliation']->usage_microusd+$report['reconciliation']->storage_microusd)/1000000,6,'.','') }}</p>
@else<form method="post" class="cu-ai-form-grid">@csrf<input type="hidden" name="operation" value="reconcile"><input type="hidden" name="month" value="{{ $month }}">
@foreach(['provider_reference','evidence_sha256'] as $field)<label>{{ trans('ai_platform.billing.'.$field) }}<input name="{{ $field }}" maxlength="{{ $field === 'evidence_sha256' ? 64 : 250 }}" required></label>@endforeach
@foreach(['usage_usd','storage_usd'] as $field)<label>{{ trans('ai_platform.billing.'.$field) }}<input name="{{ $field }}" type="number" min="0" step="0.000001" required></label>@endforeach
<label class="cu-ai-span">{{ trans('ai_platform.billing.usage_ids') }}<textarea name="usage_ids_text" rows="4">{{ implode("\n", $report['reconciliation_candidate_ids']) }}</textarea></label>
@foreach(['storage_reviewed','provider_invoice_reviewed','environment_allocation_reviewed'] as $field)<label><span><input type="checkbox" name="{{ $field }}" value="1" required> {{ trans('ai_platform.billing.'.$field) }}</span></label>@endforeach
<label class="cu-ai-span">{{ trans('ai_platform.billing.reason') }}<input name="reason" minlength="10" maxlength="500" required></label><button class="primary cu-ai-span">{{ trans('ai_platform.billing.save_reconciliation') }}</button></form>@endif
</section>
<section class="cu-ai-card"><h2>{{ trans('ai_platform.billing.preview') }}</h2>
@if($report['preview'])<p>{{ trans('ai_platform.billing.amount') }}: {{ number_format($report['preview']->total_minor/100,2,'.','') }}</p><p>{{ trans('ai_platform.billing.draft_hint') }}</p>
@if($report['delivery'])<p>{{ trans('ai_platform.delivery_states.'.$report['delivery']->status) }} {{ $report['delivery']->invoice_id }}</p>@endif
<form method="post" class="cu-ai-form-grid">@csrf<input type="hidden" name="operation" value="draft"><input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="preview_id" value="{{ $report['preview']->id }}"><input type="hidden" name="expected_fingerprint" value="{{ $report['preview']->fingerprint }}">
<label>{{ trans('ai_platform.billing.description') }}<input name="description" value="{{ trans('ai_platform.billing.default_description') }} {{ $month }}" maxlength="250" required></label><label>{{ trans('ai_platform.billing.reason') }}<input name="reason" minlength="10" maxlength="500" required></label><label class="cu-ai-span"><span><input type="checkbox" name="confirmed" value="1" required> {{ trans('ai_platform.billing.confirm_draft') }}</span></label><button class="primary cu-ai-span">{{ trans('ai_platform.billing.send_draft') }}</button></form>
@elseif(!$report['readiness'])<form method="post" class="cu-ai-form-grid">@csrf<input type="hidden" name="operation" value="preview"><input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="tariff_id" value="{{ $report['tariff']->id }}"><input type="hidden" name="reconciliation_id" value="{{ $report['reconciliation']->id }}"><label>{{ trans('ai_platform.billing.reason') }}<input name="reason" minlength="10" maxlength="500" required></label><button>{{ trans('ai_platform.billing.create_preview') }}</button></form>@else<p>{{ trans('ai_platform.billing.not_ready') }}</p>@endif
</section></div>
@endsection
