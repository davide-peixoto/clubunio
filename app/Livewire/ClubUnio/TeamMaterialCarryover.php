<?php

namespace App\Livewire\ClubUnio;

use App\ClubUnio\Resources\TeamMaterialResource;
use App\ClubUnio\Services\TeamMaterialService;
use Filament\Facades\Filament;
use Livewire\Attributes\Locked;
use Livewire\Component;

class TeamMaterialCarryover extends Component
{
    #[Locked]
    public int $tenantId;

    #[Locked]
    public ?array $restrict = null;

    public ?int $source = null;

    public ?int $target = null;

    #[Locked]
    public ?array $preview = null;

    public ?array $result = null;

    public function mount(?array $teams = null): void
    {
        $this->tenantId = Filament::getTenant()->id;
        $this->restrict = $teams;
    }

    public function updated(): void
    {
        $this->preview = null;
        $this->result = null;
    }

    private function tenant()
    {
        $tenant = Filament::getTenant();
        abort_unless($tenant && (int) $tenant->id === $this->tenantId, 419);

        return $tenant;
    }

    public function review(): void
    {
        abort_unless($this->source && $this->target && ($this->restrict === null || in_array($this->source, $this->restrict, true)), 422);
        $this->preview = app(TeamMaterialService::class)->preview(Filament::auth()->user(), $this->tenant(), $this->source, $this->target);
    }

    public function confirm(): void
    {
        abort_unless($this->preview && $this->source === $this->preview['source'] && $this->target === $this->preview['target'], 409);
        $this->result = app(TeamMaterialService::class)->carryover(Filament::auth()->user(), $this->tenant(), $this->source, $this->target, $this->preview['token']);
        $this->preview = null;
    }

    public function render()
    {
        $this->tenant();

        return view('clubunio.team-material.carryover', ['sources' => TeamMaterialResource::teams('carryover', $this->restrict), 'targets' => TeamMaterialResource::teams('carryover')]);
    }
}
