<x-filament-panels::page>
    <div class="grid gap-4 sm:grid-cols-2">
        @foreach (['open' => 'open_receivables', 'overdue' => 'overdue_receivables'] as $key => $label)
            <x-filament::section>
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ trans('club_finance.'.$label) }}</p>
                <p class="mt-2 text-2xl font-semibold">
                    @if ($summary['observed'] === 0 || $summary['unknown'] > 0 || ($key === 'overdue' && $summary['undated'] > 0))
                        {{ trans('club_finance.unavailable') }}
                    @else
                        CHF {{ number_format($summary[$key] / 100, 2, '.', '’') }}
                    @endif
                </p>
            </x-filament::section>
        @endforeach
    </div>
    @if ($summary['unknown'] > 0 || $summary['undated'] > 0)
        <p>{{ trans('club_finance.incomplete', ['unknown' => $summary['unknown'], 'undated' => $summary['undated']]) }}</p>
    @endif
    @if ($summary['last_known'])
        @php($asOf = \Illuminate\Support\Carbon::parse($summary['last_known'])->timezone('Europe/Zurich'))
        <p>{{ trans('club_finance.data_as_of', ['asOf' => $asOf->format('d.m.Y H:i')]) }}</p>
    @endif
</x-filament-panels::page>
