<div class="cu-clubhouse">
    <link rel="stylesheet" href="{{ asset('css/clubunio-clubhouse.css') }}?v=1">
    <x-filament::tabs class="cu-ch-tabs" :label="trans('clubhouse.sections')">
        @foreach(['overview'=>'heroicon-o-building-storefront', 'hours'=>'heroicon-o-clock', 'menus'=>'heroicon-o-document-text', 'requests'=>'heroicon-o-calendar-days', 'access'=>'heroicon-o-user-group'] as $key=>$icon)
            @continue($key === 'requests' ? !$access['requests'] : (!$access['management'] || ($key === 'access' && !$access['admin'])))
            <x-filament::tabs.item :icon="$icon" :active="$tab === $key" wire:click="selectTab('{{ $key }}')" wire:loading.attr="disabled">{{ trans($key === 'requests' ? 'clubhouse_requests.section' : 'clubhouse.'.$key) }}</x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
    @if($tab === 'requests')
        <livewire:clubunio.clubhouse-requests-workspace :tenant-id="$tenantId" :guard="$guard" :key="'clubhouse-requests-'.$tenantId.'-'.$guard" />
    @else
        <livewire:clubunio.clubhouse-workspace :tenant-id="$tenantId" :guard="$guard" :initial-tab="$tab" :embedded="true" :key="'clubhouse-management-'.$tenantId.'-'.$guard.'-'.$tab" />
    @endif
</div>
