<div class="cu-cr-form">
    @if($adminPanel==='resources')
        <div class="cu-ch-table" role="region" tabindex="0" aria-label="{{ trans('clubhouse_requests.resources') }}"><table><thead><tr><th>{{ trans('clubhouse_requests.resource') }}</th><th>{{ trans('clubhouse_requests.capacity') }}</th><th>{{ trans('clubhouse_requests.status') }}</th><th>{{ trans('clubhouse_requests.edit') }}</th></tr></thead><tbody>
            @foreach($resources['resources'] as $resource)<tr><td>{{ $resource['name'] }}</td><td>{{ $resource['capacity'] }}</td><td><x-filament::badge :color="$resource['active'] ? 'success' : 'gray'">{{ trans($resource['active'] ? 'clubhouse.active' : 'clubhouse.inactive') }}</x-filament::badge></td><td><x-filament::icon-button icon="heroicon-o-pencil-square" :label="trans('clubhouse_requests.edit')" :tooltip="trans('clubhouse_requests.edit')" wire:click="configure('resources',{{ $resource['id'] }})" /></td></tr>@endforeach
        </tbody></table></div>
        <x-filament::button color="gray" icon="heroicon-o-plus" wire:click="configure('resources')">{{ trans('clubhouse_requests.new_resource') }}</x-filament::button>
    @elseif($adminPanel==='blocks')
        <div class="cu-ch-table" role="region" tabindex="0" aria-label="{{ trans('clubhouse_requests.blocks') }}"><table><thead><tr><th>{{ trans('clubhouse_requests.resource') }}</th><th>{{ trans('clubhouse_requests.starts_at') }}</th><th>{{ trans('clubhouse_requests.reason') }}</th><th>{{ trans('clubhouse_requests.edit') }}</th></tr></thead><tbody>
            @foreach($blocks as $block)<tr><td>{{ collect($resources['resources'])->firstWhere('id', $block->resource_id)['name'] ?? '#'.$block->resource_id }}</td><td>{{ \Carbon\CarbonImmutable::parse($block->starts_at)->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }}</td><td>{{ $block->reason }}</td><td><x-filament::icon-button icon="heroicon-o-pencil-square" :label="trans('clubhouse_requests.edit')" :tooltip="trans('clubhouse_requests.edit')" wire:click="configure('blocks',{{ $block->id }})" /></td></tr>@endforeach
        </tbody></table></div>
        <x-filament::button color="gray" icon="heroicon-o-plus" wire:click="configure('blocks')">{{ trans('clubhouse_requests.new_block') }}</x-filament::button>
    @endif
    <form wire:submit="saveConfiguration" class="cu-cr-form" wire:key="configuration-{{ $adminPanel }}-{{ $resourceForm['id'] ?? $blockForm['id'] ?? 'new' }}">
        {{ $this->configurationSchema }}
        <div class="cu-cr-form-footer"><x-filament::button color="gray" wire:click="closeConfiguration">{{ trans('clubhouse_requests.close') }}</x-filament::button><x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled">{{ trans('clubhouse_requests.save') }}</x-filament::button></div>
    </form>
</div>
