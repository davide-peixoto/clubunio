@extends('clubunio.platform.layout')
@section('content')
<section class="platform-section">
<a href="{{ route('clubunio.platform.show',$tenant->id) }}">{{ __('erp_master.back') }}</a>
<h1>{{ __('erp_master.title') }} · {{ $tenant->name }}</h1>
<p>{{ __('erp_master.profile') }}</p>
<p><strong>{{ __('erp_master.'.$state->phase) }}</strong></p>
<p>{{ __('erp_master.warning') }}</p>
@if($errors->any())<ul role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
@if($state->licensed && $state->phase==='none' && (int)$tenant->id!==253)
<form method="post">@csrf
<input name="action" value="request" type="hidden">
@foreach(['company_abbr','street','house_number','postal_code','city','fiscal_year_start','fiscal_year_end'] as $field)
@php($address=in_array($field,['street','house_number','city','postal_code'],true))
<p><label>{{ __('erp_master.'.$field) }}<br><input required type="{{ str_starts_with($field,'fiscal_')?'date':'text' }}" name="{{ $address?'address['.$field.']':$field }}" value="{{ old(($address?'address.':'').$field) }}"></label></p>
@endforeach
<label>{{ __('erp_master.language') }} <select required name="language">@foreach(['de','en'] as $lang)<option value="{{ $lang }}" @selected(old('language',$tenant->default_locale)===$lang)>{{ __('erp_master.'.$lang) }}</option>@endforeach</select></label>
<p><label><input type="checkbox" name="tax_profile" required value="non_vat"> {{ __('erp_master.non_vat') }}</label></p>
<p><label><input type="checkbox" name="confirm" required value="1"> {{ __('erp_master.confirm') }}</label></p>
<button type="submit">{{ __('erp_master.request') }}</button>
</form>
@endif
<hr>
<form method="post">@csrf
<input name="action" type="hidden" value="{{ $state->licensed?'disable':'enable' }}">
<label><input type="checkbox" name="confirm" value="1" required> {{ __('erp_master.confirm') }}</label>
<button type="submit">{{ __('erp_master.'.($state->licensed?'disable':'enable')) }}</button>
</form>
</section>
@endsection
