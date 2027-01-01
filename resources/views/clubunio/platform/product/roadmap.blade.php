<h2>{{ $copy['focus'] }}</h2>
<div class="pt-stack">
    @foreach($focus as [$title,$body])
        <details class="pt-box">
            <summary class="pt-line"><strong>{{ $title }}</strong>@svg('heroicon-o-chevron-down','pt-toggle')</summary>
            <div class="pt-detail">{{ $body }}</div>
        </details>
    @endforeach
</div>
<h2>{{ $copy['phases'] }}</h2>
<div class="pt-grid">
    @foreach($phases as $number=>[$title,$ids,$goal,$acceptance])
        <article class="pt-box">
            <h3>{{ $title }}</h3><p>{{ $goal }}</p>
            <strong>{{ $copy['acceptance'] }}</strong><p>{{ $acceptance }}</p>
            <div class="pt-links"><a href="{{ $link(['tab'=>'modules','phase'=>$number]) }}">{{ $copy['modules'] }} · {{ $ids }} @svg('heroicon-o-arrow-right')</a></div>
        </article>
    @endforeach
</div>
<h2>{{ $copy['dates'] }}</h2>
<div class="pt-stack">
    @foreach($calendar as [$when,$kind,$what])
        <article class="pt-box">
            <small>{{ $kind }}</small><h3>{{ $when }}</h3><p>{{ $what }}</p>
            @php(preg_match_all('/\b[A-Z]{2}-\d+\b/', $what, $references))
            <div class="pt-links">
            @foreach(array_unique($references[0]) as $id)
                @if(isset($tasks[$id]))<a href="{{ $link(['q'=>$id,'state'=>'all']) }}">{{ $id }}</a>@endif
            @endforeach
            </div>
        </article>
    @endforeach
</div>
