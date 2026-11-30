<section class="cr-section" aria-label="{{ trans('clubhouse_requests.detail') }}">
    <div class="cr-toolbar"><h2>{{ $selected['subject'] }}</h2><x-filament::icon-button icon="heroicon-o-x-mark" :label="trans('clubhouse_requests.close')" :tooltip="trans('clubhouse_requests.close')" wire:click="closeRequest" /></div>
    <p>{{ $selected['resource_name'] ?? trans('clubhouse_requests.general_inquiry') }} · {{ trans('clubhouse_requests.'.$selected['kind']) }} · {{ trans($selected['status_label_key']) }} · {{ trans('clubhouse_requests.revision_number',['number'=>$selected['revision']]) }}</p>
    <p>@if($selected['starts_at']){{ \Carbon\CarbonImmutable::parse($selected['starts_at'])->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }} / {{ \Carbon\CarbonImmutable::parse($selected['ends_at'])->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }}@else{{ trans('clubhouse_requests.no_dates') }}@endif · {{ $selected['people'] }} {{ trans('clubhouse_requests.people') }}</p>
    <p>{{ $selected['contact_name'] }} · {{ $selected['contact_email'] }} · {{ $selected['contact_phone'] }}</p>
    <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $selected['message'] }}</p>
    @if($selected['special_opening_requested'])<p>{{ trans('clubhouse_requests.special_opening_requested') }} @if($selected['special_opening_approved']){{ trans('clubhouse_requests.special_opening_approved') }}: {{ $selected['special_opening_reason'] }}@endif</p>@endif
    @if($selected['conflicts'])@foreach(['open'=>'closed','blocked'=>'blocked','capacity_available'=>'capacity_conflict'] as $key=>$error)
        @if(($key==='blocked' && $selected['conflicts'][$key]) || ($key!=='blocked' && !$selected['conflicts'][$key]))<p class="cr-error">{{ trans('clubhouse_requests.'.$error) }}</p>@endif
    @endforeach @endif
    <h2>{{ trans('clubhouse_requests.history') }}</h2>
    <ol class="cr-thread">@foreach($selected['history'] as $entry)<li wire:key="history-{{ $entry['id'] }}"><time>{{ \Carbon\CarbonImmutable::parse($entry['created_at'])->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }}</time> · {{ trans('clubhouse_requests.op_'.$entry['operation']) }} · {{ $entry['actor_id'] ? '#'.$entry['actor_id'] : trans('clubhouse_requests.public_source') }}<br>{{ $entry['reply'] }}</li>@endforeach</ol>
    @if($selected['allowed_operations'])
        <div class="cr-form">
            <label class="cr-full">{{ trans('clubhouse_requests.reply') }}<textarea wire:model="reply" maxlength="10000"></textarea></label>
            @if($selected['kind']==='reservation' && in_array('confirm',$selected['allowed_operations'],true) && $selected['conflicts'] && !$selected['conflicts']['open'])
                <label class="cr-full"><span><input type="checkbox" wire:model="approveSpecialOpening"> {{ trans('clubhouse_requests.approve_special_opening') }}</span></label>
                <label class="cr-full">{{ trans('clubhouse_requests.special_opening_reason') }}<input wire:model="specialOpeningReason" maxlength="500"></label>
            @endif
            <div class="cr-toolbar cr-full">@foreach($selected['allowed_operations'] as $operation)
                @php($icon = match($operation) {'claim'=>'heroicon-o-hand-raised','reply'=>'heroicon-o-chat-bubble-left-right','request_information'=>'heroicon-o-question-mark-circle','confirm'=>'heroicon-o-check','reject'=>'heroicon-o-x-mark','cancel'=>'heroicon-o-no-symbol'})
                <x-filament::button :icon="$icon" :color="in_array($operation,['reject','cancel']) ? 'danger' : 'primary'" wire:click="operate('{{ $operation }}')" wire:confirm="{{ trans('clubhouse_requests.action_confirmation') }}" wire:loading.attr="disabled">{{ trans('clubhouse_requests.op_'.$operation) }}</x-filament::button>
            @endforeach</div>
        </div>
    @endif
</section>
