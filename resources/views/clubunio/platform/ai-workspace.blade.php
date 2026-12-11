@extends('clubunio.platform.layout')
@push('head')<link rel="stylesheet" href="{{ asset('css/clubunio-ai-workspace.css') }}">@endpush
@section('content')
<div class="cu-ai-workspace">
<header class="platform-heading"><div><span class="platform-eyebrow">{{ trans('ai_platform.eyebrow') }}</span><h1>{{ trans('ai_platform.title') }}</h1><p>{{ trans('ai_platform.intro') }}</p></div></header>
<section class="cu-ai-card"><h2>{{ trans('ai_platform.provider_costs.title') }}</h2><p>{{ trans('ai_platform.provider_costs.hint') }}</p>
<p>{{ trans('ai_platform.provider_costs.key_present') }}: {{ trans('tenant_ai.'.($providerCosts['key_present'] ? 'yes' : 'no')) }}</p>
<form method="post" action="{{ route('clubunio.platform.ai-provider') }}" class="cu-ai-form-grid">@csrf
<input name="revision" type="hidden" value="{{ $providerCosts['revision'] }}">
<label>{{ trans('ai_platform.provider_costs.admin_key') }}<input name="admin_key" type="password" maxlength="1024" autocomplete="new-password"></label>
<label><span><input name="enabled" type="checkbox" value="1" @checked($providerCosts['enabled'])> {{ trans('ai_platform.provider_costs.enabled') }}</span></label>
<button class="primary cu-ai-span">{{ trans('ai_platform.save') }}</button></form></section>
<section class="cu-ai-card"><h2>{{ trans('ai_platform.summary') }}</h2><form method="get" class="platform-search"><label>{{ trans('ai_platform.billing.month') }}<input name="month" type="month" value="{{ $month }}" required></label><button>{{ trans('ai_platform.show') }}</button></form><dl class="cu-ai-metrics">
@foreach($totals as $key=>$amount)<div><dt>{{ trans($key === 'payable' ? 'ai_platform.payable' : 'ai_platform.billing.'.$key) }}</dt><dd>{{ number_format($amount/($key === 'payable' ? 100 : 1000000),2,'.','') }}</dd></div>@endforeach
</dl><p>{{ trans('ai_platform.billing.notice') }}</p></section>
<section class="cu-ai-card" aria-labelledby="ai-projects">
    <h2 id="ai-projects">{{ trans('ai_platform.projects') }}</h2><p>{{ trans('ai_platform.project_hint') }}</p>
    <div class="table-scroll"><table><caption class="sr-only">{{ trans('ai_platform.projects') }}</caption><thead><tr>
    @foreach(['club', 'mode', 'project', 'connection', 'budget', 'actions'] as $column)<th scope="col">{{ trans('ai_platform.'.$column) }}</th>@endforeach
    </tr></thead><tbody>
    @forelse($rows as $row)<tr>
        <td>{{ $row->name }}</td><td>{{ $row->mode ? trans('tenant_ai.modes.'.$row->mode) : trans('ai_platform.not_configured') }}</td>
        <td class="cu-ai-id">{{ $row->project_id ?: '—' }}</td>
        <td>{{ trans('ai_platform.'.($row->verified_fingerprint ? 'verified' : 'unverified')) }}</td>
        <td>{{ $row->monthly_limit_microusd === null ? '—' : number_format($row->monthly_limit_microusd / 1000000, 2, '.', '') . ' USD' }}</td>
        <td><a href="{{ route('clubunio.platform.ai', $row->id) }}">{{ trans('ai_platform.configure') }}</a>
        @if(\Illuminate\Support\Facades\Route::has('clubunio.platform.ai-billing'))<a href="{{ route('clubunio.platform.ai-billing', ['tenant' => $row->id, 'month' => $month]) }}">{{ trans('ai_platform.costs') }}</a>@endif</td>
    </tr>@empty<tr><td colspan="6">{{ trans('ai_platform.empty') }}</td></tr>@endforelse
    </tbody></table></div>{{ $rows->links() }}
</section>
<section class="cu-ai-card" aria-labelledby="ai-features"><h2 id="ai-features">{{ trans('ai_platform.platform_features') }}</h2><p>{{ trans('ai_platform.platform_hint') }}</p>
    <div class="cu-ai-feature-grid">
    @foreach($policies as $feature => $policy)
        <details class="cu-ai-feature"><summary><strong>{{ trans('ai_platform.features.'.$feature) }}</strong><span class="cu-ai-status">{{ trans('ai_platform.'.($policy['legacy'] ? 'inherited' : ($policy['enabled'] && $policy['privacy_reviewed'] ? 'released' : 'blocked'))) }}</span></summary>
        <form method="post" action="{{ route('clubunio.platform.ai-policy') }}">@csrf
            <input type="hidden" name="feature" value="{{ $feature }}"><input type="hidden" name="revision" value="{{ $policy['revision'] }}">
            <label><input type="checkbox" name="enabled" value="1" @checked($policy['enabled'])> {{ trans('ai_platform.enabled') }}</label>
            <label><input type="checkbox" name="privacy_reviewed" value="1" @checked($policy['privacy_reviewed'])> {{ trans('ai_platform.privacy') }}</label>
            <button type="submit">{{ trans('ai_platform.save') }}</button>
        </form></details>
    @endforeach
    </div>
</section></div>
@endsection
