@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading"><div><span class="platform-eyebrow">{{ $tenant->name }}</span><h1>{{ trans('platform_onboarding.title') }}</h1></div><a href="{{ route('clubunio.platform.show',$tenant->id) }}">{{ trans('platform_onboarding.back') }}</a></div>
<section class="platform-section"><h2>{{ trans('platform_onboarding.wizard') }}</h2>
<p>{{ trans('platform_onboarding.checklist_help') }}</p>
<dl>@foreach(['administrator','package','lookups','domains'] as $key)<dt>{{ trans('platform_onboarding.evidence.'.$key) }}</dt><dd>{{ trans('platform_onboarding.'.($evidence[$key] ? 'present' : 'missing')) }}</dd>@endforeach<dt>{{ trans('platform_onboarding.evidence.imports') }}</dt><dd>{{ $evidence['imports'] }}</dd></dl>
<form method="post" action="{{ route('clubunio.platform.onboarding.save',$tenant->id) }}" class="platform-form">@csrf
<input type="hidden" name="revision" value="{{ $onboarding->revision ?? 0 }}">
<label>{{ trans('platform_onboarding.contact_name') }}<input name="contact_name" maxlength="200" value="{{ old('contact_name',$onboarding->contact_name ?? '') }}"></label>
<label>{{ trans('platform_onboarding.contact_email') }}<input name="contact_email" type="email" maxlength="254" value="{{ old('contact_email',$onboarding->contact_email ?? '') }}"></label>
@foreach(\App\ClubUnio\Services\PlatformOnboarding::STEPS as $step)
<label><input type="checkbox" name="steps[]" value="{{ $step }}" @checked(in_array($step,old('steps',json_decode($onboarding->checklist ?? '[]',true))))> {{ trans('platform_onboarding.steps.'.$step) }}</label>
@endforeach
<button class="primary">{{ trans('platform_onboarding.save') }}</button></form>
<div class="platform-actions"><a href="{{ route('clubunio.platform.show',$tenant->id) }}#brand">{{ trans('platform_onboarding.brand_domain') }}</a>@if(config('clubunio-tenant-ai.enabled'))<a href="{{ route('clubunio.platform.ai',$tenant->id) }}">{{ trans('platform_onboarding.ai_settings') }}</a>@endif</div></section>
<section class="platform-section"><h2>{{ trans('platform_onboarding.integration_setup') }}</h2><p>{{ trans('platform_onboarding.integration_help') }}</p><div class="platform-actions"><a href="{{ url('/'.$tenant->slug.'/configuration') }}">{{ trans('platform_onboarding.club_settings') }}</a>@if(\Illuminate\Support\Facades\Route::has('clubunio.platform.smtp'))<a href="{{ route('clubunio.platform.smtp',$tenant->id) }}">{{ trans('platform_onboarding.smtp_settings') }}</a>@endif<a href="{{ route('clubunio.platform.show',$tenant->id) }}#document-storage">{{ trans('platform_onboarding.storage_settings') }}</a><a href="{{ route('clubunio.platform.show',$tenant->id) }}#monitoring">{{ trans('platform_onboarding.connection_status') }}</a></div></section>
<section class="platform-section"><h2>{{ trans('platform_onboarding.migration') }}</h2><p>{{ trans('platform_onboarding.import_help') }}</p>
<div class="platform-actions">@foreach(\App\ClubUnio\Services\PlatformOnboarding::FIELDS as $kind=>$fields)<a href="{{ route('clubunio.platform.onboarding.template',[$tenant->id,$kind]) }}">{{ trans('platform_onboarding.kinds.'.$kind) }} · XLSX v1</a>@endforeach</div>
<form method="post" enctype="multipart/form-data" action="{{ route('clubunio.platform.onboarding.upload',$tenant->id) }}" class="platform-form">@csrf
<label>{{ trans('platform_onboarding.kind') }}<select name="kind">@foreach(\App\ClubUnio\Services\PlatformOnboarding::FIELDS as $kind=>$fields)<option value="{{ $kind }}" @selected(session('mapping_kind')===$kind)>{{ trans('platform_onboarding.kinds.'.$kind) }}</option>@endforeach</select></label>
<label>{{ trans('platform_onboarding.file') }}<input type="file" name="file" accept=".xlsx,.csv" required></label>
<details><summary>{{ trans('platform_onboarding.mapping') }}</summary><p>{{ trans('platform_onboarding.mapping_help') }}</p>
@foreach(array_unique(array_merge(...array_values(\App\ClubUnio\Services\PlatformOnboarding::FIELDS))) as $field)<label>{{ trans('platform_onboarding.fields.'.$field) }} <code>{{ $field }}</code><input type="number" name="mapping[{{ $field }}]" min="0" max="19" value="{{ session('mapping_suggestion.'.$field) }}"></label>@endforeach</details>
<button class="primary">{{ trans('platform_onboarding.preview') }}</button></form></section>
<section class="platform-section"><h2>{{ trans('platform_onboarding.ai_mapping') }}</h2><p>{{ trans('platform_onboarding.ai_help') }}</p>
<form method="post" action="{{ route('clubunio.platform.onboarding.suggest',$tenant->id) }}" class="platform-form">@csrf
<label>{{ trans('platform_onboarding.kind') }}<select name="kind">@foreach(\App\ClubUnio\Services\PlatformOnboarding::FIELDS as $kind=>$fields)<option value="{{ $kind }}">{{ trans('platform_onboarding.kinds.'.$kind) }}</option>@endforeach</select></label>
<label>{{ trans('platform_onboarding.headers') }}<input name="headers" maxlength="2000" required></label>
<label><input type="checkbox" name="confirmed" value="1" required> {{ trans('platform_onboarding.ai_confirm') }}</label><button>{{ trans('platform_onboarding.suggest') }}</button></form></section>
@if($preview)
<section class="platform-section"><h2>{{ trans('platform_onboarding.preview') }} · {{ trans('platform_onboarding.kinds.'.$preview['batch']->kind) }}</h2>
<a href="{{ route('clubunio.platform.onboarding.errors',[$tenant->id,$preview['batch']->id]) }}">{{ trans('platform_onboarding.download_errors') }}</a>
<div class="table-scroll"><table><thead><tr><th>{{ trans('platform_onboarding.row') }}</th><th>{{ trans('platform_onboarding.data') }}</th><th>{{ trans('platform_onboarding.errors') }}</th></tr></thead><tbody>
@foreach($preview['rows'] as $row)<tr><td>{{ $row['number'] }}</td><td>@foreach($row['data'] as $field=>$value)<div><strong>{{ trans('platform_onboarding.fields.'.$field) }}</strong>: {{ $value }}</div>@endforeach</td><td>@foreach($row['errors'] as $error)<div>{{ $error }}</div>@endforeach</td></tr>@endforeach
</tbody></table></div>
@if($preview['batch']->status==='preview')<form method="post" action="{{ route('clubunio.platform.onboarding.apply',[$tenant->id,$preview['batch']->id]) }}">@csrf<label><input type="checkbox" name="confirmed" value="1" required> {{ trans('platform_onboarding.apply_confirm') }}</label><button class="primary" @disabled(collect($preview['rows'])->contains(fn($row)=>count($row['errors'])>0))>{{ trans('platform_onboarding.apply') }}</button></form>@else<p>{{ trans('platform_onboarding.applied') }}</p>@endif</section>
@endif
<section class="platform-section"><h2>{{ trans('platform_onboarding.history') }}</h2><div class="table-scroll"><table><thead><tr><th>{{ trans('platform_onboarding.kind') }}</th><th>{{ trans('platform_onboarding.status') }}</th><th>{{ trans('platform_onboarding.created') }}</th></tr></thead><tbody>@foreach($imports as $batch)<tr><td><a href="{{ route('clubunio.platform.onboarding',['id'=>$tenant->id,'batch'=>$batch->id]) }}">{{ trans('platform_onboarding.kinds.'.$batch->kind) }}</a></td><td>{{ trans('platform_onboarding.statuses.'.$batch->status) }}</td><td>{{ $batch->created_at }}</td></tr>@endforeach</tbody></table></div></section>
@endsection
