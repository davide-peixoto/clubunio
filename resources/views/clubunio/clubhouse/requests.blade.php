<div class="clubhouse-requests">
    <style>
        .clubhouse-requests{display:grid;gap:1rem;min-width:0}.clubhouse-requests .cr-toolbar{display:flex;flex-wrap:wrap;align-items:end;gap:.75rem}.clubhouse-requests label{display:grid;gap:.25rem;font-size:.875rem;min-width:0}.clubhouse-requests input:not([type=checkbox]),.clubhouse-requests select,.clubhouse-requests textarea{max-width:100%;min-width:0;border:1px solid var(--gray-300,#999);border-radius:4px;background:transparent;padding:.5rem;color:inherit}.clubhouse-requests textarea{min-height:6rem}.clubhouse-requests .cr-scroll{overflow-x:auto}.clubhouse-requests table{width:100%;font-size:.875rem;border-collapse:collapse}.clubhouse-requests th,.clubhouse-requests td{text-align:start;padding:.6rem;border-bottom:1px solid var(--gray-300,#999);vertical-align:top;overflow-wrap:anywhere}.clubhouse-requests .cr-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem}.clubhouse-requests .cr-full{grid-column:1/-1}.clubhouse-requests .cr-section{border-block-start:1px solid var(--gray-300,#999);padding-block-start:1rem}.clubhouse-requests h2{font-size:1.125rem;font-weight:600;margin-bottom:.75rem}.clubhouse-requests .cr-calendar{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));min-width:700px}.clubhouse-requests .cr-day{min-height:110px;padding:.5rem;border:1px solid var(--gray-300,#999)}.clubhouse-requests .cr-event{display:grid;font-size:.75rem;text-align:start;overflow-wrap:anywhere;width:100%;padding:.35rem;border-inline-start:3px solid var(--primary-500,#0891b2);margin-block:.35rem;background:transparent}.clubhouse-requests .cr-error{color:var(--danger-600,#b91c1c)}.clubhouse-requests .cr-thread{display:grid;gap:.5rem;max-height:22rem;overflow:auto}.clubhouse-requests .cr-thread li{padding-block:.5rem;border-bottom:1px solid var(--gray-300,#999);overflow-wrap:anywhere;white-space:pre-wrap}@media(max-width:640px){.clubhouse-requests .cr-form{grid-template-columns:minmax(0,1fr)}.clubhouse-requests .cr-toolbar label{flex:1 1 140px}.clubhouse-requests .cr-calendar{min-width:0;grid-template-columns:minmax(0,1fr)}.clubhouse-requests .cr-day{min-height:70px}}
    </style>
    @if($errors->any())<ul role="alert" class="cr-error">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    @if(app(\App\ClubUnio\Services\OwnerSupport::class)->active() && !$resources['capabilities']['request_create'])<p role="status">{{ trans('owner_support.personal_request_membership') }}</p>@endif
    <div class="cr-toolbar">
        <x-filament::tabs :label="trans('clubhouse_requests.view')">
            @foreach(['list'=>'heroicon-o-list-bullet','week'=>'heroicon-o-calendar-days','month'=>'heroicon-o-calendar'] as $mode=>$icon)
                <x-filament::tabs.item :active="$viewMode === $mode" :icon="$icon" wire:click="$set('viewMode', '{{ $mode }}')">{{ trans('clubhouse_requests.'.$mode) }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
        @if($resources['capabilities']['request_create'])<x-filament::button icon="heroicon-o-plus" wire:click="$toggle('creating')">{{ trans('clubhouse_requests.new_request') }}</x-filament::button>@endif
        @if($resources['resource_admin'])
            @foreach(['resources'=>'heroicon-o-building-storefront','blocks'=>'heroicon-o-no-symbol','settings'=>'heroicon-o-cog-6-tooth'] as $panel=>$icon)<x-filament::button color="gray" :icon="$icon" wire:click="configure('{{ $panel }}')">{{ trans('clubhouse_requests.'.$panel) }}</x-filament::button>@endforeach
        @endif
    </div>
    <div class="cr-toolbar">
        @if($resources['capabilities']['request_manage'])<label>{{ trans('clubhouse_requests.scope') }}<select wire:model.live="filters.scope"><option value="own">{{ trans('clubhouse_requests.own') }}</option><option value="all">{{ trans('clubhouse_requests.all') }}</option></select></label>@endif
        <label>{{ trans('clubhouse_requests.status') }}<select wire:model.live="filters.status"><option value="">{{ trans('clubhouse_requests.all') }}</option>@foreach($resources['statuses'] as $status)<option value="{{ $status['code'] }}">{{ __($status['label_key']) }}</option>@endforeach</select></label>
        <label>{{ trans('clubhouse_requests.resource') }}<select wire:model.live="filters.resource_id"><option value="">{{ trans('clubhouse_requests.all') }}</option>@foreach($resources['resources'] as $resource)<option value="{{ $resource['id'] }}">{{ $resource['name'] }}</option>@endforeach</select></label>
        <label>{{ trans('clubhouse_requests.kind') }}<select wire:model.live="filters.kind"><option value="">{{ trans('clubhouse_requests.all') }}</option>@foreach(['inquiry','reservation'] as $kind)<option value="{{ $kind }}">{{ trans('clubhouse_requests.'.$kind) }}</option>@endforeach</select></label>
        @if($resources['capabilities']['request_manage'])<label>{{ trans('clubhouse_requests.assignment') }}<select wire:model.live="filters.assigned">@foreach(['all','mine','unassigned'] as $value)<option value="{{ $value }}">{{ trans('clubhouse_requests.'.$value) }}</option>@endforeach</select></label>@endif
        <label>{{ trans('clubhouse_requests.search') }}<input type="search" wire:model.live.debounce.400ms="filters.search" maxlength="100"></label>
    </div>
    @if($creating)@include('clubunio.clubhouse.requests-create')@endif
    @if($adminPanel)@include('clubunio.clubhouse.reservations-settings')@endif
    @if($selected)@include('clubunio.clubhouse.requests-detail')@endif
    @if($viewMode === 'list')
        <div class="cr-scroll"><table><thead><tr>@foreach(['subject','resource','starts_at','people','status','assignment'] as $heading)<th scope="col">{{ trans('clubhouse_requests.'.$heading) }}</th>@endforeach</tr></thead><tbody>
        @forelse($listing['items'] as $item)<tr wire:key="request-{{ $item['id'] }}"><td><button type="button" wire:click="openRequest({{ $item['id'] }})" class="underline">{{ $item['subject'] }}</button><br><small>{{ trans('clubhouse_requests.'.$item['kind']) }}</small></td><td>{{ $item['resource_name'] ?? trans('clubhouse_requests.general_inquiry') }}</td><td>@if($item['starts_at']){{ \Carbon\CarbonImmutable::parse($item['starts_at'])->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }}<br>{{ \Carbon\CarbonImmutable::parse($item['ends_at'])->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }}@else{{ trans('clubhouse_requests.no_dates') }}@endif</td><td>{{ $item['people'] }}</td><td>{{ trans($item['status_label_key']) }}</td><td>{{ $item['assigned_account_id'] ? '#'.$item['assigned_account_id'] : trans('clubhouse_requests.unassigned') }}</td></tr>
        @empty<tr><td colspan="6">{{ trans('clubhouse_requests.empty') }}</td></tr>@endforelse
        </tbody></table></div>
        <div class="cr-toolbar"><x-filament::icon-button icon="heroicon-o-chevron-left" :label="trans('clubhouse_requests.previous')" :tooltip="trans('clubhouse_requests.previous')" wire:click="page(-1)" :disabled="$listing['pagination']['page'] <= 1" /><span>{{ trans('clubhouse_requests.page_number', ['number'=>$listing['pagination']['page']]) }}</span><x-filament::icon-button icon="heroicon-o-chevron-right" :label="trans('clubhouse_requests.next')" :tooltip="trans('clubhouse_requests.next')" wire:click="page(1)" :disabled="!$listing['pagination']['has_more']" /></div>
    @else
        @include('clubunio.clubhouse.reservations-calendar')
    @endif
</div>
