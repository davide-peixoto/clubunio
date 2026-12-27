<ul @class(['directory' => in_array($kind, ['team-detail', 'trainers', 'squad', 'board', 'officials'], true)])>
    @foreach ($rows as $row)
        <li @class(['sponsor' => $kind === 'sponsors'])>
            @if (!empty($row['logo']))
                <img src="{{ $row['logo'] }}" alt="" width="52" height="52" loading="lazy" decoding="async">
            @endif
            @if (!empty($row['date']))
                <time datetime="{{ $row['date'].(!empty($row['time']) ? 'T'.$row['time'] : '') }}">{{ \Carbon\CarbonImmutable::parse($row['date'], 'Europe/Zurich')->locale($locale)->isoFormat('dd, D. MMM') }}@if(!empty($row['time'])) · {{ $row['time'] }}@endif</time>
            @elseif (!empty($row['weekday']) || !empty($row['time']))
                <span class="schedule">{{ $row['weekday'] ?? '' }} {{ $row['time'] ?? '' }}@if(!empty($row['end_time'])) – {{ $row['end_time'] }}@endif</span>
            @endif
            @if (!empty($row['group']))
                <span class="schedule">{{ $row['group'] }}</span>
            @endif
            <strong>
                @if (!empty($row['link']))
                    <a class="team-link" href="{{ $row['link'] }}" target="_blank" rel="noopener noreferrer">{{ $row['title'] }}</a>
                @else
                    {{ $row['title'] }}
                @endif
            </strong>
            @if (!empty($row['detail']))
                <span class="detail">{{ $row['detail'] }}</span>
            @endif
        </li>
    @endforeach
</ul>
