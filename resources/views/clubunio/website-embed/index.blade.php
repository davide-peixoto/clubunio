<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ trans('website_embed.'.$feed, [], $locale) }}</title>
    <style nonce="{{ $nonce }}">
        :root { color-scheme: light; font-family: Inter, system-ui, sans-serif; color: #102b41; background: #fff; }
        * { box-sizing: border-box; }
        body { margin: 0; }
        main { border: 1px solid #d5e2ea; border-radius: 14px; padding: clamp(16px, 5%, 24px); }
        h1 { font-size: clamp(1.4rem, 4vw, 1.65rem); margin: 0 0 1rem; padding-inline-start: .5em; border-inline-start: .25em solid {{ $accent }}; }
        h2 { margin: 0 0 .75rem; font-size: 1.1rem; }
        section { margin-block-start: 1.4rem; }
        ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 1rem; }
        li, p { background: #eef4f7; padding: 1rem; border-radius: 14px; overflow-wrap: anywhere; }
        li { display: grid; gap: .4rem; }
        p { margin: 0; }
        time, .schedule { color: #3d5668; font-size: .875rem; font-weight: 700; }
        .detail { color: #3d5668; }
        .team-link { color: #164b8a; text-underline-offset: .2em; }
        .action { display: inline-block; padding: .8rem 1rem; color: white; background: #164b8a; border-radius: 14px; }
        li.sponsor { display: flex; align-items: center; gap: .8rem; }
        .sponsor img { background: #fff; width: 3.25rem; height: 3.25rem; object-fit: contain; border-radius: .5rem; flex: none; }
        .team-photo { width: 100%; max-height: 24rem; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 14px; }
        .team-season { padding: 0; margin: 0 0 1rem; background: transparent; }
        @media (min-width: 32rem) { ul.directory { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>
</head>
<body>
    <main>
        @if ($feed === 'team-detail')
            @php($team = $sections['summary']->first())
            <h1>{{ $team['title'] }}</h1>
            <p class="team-season detail">{{ $team['detail'] }}</p>
            @if ($team['photo'])
                <img class="team-photo" src="{{ $team['photo'] }}" alt="{{ trans('website_embed.team_photo_alt', ['team' => $team['title']], $locale) }}" decoding="async">
            @endif
        @else
            <h1>{{ trans('website_embed.'.$feed, [], $locale) }}</h1>
        @endif
        @if ($registration)
            <a class="action" href="{{ $registration }}" target="_blank" rel="noopener noreferrer">{{ trans('website_embed.join', [], $locale) }}</a>
        @elseif ($feed !== 'team-detail' && collect($sections)->every(fn ($rows) => $rows->isEmpty()))
            <p>{{ trans('website_embed.empty', [], $locale) }}</p>
        @else
            @foreach ($sections as $section => $rows)
                @if ($section === 'summary' && $feed === 'team-detail')
                    @continue
                @endif
                @if ($rows->isEmpty())
                    @continue
                @endif

                @if ($section !== 'summary')
                    <section aria-labelledby="heading-{{ $section }}">
                        <h2 id="heading-{{ $section }}">{{ trans('website_embed.'.$section, [], $locale) }}</h2>
                @endif
                @include('clubunio.website-embed.rows', ['kind' => $section === 'summary' ? $feed : $section])
                @if ($section !== 'summary')
                    </section>
                @endif
            @endforeach
        @endif
    </main>
</body>
</html>
