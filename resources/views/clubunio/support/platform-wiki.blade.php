<section class="sp-reading" aria-labelledby="sp-wiki-title">
    <h2 id="sp-wiki-title">{{ trans('platform_wiki.title') }}</h2>
    @if($wikiDrafts)
        <p>{{ trans('platform_wiki.scope') }}</p>
        <div class="sp-articles">
            @foreach($wikiDrafts as $audience => $page)
                <details class="sp-disclosure">
                    <summary>@svg('heroicon-o-book-open') {{ trans('platform_wiki.'.$audience) }} · {{ $page['title'] }}</summary>
                    @foreach(preg_split('/\R{2,}/u', $page['body']) as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                </details>
            @endforeach
        </div>
    @else
        <p class="sp-empty" role="status">{{ trans('platform_wiki.unavailable') }}</p>
    @endif
</section>
