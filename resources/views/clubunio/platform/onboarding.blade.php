@extends('clubunio.platform.layout')
@section('content')
@php
    $steps = \App\ClubUnio\Services\PlatformOnboarding::STEPS;
    $fields = \App\ClubUnio\Services\PlatformOnboarding::FIELDS;
    $hasSetupOldInput = session()->hasOldInput('revision') || session()->hasOldInput('contact_name') || session()->hasOldInput('contact_email');
    $completedSteps = $hasSetupOldInput ? (array) old('steps', []) : (array) json_decode($onboarding->checklist ?? '[]', true);
    $completedCount = count(array_intersect($steps, $completedSteps));
    $nextStep = collect($steps)->first(fn ($step) => !in_array($step, $completedSteps, true));
    $errorKeys = array_keys($errors->getMessages());
    $mappingHasErrors = collect($errorKeys)->contains(fn ($key) => $key === 'mapping' || str_starts_with($key, 'mapping.'));
    $mappingOpen = $mappingHasErrors || session()->has('mapping_suggestion') || count(array_filter((array) old('mapping', []), fn ($value) => $value !== null && $value !== '')) > 0;
    $documentOpen = old('member_external_id') !== null || old('document_type_external_id') !== null;
    $aiOpen = $errors->has('headers') || old('headers') !== null || ($errors->has('confirmed') && !$preview && !$documentOpen);
    $migrationOpen = (bool) $preview || request()->filled('batch') || old('kind') !== null || $errors->has('file') || $mappingOpen || $aiOpen || $documentOpen;
    $setupOpen = !$migrationOpen || $errors->hasAny(['contact_name', 'contact_email', 'steps', 'revision']);
    $selectedKind = old('kind', session('mapping_kind', 'members'));
    $previewErrorCount = $preview ? collect($preview['rows'])->filter(fn ($row) => count($row['errors']) > 0)->count() : 0;
@endphp

<div class="platform-heading">
    <div><span class="platform-eyebrow">{{ $tenant->name }}</span><h1>{{ trans('platform_onboarding.title') }}</h1><p class="cu-platform-muted">{{ trans('platform_onboarding.redesign.description') }}</p></div>
    <a class="icon-button" href="{{ route('clubunio.platform.show', $tenant->id) }}" aria-label="{{ trans('platform_onboarding.back') }}" title="{{ trans('platform_onboarding.back') }}">@svg('heroicon-o-arrow-left')</a>
</div>

@include('clubunio.platform.erp-entry')
<section class="platform-section cu-platform-card" aria-labelledby="onboarding-progress-title">
    <div class="platform-heading">
        <div><h2 id="onboarding-progress-title">{{ trans('platform_onboarding.redesign.progress_title') }}</h2><p class="cu-platform-muted">{{ trans('platform_onboarding.redesign.progress', ['completed' => $completedCount, 'total' => count($steps)]) }}</p></div>
        <span class="platform-status {{ $completedCount === count($steps) ? 'is-active' : 'is-pending' }}">{{ trans('platform_onboarding.redesign.'.($completedCount === count($steps) ? 'all_confirmed' : 'in_progress')) }}</span>
    </div>
    <ol class="cu-platform-stepper" aria-label="{{ trans('platform_onboarding.redesign.progress_title') }}">
        @foreach($steps as $step)
            @php($state = in_array($step, $completedSteps, true) ? 'complete' : ($step === $nextStep ? 'current' : 'pending'))
            <li data-state="{{ $state }}" @if($state === 'current') aria-current="step" @endif><span class="cu-platform-step-number" aria-hidden="true">{{ $loop->iteration }}</span><div><strong>{{ trans('platform_onboarding.redesign.step_titles.'.$step) }}</strong><small class="cu-platform-muted">{{ trans('platform_onboarding.redesign.step_states.'.$state) }}</small></div></li>
        @endforeach
    </ol>
</section>

