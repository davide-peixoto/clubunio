<section aria-label="{{ trans('clubhouse_requests.'.$viewMode) }}">
    <div class="cu-cr-calendar-toolbar">
        <x-filament::icon-button icon="heroicon-o-chevron-left" :label="trans('clubhouse_requests.previous')" :tooltip="trans('clubhouse_requests.previous')" wire:click="move(-1)" />
        <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="date" :aria-label="trans('clubhouse_requests.date')" required /></x-filament::input.wrapper>
        <x-filament::icon-button icon="heroicon-o-chevron-right" :label="trans('clubhouse_requests.next')" :tooltip="trans('clubhouse_requests.next')" wire:click="move(1)" />
        <small class="cu-ch-muted">{{ $resources['settings']['timezone'] }}</small>
    </div>
    <div class="cu-cr-calendar">
        @foreach($days as $day)<section class="cu-cr-day" data-today="{{ $day['date']->isToday() ? 'true' : 'false' }}" aria-label="{{ $day['date']->toDateString() }}"><h3><time datetime="{{ $day['date']->toDateString() }}">{{ $day['date']->locale(app()->getLocale())->translatedFormat('D d.m.') }}</time></h3>
            @forelse($day['items'] as $item)<button type="button" class="cu-cr-event" wire:key="day-{{ $day['date']->toDateString() }}-{{ $item['id'] }}" wire:click="openRequest({{ $item['id'] }})"><strong>{{ $item['subject'] }}</strong><span>{{ $item['resource_name'] }}</span><time>{{ \Carbon\CarbonImmutable::parse($item['starts_at'])->tz($resources['settings']['timezone'])->format('H:i') }} / {{ \Carbon\CarbonImmutable::parse($item['ends_at'])->tz($resources['settings']['timezone'])->format('H:i') }}</time><x-filament::badge :color="$item['status_color']">{{ trans($item['status_label_key']) }}</x-filament::badge></button>
            @empty<small class="cu-ch-muted">{{ trans('clubhouse_requests.empty_day') }}</small>@endforelse
        </section>@endforeach
    </div>
</section>
