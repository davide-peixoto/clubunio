<div class="cu-material-inventory">
    <style>
        body:has(.cu-material-inventory .fi-modal-open) .cu-help-launcher {
            visibility: hidden;
            pointer-events: none;
        }
    </style>
    <x-filament::tabs :label="trans('material_inventory_ui.title')">
        @foreach($this->tabs() as $key => $icon)
            <x-filament::tabs.item :active="$tab === $key" :icon="$icon" wire:click="selectTab('{{ $key }}')">
                {{ trans('material_inventory_ui.'.$key) }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
    <div class="mt-6">{{ $this->table }}</div>
    @if($tab === 'movements')
        <div class="flex items-center justify-end gap-3 mt-4">
            <x-filament::icon-button icon="heroicon-o-chevron-left" :label="trans('material_inventory_ui.previous')" :tooltip="trans('material_inventory_ui.previous')" wire:click="historyPage(-1)" :disabled="$historyPage <= 1" />
            <span>{{ trans('material_inventory_ui.page', ['number' => $historyPage]) }}</span>
            <x-filament::icon-button icon="heroicon-o-chevron-right" :label="trans('material_inventory_ui.next')" :tooltip="trans('material_inventory_ui.next')" wire:click="historyPage(1)" :disabled="!$this->historyHasMore()" />
        </div>
    @endif
    <x-filament::modal :id="'material-receipt-'.$this->getId()" width="3xl" slide-over sticky-header :heading="trans('material_inventory_ui.receipt')" x-on:modal-closed.stop="$wire.closeReceipt()">
        @if($selectedReceipt)
            <div class="space-y-6">
                <x-filament::badge :color="$selectedReceipt['state'] === 'confirmed' ? 'success' : 'warning'">{{ trans('material_inventory_ui.'.$selectedReceipt['state']) }}</x-filament::badge>
                @include('clubunio.material-inventory.snapshot', ['snapshot' => $selectedReceipt['snapshot'] ?? []])
                {{ $this->confirmReceiptAction }}
            </div>
        @endif
    </x-filament::modal>
    <x-filament-actions::modals />
</div>
