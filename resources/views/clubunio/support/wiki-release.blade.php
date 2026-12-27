<section class="sp-reading" aria-labelledby="wiki-release-title">
    <h2 id="wiki-release-title">{{ trans('platform_wiki.release') }} · {{ trans('platform_wiki.'.$wikiLocale) }}</h2>
    <p>{{ trans('platform_wiki.rules') }}</p>
    @if(session('wiki_notice'))<p role="status">{{ trans('platform_wiki.'.session('wiki_notice')) }}</p>@endif
    @php
        $source = $wikiDrafts['club_staff'] ?? null;
        $hash = $source ? \App\ClubUnio\Services\PlatformWikiEditor::version($source['title'],$source['body']) : null;
    @endphp
    @if($source)
        <details class="sp-disclosure">
            <summary>{{ $source['title'] }} · {{ substr($hash,0,10) }}</summary>
            <p>{{ $source['body'] }}</p>
        </details>
    @endif
    @foreach($wikiReleases as $tenantId=>$target)
        <h3>{{ $target['name'] }}</h3>
        @php
            $items = $target['rows']->values();
            if ($hash && !$items->contains('version',$hash)) {
                $items->prepend((object)['state'=>'draft','version'=>$hash,'title'=>$source['title']]);
            }
        @endphp
        @foreach($items as $item)
            <form class="sp-inline" method="post" action="{{ route('clubunio.platform.support') }}">
                @csrf
                <input type="hidden" name="operation" value="wiki_release">
                <input type="hidden" name="locale" value="{{ $wikiLocale }}">
                <input type="hidden" name="tenant" value="{{ $tenantId }}">
                <input type="hidden" name="version" value="{{ $item->version }}">
                <span>{{ $item->title }} · {{ substr($item->version,0,10) }} · {{ trans('platform_wiki.'.$item->state) }}</span>
                @if($item->state === 'draft')
                    <button class="sp-button" name="step" value="submit">{{ trans('platform_wiki.submit') }}</button>
                @elseif($hash === $item->version && $item->state === 'pending' && (int)$item->submitted_by !== (int)$actor->id)
                    <button class="sp-button" name="step" value="approve">{{ trans('platform_wiki.approve') }}</button>
                @elseif($hash === $item->version && $item->state === 'approved' && (int)$item->approved_by === (int)$actor->id)
                    <button class="sp-button" name="step" value="publish">{{ trans('platform_wiki.publish') }}</button>
                @endif
                @if($item->state !== 'draft')
                    <button class="sp-button" name="step" value="withdraw">{{ trans('platform_wiki.withdraw') }}</button>
                @endif
            </form>
        @endforeach
    @endforeach
</section>
