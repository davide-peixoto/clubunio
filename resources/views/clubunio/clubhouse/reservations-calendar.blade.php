<section>
    <div class="cr-toolbar">
        <x-filament::icon-button icon="heroicon-o-chevron-left" :label="trans('clubhouse_requests.previous')" :tooltip="trans('clubhouse_requests.previous')" wire:click="move(-1)" />
        <label>{{ trans('clubhouse_requests.date') }}<input type="date" wire:model.live="date" required></label>
        <x-filament::icon-button icon="heroicon-o-chevron-right" :label="trans('clubhouse_requests.next')" :tooltip="trans('clubhouse_requests.next')" wire:click="move(1)" />
        <span>{{ $resources['settings']['timezone'] }}</span>
    </div>
    <div class="cr-scroll"><div class="cr-calendar">
        @foreach($days as $day)<section class="cr-day" aria-label="{{ $day['date']->toDateString() }}"><h3><time datetime="{{ $day['date']->toDateString() }}">{{ $day['date']->locale(app()->getLocale())->translatedFormat('D d.m.') }}</time></h3>
            @forelse($day['items'] as $item)<button type="button" class="cr-event" wire:key="day-{{ $day['date']->toDateString() }}-{{ $item['id'] }}" wire:click="openRequest({{ $item['id'] }})"><strong>{{ $item['subject'] }}</strong><span>{{ $item['resource_name'] }}</span><time>{{ \Carbon\CarbonImmutable::parse($item['starts_at'])->tz($resources['settings']['timezone'])->format('H:i') }} / {{ \Carbon\CarbonImmutable::parse($item['ends_at'])->tz($resources['settings']['timezone'])->format('H:i') }}</time><span>{{ trans($item['status_label_key']) }}</span></button>
            @empty<span>{{ trans('clubhouse_requests.empty_day') }}</span>@endforelse
        </section>@endforeach
    </div></div>
</section>
