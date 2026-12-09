<section class="sp-disclosure"><h3>{{ trans('owner_erpnext.support') }}</h3>
@if(session('erpnext_result'))<p role="status">{{ trans('owner_erpnext.'.session('erpnext_result')) }}</p>@endif
@if(!$erpnext['enabled'])<p>{{ trans('owner_erpnext.unavailable') }}</p>
@elseif(!$erpnext['customer_ready'])
<p>{{ trans('owner_erpnext.customer_required') }}</p><a href="{{ route('clubunio.platform.erpnext') }}">{{ trans('owner_erpnext.customers') }}</a>
@else
<p>{{ trans('owner_erpnext.'.($erpnext['status']??'unlinked')) }}</p>
@if($erpnext['url'])<a target="_blank" rel="noopener noreferrer" href="{{ $erpnext['url'] }}">{{ trans('owner_erpnext.open_issue') }}</a><p>{{ trans('owner_erpnext.status_in_erp') }}</p>@endif
<p>{{ trans('owner_erpnext.sharing') }}</p>
<form method="post">@csrf<input type="hidden" name="ticket" value="{{ $selected->id }}"><label><input type="checkbox" name="confirmed" value="1" required>{{ trans('owner_erpnext.confirm') }}</label><button name="operation" value="erpnext_sync">{{ trans('owner_erpnext.sync') }}</button></form>
@endif
</section>
