<div class="cu-clubhouse cu-clubhouse-requests" x-data="{ filtersOpen: false }">
    <link rel="stylesheet" href="{{ asset('css/clubunio-clubhouse.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('css/clubunio-clubhouse-workspace.css') }}?v=1">
    @if($errors->any())<div role="alert" class="cu-ch-errors">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @if(app(\App\ClubUnio\Services\OwnerSupport::class)->active() && !$resources['capabilities']['request_create'])<p role="status">{{ trans('owner_support.personal_request_membership') }}</p>@endif
    <header class="cu-cr-toolbar">
        <x-filament::tabs :label="trans('clubhouse_requests.view')">
            @foreach(['list'=>'heroicon-o-list-bullet','week'=>'heroicon-o-calendar-days','month'=>'heroicon-o-calendar'] as $mode=>$icon)
                <x-filament::tabs.item :active="$viewMode === $mode" :icon="$icon" wire:click="$set('viewMode', '{{ $mode }}')">{{ trans('clubhouse_requests.'.$mode) }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
        <div class="cu-ch-actions">
            @if($resources['capabilities']['request_create'])<x-filament::button icon="heroicon-o-plus" wire:click="startRequest">{{ trans('clubhouse_requests.new_request') }}</x-filament::button>@endif
            @if($resources['resource_admin'])
                <x-filament::dropdown placement="bottom-end">
                    <x-slot name="trigger"><x-filament::icon-button icon="heroicon-o-cog-6-tooth" :label="trans('clubhouse_requests.settings')" :tooltip="trans('clubhouse_requests.settings')" /></x-slot>
                    <x-filament::dropdown.list>
                        @foreach(['resources'=>'heroicon-o-building-storefront','blocks'=>'heroicon-o-no-symbol','settings'=>'heroicon-o-cog-6-tooth'] as $panel=>$icon)<x-filament::dropdown.list.item :icon="$icon" wire:click="configure('{{ $panel }}')">{{ trans('clubhouse_requests.'.$panel) }}</x-filament::dropdown.list.item>@endforeach
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            @endif
        </div>
    </header>
    <div class="cu-cr-list-surface">
        <div class="cu-cr-list-toolbar">
            <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass"><x-filament::input type="search" wire:model.live.debounce.400ms="filters.search" maxlength="100" :placeholder="trans('clubhouse_requests.search')" :aria-label="trans('clubhouse_requests.search')" /></x-filament::input.wrapper>
            <x-filament::icon-button icon="heroicon-o-funnel" :label="trans('clubhouse_requests.filters')" :tooltip="trans('clubhouse_requests.filters')" x-on:click="filtersOpen = !filtersOpen" x-bind:aria-expanded="filtersOpen" :aria-controls="'clubhouse-filters-'.$this->getId()" />
        </div>
        <div class="cu-cr-filters" id="clubhouse-filters-{{ $this->getId() }}" x-show="filtersOpen" x-cloak>
            @if($resources['capabilities']['request_manage'])<label>{{ trans('clubhouse_requests.scope') }}<x-filament::input.wrapper><x-filament::input.select wire:model.live="filters.scope"><option value="own">{{ trans('clubhouse_requests.own') }}</option><option value="all">{{ trans('clubhouse_requests.all') }}</option></x-filament::input.select></x-filament::input.wrapper></label>@endif
            <label>{{ trans('clubhouse_requests.status') }}<x-filament::input.wrapper><x-filament::input.select wire:model.live="filters.status"><option value="">{{ trans('clubhouse_requests.all') }}</option>@foreach($resources['statuses'] as $status)<option value="{{ $status['code'] }}">{{ __($status['label_key']) }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
            <label>{{ trans('clubhouse_requests.resource') }}<x-filament::input.wrapper><x-filament::input.select wire:model.live="filters.resource_id"><option value="">{{ trans('clubhouse_requests.all') }}</option>@foreach($resources['resources'] as $resource)<option value="{{ $resource['id'] }}">{{ $resource['name'] }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
            <label>{{ trans('clubhouse_requests.kind') }}<x-filament::input.wrapper><x-filament::input.select wire:model.live="filters.kind"><option value="">{{ trans('clubhouse_requests.all') }}</option>@foreach(['inquiry','reservation'] as $kind)<option value="{{ $kind }}">{{ trans('clubhouse_requests.'.$kind) }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
            @if($resources['capabilities']['request_manage'])<label>{{ trans('clubhouse_requests.assignment') }}<x-filament::input.wrapper><x-filament::input.select wire:model.live="filters.assigned">@foreach(['all','mine','unassigned'] as $value)<option value="{{ $value }}">{{ trans('clubhouse_requests.'.$value) }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>@endif
        </div>
        @if($viewMode === 'list')
            @if(!$listing['items'])
                <div class="cu-cr-empty">@svg('heroicon-o-inbox')<span>{{ trans('clubhouse_requests.empty') }}</span></div>
            @else
            <div class="cu-ch-table cu-cr-table" role="region" aria-label="{{ trans('clubhouse_requests.title') }}" tabindex="0"><table><thead><tr>@foreach(['subject','resource','starts_at','people','status','assignment'] as $heading)<th scope="col">{{ trans('clubhouse_requests.'.$heading) }}</th>@endforeach<th scope="col"><span class="cu-cr-sr-only">{{ trans('clubhouse_requests.detail') }}</span></th></tr></thead><tbody>
            @forelse($listing['items'] as $item)<tr wire:key="request-{{ $item['id'] }}">
                <td><x-filament::link wire:click="openRequest({{ $item['id'] }})" tag="button">{{ $item['subject'] }}</x-filament::link><small>{{ trans('clubhouse_requests.'.$item['kind']) }}</small></td>
                <td>{{ $item['resource_name'] ?? trans('clubhouse_requests.general_inquiry') }}</td>
                <td>@if($item['starts_at'])<time>{{ \Carbon\CarbonImmutable::parse($item['starts_at'])->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }}</time><small>{{ \Carbon\CarbonImmutable::parse($item['ends_at'])->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }}</small>@else{{ trans('clubhouse_requests.no_dates') }}@endif</td>
                <td>{{ $item['people'] }}</td><td><x-filament::badge :color="$item['status_color']">{{ trans($item['status_label_key']) }}</x-filament::badge></td><td>{{ $item['assigned_account_id'] ? '#'.$item['assigned_account_id'] : trans('clubhouse_requests.unassigned') }}</td>
                <td><x-filament::icon-button icon="heroicon-o-eye" :label="trans('clubhouse_requests.detail')" :tooltip="trans('clubhouse_requests.detail')" wire:click="openRequest({{ $item['id'] }})" /></td>
            </tr>
            @empty<tr><td colspan="7"><div class="cu-cr-empty">@svg('heroicon-o-inbox')<span>{{ trans('clubhouse_requests.empty') }}</span></div></td></tr>@endforelse
            </tbody></table></div>
            @endif
            <div class="cu-ch-pagination"><x-filament::icon-button icon="heroicon-o-chevron-left" :label="trans('clubhouse_requests.previous')" :tooltip="trans('clubhouse_requests.previous')" wire:click="page(-1)" :disabled="$listing['pagination']['page'] <= 1" /><span>{{ trans('clubhouse_requests.page_number', ['number'=>$listing['pagination']['page']]) }}</span><x-filament::icon-button icon="heroicon-o-chevron-right" :label="trans('clubhouse_requests.next')" :tooltip="trans('clubhouse_requests.next')" wire:click="page(1)" :disabled="!$listing['pagination']['has_more']" /></div>
        @else
            @include('clubunio.clubhouse.reservations-calendar')
        @endif
    </div>
    <x-filament::modal :id="'clubhouse-request-create-'.$this->getId()" width="3xl" slide-over sticky-header :heading="trans('clubhouse_requests.new_request')" x-on:modal-closed.stop="$wire.closeCreate()">
        @if($creating)@include('clubunio.clubhouse.requests-create')@endif
    </x-filament::modal>
    @if($resources['resource_admin'])<x-filament::modal :id="'clubhouse-request-config-'.$this->getId()" width="3xl" slide-over sticky-header :heading="trans('clubhouse_requests.'.($adminPanel ?: 'settings'))" x-on:modal-closed.stop="$wire.closeConfiguration()">
        @if($adminPanel)@include('clubunio.clubhouse.reservations-settings')@endif
    </x-filament::modal>@endif
    <x-filament::modal :id="'clubhouse-request-detail-'.$this->getId()" width="3xl" slide-over sticky-header :heading="$selected['subject'] ?? trans('clubhouse_requests.detail')" x-on:modal-closed.stop="$wire.closeRequest()">
        @if($selected)@include('clubunio.clubhouse.requests-detail')@endif
    </x-filament::modal>
    <x-filament-actions::modals />
</div>
