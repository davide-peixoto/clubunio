@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading"><h1>{{ trans('platform_billing.title') }}</h1></div>
<p>{{ trans('platform_billing.preview_only') }}</p>
<section class="platform-section"><h2>{{ trans('platform_billing.metrics') }}</h2>
@forelse($metrics as $currency=>$metric)<p>{{ $currency }} · {{ trans('platform_billing.active') }}: {{ $metric['active'] }} · {{ trans('platform_billing.mrr') }}: {{ number_format($metric['mrr_minor']/100,2) }} · {{ trans('platform_billing.unpaid') }}: {{ number_format($metric['unpaid_minor']/100,2) }}</p>@empty<p>{{ trans('platform_billing.empty') }}</p>@endforelse
<p>{{ trans('platform_billing.metrics_note') }}</p></section>
<div class="table-scroll"><table><thead><tr><th>{{ trans('platform_billing.club') }}</th><th>{{ trans('platform_billing.status') }}</th><th>{{ trans('platform_billing.renews_on') }}</th><th>{{ trans('platform_billing.cancellation_on') }}</th></tr></thead><tbody>
@foreach($rows as $row)<tr><td><a href="{{ route('clubunio.platform.subscription',$row->id) }}">{{ $row->name }}</a></td><td>{{ trans('platform_billing.status_'.($row->status ?? 'none')) }}</td><td>{{ $row->renews_on ?? '—' }} @if($row->renews_on && $row->status==='active' && \Carbon\CarbonImmutable::parse($row->renews_on)->lte(now()->addDays(30)))<strong>{{ trans('platform_billing.renewal_due') }}</strong>@endif</td><td>{{ $row->cancellation_on ?? '—' }} @if($row->cancellation_on && \Carbon\CarbonImmutable::parse($row->cancellation_on)->lt(today()))<strong>{{ trans('platform_billing.ended') }}</strong>@endif</td></tr>@endforeach
</tbody></table></div>{{ $rows->links() }}
@endsection
