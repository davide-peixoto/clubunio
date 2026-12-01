<x-filament-panels::page>
    @livewire(\App\Livewire\ClubUnio\MaterialInventoryWorkspace::class, ['tenantId' => (int) \Filament\Facades\Filament::getTenant()->id])
</x-filament-panels::page>
