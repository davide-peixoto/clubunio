<section class="sp-reading" aria-labelledby="kb-title">
    <h2 id="kb-title">{{ trans('club_knowledge.heading') }} · {{ $clubName }}</h2>
    <p>{{ trans('club_knowledge.hint') }}</p>
    @if(session('kb_updated'))<p role="status">{{ trans('club_knowledge.updated') }}</p>@endif
    <nav class="sp-inline" aria-label="{{ trans('support.language') }}">
        @foreach(['de','en'] as $code)
            <a class="sp-button" href="{{ route('clubunio.platform.support',['tab'=>'knowledge','kb_lang'=>$code]) }}"
                @if($language === $code) aria-current="page" @endif>
                @if($language === $code) @svg('heroicon-o-check') @endif {{ trans('club_knowledge.'.$code) }}
            </a>
        @endforeach
    </nav>
    <details class="sp-disclosure" @if($categories->isEmpty()) open @endif>
        <summary>@svg('heroicon-o-folder-plus') {{ trans('club_knowledge.new_category') }}</summary>
        <form class="sp-composer" method="post">
            @csrf
            <input type="hidden" name="operation" value="club_knowledge">
            <input type="hidden" name="kb_lang" value="{{ $language }}">
            <label>{{ trans('club_knowledge.category') }}<input required maxlength="80" name="category" lang="{{ $language }}"></label>
            <button class="sp-button" name="step" value="category">{{ trans('club_knowledge.new_category') }}</button>
        </form>
    </details>
    @if($categories->isNotEmpty())
        @foreach(collect([null])->concat($entries) as $entry)
            <details class="sp-disclosure">
                <summary>
                    @if($entry)
                        {{ $entry->category }} · {{ $entry->title }} · v{{ $entry->revision }} · {{ trans('club_knowledge.'.$entry->state) }}
                    @else
                        @svg('heroicon-o-document-plus') {{ trans('club_knowledge.new_article') }}
                    @endif
                </summary>
                @if($entry)
                    <p lang="{{ $language }}">{{ $entry->body }}</p>
                    <form class="sp-inline" method="post">
                        @csrf
                        <input type="hidden" name="operation" value="club_knowledge">
                        <input type="hidden" name="kb_lang" value="{{ $language }}">
                        <input type="hidden" name="entry" value="{{ $entry->id }}">
                        <input type="hidden" name="revision" value="{{ $entry->revision }}">
                        @if($entry->state === 'draft' && (int)$entry->author_id === (int)$actor->id)
                            <button class="sp-button" name="step" value="submit">{{ trans('club_knowledge.submit') }}</button>
                        @elseif($entry->state === 'pending' && (int)$entry->author_id !== (int)$actor->id)
                            <button class="sp-button" name="step" value="approve">{{ trans('club_knowledge.approve') }}</button>
                        @elseif($entry->state === 'approved' && (int)$entry->reviewer_id === (int)$actor->id)
                            <button class="sp-button" name="step" value="publish">{{ trans('club_knowledge.publish') }}</button>
                        @endif
                        <button class="sp-button" name="step" value="withdraw">{{ trans('club_knowledge.withdraw') }}</button>
                    </form>
                @endif
                @if(!$entry || ($entry->state === 'draft' && (int)$entry->author_id === (int)$actor->id)
                    || ($entry->state === 'published' && $entries->where('id',$entry->id)->count() === 1))
                    <form class="sp-composer" method="post">
                        @csrf
                        <input type="hidden" name="operation" value="club_knowledge">
                        <input type="hidden" name="kb_lang" value="{{ $language }}">
                        @if($entry)
                            <input type="hidden" name="entry" value="{{ $entry->id }}">
                            <input type="hidden" name="revision" value="{{ $entry->revision }}">
                        @endif
                        <label>{{ trans('club_knowledge.category') }}
                            <select name="category_id" required>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}" @selected($entry?->category_id === $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>{{ trans('club_knowledge.title') }}<input name="title" lang="{{ $language }}" required maxlength="160" value="{{ $entry?->title }}"></label>
                        <label>{{ trans('support.body') }}<textarea name="body" lang="{{ $language }}" required maxlength="10000" rows="10">{{ $entry?->body }}</textarea></label>
                        <button class="sp-button" name="step" value="write">{{ trans('club_knowledge.write') }}</button>
                    </form>
                @endif
            </details>
        @endforeach
    @endif
</section>
