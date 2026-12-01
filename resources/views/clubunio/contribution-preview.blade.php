<x-filament-panels::page>
    @if($errors->any())
        <div role="alert" class="space-y-1 break-words">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif
    @if($decision)
        <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
            <p class="min-w-0 break-words"><strong>{{ $decision['member'] }}</strong> / {{ $decision['season'] }}</p>
            <x-filament::button color="gray" icon="heroicon-o-calculator" wire:click="openDecision({{ $decisionContext['member_id'] }}, {{ $decisionContext['season_id'] }})" wire:loading.attr="disabled">{{ trans('contribution_decisions.open') }}</x-filament::button>
        </div>
    @endif
    @if($batch)
        <section class="min-w-0 space-y-4" aria-labelledby="contribution-batch-heading">
            <h2 id="contribution-batch-heading" class="text-lg font-semibold">{{ trans('contribution_decisions.batch_title') }}</h2>
            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach($batch['rows'] as $row)
                    <li wire:key="contribution-row-{{ $batch['season_id'] }}-{{ $row['member_id'] }}" class="flex min-w-0 flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0 space-y-1">
                            <p class="break-words font-medium">{{ $row['member'] }}</p>
                            <p class="break-words text-sm">{{ $row['error'] ?? (!empty($row['existing_invoice_id']) ? trans('contribution_decisions.status_existing') : trans('contribution_decisions.status_possible')) }}</p>
                            @if(isset($row['net_cents']))<p class="text-sm">{{ trans('contribution_decisions.net') }}: CHF {{ number_format($row['net_cents'] / 100, 2, '.', "'") }}</p>@endif
                        </div>
                        <x-filament::button color="gray" icon="heroicon-o-calculator" wire:click="openDecision({{ $row['member_id'] }}, {{ $batch['season_id'] }})" wire:loading.attr="disabled">{{ trans('contribution_decisions.open') }}</x-filament::button>
                    </li>
                @endforeach
            </ul>
            @if($batch['next'])<x-filament::button color="gray" icon="heroicon-o-arrow-right" wire:click="nextBatch" wire:loading.attr="disabled">{{ trans('contribution_decisions.next_batch') }}</x-filament::button>@endif
        </section>
    @endif
    @include('clubunio.contribution-decision')
</x-filament-panels::page>
