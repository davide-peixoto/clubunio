<form wire:submit="createRequest" class="cu-cr-form">
    {{ $this->draftSchema }}
    <div class="cu-cr-form-footer">
        <x-filament::button color="gray" wire:click="closeCreate">{{ trans('clubhouse_requests.close') }}</x-filament::button>
        <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled">{{ trans('clubhouse_requests.submit') }}</x-filament::button>
    </div>
</form>
