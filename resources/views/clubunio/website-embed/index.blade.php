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
        ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 1rem; }
        li, p { background: #eef4f7; padding: 1rem; border-radius: 14px; overflow-wrap: anywhere; }
        li { display: grid; gap: .4rem; }
        p { margin: 0; }
        time, .schedule { color: #3d5668; font-size: .875rem; font-weight: 700; }
        .detail { color: #3d5668; }
        .action { display: inline-block; padding: .8rem 1rem; color: white; background: #164b8a; border-radius: 14px; }
        li.sponsor { display: flex; align-items: center; gap: .8rem; }
        .sponsor img { background: #fff; width: 3.25rem; height: 3.25rem; object-fit: contain; border-radius: .5rem; flex: none; }
    </style>
</head>
<body>
    <main>
        <h1>{{ trans('website_embed.'.$feed, [], $locale) }}</h1>
        @if ($registration)
            <a class="action" href="{{ $registration }}" target="_blank" rel="noopener noreferrer">{{ trans('website_embed.join', [], $locale) }}</a>
        @elseif ($rows->isEmpty())
            <p>{{ trans('website_embed.empty', [], $locale) }}</p>
        @else
            <ul>
                @foreach ($rows as $row)
                    <li @class(['sponsor' => $feed === 'sponsors'])>
                        @if (!empty($row['logo']))
                            <img src="{{ $row['logo'] }}" alt="" width="52" height="52" loading="lazy" decoding="async">
                        @endif
                        @if (!empty($row['date']))
                            <time datetime="{{ $row['date'].(!empty($row['time']) ? 'T'.$row['time'] : '') }}">{{ \Carbon\CarbonImmutable::parse($row['date'], 'Europe/Zurich')->locale($locale)->isoFormat('dd, D. MMM') }}@if(!empty($row['time'])) · {{ $row['time'] }}@endif</time>
                        @elseif (!empty($row['weekday']) || !empty($row['time']))
                            <span class="schedule">{{ $row['weekday'] ?? '' }} {{ $row['time'] ?? '' }}@if(!empty($row['end_time'])) – {{ $row['end_time'] }}@endif</span>
                        @endif
                        <strong>{{ $row['title'] }}</strong>
                        @if (!empty($row['detail']))
                            <span class="detail">{{ $row['detail'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </main>
</body>
</html>
