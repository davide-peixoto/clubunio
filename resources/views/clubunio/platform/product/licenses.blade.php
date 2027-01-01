@if(!$contracts)<p class="pt-warning">{{ $copy['no_contracts'] }}</p>@endif
<div class="pt-grid">
@foreach($rows as $club)
    <article class="pt-box">
        <div class="pt-line">
            <h3>{{ $club['name'] }}</h3>
            <span class="pt-state {{ $club['current'] ? 'pt-good':'' }}">{{ $contracts ? trans('platform_billing.status_'.$club['state']) : $copy['unknown'] }}</span>
        </div>
        <dl>
            <dt>{{ trans('platform_metrics.license') }}</dt>
            <dd>{{ array_key_exists($club['plan'],$plans) || $club['plan']==='unassigned' ? trans('platform_metrics.plans.'.$club['plan']) : $club['plan'] }}</dd>
            <dt>{{ trans('platform_metrics.members') }}</dt>
            <dd>{{ $club['members'] ?? '—' }} @if($club['limit']!==null) / {{ $club['limit'] }} @endif</dd>
            @if($club['erp']!==null)
                <dt>{{ $copy['erp'] }}</dt><dd>{{ $club['erp'] ? $copy['on'] : $copy['off'] }}</dd>
            @endif
            @if($club['package'] && ! $club['invalid'])
                <dt>{{ $copy['contract_plan'] }}</dt>
                <dd>{{ array_key_exists($club['package'],$plans) ? trans('platform_metrics.plans.'.$club['package']) : $copy['unknown'] }}</dd>
                <dt>{{ trans('platform_billing.member_limit') }}</dt><dd>{{ $club['agreement'] ?? '—' }}</dd>
                <dt>{{ trans('platform_billing.starts_on') }}</dt><dd>{{ $club['start'] }}</dd>
                <dt>{{ trans('platform_billing.renews_on') }}</dt><dd>{{ $club['renewal'] ?? '—' }}</dd>
                @if($club['end'])<dt>{{ trans('platform_billing.cancellation_on') }}</dt><dd>{{ $club['end'] }}</dd>@endif
            @endif
        </dl>
        @if($club['over'])<p class="pt-warning">{{ trans('platform_metrics.over_limit') }}</p>@endif
        @if($club['invalid'])<p class="pt-warning">{{ $copy['invalid'] }}</p>@endif
        @if($club['ids'] || $club['other'])
            <strong>{{ $copy['contract_modules'] }}</strong>
            <div class="pt-links">
            @foreach($club['ids'] as $number=>$name)
                <a href="{{ $link(['tab'=>'modules','module'=>$number]) }}">{{ $name }}</a>
            @endforeach
            </div>
            @if($club['other'])<p>{{ $copy['other'] }} · {{ implode(', ', $club['other']) }}</p>@endif
        @endif
        <div class="pt-links">
            <a href="{{ route('clubunio.platform.show',$club['id']) }}">{{ $copy['club'] }} @svg('heroicon-o-arrow-right')</a>
            @if($contracts)<a href="{{ route('clubunio.platform.subscription',$club['id']) }}">{{ $copy['contract'] }} @svg('heroicon-o-arrow-right')</a>@endif
        </div>
    </article>
@endforeach
</div>
