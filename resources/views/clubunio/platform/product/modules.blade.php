<div class="pt-grid">
@foreach($rows as $id=>$item)
    <details class="pt-box" @if($module || count($rows)===1) open @endif>
        <summary>
            <div class="pt-line">
                <span class="pt-num">{{ str_pad($id,2,'0',STR_PAD_LEFT) }}</span>
                <span class="pt-name"><small>{{ $copy['phase'] }} {{ $item['phase'] }} · {{ $item['area'] }}</small><strong>{{ $item['title'] }}</strong></span>
                @svg('heroicon-o-chevron-down','pt-toggle')
            </div>
            <p>{{ $item['summary'] }}</p>
            <div class="pt-bar" aria-hidden="true">
                @foreach($stages as $key)
                    @if(isset($item['counts'][$key]))<i class="pt-{{ $key }}" style="flex:{{ $item['counts'][$key] }}"></i>@endif
                @endforeach
            </div>
            <div class="pt-legend">
                @foreach($stages as $key)
                    @if(isset($item['counts'][$key]))<span class="pt-{{ $key }}"><i></i>{{ $item['counts'][$key] }} {{ $copy['stages'][$key] }}</span>@endif
                @endforeach
            </div>
            <div class="pt-foot">
                <b>{{ $item['open'] }} {{ $copy['open'] }}</b>
                @if($item['urgent'])<span class="pt-urgent">{{ $item['urgent'] }} P0</span>@endif
                @if($contracts && in_array($id, $mapping, true))<span>{{ $copy['contract_count'] }} {{ $licensed[$id] ?? 0 }}</span>@endif
            </div>
        </summary>
        <div class="pt-detail">
            <div class="pt-links">
                <a href="{{ $link(['module'=>$id,'state'=>'all']) }}">{{ $copy['list_tasks'] }} @svg('heroicon-o-arrow-right')</a>
                @if(in_array($id, $mapping, true))
                    <a href="{{ $link(['tab'=>'licenses','module'=>$id]) }}">{{ $copy['licenses'] }} @svg('heroicon-o-arrow-right')</a>
                @else
                    <small>{{ $copy['unmapped'] }}</small>
                @endif
            </div>
            <p>{{ $copy['packages'] }} · {{ $item['packages'] }}</p>
            <h3>{{ $item['expected'] }} {{ $copy['features'] }}</h3>
            @foreach($item['features'] as $feature)
                <div class="pt-feature pt-{{ $feature['stage'] }}">
                    <small><i></i>{{ $copy['stages'][$feature['stage']] }}</small>
                    <strong>{{ $feature['title'] }}</strong><p>{{ $feature['scope'] }}</p>
                </div>
            @endforeach
        </div>
    </details>
@endforeach
</div>
