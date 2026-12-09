<div class="space-y-4">
    <label class="block">{{ trans('team_material.source') }}
        <x-filament::input.wrapper><x-filament::input.select wire:model.live="source"><option value="">--</option>@foreach($sources as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper>
    </label>
    <label class="block">{{ trans('team_material.target') }}
        <x-filament::input.wrapper><x-filament::input.select wire:model.live="target"><option value="">--</option>@foreach($targets as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper>
    </label>
    <x-filament::button wire:click="review" wire:loading.attr="disabled" icon="heroicon-o-eye">{{ trans('team_material.preview') }}</x-filament::button>
    @if($preview)
        <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr><th class="text-start">{{ trans('team_material.article') }}</th><th>{{ trans('team_material.quantity') }}</th><th>{{ trans('team_material.state') }}</th></tr></thead><tbody>
        @foreach($preview['rows'] as $row)<tr><td class="py-2">{{ $row['article'] }}<p>{{ $row['category'] }} / {{ $row['size'] }} / {{ $row['number'] }} / {{ $row['condition'] }}</p></td><td class="text-center">{{ $row['quantity'] }}</td><td>{{ trans('team_material.'.($row['blocked'] ?? 'ready')) }}</td></tr>@endforeach
        </tbody></table></div>
        <x-filament::button wire:click="confirm" wire:loading.attr="disabled" icon="heroicon-o-check">{{ trans('team_material.confirm') }}</x-filament::button>
    @endif
    @if($result)<p role="status">{{ trans('team_material.created', ['count' => count($result['created'])]) }}; {{ trans('team_material.skipped', ['count' => $result['skipped']]) }}</p>@endif
    @foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
</div>
