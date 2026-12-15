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
        @if ($summary['ledger_enabled'])
            @foreach (['cash_cents' => 'liquidity', 'result_cents' => 'booked_result'] as $key => $label)
                <x-filament::section>
                    <p class="text-sm text-gray-600 dark:text-gray-300">{{ trans('club_finance.'.$label) }}</p>
                    <p class="mt-2 text-2xl font-semibold">
                        @if (isset($summary['ledger'][$key]))
                            CHF {{ number_format($summary['ledger'][$key] / 100, 2, '.', '’') }}
                        @else
                            {{ trans('club_finance.unavailable') }}
                        @endif
                    </p>
                </x-filament::section>
            @endforeach
            <x-filament::section>
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ trans('club_finance.budget_comparison') }}</p>
                @if ($budget = $summary['ledger']['budget'] ?? null)
                    <p class="mt-2 text-2xl font-semibold">CHF {{ number_format($budget['booked_cents'] / 100, 2, '.', '’') }}</p>
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        {{ trans('club_finance.annual_budget', ['amount' => 'CHF '.number_format($budget['amount_cents'] / 100, 2, '.', '’')]) }}
                    </p>
                @else
                    <p class="mt-2 text-2xl font-semibold">{{ trans('club_finance.unavailable') }}</p>
                @endif
            </x-filament::section>
        @endif
    </div>
    @if ($summary['unknown'] > 0 || $summary['undated'] > 0)
        <p>{{ trans('club_finance.incomplete', ['unknown' => $summary['unknown'], 'undated' => $summary['undated']]) }}</p>
    @endif
    @if ($summary['last_known'])
        @php($asOf = \Illuminate\Support\Carbon::parse($summary['last_known'])->timezone('Europe/Zurich'))
        <p>{{ trans('club_finance.data_as_of', ['asOf' => $asOf->format('d.m.Y H:i')]) }}</p>
    @endif
    @if ($summary['ledger'])
        <p>{{ trans('club_finance.ledger_as_of', ['date' => \Illuminate\Support\Carbon::parse($summary['ledger']['as_of'])->format('d.m.Y')]) }}</p>
    @endif
</x-filament-panels::page>
