<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ trans('erp_access.title') }} | ClubUnio</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7fb;color:#152d49;font:16px/1.45 Inter,system-ui,sans-serif}header{background:#164b8a;color:white}main,nav{max-width:1100px;margin:auto;padding:20px 32px}nav,.bar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}nav a{font-size:21px;font-weight:700;color:white;text-decoration:none}h1{margin:16px 0 3px;font-size:32px}p,small,.muted{color:#536980}p{margin:0 0 20px}small{display:block;font-size:14px}.profiles,.row{display:grid;gap:16px}.profiles{grid-template-columns:repeat(3,1fr);margin:26px 0}.profiles div,section{background:white;border-radius:12px;padding:20px}.profiles strong,a{color:#164b8a}.profiles small{margin-top:6px}.row{align-items:center;grid-template-columns:1.3fr 1fr 1.2fr 128px;padding:18px 6px;border-top:1px solid #dfe6ef;overflow-wrap:anywhere}.row[hidden]{display:none}.head{border:0;font-size:14px;color:#536980;padding-bottom:9px}h2{font-size:20px;margin:0}select,input,button{padding:11px 14px;border:1px solid #cfdae5;font:inherit;border-radius:8px;background:#f5f8fb;color:inherit;max-width:100%}select{width:100%}button{color:white;background:#164b8a;cursor:pointer;border:none;font-weight:600}button:hover{background:#103b70}button:disabled{background:#63768a;cursor:default}.active,.success{color:#16634f}.blocked,.pending,.error{color:#92530e}.bar{margin-bottom:8px}.footer{display:block;margin:18px 0}.status{font-size:14px}.row input{min-width:0}
@media(max-width:760px){main,nav{padding:16px}.profiles,.row{grid-template-columns:1fr;gap:10px}.profiles div{padding:12px}.head{display:none}section{padding:14px}input{width:100%}h1{font-size:26px}}
</style></head><body>
<header><nav><a href="{{ url('/') }}">ClubUnio</a><span>{{ $club }}</span></nav></header>
<main><h1>{{ trans('erp_access.title') }}</h1><p>{{ trans(in_array($tenant, \App\ClubUnio\Services\ErpAccess::PILOTS, true)?'erp_access.modules_intro':'erp_access.intro') }}</p>
<div class="profiles">@foreach(['office','bookkeeper','admin'] as $role)
<div><strong>{{ trans('erp_access.'.$role) }}</strong><small>{{ trans('erp_access.'.$role.'_help') }}</small></div>
@endforeach</div>
@if(session('saved'))<p class="success" role="status">{{ trans('erp_access.saved') }}</p>@endif
<section><div class="bar"><h2>{{ trans('erp_access.people') }}</h2><input id="filter" type="search" aria-label="{{ trans('erp_access.search') }}" placeholder="{{ trans('erp_access.search') }}"></div>
<div class="row head"><span>{{ trans('erp_access.user') }}</span><span>{{ trans('erp_access.role') }}</span><span>{{ trans('erp_access.sync') }}</span></div>
@foreach($people as $person)
<form class="row" method="post" action="{{ route('clubunio.erp-access.save') }}" data-name="{{ $person->display_name }}" data-confirm="{{ trans('erp_access.confirm') }}">
@csrf
<input type="hidden" name="tenant" value="{{ $tenant }}"><input type="hidden" name="account" value="{{ $person->id }}"><input type="hidden" name="version" value="{{ $person->version ?? 0 }}">
<div><strong>{{ $person->display_name }}</strong><small>{{ trans('erp_access.'.($person->role==='admin'?'manager':'member')) }}</small>
@if(!$person->linked)<small>{{ trans('erp_access.unlinked') }}</small>@endif</div>
@if(in_array($tenant, \App\ClubUnio\Services\ErpAccess::PILOTS, true))
<fieldset style="border:0;padding:0;min-width:0">
<legend class="muted">{{ trans('erp_access.change',['name'=>$person->display_name]) }}</legend>
<input type="hidden" name="module_form" value="1"><input type="hidden" name="profile" value="none">
@foreach(\App\ClubUnio\Services\ErpAccess::MODULES as $module)
@if($module!=='erp_admin'||$person->role==='admin')
<label style="display:block;padding:3px 0"><input type="checkbox" name="modules[]" style="width:auto;accent-color:#164b8a" value="{{ $module }}"
 @checked(in_array($module,$person->modules,true)) @disabled(!$person->linked)> {{ trans('erp_access.'.$module) }}</label>
@endif
@endforeach
</fieldset>
@else
<select name="profile" aria-label="{{ trans('erp_access.change',['name'=>$person->display_name]) }}">
@foreach(\App\ClubUnio\Services\ErpAccess::ROLES as $role)
<option value="{{ $role }}" @selected($role===$person->effective) @disabled(!$person->linked && $role!=='none')>{{ trans('erp_access.'.$role) }}</option>
@endforeach
</select>
@endif
<div class="status">@foreach(['ERPNext'=>'erp_state','Keycloak'=>'kc_state'] as $label=>$field)
@php($state=$person->$field ?? 'disabled')
<div class="{{ $state }}">{{ $label }} · {{ trans('erp_access.'.$state) }}</div>
@endforeach</div>
<button @disabled(!$person->linked && !$person->profile)>{{ trans('erp_access.save') }}</button>
</form>
@endforeach
<p id="empty" @if(count($people)) hidden @endif>{{ trans('erp_access.empty') }}</p></section>
<small class="footer">{{ trans(in_array($tenant, \App\ClubUnio\Services\ErpAccess::PILOTS, true)?'erp_access.modules_note':'erp_access.note') }}</small><a href="{{ url('/') }}">{{ trans('erp_access.back') }}</a>
</main>
<script>
const rows = Array.from(document.querySelectorAll('form[data-name]'));
document.getElementById('filter').oninput = function(){
 rows.forEach(row=>row.hidden=!row.dataset.name.toLowerCase().includes(this.value.toLowerCase().trim()));
 document.getElementById('empty').hidden=rows.some(row=>!row.hidden);
};
rows.forEach(row=>row.onsubmit=()=>row.querySelector('input[type=checkbox]:checked')||row.elements.profile.value!=='none'||window.confirm(row.dataset.confirm));
</script></body></html>
