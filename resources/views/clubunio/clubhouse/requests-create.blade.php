<section class="cr-section">
    <h2>{{ trans('clubhouse_requests.new_request') }}</h2>
    <form wire:submit="createRequest" class="cr-form">
        <label>{{ trans('clubhouse_requests.kind') }}<select wire:model.live="draft.kind">@foreach(['inquiry','reservation'] as $kind)<option value="{{ $kind }}">{{ trans('clubhouse_requests.'.$kind) }}</option>@endforeach</select></label>
        <label>{{ trans('clubhouse_requests.resource') }}<select wire:model="draft.resource_id" @required($draft['kind']==='reservation')><option value="">{{ trans('clubhouse_requests.general_inquiry') }}</option>@foreach($resources['resources'] as $resource)@if($resource['active'] && $resource['requestable'])<option value="{{ $resource['id'] }}">{{ $resource['name'] }} ({{ $resource['capacity'] }})</option>@endif @endforeach</select></label>
        @foreach(['starts_at','ends_at'] as $field)<label>{{ trans('clubhouse_requests.'.$field) }} ({{ $resources['settings']['timezone'] }})<input type="datetime-local" wire:model="draft.{{ $field }}" @required($draft['kind']==='reservation')></label>@endforeach
        <label>{{ trans('clubhouse_requests.people') }}<input type="number" wire:model="draft.people" min="1" max="{{ $resources['settings']['max_people'] }}" required></label>
        <label>{{ trans('clubhouse_requests.subject') }}<input wire:model="draft.subject" maxlength="160" required></label>
        @foreach(['contact_name'=>160,'contact_email'=>254,'contact_phone'=>80] as $field=>$limit)<label>{{ trans('clubhouse_requests.'.$field) }}<input type="{{ $field==='contact_email' ? 'email' : ($field==='contact_phone' ? 'tel' : 'text') }}" wire:model="draft.{{ $field }}" maxlength="{{ $limit }}" @required($field!=='contact_phone')></label>@endforeach
        <label class="cr-full">{{ trans('clubhouse_requests.message') }}<textarea wire:model="draft.message" maxlength="10000" required></textarea></label>
        @if($resources['settings']['allow_special_opening_requests'])<label class="cr-full"><span><input type="checkbox" wire:model="draft.special_opening_requested"> {{ trans('clubhouse_requests.special_opening_requested') }}</span></label>@endif
        <div class="cr-toolbar cr-full"><x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled">{{ trans('clubhouse_requests.submit') }}</x-filament::button><x-filament::button color="gray" wire:click="$set('creating',false)">{{ trans('clubhouse_requests.close') }}</x-filament::button></div>
    </form>
</section>
