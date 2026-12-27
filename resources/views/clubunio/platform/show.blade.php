@extends('clubunio.platform.layout')
@section('content')
@php
    $sections = ['monitoring','general','infrastructure','accounts','history'];
    $operation = old('operation');
    $errorSection = match ($operation) {
        'name', 'brand', 'facility-mode' => 'general',
        'storage', 'domain' => 'infrastructure',
        'membership', 'revoke' => 'accounts',
        default => 'monitoring',
    };
    $activeSection = $errors->any() ? $errorSection : request('section', 'monitoring');
    if (!in_array($activeSection, $sections, true)) $activeSection = 'monitoring';
@endphp
<div class="platform-heading cu-platform-hero"><div><a class="cu-platform-back" href="{{ route('clubunio.platform.index') }}">@svg('heroicon-o-arrow-left') {{ trans('platform_redesign.clubs') }}</a><span class="platform-eyebrow">{{ $tenant->slug }}</span><h1>{{ $tenant->name }}</h1><p>{{ trans('platform_redesign.club_intro') }}</p></div><div class="cu-platform-hero-actions">@includeIf('clubunio.support.owner-launch')</div></div>
<div data-platform-workspace>
<nav class="platform-tabs cu-platform-workspace-tabs" aria-label="{{ trans('platform_redesign.club_workspace') }}">
@foreach(['monitoring'=>'overview','general'=>'general','infrastructure'=>'infrastructure','accounts'=>'memberships','history'=>'activity'] as $section=>$label)
<a href="{{ route('clubunio.platform.show', ['id'=>$tenant->id, 'section'=>$section]) }}#{{ $section }}" data-platform-section="{{ $section }}" @if($activeSection===$section) aria-current="page" @endif>{{ trans('platform_redesign.'.$label) }}</a>
@if($section === 'general' && app(\App\ClubUnio\Integrations\IntegrationConnections::class)->available())
<a href="{{ route('clubunio.platform.integrations', $tenant->id) }}" data-platform-integrations>{{ trans('integrations.title') }}</a>
@endif
@endforeach
</nav>
<div data-platform-panel="monitoring" @if($activeSection!=='monitoring') hidden @endif>
@include('clubunio.platform.monitoring')
@include('clubunio.platform.erp-entry')
<p><a href="{{ route('clubunio.platform.erpnext') }}">{{ trans('owner_erpnext.customers') }}</a></p>
<section class="platform-section"><h2>{{ trans('platform_redesign.quick_actions') }}</h2><div class="cu-platform-grid cu-platform-action-grid">
@if(app(\App\ClubUnio\Integrations\IntegrationConnections::class)->available())
<a class="cu-platform-action-card" href="{{ route('clubunio.platform.integrations', $tenant->id) }}">@svg('heroicon-o-puzzle-piece')<strong>{{ trans('integrations.title') }}</strong><span>{{ trans('integrations.intro') }}</span>@svg('heroicon-o-arrow-up-right')</a>
@endif
@foreach([
    ['clubunio.platform.onboarding','platform_owner.onboarding','onboarding_hint','heroicon-o-sparkles'],
    ['clubunio.platform.subscription','platform_owner.subscription','subscription_hint','heroicon-o-credit-card'],
    ['clubunio.platform.smtp','platform_smtp.title','smtp_hint','heroicon-o-envelope'],
    ['clubunio.platform.provisioning','platform_provisioning.title','provisioning_hint','heroicon-o-globe-alt'],
] as [$route,$title,$hint,$icon])
@if(\Illuminate\Support\Facades\Route::has($route))<a class="cu-platform-action-card" href="{{ route($route,$tenant->id) }}">@svg($icon)<strong>{{ trans($title) }}</strong><span>{{ trans('platform_redesign.'.$hint) }}</span>@svg('heroicon-o-arrow-up-right')</a>@endif
@endforeach
<a class="cu-platform-action-card" href="{{ route('clubunio.platform.operations',['tenant_id'=>$tenant->id]) }}">@svg('heroicon-o-signal')<strong>{{ trans('platform_redesign.operations') }}</strong><span>{{ trans('platform_redesign.operations_hint') }}</span>@svg('heroicon-o-arrow-up-right')</a>
</div>
@if(config('clubunio-tenant-ai.enabled'))<a class="cu-platform-inline-link" href="{{ route('clubunio.platform.ai',$tenant->id) }}">@svg('heroicon-o-sparkles') {{ trans('tenant_ai.title') }}</a>@endif
</section></div>
<div id="general" data-platform-panel="general" @if($activeSection!=='general') hidden @endif>
<section id="club" class="platform-section"><h2>{{ __('Verein') }}</h2><form method="post" action="{{ route('clubunio.platform.change',$tenant->id) }}" class="platform-form">
@include('clubunio.platform.fields',['operation'=>'name'])<label>{{ __('Name') }}<input name="name" value="{{ old('operation')==='name' ? old('name',$tenant->name) : $tenant->name }}" maxlength="200" required></label><label>{{ __('Kennung') }}<input value="{{ $tenant->slug }}" readonly></label>
<label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label><div class="platform-actions"><button class="primary">@svg('heroicon-o-check') {{ __('Speichern') }}</button></div></form></section>
@if(\App\ClubUnio\Services\FacilityPlanningMode::neutral($tenant))
    <p>{{ __('Sport-neutral facility planning') }}</p>
