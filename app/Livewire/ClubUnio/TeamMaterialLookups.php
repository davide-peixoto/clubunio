<?php

namespace App\Livewire\ClubUnio;

use App\ClubUnio\Services\TeamMaterialLookups as Lookups;
use Filament\Facades\Filament;
use Livewire\Attributes\Locked;
use Livewire\Component;

class TeamMaterialLookups extends Component
{
    #[Locked]
    public int $tenantId;

    #[Locked]
    public ?int $recordId = null;

    #[Locked]
    public int $revision = 0;

    public string $kind = 'category';

    public array $form = ['code' => '', 'name_de' => '', 'name_en' => '', 'active' => true];

    public function mount(): void
    {
        $this->tenantId = Filament::getTenant()->id;
    }

    public function updatedKind(): void
    {
        $this->clear();
    }

    public function clear(): void
    {
        $this->recordId = null;
        $this->revision = 0;
        $this->form = ['code' => '', 'name_de' => '', 'name_en' => '', 'active' => true];
        $this->resetErrorBag();
    }

    private function tenant()
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant && (int) $tenant->id === $this->tenantId && app(Lookups::class)->allows(Filament::auth()->user(), $tenant), 403);

        return $tenant;
    }

    public function edit(int $id): void
    {
        $row = app(Lookups::class)->model($this->kind)::where('tenant_id', $this->tenant()->id)->findOrFail($id);
        $this->recordId = $row->id;
        $this->revision = $row->revision;
        $this->form = $row->only(['code', 'name_de', 'name_en', 'active']);
    }

    public function save(): void
    {
        app(Lookups::class)->save(Filament::auth()->user(), $this->tenant(), $this->kind, $this->recordId, $this->form + ['revision' => $this->revision]);
        $this->clear();
    }

    public function render()
    {
        return view('clubunio.team-material.lookups', ['rows' => app(Lookups::class)->model($this->kind)::where('tenant_id', $this->tenant()->id)->orderBy('name_de')->get()]);
    }
}
