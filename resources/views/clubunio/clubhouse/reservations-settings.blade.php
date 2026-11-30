<section class="cr-section">
    <h2>{{ trans('clubhouse_requests.'.$adminPanel) }}</h2>
    @if($adminPanel==='resources')
        <div class="cr-scroll"><table><thead><tr><th>{{ trans('clubhouse_requests.resource') }}</th><th>{{ trans('clubhouse_requests.capacity') }}</th><th>{{ trans('clubhouse_requests.edit') }}</th></tr></thead><tbody>@foreach($resources['resources'] as $resource)<tr><td>{{ $resource['name'] }}</td><td>{{ $resource['capacity'] }}</td><td><x-filament::icon-button icon="heroicon-o-pencil-square" :label="trans('clubhouse_requests.edit')" :tooltip="trans('clubhouse_requests.edit')" wire:click="configure('resources',{{ $resource['id'] }})" /></td></tr>@endforeach</tbody></table></div>
        <x-filament::button color="gray" icon="heroicon-o-plus" wire:click="configure('resources')">{{ trans('clubhouse_requests.new_resource') }}</x-filament::button>
    @elseif($adminPanel==='blocks')
        <div class="cr-scroll"><table><thead><tr><th>{{ trans('clubhouse_requests.resource') }}</th><th>{{ trans('clubhouse_requests.starts_at') }}</th><th>{{ trans('clubhouse_requests.reason') }}</th><th>{{ trans('clubhouse_requests.edit') }}</th></tr></thead><tbody>@foreach($blocks as $block)<tr><td>#{{ $block->resource_id }}</td><td>{{ \Carbon\CarbonImmutable::parse($block->starts_at)->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }}</td><td>{{ $block->reason }}</td><td><x-filament::icon-button icon="heroicon-o-pencil-square" :label="trans('clubhouse_requests.edit')" :tooltip="trans('clubhouse_requests.edit')" wire:click="configure('blocks',{{ $block->id }})" /></td></tr>@endforeach</tbody></table></div>
        <x-filament::button color="gray" icon="heroicon-o-plus" wire:click="configure('blocks')">{{ trans('clubhouse_requests.new_block') }}</x-filament::button>
    @endif
    <form wire:submit="saveConfiguration" class="cr-form">
        @if($adminPanel==='resources')
            @foreach(['name_de','name_en'] as $field)<label>{{ trans('clubhouse_requests.'.$field) }}<input wire:model="resourceForm.{{ $field }}" maxlength="160" @required($field==='name_de')></label>@endforeach
            <label>{{ trans('clubhouse_requests.capacity') }}<input type="number" wire:model="resourceForm.capacity" min="1" max="10000" required></label>
            @foreach(['exclusive','active','requestable'] as $field)<label><span><input type="checkbox" wire:model="resourceForm.{{ $field }}"> {{ trans('clubhouse_requests.'.$field) }}</span></label>@endforeach
        @elseif($adminPanel==='settings')
            @foreach(['requests_public_enabled','allow_special_opening_requests'] as $field)<label class="cr-full"><span><input type="checkbox" wire:model="settingsForm.{{ $field }}"> {{ trans('clubhouse_requests.'.$field) }}</span></label>@endforeach
            @foreach(['max_people'=>10000,'max_duration_hours'=>168,'horizon_days'=>730] as $field=>$max)<label>{{ trans('clubhouse_requests.'.$field) }}<input type="number" wire:model="settingsForm.{{ $field }}" min="1" max="{{ $max }}" required></label>@endforeach
        @else
            <label>{{ trans('clubhouse_requests.resource') }}<select wire:model="blockForm.resource_id" required><option value="">{{ trans('clubhouse_requests.choose') }}</option>@foreach($resources['resources'] as $resource)<option value="{{ $resource['id'] }}">{{ $resource['name'] }}</option>@endforeach</select></label>
            @foreach(['starts_at','ends_at'] as $field)<label>{{ trans('clubhouse_requests.'.$field) }} ({{ $resources['settings']['timezone'] }})<input type="datetime-local" wire:model="blockForm.{{ $field }}" required></label>@endforeach
            <label>{{ trans('clubhouse_requests.reason') }}<input wire:model="blockForm.reason" maxlength="500" required></label>
            <label><span><input type="checkbox" wire:model="blockForm.active"> {{ trans('clubhouse_requests.active') }}</span></label>
        @endif
        <div class="cr-toolbar cr-full"><x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled">{{ trans('clubhouse_requests.save') }}</x-filament::button><x-filament::button color="gray" wire:click="$set('adminPanel','')">{{ trans('clubhouse_requests.close') }}</x-filament::button></div>
    </form>
</section>
