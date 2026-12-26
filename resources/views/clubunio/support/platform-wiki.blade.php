<section class="sp-reading" aria-labelledby="sp-wiki-title">
    <h2 id="sp-wiki-title">{{ trans('platform_wiki.title') }}</h2>
    @if($wikiDrafts)
        <p>{{ trans('platform_wiki.scope') }}</p>
        @if($wikiEditor ?? false)
            <nav class="sp-inline" aria-label="{{ trans('support.language') }}">
                @foreach(['de','en'] as $language)
                    <a class="sp-button" href="{{ route('clubunio.platform.support', ['tab'=>'knowledge','wiki_locale'=>$language]) }}"
                        @if($wikiLocale === $language) aria-current="page" @endif>
                        @if($wikiLocale === $language) @svg('heroicon-o-check') @endif
                        {{ trans('platform_wiki.'.$language) }}
                    </a>
                @endforeach
            </nav>
            @if(session('wiki_saved'))<p role="status">{{ trans('platform_wiki.saved') }}</p>@endif
        @endif
        <div class="sp-articles">
            @foreach($wikiDrafts as $audience => $page)
                <details class="sp-disclosure">
                    <summary>@svg('heroicon-o-book-open') {{ trans('platform_wiki.'.$audience) }} · {{ $page['title'] }}</summary>
                    @foreach(preg_split('/\R{2,}/u', $page['body']) as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                    @if($wikiEditor ?? false)
                        <details class="sp-disclosure">
                            <summary>@svg('heroicon-o-pencil-square') {{ trans('platform_wiki.edit') }} · {{ trans('platform_wiki.'.$wikiLocale) }}</summary>
                            <form method="post" class="sp-composer" action="{{ route('clubunio.platform.support') }}" autocomplete="off">
                                @csrf
                                <input type="hidden" name="operation" value="wiki_draft">
                                <input type="hidden" name="locale" value="{{ $wikiLocale }}">
                                <input type="hidden" name="scope" value="{{ $audience }}">
                                <input type="hidden" name="version" value="{{ \App\ClubUnio\Services\PlatformWikiEditor::version($page['title'], $page['body']) }}">
                                <label>{{ trans('platform_wiki.headline') }}<input name="title" lang="{{ $wikiLocale }}" required maxlength="160" value="{{ $page['title'] }}"></label>
                                <label>{{ trans('support.body') }}<textarea name="body" lang="{{ $wikiLocale }}" rows="14" maxlength="10000" required>{{ $page['body'] }}</textarea></label>
                                <button class="sp-button" type="submit">{{ trans('platform_wiki.save') }}</button>
                            </form>
                        </details>
                    @endif
                </details>
            @endforeach
        </div>
    @else
        <p class="sp-empty" role="status">{{ trans('platform_wiki.unavailable') }}</p>
    @endif
</section>
@if(!empty($wikiReleases))
    @include('clubunio.support.wiki-release')
@endif