@elseif(!\App\ClubUnio\Services\FacilityPlanningMode::protected($tenant) && \App\ClubUnio\Services\FacilityPlanningMode::ready())
    <section class="platform-section"><h2>{{ __('Facility planning mode') }}</h2>
        <form method="post" action="{{ route('clubunio.platform.change', $tenant->id) }}" class="platform-form">
            @include('clubunio.platform.fields', ['operation' => 'facility-mode'])
            <label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label>
            <div class="platform-actions"><button class="primary">@svg('heroicon-o-check') {{ __('Activate sport-neutral facility planning') }}</button></div>
        </form>
    </section>
@endif
<section id="brand" class="platform-section"><h2>{{ __('Vereinsdesign') }}</h2><div class="platform-brand" style="--club-color:{{ $brand['color'] }};--club-ink:{{ $brand['ink'] }}"><img src="{{ $brand['logo'] }}" alt="{{ __('Vereinslogo') }}" width="64" height="64"><strong>{{ $brand['title'] }}</strong></div>
<form method="post" enctype="multipart/form-data" action="{{ route('clubunio.platform.change',$tenant->id) }}" class="platform-form">@include('clubunio.platform.fields',['operation'=>'brand'])
<label>{{ __('Vereinsfarbe') }}<input name="color" type="color" value="{{ old('operation')==='brand' ? old('color',$brand['color']) : $brand['color'] }}" required></label><label>{{ __('Logo-Adresse') }}<input name="logo" value="{{ old('operation')==='brand' ? old('logo',$brand['logo']) : $brand['logo'] }}" maxlength="2048"></label><label>{{ __('Upload logo') }}<input name="logo_file" type="file" accept="image/png,image/jpeg,image/webp"></label><label>{{ __('Anzeigetitel') }}<input name="title" value="{{ old('operation')==='brand' ? old('title',$brand['title']) : $brand['title'] }}" maxlength="100" required></label>
<label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label><div class="platform-actions"><button class="primary">@svg('heroicon-o-check') {{ __('Design speichern') }}</button></div></form></section>
</div>
<div id="infrastructure" data-platform-panel="infrastructure" @if($activeSection!=='infrastructure') hidden @endif>
@if(\Illuminate\Support\Facades\Route::has('clubunio.platform.provisioning'))<section class="platform-section"><h2>{{ trans('platform_provisioning.title') }}</h2><p>{{ trans('platform_provisioning.intro') }}</p><a class="primary" href="{{ route('clubunio.platform.provisioning',$tenant->id) }}">@svg('heroicon-o-globe-alt') {{ trans('platform_provisioning.title') }}</a></section>@endif
@if(config('clubunio-storage.profiles_enabled'))
<section id="document-storage" class="platform-section">
    @php($providers = ['azure' => 'Azure Blob', 's3' => 'Amazon S3', 'google' => 'Google Workspace Drive', 'graph' => 'OneDrive / SharePoint', 'managed' => __('Private ClubUnio storage')])
    <h2>{{ __('Document storage') }}</h2>
    <p>{{ __('New uploads') }}: {{ $providers[$storageProfile?->provider] ?? ($tenant->slug === config('clubunio-integrations.azure.tenant_slug') ? __('Existing Azure storage') : __('No storage selected')) }}</p>
    @if($storageDestinations)
        <div class="table-scroll"><table>
            <thead><tr><th scope="col">{{ __('Storage provider') }}</th><th scope="col">{{ __('Storage destination') }}</th><th scope="col">{{ __('Status') }}</th></tr></thead>
            <tbody>@foreach($storageDestinations as $destination)
                <tr><td>{{ $providers[$destination->provider] }}</td><td>{{ implode(' / ', array_filter([$destination->account, $destination->container])) }}</td>
                    <td>{{ $destination->active ? __('Selected for new uploads') : __('Existing files only') }}</td></tr>
            @endforeach</tbody>
        </table></div>
    @endif
    <details @if($errors->any() && $operation==='storage' && old('provider')==='azure') open @endif><summary>Azure Blob</summary>
        <form method="post" action="{{ route('clubunio.platform.change', $tenant->id) }}" class="platform-form">
            @include('clubunio.platform.fields', ['operation' => 'storage'])
            <input type="hidden" name="provider" value="azure">
            <label>{{ __('Azure storage account') }}<input name="storage_account" value="{{ old('operation')==='storage' && old('provider')==='azure' ? old('storage_account', $storageProfile?->provider === 'azure' ? $storageProfile->account : '') : ($storageProfile?->provider === 'azure' ? $storageProfile->account : '') }}" maxlength="24" required></label>
            <label>{{ __('Private container') }}<input name="storage_container" value="{{ old('operation')==='storage' && old('provider')==='azure' ? old('storage_container', $storageProfile?->provider === 'azure' ? $storageProfile->container : '') : ($storageProfile?->provider === 'azure' ? $storageProfile->container : '') }}" maxlength="63" required></label>
            <label>{{ __('Azure storage account key') }}<input name="storage_key" type="password" maxlength="256" autocomplete="new-password"></label>
            <label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label>
            @include('clubunio.platform.storage-actions')
        </form>
    </details>
    @foreach(['s3', 'google', 'graph'] as $provider)
        @if(\App\ClubUnio\Services\TenantDocumentStorage::enabled($provider))
            <details @if($errors->any() && $operation==='storage' && old('provider')===$provider) open @endif><summary>{{ $providers[$provider] }}</summary>
                <form method="post" action="{{ route('clubunio.platform.change', $tenant->id) }}" class="platform-form">
                    @include('clubunio.platform.fields', ['operation' => 'storage'])
                    <input type="hidden" name="provider" value="{{ $provider }}">
                    @php($current = $storageProfile?->provider === $provider ? $storageProfile : null)
                    @if($provider === 's3')
                        @php([$region, $owner] = explode(':', $current?->account ?? ':', 2))
                        <label>{{ __('AWS region') }}<input name="storage_account" value="{{ old('operation')==='storage' && old('provider')===$provider ? old('storage_account', $region) : ($region) }}" maxlength="24" required></label>
                        <label>{{ __('AWS account ID') }}<input name="storage_owner" value="{{ old('operation')==='storage' && old('provider')===$provider ? old('storage_owner', $owner) : ($owner) }}" inputmode="numeric" pattern="[0-9]{12}" maxlength="12" required></label>
                        <label>{{ __('Private S3 bucket') }}<input name="storage_container" value="{{ old('operation')==='storage' && old('provider')===$provider ? old('storage_container', $current?->container) : ($current?->container) }}" maxlength="63" required></label>
                    @elseif($provider === 'google')
                        <label>{{ __('Google shared drive ID') }}<input name="storage_container" value="{{ old('operation')==='storage' && old('provider')===$provider ? old('storage_container', $current?->container) : ($current?->container) }}" maxlength="255" required></label>
                    @else
                        <label>{{ __('Microsoft Entra tenant ID') }}<input name="storage_account" value="{{ old('operation')==='storage' && old('provider')===$provider ? old('storage_account', $current?->account) : ($current?->account) }}" maxlength="36" required></label>
                        <label>{{ __('Microsoft 365 drive ID') }}<input name="storage_container" value="{{ old('operation')==='storage' && old('provider')===$provider ? old('storage_container', $current?->container) : ($current?->container) }}" maxlength="255" required></label>
                        <label class="platform-check"><input name="storage_private_confirmed" type="checkbox" value="1" required>{{ __('External sharing is disabled and access is restricted to authorised users.') }}</label>
                    @endif
                    <label>{{ __(match ($provider) {
                        's3' => 'AWS credentials JSON',
                        'google' => 'Google service account JSON',
                        'graph' => 'Microsoft application credentials JSON',
                    }) }}<input name="storage_key" type="password" maxlength="16384" autocomplete="new-password" spellcheck="false"></label>
                    <label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label>
                    @include('clubunio.platform.storage-actions')
                </form>
            </details>
        @endif
    @endforeach
    @if(config('clubunio-storage.managed_enabled'))
    <details @if($errors->any() && $operation==='storage' && old('provider')==='managed') open @endif><summary>{{ __('Private ClubUnio storage') }}</summary>
        <form method="post" action="{{ route('clubunio.platform.change', $tenant->id) }}" class="platform-form">
            @include('clubunio.platform.fields', ['operation' => 'storage'])
            <input type="hidden" name="provider" value="managed">
            <label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label>
            <div class="platform-actions"><button class="primary">@svg('heroicon-o-check') {{ __('Select for new uploads') }}</button></div>
        </form>
    </details>
    @endif
