@extends('clubunio.platform.layout')
@section('content')
<div class="platform-heading cu-platform-hero"><div><span class="platform-eyebrow">ClubUnio</span><h1>{{ trans('platform_owner.title') }}</h1><p>{{ trans('platform_redesign.overview_intro') }}</p></div><a class="primary" href="{{ route('clubunio.platform.operations') }}">{{ trans('platform_owner.operations') }}</a></div>
<form method="get" class="platform-search"><label>{{ trans('platform_owner.period') }}<select name="days">@foreach([1,7,30] as $days)<option value="{{ $days }}" @selected($snapshot['days']===$days)>{{ trans('platform_owner.days',['count'=>$days]) }}</option>@endforeach</select></label><button>{{ trans('platform_owner.refresh') }}</button></form>
<p class="cu-platform-muted"><time datetime="{{ $snapshot['as_of'] }}">{{ trans('platform_owner.as_of',['time'=>\Illuminate\Support\Carbon::parse($snapshot['as_of'])->timezone('Europe/Zurich')->locale(app()->getLocale())->isoFormat('lll')]) }}</time></p>
@php
    $unknown = trans('platform_owner.unknown');
    $cards = [
        ['key'=>'tenants','value'=>$snapshot['tenants'],'href'=>route('clubunio.platform.index')],
        ['key'=>'members','value'=>$snapshot['members'],'href'=>route('clubunio.platform.index')],
        ['key'=>'onboarding_count','value'=>$snapshot['onboarding'],'href'=>route('clubunio.platform.index')],
        ['key'=>'sync_errors','value'=>$snapshot['sync_errors'],'href'=>'#owner-attention'],
        ['key'=>'tickets_open','value'=>$snapshot['tickets_open'],'href'=>config('clubunio-support.enabled') ? route('clubunio.platform.support',['status'=>'open']) : null],
        ['key'=>'tickets_waiting','value'=>$snapshot['tickets_waiting'],'href'=>config('clubunio-support.enabled') ? route('clubunio.platform.support',['status'=>'waiting']) : null],
        ['key'=>'api_requests','value'=>$snapshot['api']['requests'] ?? null,'href'=>'#owner-data'],
        ['key'=>'api_errors','value'=>isset($snapshot['api']['error_percent']) ? $snapshot['api']['error_percent'].' %' : null,'href'=>'#owner-data'],
        ['key'=>'api_p95','value'=>isset($snapshot['api']['p95_ms']) ? $snapshot['api']['p95_ms'].' ms' : null,'href'=>'#owner-data'],
    ];
    $cards = array_map(fn($card)=>[...$card,'label'=>trans('platform_owner.'.$card['key']),'value'=>$card['value'] ?? $unknown],$cards);
    $attention = array_map(fn($row)=>['id'=>$row->id,'name'=>$row->name,'total'=>$row->total,'href'=>route('clubunio.platform.show',$row->id)],$snapshot['attention']);
@endphp
<div data-owner-dashboard data-props="{{ json_encode(['cards'=>$cards,'attention'=>$attention,'labels'=>['search'=>trans('platform_owner.search'),'attention'=>trans('platform_owner.attention'),'empty'=>trans('platform_owner.no_attention'),'events'=>trans('platform_owner.event_count')]], JSON_THROW_ON_ERROR) }}"></div>
<div data-owner-fallback>
<div class="owner-kpis">@foreach($cards as $card)<article class="owner-card"><span>{{ $card['label'] }}</span><strong>@if($card['href'])<a href="{{ $card['href'] }}">{{ $card['value'] }}</a>@else{{ $card['value'] }}@endif</strong></article>@endforeach</div>
<section id="owner-attention" class="platform-section"><h2>{{ trans('platform_owner.attention') }}</h2>@forelse($attention as $row)<p><a href="{{ $row['href'] }}">{{ $row['name'] }}</a> · {{ $row['total'] }} {{ trans('platform_owner.event_count') }}</p>@empty<p>{{ trans('platform_owner.no_attention') }}</p>@endforelse</section>
</div>
<section class="platform-section"><h2>{{ trans('platform_owner.ai') }}</h2><p>{{ trans('platform_owner.ai_hint') }}</p><div class="table-scroll"><table><thead><tr><th>{{ trans('platform_owner.club') }}</th><th>{{ trans('platform_owner.ai_estimated') }}</th><th>{{ trans('platform_owner.ai_reserved') }}</th></tr></thead><tbody>@forelse($snapshot['ai'] as $row)<tr><td><a href="{{ route('clubunio.platform.show',$row->id) }}">{{ $row->name }}</a></td><td>{{ number_format($row->estimated_microusd / 1000000, 4) }}</td><td>{{ number_format($row->reserved_microusd / 1000000,4) }}</td></tr>@empty<tr><td colspan="3">{{ trans('platform_owner.no_ai') }}</td></tr>@endforelse</tbody></table></div></section>
<section class="platform-section"><h2><a href="{{ route('clubunio.platform.subscriptions') }}">{{ trans('platform_owner.billing') }}</a></h2><p>{{ trans('platform_owner.billing_hint') }}</p><div class="owner-evidence">@foreach($snapshot['billing'] as $currency=>$summary)<article class="owner-card"><h3>{{ $currency }}</h3><p>{{ trans('platform_owner.active_contracts') }}: {{ $summary['active'] }}</p><p>{{ trans('platform_owner.mrr') }}: {{ number_format($summary['mrr_minor']/100,2) }}</p><p>{{ trans('platform_owner.unpaid') }}: {{ number_format($summary['unpaid_minor']/100,2) }}</p></article>@endforeach</div></section>
<details id="owner-data" class="platform-section cu-platform-disclosure"><summary>{{ trans('platform_redesign.data_details') }}</summary><p>{{ trans('platform_owner.sources') }}</p><p>{{ trans('platform_owner.api_scope',['count'=>$snapshot['api']['sample_count'] ?? 0]) }}</p></details>
@endsection
