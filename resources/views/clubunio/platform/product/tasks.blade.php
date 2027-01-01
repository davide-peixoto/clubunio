<div class="pt-stack">
@foreach($rows as $task)
    <details class="pt-box pt-{{ $task['priority'] }}" id="{{ $task['id'] }}">
        <summary class="pt-line">
            <span class="pt-tag">{{ $task['priority'] }}</span>
            <span class="pt-name"><strong>{{ $task['title'] }}</strong><small>{{ $task['id'] }} · {{ $task['group'] }} · {{ $task['owner'] }}</small></span>
            <span class="pt-state {{ $task['status']==='done' ? 'pt-good':'' }}">{{ $copy['states'][$task['status']] }}</span>
            @svg('heroicon-o-chevron-down','pt-toggle')
        </summary>
        <div class="pt-detail">
            <p>{{ $task['fact'] }}</p>
            <h3>{{ $task['status']==='done' ? $copy['proof'] : $copy['next'] }}</h3><p>{{ $task['action'] }}</p>
            <div class="pt-links">
                @if(isset($project))
                    <a target="_self" href="{{ route('clubunio.platform.product.board',['ticket'=>$task['id']]) }}">{{ trans('platform_board.edit') }} @svg('heroicon-o-arrow-right')</a>
                @endif
                @foreach($task['refs'] as $ref)
                    <a class="pt-chat" href="{{ $chats[$ref]['url'] }}" rel="noreferrer">@svg('heroicon-o-chat-bubble-left-right') {{ $copy['chat'] }} · {{ $chats[$ref]['label'] }}</a>
                @endforeach
            </div>
            @if($task['refs'])<small>{{ $copy['chat_hint'] }}</small>@endif
            <div class="pt-links">
                @foreach($task['ids'] as $id)
                    <a href="{{ $link(['tab'=>'modules','module'=>$id]) }}">{{ $id }} · {{ $modules[$id]['title'] }}</a>
                @endforeach
            </div>
        </div>
    </details>
@endforeach
</div>