<details id="onboarding-setup" class="platform-section cu-platform-workspace" @if($setupOpen) open @endif>
    <summary><span>{{ trans('platform_onboarding.redesign.setup_workspace') }}</span><span class="cu-platform-muted">{{ trans('platform_onboarding.redesign.setup_summary') }}</span></summary>
    <div class="cu-platform-grid">
        <section class="cu-platform-card" aria-labelledby="onboarding-contact-title">
            <h2 id="onboarding-contact-title">{{ trans('platform_onboarding.redesign.contact_and_progress') }}</h2><p class="cu-platform-muted">{{ trans('platform_onboarding.redesign.save_help') }}</p>
            <form method="post" action="{{ route('clubunio.platform.onboarding.save', $tenant->id) }}" class="platform-form">
                @csrf
                <input type="hidden" name="revision" value="{{ $onboarding->revision ?? 0 }}">
                <label>{{ trans('platform_onboarding.contact_name') }}<input name="contact_name" maxlength="200" autocomplete="name" value="{{ old('contact_name', $onboarding->contact_name ?? '') }}" @if($errors->has('contact_name')) aria-invalid="true" @endif></label>
                <label>{{ trans('platform_onboarding.contact_email') }}<input name="contact_email" type="email" maxlength="254" autocomplete="email" value="{{ old('contact_email', $onboarding->contact_email ?? '') }}" @if($errors->has('contact_email')) aria-invalid="true" @endif></label>
                <div class="platform-actions"><h3>{{ trans('platform_onboarding.redesign.confirm_steps') }}</h3><p class="cu-platform-muted">{{ trans('platform_onboarding.redesign.confirm_help') }}</p>
                    <div class="cu-platform-grid">@foreach($steps as $step)<label class="platform-check cu-platform-card"><input type="checkbox" name="steps[]" value="{{ $step }}" @checked(in_array($step, $completedSteps, true))><span><strong>{{ trans('platform_onboarding.redesign.step_titles.'.$step) }}</strong><small class="cu-platform-muted">{{ trans('platform_onboarding.steps.'.$step) }}</small></span></label>@endforeach</div>
                </div>
                <div class="platform-actions"><button class="primary">@svg('heroicon-o-check') {{ trans('platform_onboarding.save') }}</button></div>
            </form>
        </section>
        <aside class="cu-platform-card" aria-labelledby="onboarding-readiness-title">
            <h2 id="onboarding-readiness-title">{{ trans('platform_onboarding.redesign.readiness_title') }}</h2><p class="cu-platform-muted">{{ trans('platform_onboarding.redesign.readiness_help') }}</p>
            <dl class="cu-platform-checklist">
                @foreach(['administrator', 'package', 'lookups', 'domains'] as $key)<div><dt>{{ trans('platform_onboarding.evidence.'.$key) }}</dt><dd><span class="platform-status {{ $evidence[$key] ? 'is-active' : 'is-pending' }}">{{ trans('platform_onboarding.'.($evidence[$key] ? 'present' : 'missing')) }}</span></dd></div>@endforeach
                <div><dt>{{ trans('platform_onboarding.evidence.imports') }}</dt><dd>{{ $evidence['imports'] }}</dd></div>
            </dl>
            <details class="cu-platform-disclosure"><summary>{{ trans('platform_onboarding.redesign.review_requirements') }}</summary><p class="cu-platform-muted">{{ trans('platform_onboarding.review_blocked') }}</p></details>
            <h3>{{ trans('platform_onboarding.redesign.configure_next') }}</h3>
            <div class="platform-actions"><a href="{{ route('clubunio.platform.show', $tenant->id) }}#brand">{{ trans('platform_onboarding.brand_domain') }}</a><a href="{{ route('clubunio.platform.show', $tenant->id) }}#accounts">{{ trans('platform_onboarding.redesign.administrators') }}</a>@if(\Illuminate\Support\Facades\Route::has('clubunio.platform.subscription'))<a href="{{ route('clubunio.platform.subscription', $tenant->id) }}">{{ trans('platform_onboarding.redesign.package_settings') }}</a>@endif</div>
        </aside>
    </div>
    <details class="cu-platform-disclosure"><summary>{{ trans('platform_onboarding.integration_setup') }}</summary><p class="cu-platform-muted">{{ trans('platform_onboarding.integration_help') }}</p>
        <div class="platform-actions"><a href="{{ url('/'.$tenant->slug.'/configuration') }}">{{ trans('platform_onboarding.club_settings') }}</a>@if(\Illuminate\Support\Facades\Route::has('clubunio.platform.smtp'))<a href="{{ route('clubunio.platform.smtp', $tenant->id) }}">{{ trans('platform_onboarding.smtp_settings') }}</a>@endif<a href="{{ route('clubunio.platform.show', $tenant->id) }}#document-storage">{{ trans('platform_onboarding.storage_settings') }}</a><a href="{{ route('clubunio.platform.show', $tenant->id) }}#monitoring">{{ trans('platform_onboarding.connection_status') }}</a>@if(config('clubunio-tenant-ai.enabled'))<a href="{{ route('clubunio.platform.ai', $tenant->id) }}">{{ trans('platform_onboarding.ai_settings') }}</a>@endif</div>
    </details>
