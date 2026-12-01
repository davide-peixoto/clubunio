<div class="space-y-4">
    <x-filament::input.wrapper><x-filament::input.select wire:model.live="kind" aria-label="{{ trans('team_material.catalogs') }}">@foreach(['category','condition'] as $type)<option value="{{ $type }}">{{ trans('team_material.'.$type) }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper>
    <ul class="divide-y">@foreach($rows as $row)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ $row->name_de }} / {{ $row->name_en }} ({{ $row->code }})</span><x-filament::icon-button wire:click="edit({{ $row->id }})" icon="heroicon-o-pencil-square" :label="trans('team_material.update')" /></li>@endforeach</ul>
    <form wire:submit="save" class="space-y-3">
        @foreach(['code','name_de','name_en'] as $field)<label class="block">{{ trans('team_material.'.$field) }}<x-filament::input.wrapper><x-filament::input wire:model="form.{{ $field }}" required maxlength="{{ $field === 'code' ? 80 : 100 }}" /></x-filament::input.wrapper></label>@endforeach
        <label class="flex gap-2"><x-filament::input.checkbox wire:model="form.active" />{{ trans('team_material.active') }}</label>
        <x-filament::button type="submit" wire:loading.attr="disabled" icon="heroicon-o-check">{{ trans('team_material.save') }}</x-filament::button>
        <x-filament::button wire:click="clear" color="gray" icon="heroicon-o-arrow-path">{{ trans('team_material.reset_form') }}</x-filament::button>
        @foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
    </form>
</div>
