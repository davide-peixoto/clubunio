@php
    $serviceCalendar = config('clubunio-support-metrics') ?? require config_path('clubunio-support-metrics.php');
    $counts = $metrics['counts'];
    $measured = $counts['met'] + $counts['missed'];
    $duration = static function (?int $minutes): string {
        if ($minutes === null) return trans('support_metrics.unknown');
        $parts = [];
        if ($minutes >= 60) $parts[] = trans('support_metrics.hours', ['n' => intdiv($minutes, 60)]);
        if ($minutes % 60 || !$minutes) $parts[] = trans('support_metrics.minutes', ['n' => $minutes % 60]);
        return implode(' ', $parts);
    };
    $dateTime = static fn ($date) => $date->locale(app()->getLocale())->isoFormat('L LT');
    $focusOptions = ['total', 'active', 'critical', 'overdue', 'unassigned', 'awaiting_club', 'on_hold', 'feature_requests'];
@endphp
<section class="sp-metrics" aria-labelledby="sp-metrics-heading">
    <header class="sp-panel-head">
        <div>
            <h2 id="sp-metrics-heading">{{ trans('support_metrics.title') }}</h2>
            <p class="sp-meta">{{ trans('support_metrics.scope', ['open' => $counts['open'], 'closed' => $counts['closed']]) }}</p>
        </div>
        <a class="sp-button" href="{{ route('clubunio.platform.support', ['tab' => 'dashboard']) }}">
            @svg('heroicon-o-arrow-path') {{ trans('support_metrics.refresh') }}
        </a>
    </header>
    @if($metrics['truncated'])
        <p class="sm-notice">{{ trans('support_metrics.truncated') }}</p>
    @endif
    @if($metrics['partial'] && $counts['total'])
        <p class="sm-notice">{{ trans('support_metrics.partial', [
            'priority' => $counts['unknown_priority'], 'assignment' => $counts['unknown_assignment'], 'status' => $counts['unknown_status'],
        ]) }}</p>
    @endif
    <section class="sm-service" aria-labelledby="sm-sla-title">
        <h3 id="sm-sla-title">{{ trans('support_metrics.performance') }}</h3>
        <dl class="sm-times">
            <div>
                <dt>{{ trans('support_metrics.punctual') }}</dt>
                <dd>
                    @if($measured)
                        {{ trans('support_metrics.ratio', ['met' => $counts['met'], 'measured' => $measured]) }}
                        <progress aria-hidden="true" max="{{ $measured }}" value="{{ $counts['met'] }}"></progress>
                    @else
                        {{ trans('support_metrics.no_sample') }}
                    @endif
                </dd>
            </div>
            @foreach(['response', 'resolution', 'transfer'] as $key)
                <div>
                    <dt>{{ trans('support_metrics.averages.'.$key) }}</dt>
                    <dd>{{ $duration($metrics['avg_'.$key.'_minutes']) }}</dd>
                </div>
            @endforeach
        </dl>
        <details @if(!$counts['total']) open @endif>
            <summary>{{ trans('support_metrics.rules') }}</summary>
            <ul class="sm-targets">
                @foreach($metrics['targets'] as $priority => $hours)
                    <li><strong>{{ trans('support_metrics.priority.'.$priority) }}</strong> {{ $duration($hours * 60) }}</li>
                @endforeach
            </ul>
            <p class="sp-meta">{{ trans('support_metrics.schedule', [
                'hours' => collect($serviceCalendar['windows'])->map(fn ($window) => implode('–', $window))->implode(', '),
                'zone' => $serviceCalendar['timezone'],
            ]) }}</p>
            <p class="sp-meta">{{ trans('support_metrics.method') }}</p>
        </details>
    </section>
    @if(!$counts['total'])
        <div class="sp-empty">
            @svg('heroicon-o-inbox-stack')
            <h3>{{ trans('support_metrics.empty') }}</h3>
            <p>{{ trans('support_metrics.empty_hint') }}</p>
        </div>
    @else
        <section class="sm-cases" aria-labelledby="sm-cases-title">
            <h3 id="sm-cases-title">{{ trans('support_metrics.cases') }}</h3>
            <fieldset class="sm-filters">
                <legend class="sp-visually-hidden">{{ trans('support_metrics.filter') }}</legend>
                @foreach($focusOptions as $key)
                    <label>
                        <input type="radio" name="support-focus" value="{{ $key }}" aria-controls="sm-results"
                            @checked($key === 'total') @disabled(!$counts[$key])>
                        <span>{{ trans('support_metrics.counts.'.$key) }}</span>
                        <strong>{{ $counts[$key] }}</strong>
                    </label>
                @endforeach
            </fieldset>
            <ul id="sm-results">
                @foreach($metrics['rows'] as $case)
                    @php
                        $active = $case['status'] !== 'closed';
                        $erp = $case['erp_status'];
                    @endphp
                    <li @class([
                        'sm-active' => $active,
                        'sm-critical' => $active && $case['priority'] === 'CU-P1',
                        'sm-overdue' => $case['sla'] === 'overdue',
                        'sm-unassigned' => $active && $case['assigned'] === false,
                        'sm-awaiting' => $erp === 'Replied',
                        'sm-hold' => $erp === 'Hold',
                        'sm-feature' => $active && $case['issue_type'] === 'CU-S11-FEATURE',
                    ])>
                        <a href="{{ route('clubunio.platform.support', ['ticket' => $case['id']]) }}#ticket-detail">
                            <span>
                                <strong>{{ $case['subject'] }}</strong>
                                <span class="sp-meta">{{ $case['club'] }}</span>
                            </span>
                            <span>
                                {{ $case['priority'] ? trans('support_metrics.priority.'.$case['priority']) : trans('support_metrics.no_priority') }}
                                <span class="sp-meta">{{ $case['issue_type'] ? trans('support_metrics.types.'.$case['issue_type']) : trans('support_metrics.no_type') }}</span>
                            </span>
                            <span>
                                {{ $erp ? trans('support_metrics.status.'.$erp) : trans('support.'.$case['status']) }}
                                <span class="sp-meta">{{ $case['assigned'] === null ? trans('support_metrics.assignment_unknown') : trans($case['assigned'] ? 'support_metrics.assigned' : 'support.unassigned') }}</span>
                            </span>
                            <span>
                                <span class="sp-status sm-{{ $case['sla'] }}">{{ trans('support_metrics.sla.'.$case['sla']) }}</span>
                                @if($case['due_at'])
                                    <span class="sp-meta">{{ trans('support_metrics.due', ['date' => $dateTime($case['due_at'])]) }}</span>
                                @endif
                                @if($case['responded_at'])
                                    <span class="sp-meta">{{ trans('support_metrics.reply', ['date' => $dateTime($case['responded_at'])]) }}</span>
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
        <div class="sm-reports">
            <section aria-labelledby="sm-types">
                <h3 id="sm-types">{{ trans('support_metrics.by_type') }}</h3>
                <ul class="sm-types">
                    @forelse($metrics['types'] as $key => $amount)
                        <li>
                            <span>{{ trans('support_metrics.types.'.$key) }}</span>
                            <strong>{{ $amount }}</strong>
                            <progress aria-hidden="true" value="{{ $amount }}" max="{{ $counts['total'] }}"></progress>
                        </li>
                    @empty
                        <li>{{ trans('support_metrics.no_types') }}</li>
                    @endforelse
                </ul>
            </section>
            <section aria-labelledby="sm-clubs">
                <h3 id="sm-clubs">{{ trans('support_metrics.by_club') }}</h3>
                <div class="table-scroll" role="region" aria-labelledby="sm-clubs" tabindex="0">
                    <table aria-labelledby="sm-clubs">
                        <thead><tr>
                            @foreach(['club', 'total', 'active', 'effort'] as $key)
                                <th scope="col">{{ trans('support_metrics.counts.'.$key) }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach($metrics['clubs'] as $clubRow)
                                <tr>
                                    <th scope="row">{{ $clubRow['club'] }}</th>
                                    <td>{{ $clubRow['total'] }}</td>
                                    <td>{{ $clubRow['active'] }}</td>
                                    <td>{{ $duration($clubRow['effort_minutes']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="sp-meta">{{ trans('support_metrics.effort_hint') }}</p>
            </section>
        </div>
    @endif
</section>
