<div class="cu-platform-club-grid">
<section class="platform-section cu-platform-card">
<span class="platform-eyebrow">{{ __('erp_panel.license') }}</span>
<h2>{{ __('erp_panel.'.($licensed?'on':'off')) }}</h2>
<p>{{ $site ? __('erp_master.ready') : ($pilot ? __('erp_panel.private') : __('erp_master.'.$state->phase)) }}</p>
@if($canOpen)
@include('clubunio.platform.erp-launch',['club'=>$tenant])
<p class="cu-platform-muted">{{ __('erp_panel.audit') }}</p>
@elseif($site)
<p>{{ __('erp_panel.denied') }}</p>
@endif
</section>
<section class="platform-section cu-platform-card">
<span class="platform-eyebrow">{{ __('erp_panel.backup') }}</span>
<h2>{{ $backup ?? __('erp_panel.unknown') }}</h2>
<p>{{ __('erp_panel.scope') }}</p>
</section>
</div>
@if(session('erp_saved'))<p role="status">{{ __('erp_panel.saved') }}</p>@endif
<section class="platform-section">
<h2>{{ __('erp_panel.roles') }}</h2>
@if($manager)
<p>{{ __('erp_panel.hint') }}</p>
@forelse($people as $person)
<details class="cu-platform-disclosure">
<summary>{{ $person->display_name }} · {{ implode(' · ',array_map(fn($m)=>__('erp_panel.'.$m),$person->modules)) ?: __('erp_panel.none') }}</summary>
<form method="post" class="platform-form">@csrf
<input type="hidden" name="action" value="roles">
<input type="hidden" name="tenant" value="{{ $tenant->id }}">
<input type="hidden" name="account" value="{{ $person->id }}">
<input type="hidden" name="version" value="{{ $person->version }}">
@foreach(\App\ClubUnio\Http\PlatformErp::MODULES as $module)
@if($module!=='erp_admin' || $person->role==='admin')
<label><input type="checkbox" name="modules[]" value="{{ $module }}" @checked(in_array($module,$person->modules,true))> {{ __('erp_panel.'.$module) }}</label>
@endif
@endforeach
<label><input type="checkbox" name="confirm" value="1" required> {{ __('erp_master.confirm') }}</label>
<button class="primary" type="submit">{{ __('erp_panel.save') }}</button>
</form>
</details>
@empty
<p>{{ __('erp_panel.empty') }}</p>
@endforelse
{{ $people->links('pagination::simple-default') }}
@else
<p>{{ __('erp_panel.restricted') }}</p>
@endif
</section>
@if($pilot)
<form method="post" action="{{ route('clubunio.platform.change',$tenant->id) }}" class="platform-form">
@include('clubunio.platform.fields',['operation'=>'erp-module'])
<input type="hidden" name="erp_module_enabled" value="{{ $licensed?'0':'1' }}">
<label>{{ __('Begründung') }}<input name="reason" minlength="10" maxlength="500" required></label>
<button type="submit">{{ __('erp_master.'.($licensed?'disable':'enable')) }}</button>
</form>
@endif
