@php
    $design = $clubhouse['brand'];
    $featured = $clubhouse['featured'];
    $hasGames = $competitions->isNotEmpty();
    $menuItems = [];
    $sections = $clubhouse['sections'];
    $longest = max(array_merge([0], array_map(fn ($s) => count($s['items']), $sections)));
    for ($i=0; $i<$longest; $i++) foreach ($sections as $section) {
        if (isset($section['items'][$i])) $menuItems[] = $section['items'][$i] + ['section'=>$section['title']];
    }
    $nextGame = $competitions->first(fn ($g) => $g->starts_at && substr($g->starts_at,0,5) >= now($clubhouse['timezone'])->format('H:i'));
@endphp
<div class="chs-board {{ $hasGames ? 'chs-matchday' : 'chs-menu-day' }} {{ $featured ? '' : 'chs-no-feature' }}" data-clubhouse-signage
     data-kiosk="{{ !empty($kiosk) ? '1' : '0' }}" data-timezone="{{ $clubhouse['timezone'] }}" data-locale="{{ app()->getLocale() }}"
     style="--chs-brand:{{ $design['color'] }};--chs-ink:{{ $design['ink'] }}">
    <header class="chs-header">
        <div class="chs-brand"><img src="{{ $design['logo'] }}" alt="{{ $design['title'] }}"><span>{{ $design['title'] === 'ClubUnio' ? '' : $design['title'] }}</span></div>
        <div class="chs-welcome"><h1>{{ trans('clubhouse_signage.welcome') }}</h1><p>{{ trans('clubhouse_signage.tagline') }}</p></div>
        <div class="chs-clock"><time data-chs-clock>{{ now($clubhouse['timezone'])->format('H:i') }}</time><span data-chs-date>{{ \Carbon\CarbonImmutable::parse($clubhouse['date'])->format('d.m.Y') }}</span></div>
    </header>
    @if($clubhouse['drafts'])<p class="chs-warning">{{ trans('clubhouse_signage.draft_warning') }}</p>@endif
    <p class="chs-warning chs-stale" role="status" hidden>{{ trans('clubhouse_signage.stale') }} <time>{{ \Carbon\CarbonImmutable::parse($clubhouse['as_of'])->format('d.m.Y H:i') }}</time></p>
    <div class="chs-main">
        @if($featured)
        <section class="chs-feature">
            <span class="chs-badge">{{ trans('clubhouse_signage.recommended') }}</span>
            <h2>{{ $featured['name'] }}</h2>
            @if($featured['description'])<p>{{ $featured['description'] }}</p>@endif
            @if($clubhouse['image'])<img class="chs-food" src="{{ $clubhouse['image'] }}" alt="{{ $featured['name'] }}" decoding="async">@endif
            <div class="chs-offer-price"><strong>{{ $featured['price_chf'] !== null ? 'CHF '.$featured['price_chf'] : trans('clubhouse_signage.price_on_request') }}</strong><span>{{ trans('clubhouse_signage.enjoy') }}</span></div>
            @if($featured['dietary'])<p class="chs-dietary">{{ implode(' · ', $featured['dietary']) }}</p>@endif
        </section>
        @endif
        <section class="chs-menu">
            <h2>{{ trans('clubhouse_signage.food_drinks') }} <small data-chs-counter></small></h2>
            <div class="chs-menu-pages" data-chs-pages data-chs-size="{{ $hasGames ? 7 : 12 }}">
                @forelse($menuItems as $item)
                <div class="chs-menu-row" data-chs-row>
                    <div><small>{{ $item['section'] }}</small><strong>{{ $item['name'] }}</strong>
                        @if($item['dietary'])<span class="chs-dietary">{{ implode(' · ', $item['dietary']) }}</span>@endif
                    </div>
                    <span class="chs-price">{{ $item['price_chf'] !== null ? $item['price_chf'] : trans('clubhouse_signage.price_on_request') }}</span>
                </div>
                @empty<p class="chs-empty">{{ trans('clubhouse_signage.no_menu') }}</p>@endforelse
            </div>
            <p class="chs-menu-note">{{ trans('clubhouse_signage.prices') }}</p>
        </section>
        @if($hasGames)
        <section class="chs-games">
            <h2>{{ trans('clubhouse_signage.today_games') }} <small data-chs-counter></small></h2>
            <div data-chs-pages data-chs-size="3">
                @foreach($competitions as $game)
                <article class="chs-game" data-chs-row>
                    <div><time class="chs-badge">{{ substr($game->starts_at ?? '',0,5) ?: '–' }}</time><h3>{{ $game->host_name }} {{ $game->host_category }} <span>–</span> {{ $game->guest_name }} {{ $game->guest_category }}</h3></div>
                    <p>{{ app(\App\ClubUnio\Services\LookupTranslations::class)->label('training_options', ($game->field ?? []), tenant: $tenant->id) }}@if($game->remarks) · {{ $game->remarks }}@endif</p>
                </article>
                @endforeach
            </div>
            @if($nextGame)<p class="chs-next">{{ trans('clubhouse_signage.next_game', ['time'=>substr($nextGame->starts_at,0,5)]) }}</p>@endif
        </section>
        @endif
    </div>
    <div class="chs-info">
        <span>{{ trans('clubhouse_signage.opening_today') }}
            @forelse($clubhouse['hours'] as $slot) {{ \Carbon\CarbonImmutable::parse($slot['start'])->timezone($clubhouse['timezone'])->format('H:i') }}–{{ \Carbon\CarbonImmutable::parse($slot['end'])->timezone($clubhouse['timezone'])->format('H:i') }}@if(!$loop->last) · @endif
            @empty{{ trans('clubhouse_signage.no_hours') }}@endforelse
        </span>
        <span>{{ trans('clubhouse_signage.allergen_info') }}</span>
    </div>
    @if($clubhouse['sponsors'])
    <footer class="chs-sponsors">
        <div class="chs-partner-title"><strong>{{ trans('clubhouse_signage.partners') }}</strong><span>{{ trans('clubhouse_signage.thanks') }}</span></div>
        <div class="chs-logo-pages" data-chs-pages data-chs-size="4">
            @foreach($clubhouse['sponsors'] as $sponsor)
            <div class="chs-sponsor" data-chs-row><img src="{{ $sponsor['logo'] }}" alt="{{ $sponsor['name'] }}" decoding="async"><span>{{ $sponsor['name'] }}</span></div>
            @endforeach
        </div>
    </footer>
    @endif
</div>
