@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading"><div><h1>{{ trans('platform_billing.title') }} · {{ $tenant->name }}</h1></div><a href="{{ route('clubunio.platform.show',$tenant->id) }}">{{ trans('platform_billing.back') }}</a></div>
<p>{{ trans('platform_billing.preview_only') }}</p>
<section class="platform-section"><h2>{{ trans('platform_billing.contract') }}</h2>
<form method="post" action="{{ route('clubunio.platform.subscription.save',$tenant->id) }}" class="platform-form">@csrf
<input type="hidden" name="revision" value="{{ $subscription->revision ?? 0 }}">
@foreach(['status'=>['draft','active','cancelled'],'package'=>['start','verein','club','large','custom'],'interval'=>['month','year'],'currency'=>['CHF','EUR','USD']] as $field=>$options)
<label>{{ trans('platform_billing.'.$field) }}<select name="{{ $field }}">@foreach($options as $option)<option value="{{ $option }}" @selected(old($field,$field==='status' ? ($subscription->status ?? 'draft') : $terms[$field])===$option)>{{ $field==='currency' ? $option : trans('platform_billing.'.$field.'_'.$option) }}</option>@endforeach</select></label>
@endforeach
@foreach(['starts_on','renews_on','cancellation_on'] as $field)<label>{{ trans('platform_billing.'.$field) }}<input type="date" name="{{ $field }}" value="{{ old($field,$subscription?->$field ?? ($field==='starts_on' ? now()->toDateString() : ($field==='renews_on' ? now()->addMonthNoOverflow()->toDateString() : ''))) }}" @required($field!=='cancellation_on')></label>@endforeach
@foreach(['base_minor'=>100000000,'discount_bps'=>10000,'member_limit'=>10000000] as $field=>$max)<label>{{ trans('platform_billing.'.$field) }}<input type="number" name="{{ $field }}" min="{{ $field==='member_limit' ? 1 : 0 }}" max="{{ $max }}" value="{{ old($field,$terms[$field] ?? '') }}" @required($field!=='member_limit')></label>@endforeach
<label>{{ trans('platform_billing.modules') }}<input name="modules_text" maxlength="1500" value="{{ old('modules_text',implode(', ',$terms['modules'])) }}"></label>
@foreach(['addons','oneoffs'] as $kind)<fieldset><legend>{{ trans('platform_billing.'.$kind) }}</legend>
@for($i=0;$i<min(30,count($terms[$kind])+3);$i++)<div class="platform-form"><label>{{ trans('platform_billing.label') }}<input name="{{ $kind }}[{{ $i }}][label]" maxlength="120" value="{{ old($kind.'.'.$i.'.label',$terms[$kind][$i]['label'] ?? '') }}"></label><label>{{ trans('platform_billing.amount_minor') }}<input type="number" min="0" max="100000000" name="{{ $kind }}[{{ $i }}][minor]" value="{{ old($kind.'.'.$i.'.minor',$terms[$kind][$i]['minor'] ?? '') }}"></label></div>@endfor
</fieldset>@endforeach
<label>{{ trans('platform_billing.reason') }}<input name="reason" minlength="10" maxlength="500" required value="{{ old('reason') }}"></label><div class="platform-actions"><button class="primary">{{ trans('platform_billing.save') }}</button></div></form>
<p>{{ trans('platform_billing.recurring_total') }}: {{ $terms['currency'] }} {{ number_format(($amounts['recurring_minor']-$amounts['discount_minor'])/100,2) }}</p>
</section>
@if($subscription)<section class="platform-section"><h2>{{ trans('platform_billing.create_preview') }}</h2><form method="post" action="{{ route('clubunio.platform.subscription.preview',$tenant->id) }}" class="platform-form">@csrf
<input type="hidden" name="revision" value="{{ $subscription->revision }}"><label>{{ trans('platform_billing.period_start') }}<input name="period_start" type="date" value="{{ now()->toDateString() }}" required></label>
<label><input type="checkbox" name="include_oneoffs" value="1">{{ trans('platform_billing.include_oneoffs') }}</label><label>{{ trans('platform_billing.reason') }}<input name="reason" minlength="10" maxlength="500" required></label><button class="primary">{{ trans('platform_billing.create_preview') }}</button></form></section>@endif
<section class="platform-section"><h2>{{ trans('platform_billing.history') }}</h2>
@forelse($previews as $preview)<details><summary>#{{ $preview->id }} · {{ $preview->period_start }} – {{ $preview->period_end }} · {{ $preview->currency }} {{ number_format($preview->total_minor/100,2) }} · {{ trans('platform_billing.payment_'.$preview->payment_status) }}</summary>
@php($snapshot=json_decode($preview->snapshot,true))
<dl>@foreach($snapshot['amounts'] as $key=>$value)<dt>{{ trans('platform_billing.'.$key) }}</dt><dd>{{ $preview->currency }} {{ number_format($value/100,2) }}</dd>@endforeach</dl>
<p>{{ trans('platform_billing.revision') }} {{ $preview->subscription_revision }} · {{ trans('platform_billing.package_'.$snapshot['terms']['package']) }}</p>
<form method="post" action="{{ route('clubunio.platform.subscription.payment',[$tenant->id,$preview->id]) }}" class="platform-form">@csrf<input type="hidden" name="expected_status" value="{{ $preview->payment_status }}"><label>{{ trans('platform_billing.manual_status') }}<select name="status">@foreach(['unpaid','paid','void'] as $status)<option value="{{ $status }}" @selected($status===$preview->payment_status)>{{ trans('platform_billing.payment_'.$status) }}</option>@endforeach</select></label><label>{{ trans('platform_billing.reason') }}<input name="reason" minlength="10" maxlength="500" required></label><button>{{ trans('platform_billing.save') }}</button></form></details>@empty<p>{{ trans('platform_billing.empty') }}</p>@endforelse{{ $previews->links() }}</section>
<section class="platform-section"><h2>{{ trans('platform_billing.versions') }}</h2>@forelse($versions as $version)<details><summary>{{ trans('platform_billing.revision') }} {{ $version->revision }} · {{ $version->created_at }}</summary>
@php($versionData=json_decode($version->snapshot,true))
<p>{{ $version->reason }}</p><dl><dt>{{ trans('platform_billing.package') }}</dt><dd>{{ trans('platform_billing.package_'.$versionData['terms']['package']) }}</dd><dt>{{ trans('platform_billing.status') }}</dt><dd>{{ trans('platform_billing.status_'.$versionData['status']) }}</dd><dt>{{ trans('platform_billing.interval') }}</dt><dd>{{ trans('platform_billing.interval_'.$versionData['terms']['interval']) }}</dd><dt>{{ trans('platform_billing.base_minor') }}</dt><dd>{{ $versionData['terms']['currency'] }} {{ number_format($versionData['terms']['base_minor']/100,2) }}</dd><dt>{{ trans('platform_billing.discount_bps') }}</dt><dd>{{ $versionData['terms']['discount_bps'] }}</dd></dl>
@foreach(['addons','oneoffs'] as $kind)<h3>{{ trans('platform_billing.'.$kind) }}</h3><ul>@foreach($versionData['terms'][$kind] as $line)<li>{{ $line['label'] }} · {{ $versionData['terms']['currency'] }} {{ number_format($line['minor']/100,2) }}</li>@endforeach</ul>@endforeach
</details>@empty<p>{{ trans('platform_billing.empty') }}</p>@endforelse</section>
@endsection
