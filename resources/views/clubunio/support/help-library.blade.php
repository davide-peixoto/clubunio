<section class="sp-reading" id="library">
    <h2>{{ trans('help_library.heading') }}</h2>
    <p>{{ trans('help_library.hint') }}</p>
    @if(session('library_updated'))<p role="status">{{ trans('help_library.updated') }}</p>@endif
    <nav class="sp-inline" aria-label="{{ trans('help_library.heading') }}">
        @foreach(['web','app'] as $channel)
            @foreach(['de','en'] as $language)
                <a class="sp-button" href="{{ route('clubunio.platform.support',['tab'=>'knowledge','library_lang'=>$language,'library_surface'=>$channel]+($surface===$channel?['guide_key'=>$key]:[])) }}#library"
                    @if($locale===$language && $surface===$channel) aria-current="page" @endif>
                    @if($locale===$language && $surface===$channel) @svg('heroicon-o-check') @endif
                    {{ trans('help_library.'.$channel) }} · {{ trans('help_library.'.$language) }}
                </a>
            @endforeach
        @endforeach
    </nav>
    <form method="get" class="sp-composer" action="{{ route('clubunio.platform.support') }}#library">
        <input type="hidden" name="tab" value="knowledge">
        <input type="hidden" name="library_lang" value="{{ $locale }}">
        <input type="hidden" name="library_surface" value="{{ $surface }}">
        <label>{{ trans('help_library.guide') }} ({{ count($choices) }})
            <select name="guide_key">
                @foreach($choices as $slug=>[$name,$state])
                    <option value="{{ $slug }}" @selected($slug===$key)>{{ $name }} · {{ trans('help_library.'.$state) }}</option>
                @endforeach
            </select>
        </label>
        <button class="sp-button">{{ trans('help_library.open') }}</button>
    </form>
    @php
        $own = (int)$entry->author_id === (int)$actor->id;
        $edit = in_array($entry->state,['published','withdrawn'],true) || ($entry->state==='draft' && $own);
    @endphp
    @if($online && $live->revision !== $entry->revision)
        <details class="sp-disclosure">
            <summary>{{ trans('help_library.online') }} · #{{ $live->revision }} · {{ $online['title'] }}</summary>
            <p>{{ $online['intro'] }}</p>
            <ol>@foreach($online['steps'] as $item)<li><strong>{{ $item['title'] }}</strong> {{ $item['body'] }}</li>@endforeach</ol>
            @foreach($online['notes'] as $note)<p>{{ $note }}</p>@endforeach
        </details>
    @endif
    <details class="sp-disclosure" @if(request()->has('guide_key') || session('library_updated')) open @endif>
        <summary>{{ $version['title'] }} · #{{ $entry->revision }} · {{ trans('help_library.'.$entry->state) }}</summary>
        <form class="sp-composer" method="post" action="{{ route('clubunio.platform.support',['tab'=>'knowledge']) }}#library">
            @csrf
            <input type="hidden" name="operation" value="help_library">
            <input type="hidden" name="library_lang" value="{{ $locale }}">
            <input type="hidden" name="library_surface" value="{{ $surface }}">
            <input type="hidden" name="guide_key" value="{{ $key }}">
            <input type="hidden" name="revision" value="{{ $entry->revision }}">
            <fieldset @disabled(!$edit)>
                <label>{{ trans('help_library.title') }}
                    <input required maxlength="240" name="title" value="{{ $version['title'] }}">
                </label>
                <label>{{ trans('help_library.intro') }}
                    <textarea required maxlength="4000" name="intro">{{ $version['intro'] }}</textarea>
                </label>
                @foreach($version['steps'] as $index=>$item)
                    <label>{{ trans('help_library.step') }} {{ $index+1 }} · {{ trans('help_library.title') }}
                        <input required maxlength="240" name="steps[{{ $index }}][title]" value="{{ $item['title'] }}">
                    </label>
                    <label>{{ trans('help_library.step') }} {{ $index+1 }}
                        <textarea required maxlength="4000" name="steps[{{ $index }}][body]">{{ $item['body'] }}</textarea>
                    </label>
                @endforeach
                <label>{{ trans('help_library.notes') }}
                    <textarea maxlength="6000" name="notes">{{ implode("\n",$version['notes']) }}</textarea>
                </label>
            </fieldset>
            <div class="sp-inline">
                @if($edit)<button class="sp-button" name="step" value="save">{{ trans('help_library.save') }}</button>@endif
                @if($entry->state==='draft' && $own)
                    <button class="sp-button" name="step" value="submit">{{ trans('help_library.submit') }}</button>
                @elseif($entry->state==='pending' && !$own)
                    <button class="sp-button" name="step" value="approve">{{ trans('help_library.approve') }}</button>
                @elseif($entry->state==='approved' && (int)$entry->reviewer_id===(int)$actor->id)
                    <button class="sp-button" name="step" value="publish">{{ trans('help_library.publish') }}</button>
                @endif
            </div>
            @if($entry->state!=='withdrawn')
                <details><summary>{{ trans('help_library.confirm') }}</summary>
                    <button formnovalidate class="sp-button" name="step" value="withdraw">{{ trans('help_library.withdraw') }} #{{ $entry->revision }}</button>
                </details>
            @endif
        </form>
    </details>
    <details class="sp-disclosure">
        <summary>{{ trans('help_library.history') }}</summary>
        @foreach($history as $row)<p>#{{ $row->revision }} · {{ trans('help_library.'.$row->state) }} · {{ $row->updated_at }}</p>@endforeach
    </details>
</section>