</details>

<details id="onboarding-migration" class="platform-section cu-platform-workspace" @if($migrationOpen) open @endif>
    <summary><span>{{ trans('platform_onboarding.migration') }}</span><span class="cu-platform-muted">{{ trans('platform_onboarding.redesign.migration_summary') }}</span></summary>
    @if($preview)
        <section class="cu-platform-card" aria-labelledby="import-preview-title">
            <div class="platform-heading"><div><span class="platform-eyebrow">{{ trans('platform_onboarding.kinds.'.$preview['batch']->kind) }}</span><h2 id="import-preview-title">{{ trans('platform_onboarding.redesign.review_import') }}</h2></div><a href="{{ route('clubunio.platform.onboarding.errors', [$tenant->id, $preview['batch']->id]) }}">@svg('heroicon-o-arrow-down-tray') {{ trans('platform_onboarding.download_errors') }}</a></div>
            <p role="status" class="{{ $previewErrorCount ? 'errors' : 'notice' }}">{{ trans('platform_onboarding.redesign.preview_summary', ['rows' => count($preview['rows']), 'errors' => $previewErrorCount]) }}</p>
            <div class="table-scroll"><table>
                <thead><tr><th scope="col">{{ trans('platform_onboarding.row') }}</th><th scope="col">{{ trans('platform_onboarding.data') }}</th><th scope="col">{{ trans('platform_onboarding.redesign.check_result') }}</th></tr></thead>
                <tbody>@foreach($preview['rows'] as $row)
                    @php($recordTitle = ($row['data']['company'] ?? '') ?: (trim(($row['data']['first_name'] ?? '').' '.($row['data']['last_name'] ?? '')) ?: ($row['data']['name'] ?? $row['data']['external_id'] ?? '')))
                    <tr><td>{{ $row['number'] }}</td><td><strong>{{ $recordTitle }}</strong><div class="cu-platform-muted">{{ $row['data']['external_id'] ?? '' }}</div>
                        @if($row['resolved'] ?? [])<p><strong>{{ trans('platform_onboarding.relations.reference_title') }}</strong></p><ul>@foreach($row['resolved'] as $reference)<li>{{ trans('platform_onboarding.fields.'.$reference['field']) }}: {{ trans('platform_onboarding.relations.reference_format',['reference'=>$reference['external_id'],'label'=>$reference['label'],'id'=>$reference['id']]) }}</li>@endforeach</ul>@endif
                        <details class="cu-platform-disclosure"><summary>{{ trans('platform_onboarding.redesign.show_fields') }}</summary><dl>@foreach($row['data'] as $field => $value)<div><dt>{{ trans('platform_onboarding.fields.'.$field) }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl></details></td><td>@if($row['errors'])<ul>@foreach($row['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>@else<span class="platform-status is-active">{{ trans('platform_onboarding.redesign.valid_row') }}</span>@endif</td></tr>
                @endforeach</tbody>
            </table></div>
            @if($preview['batch']->status === 'preview')
                @if($previewErrorCount)<p class="cu-platform-muted">{{ trans('platform_onboarding.fix_errors') }}</p>@endif
                <form method="post" action="{{ route('clubunio.platform.onboarding.apply', [$tenant->id, $preview['batch']->id]) }}" class="platform-form">@csrf<label class="platform-check platform-actions"><input type="checkbox" name="confirmed" value="1" required @checked(old('confirmed') && !$aiOpen)> {{ trans('platform_onboarding.apply_confirm') }}</label><div class="platform-actions"><button class="primary" @disabled($previewErrorCount > 0)>@svg('heroicon-o-check') {{ trans('platform_onboarding.apply') }}</button></div></form>
            @else<p class="notice" role="status">{{ trans('platform_onboarding.applied') }}</p>@endif
        </section>
    @endif

    <section class="cu-platform-card" aria-labelledby="import-templates-title">
        <h2 id="import-templates-title">{{ trans('platform_onboarding.redesign.templates_title') }}</h2><p class="cu-platform-muted">{{ trans('platform_onboarding.redesign.templates_help') }}</p>
        <p class="cu-platform-muted">{{ trans('platform_onboarding.relations.workflow_help') }}</p>
        @foreach(['lookups'=>['member_statuses','member_types','billing_recipients','staff_functions','document_types','representative_relation_types'],'structure'=>['seasons','teams','team_seasons'],'people'=>['members','representatives'],'assignments'=>['team_players','team_staff','technical_leads']] as $group=>$kinds)
        <details class="cu-platform-disclosure" @if($group==='lookups') open @endif><summary>{{ trans('platform_onboarding.relations.groups.'.$group) }}</summary><div class="cu-platform-grid">@foreach($kinds as $kind)<article class="cu-platform-card"><h3>{{ trans('platform_onboarding.kinds.'.$kind) }}</h3><a href="{{ route('clubunio.platform.onboarding.template', [$tenant->id, $kind]) }}">@svg('heroicon-o-document-arrow-down') {{ trans('platform_onboarding.redesign.download_template') }} <small>XLSX · v2</small></a></article>@endforeach</div></details>
        @endforeach
        <p class="cu-platform-muted">{{ trans('platform_onboarding.relations.template_help') }}</p>
        <details class="cu-platform-disclosure"><summary>{{ trans('platform_onboarding.kinds.members') }}</summary><p class="cu-platform-muted">{{ trans('platform_onboarding.relations.member_help') }}</p></details>
        <details class="cu-platform-disclosure"><summary>{{ trans('platform_onboarding.redesign.import_requirements') }}</summary><p class="cu-platform-muted">{{ trans('platform_onboarding.import_help') }}</p></details>
    </section>

    <section class="cu-platform-card" aria-labelledby="import-upload-title">
        <h2 id="import-upload-title">{{ trans('platform_onboarding.redesign.upload_title') }}</h2><p class="cu-platform-muted" id="import-upload-help">{{ trans('platform_onboarding.redesign.upload_help') }}</p>
        <form method="post" enctype="multipart/form-data" action="{{ route('clubunio.platform.onboarding.upload', $tenant->id) }}" class="platform-form">
            @csrf
            <label>{{ trans('platform_onboarding.kind') }}<select name="kind">@foreach($fields as $kind => $kindFields)<option value="{{ $kind }}" @selected($selectedKind === $kind)>{{ trans('platform_onboarding.kinds.'.$kind) }}</option>@endforeach</select></label>
            <label>{{ trans('platform_onboarding.file') }}<input type="file" name="file" accept=".xlsx,.csv" required aria-describedby="import-upload-help" @if($errors->has('file')) aria-invalid="true" @endif></label>
            <details class="cu-platform-disclosure platform-actions" @if($mappingOpen) open @endif><summary>{{ trans('platform_onboarding.redesign.advanced_mapping') }}</summary><p class="cu-platform-muted">{{ trans('platform_onboarding.mapping_help') }}</p>
                <div class="cu-platform-grid">@foreach(array_unique(array_merge(...array_values($fields))) as $field)<label>{{ trans('platform_onboarding.fields.'.$field) }} <small class="cu-platform-muted">{{ $field }}</small><input type="number" name="mapping[{{ $field }}]" min="0" max="19" value="{{ old('mapping.'.$field, session('mapping_suggestion.'.$field)) }}" @if($errors->has('mapping.'.$field)) aria-invalid="true" @endif></label>@endforeach</div>
            </details>
            <div class="platform-actions"><button class="primary">@svg('heroicon-o-magnifying-glass') {{ trans('platform_onboarding.preview') }}</button></div>
        </form>
    </section>

    @if($aiMappingAllowed ?? true)
    <details class="cu-platform-disclosure cu-platform-card" @if($aiOpen) open @endif><summary>{{ trans('platform_onboarding.redesign.advanced_ai') }}</summary><p class="cu-platform-muted">{{ trans('platform_onboarding.ai_help') }}</p>
        <form method="post" action="{{ route('clubunio.platform.onboarding.suggest', $tenant->id) }}" class="platform-form">
            @csrf
            <label>{{ trans('platform_onboarding.kind') }}<select name="kind">@foreach($fields as $kind => $kindFields)<option value="{{ $kind }}" @selected(old('kind', session('mapping_kind', 'members')) === $kind)>{{ trans('platform_onboarding.kinds.'.$kind) }}</option>@endforeach</select></label>
            <label>{{ trans('platform_onboarding.headers') }}<input name="headers" maxlength="2000" required value="{{ old('headers') }}" @if($errors->has('headers')) aria-invalid="true" @endif></label>
            <label class="platform-check platform-actions"><input type="checkbox" name="confirmed" value="1" required @checked($aiOpen && old('confirmed'))> {{ trans('platform_onboarding.ai_confirm') }}</label><div class="platform-actions"><button>@svg('heroicon-o-sparkles') {{ trans('platform_onboarding.suggest') }}</button></div>
        </form>
    </details>

        @endif
    @if(\Illuminate\Support\Facades\Route::has('clubunio.platform.onboarding.document'))
    <details class="cu-platform-disclosure cu-platform-card" @if(old('member_external_id')!==null || old('document_type_external_id')!==null) open @endif><summary>{{ trans('platform_onboarding.relations.document_title') }}</summary><p class="cu-platform-muted">{{ trans('platform_onboarding.relations.document_help') }}</p>
        <form method="post" enctype="multipart/form-data" action="{{ route('clubunio.platform.onboarding.document',$tenant->id) }}" class="platform-form">@csrf
            <label>{{ trans('platform_onboarding.fields.member_external_id') }}<input name="member_external_id" maxlength="100" required value="{{ old('member_external_id') }}"></label>
            <label>{{ trans('platform_onboarding.fields.document_type_external_id') }}<input name="document_type_external_id" maxlength="100" required value="{{ old('document_type_external_id') }}"></label>
            <label>{{ trans('platform_onboarding.file') }}<input type="file" name="file" required accept="application/pdf,image/jpeg,image/png,image/webp"></label>
            <label class="platform-check platform-actions"><input type="checkbox" name="confirmed" value="1" required>{{ trans('platform_onboarding.relations.document_confirm') }}</label>
            <div class="platform-actions"><button>{{ trans('platform_onboarding.relations.document_submit') }}</button></div>
        </form>
    </details>
    @endif

    <details class="cu-platform-disclosure cu-platform-card"><summary>{{ trans('platform_onboarding.history') }} <span class="cu-platform-muted">{{ $imports->count() }}</span></summary>
        @if($imports->isEmpty())<p class="cu-platform-muted">{{ trans('platform_onboarding.redesign.history_empty') }}</p>
        @else<div class="table-scroll"><table><thead><tr><th scope="col">{{ trans('platform_onboarding.kind') }}</th><th scope="col">{{ trans('platform_onboarding.status') }}</th><th scope="col">{{ trans('platform_onboarding.created') }}</th></tr></thead><tbody>@foreach($imports as $batch)<tr><td><a href="{{ route('clubunio.platform.onboarding', ['id' => $tenant->id, 'batch' => $batch->id]) }}">{{ trans('platform_onboarding.kinds.'.$batch->kind) }}</a></td><td><span class="platform-status {{ $batch->status === 'applied' ? 'is-active' : 'is-pending' }}">{{ trans('platform_onboarding.statuses.'.$batch->status) }}</span></td><td>{{ $batch->created_at }}</td></tr>@endforeach</tbody></table></div>@endif
    </details>
</details>
@endsection
