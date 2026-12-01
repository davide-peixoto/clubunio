<div class="cu-cr-detail" aria-label="{{ trans('clubhouse_requests.detail') }}">
    <div class="cu-ch-actions"><x-filament::badge :color="$selected['status_color']">{{ trans($selected['status_label_key']) }}</x-filament::badge><span class="cu-ch-muted">{{ trans('clubhouse_requests.'.$selected['kind']) }} · {{ trans('clubhouse_requests.revision_number',['number'=>$selected['revision']]) }}</span></div>
    <dl class="cu-cr-facts">
        <div><dt>{{ trans('clubhouse_requests.resource') }}</dt><dd>{{ $selected['resource_name'] ?? trans('clubhouse_requests.general_inquiry') }}</dd></div>
        <div><dt>{{ trans('clubhouse_requests.people') }}</dt><dd>{{ $selected['people'] }}</dd></div>
        @foreach(['starts_at','ends_at'] as $field)<div><dt>{{ trans('clubhouse_requests.'.$field) }}</dt><dd>{{ $selected[$field] ? \Carbon\CarbonImmutable::parse($selected[$field])->tz($resources['settings']['timezone'])->format('d.m.Y H:i') : trans('clubhouse_requests.no_dates') }}</dd></div>@endforeach
        @foreach(['contact_name','contact_email','contact_phone'] as $field)<div><dt>{{ trans('clubhouse_requests.'.$field) }}</dt><dd>{{ $selected[$field] ?: '—' }}</dd></div>@endforeach
    </dl>
    <section class="cu-cr-band"><h3>{{ trans('clubhouse_requests.message') }}</h3><p class="cu-cr-message">{{ $selected['message'] }}</p></section>
    @if($selected['special_opening_requested'])<p>{{ trans('clubhouse_requests.special_opening_requested') }} @if($selected['special_opening_approved']){{ trans('clubhouse_requests.special_opening_approved') }}: {{ $selected['special_opening_reason'] }}@endif</p>@endif
    @if($selected['conflicts'])@foreach(['open'=>'closed','blocked'=>'blocked','capacity_available'=>'capacity_conflict'] as $key=>$error)
        @if(($key==='blocked' && $selected['conflicts'][$key]) || ($key!=='blocked' && !$selected['conflicts'][$key]))<p class="cu-ch-errors">{{ trans('clubhouse_requests.'.$error) }}</p>@endif
    @endforeach @endif
    <section class="cu-cr-band"><h3>{{ trans('clubhouse_requests.history') }}</h3><ol class="cu-cr-thread">
        @foreach($selected['history'] as $entry)<li wire:key="history-{{ $entry['id'] }}"><header><strong>{{ trans('clubhouse_requests.op_'.$entry['operation']) }}</strong><time>{{ \Carbon\CarbonImmutable::parse($entry['created_at'])->tz($resources['settings']['timezone'])->format('d.m.Y H:i') }}</time></header><small>{{ $entry['actor_id'] ? '#'.$entry['actor_id'] : trans('clubhouse_requests.public_source') }}</small>@if($entry['reply'])<p class="cu-cr-message">{{ $entry['reply'] }}</p>@endif</li>@endforeach
    </ol></section>
    <div class="cu-cr-form-footer">@foreach($selected['allowed_operations'] as $operation){{ ($this->transitionAction)(['operation' => $operation]) }}@endforeach</div>
</div>
