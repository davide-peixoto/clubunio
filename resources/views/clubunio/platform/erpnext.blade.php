@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading cu-platform-hero"><div><span class="platform-eyebrow">ERPNext</span><h1>{{ trans('owner_erpnext.title') }}</h1><p>{{ trans('owner_erpnext.intro') }}</p></div></div>
@if($errors->has('erpnext'))<p role="alert">{{ $errors->first('erpnext') }}</p>@endif
@if(session('erpnext_saved'))<p role="status">{{ trans('owner_erpnext.saved') }}</p>@endif
@if(!$client->enabled())<p role="status">{{ trans('owner_erpnext.unavailable') }}</p>@endif
<section class="platform-section"><h2>{{ trans('owner_erpnext.customers') }}</h2><p>{{ trans('owner_erpnext.customer_help') }}</p>
@forelse($rows as $row)
<article class="platform-section"><h3><a href="{{ route('clubunio.platform.show',['id'=>$row->id]) }}">{{ $row->name }}</a></h3>
<p>{{ trans('owner_erpnext.'.($row->status??'unlinked')) }}</p>
@if($client->enabled())
<p><code>{{ $client->reference('tenant',$row->id) }}</code></p>
@if($row->customer_id)<p><a href="{{ $client->documentUrl('Customer',$row->customer_id) }}" target="_blank" rel="noopener noreferrer">{{ trans('owner_erpnext.open_customer') }}: {{ $row->customer_id }}</a></p>@endif
<form method="post">@csrf<input type="hidden" name="operation" value="customer"><input type="hidden" name="tenant_id" value="{{ $row->id }}">
<label>{{ trans('owner_erpnext.reason') }}<input name="reason" minlength="10" maxlength="500" required></label><button type="submit">{{ trans('owner_erpnext.customer_sync') }}</button></form>
@endif
</article>
@empty<p>{{ trans('owner_erpnext.no_customers') }}</p>@endforelse
@if($rows instanceof \Illuminate\Contracts\Pagination\Paginator){{ $rows->links() }}@endif
</section>
@endsection