</section>
@endif
<section id="domains" class="platform-section"><h2>{{ __('Domains') }}</h2>
@forelse($domains as $domain)<details @if($errors->any() && $operation==='domain' && old('host')===$domain->host) open @endif><summary>{{ $domain->host }} <span class="platform-status {{ $domain->active ? 'is-active' : 'is-pending' }}">{{ $domain->active ? __('Aktiv') : __('Inaktiv') }}</span></summary><form method="post" action="{{ route('clubunio.platform.change',$tenant->id) }}" class="platform-form">@include('clubunio.platform.fields',['operation'=>'domain'])@include('clubunio.platform.domain-fields')</form></details>@empty<p>{{ __('Keine Domains zugeordnet.') }}</p>@endforelse
<details @if($errors->any() && $operation==='domain' && !$domains->contains('host',old('host'))) open @endif><summary>{{ __('Neue Domain') }}</summary><form method="post" action="{{ route('clubunio.platform.change',$tenant->id) }}" class="platform-form">@include('clubunio.platform.fields',['operation'=>'domain'])@include('clubunio.platform.domain-fields',['domain'=>null])</form></details></section>
</div>
<div data-platform-panel="accounts" @if($activeSection!=='accounts') hidden @endif>
<section id="accounts" class="platform-section">
<h2>{{ __('Benutzerzuordnungen') }}</h2>
<label class="owner-filter">{{ trans('platform_redesign.search_users') }}<input type="search" data-platform-table-filter="club-user-table"></label>
<div id="club-user-table">
@include('clubunio.platform.account-table')
</div>
@if($accounts->count()>200)<p>{{ __('Weitere Zuordnungen vorhanden.') }}</p>@endif
<details class="cu-platform-disclosure" @if($errors->any() && $operation==='membership') open @endif><summary>{{ trans('platform_redesign.assign_user') }}</summary><form method="post" action="{{ route('clubunio.platform.change',$tenant->id) }}" class="platform-form">@include('clubunio.platform.fields',['operation'=>'membership'])
<label>{{ __('Bestehender Benutzername') }}<input name="username" value="{{ old('username') }}" maxlength="255" autocomplete="off" list="platform-accounts" required><datalist id="platform-accounts">@foreach($accounts as $account)<option value="{{ $account->username }}">{{ $account->display_name }}</option>@endforeach</datalist></label><label>{{ __('Rolle') }}<select name="role" required><option value="" selected disabled>{{ __('Rolle auswählen') }}</option>@foreach($roles as $role)<option value="{{ $role->code }}" @selected(old('role')===$role->code)>{{ app(\App\ClubUnio\Services\LookupTranslations::class)->label('account_roles', $role, tenant: $tenant->id ?? null) }}</option>@endforeach</select></label>
<label>{{ __('Berechtigungsprofil') }}<select name="access_profile_id"><option value="">{{ __('Kein Profil') }}</option>@foreach($profiles as $profile)<option value="{{ $profile->id }}" @selected((string)old('access_profile_id')===(string)$profile->id)>{{ $profile->name }}</option>@endforeach</select></label>
<label class="platform-check"><input type="hidden" name="portal_enabled" value="0"><input type="checkbox" name="portal_enabled" value="1" @checked(old('portal_enabled'))>{{ __('Portalzugang') }}</label><label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label><div class="platform-actions"><button class="primary">@svg('heroicon-o-user-plus') {{ __('Zuordnung speichern') }}</button></div></form>
</details><details class="cu-platform-disclosure" @if($errors->any() && $operation==='revoke') open @endif><summary>{{ __('Vereinszugang sperren') }}</summary><form method="post" action="{{ route('clubunio.platform.change',$tenant->id) }}" class="platform-form">@include('clubunio.platform.fields',['operation'=>'revoke'])<label>{{ __('Benutzername') }}<input name="username" value="{{ old('username') }}" maxlength="255" list="platform-accounts" required></label><label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label><div class="platform-actions"><button>@svg('heroicon-o-lock-closed') {{ __('Vereinszugang sperren') }}</button></div></form></details></section>
</div>
<div data-platform-panel="history" @if($activeSection!=='history') hidden @endif>
<section id="history" class="platform-section"><h2>{{ __('Letzte Änderungen') }}</h2><div class="table-scroll"><table><thead><tr><th>{{ __('Zeitpunkt') }}</th><th>{{ __('Verantwortlich') }}</th><th>{{ __('Änderung') }}</th><th>{{ __('Begründung') }}</th></tr></thead><tbody>@forelse($changes as $change)<tr><td>{{ \Carbon\Carbon::parse($change->created_at)->tz('Europe/Zurich')->format('d.m.Y H:i') }}</td><td>{{ $change->display_name }}</td><td>{{ ['tenant.create'=>__('Verein erstellt'),'tenant.name'=>__('Vereinsname'),'tenant.brand'=>__('Vereinsdesign'),'tenant.storage'=>__('Document storage'),'tenant.facility-mode'=>__('Facility planning mode'),'tenant.domain'=>__('Domain'),'tenant.membership'=>__('Benutzerzuordnung')][$change->action] ?? $change->action }}</td><td>{{ json_decode($change->details,true)['reason'] ?? '' }}</td></tr>@empty<tr><td colspan="4">{{ __('Keine Plattformänderungen vorhanden.') }}</td></tr>@endforelse</tbody></table></div></section>
</div></div>
@endsection
