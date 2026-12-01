<dl class="space-y-3">
    @foreach($snapshot as $field => $value)
        @if(!in_array($field, ['command_key', 'snapshot_hash', 'tenant_id', 'created_by'], true) && filled($value))
            <div>
                <dt class="text-sm font-medium">{{ trans()->has('material_inventory_ui.'.$field) ? trans('material_inventory_ui.'.$field) : trans('material_inventory_ui.reference') }}</dt>
                <dd class="text-sm break-words">@if(is_array($value))@include('clubunio.material-inventory.snapshot', ['snapshot' => $value])@elseif(is_scalar($value)){{ $value }}@endif</dd>
            </div>
        @endif
    @endforeach
</dl>
