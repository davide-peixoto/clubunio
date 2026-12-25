<section id="monitoring" class="platform-section">
    <h2>{{ trans('platform_metrics.monitoring') }}</h2>
    <div class="owner-kpis cu-platform-summary">
        <article class="owner-card"><span>{{ trans('platform_metrics.members') }}</span><strong>@include('clubunio.platform.member-count', ['count'=>$metrics['members']])</strong></article>
        <article class="owner-card"><span>{{ trans('platform_metrics.license') }}</span><strong>{{ trans('platform_metrics.plans.'.($tenant->license_plan ?: 'unassigned')) }}</strong></article>
        <article class="owner-card"><span>{{ trans('platform_redesign.errors') }}</span><strong>{{ $metrics['errors_7'] ?? collect($syncOperations)->sum('errors_7') }}</strong></article>
    </div>
    <details class="cu-platform-disclosure" @if($errors->any() && old('operation')==='license') open @endif><summary>{{ trans('platform_redesign.edit_license') }}</summary>
    <form method="post" action="{{ route('clubunio.platform.change', $tenant->id) }}" class="platform-form">
        @include('clubunio.platform.fields', ['operation' => 'license'])
        <label>{{ trans('platform_metrics.license') }}
            <select name="license_plan">
                <option value="">{{ trans('platform_metrics.plans.unassigned') }}</option>
                @foreach(config('clubunio-licenses') as $plan => $limit)
                    <option value="{{ $plan }}" @selected($tenant->license_plan === $plan)>{{ trans('platform_metrics.plans.'.$plan) }}@if($limit !== null) ({{ $limit }})@endif</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required></label>
        <div class="platform-actions"><button class="primary">{{ __('Speichern') }}</button></div>
    </form>
    </details>
    @if(array_key_exists('erp_module_enabled', $tenant->getAttributes()))
    <details class="cu-platform-disclosure" @if($errors->any() && old('operation')==='erp-module') open @endif>
        <summary>{{ trans('erp_module.title') }} · {{ trans('erp_module.'.($tenant->erp_module_enabled ? 'enabled' : 'disabled')) }}</summary>
        <form method="post" action="{{ route('clubunio.platform.change', $tenant->id) }}" class="platform-form">
            @include('clubunio.platform.fields', ['operation' => 'erp-module'])
            <p>{{ trans('erp_module.help') }}</p>
            <label>{{ trans('erp_module.title') }}
                <select name="erp_module_enabled">
                    <option value="0" @selected(!$tenant->erp_module_enabled)>{{ trans('erp_module.disabled') }}</option>
                    <option value="1" @selected($tenant->erp_module_enabled)>{{ trans('erp_module.enabled') }}</option>
                </select>
            </label>
            <label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required></label>
            <div class="platform-actions"><button class="primary">{{ __('Speichern') }}</button></div>
        </form>
    </details>
    @endif
    <details class="cu-platform-disclosure"><summary>{{ trans('platform_redesign.sync_details') }}</summary>
    <div class="table-scroll">
        <table>
            <thead><tr><th>{{ trans('platform_metrics.operation') }}</th><th>{{ trans('platform_metrics.errors_7') }}</th><th>{{ trans('platform_metrics.errors_30') }}</th><th>{{ trans('platform_metrics.last_success') }}</th></tr></thead>
            <tbody>
            @forelse($syncOperations as $operation)
                <tr>
                    <td>{{ __(\App\ClubUnio\Services\SyncWorkService::LABELS[$operation->operation] ?? 'platform_metrics.unknown_operation') }}</td>
                    <td>{{ $operation->errors_7 }}</td>
                    <td>{{ $operation->errors_30 }}</td>
                    <td>{{ $operation->last_success ? \Illuminate\Support\Carbon::parse($operation->last_success)->timezone('Europe/Zurich')->isoFormat('lll') : trans('platform_metrics.no_success') }}</td>
                </tr>
            @empty
                <tr><td colspan="4">{{ trans('platform_metrics.no_sync') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</details>
</section>
