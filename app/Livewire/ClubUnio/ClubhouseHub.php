<?php

namespace App\Livewire\ClubUnio;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{ActiveTenant, ClubhouseAccess, ClubhouseReservationAccess, TenantDomainService};
use Livewire\Attributes\{Locked, Url};
use Livewire\Component;

final class ClubhouseHub extends Component
{
    #[Locked]
    public int $tenantId;

    #[Locked]
    public int $actorId;

    #[Locked]
    public string $guard;

    #[Locked]
    public string $host;

    #[Locked]
    public array $snapshot = [];

    #[Url(history: true, except: 'overview')]
    public string $tab = 'overview';

    public function mount(int $tenantId, string $guard = 'clubunio'): void
    {
        abort_unless(in_array($guard, ['clubunio', 'portal'], true), 403);
        $this->tenantId = $tenantId;
        $this->guard = $guard;
        $this->actorId = (int) auth($guard)->id();
        $this->host = request()->getHost();
        if ($guard === 'clubunio') {
            $this->snapshot = request()->session()->get(app(ActiveTenant::class)->key(request()), []);
        }
        $access = $this->access();
        if (! request()->has('tab') && (request()->has('request') || ! $access['management'])) {
            $this->tab = 'requests';
        }
        $this->authorizeTab($this->tab, $access);
    }

    private function access(): array
    {
        $actor = auth($this->guard)->user()?->fresh();
        abort_unless($actor && (int) $actor->id === $this->actorId && request()->getHost() === $this->host, 403);
        $tenant = Tenant::findOrFail($this->tenantId);
        $bound = app(TenantDomainService::class)->resolve(request());
        abort_if($bound && ! $bound->is($tenant), 404);
        if ($this->guard === 'clubunio') {
            app(ActiveTenant::class)->assertSnapshot(request(), $this->snapshot);
        }
        $management = app(ClubhouseAccess::class)->allows($actor, $tenant, 'view');
        $requests = app(ClubhouseReservationAccess::class)->capabilities($actor, $tenant);
        $requests = $requests['request_create'] || $requests['request_manage'];
        abort_unless($management || $requests, 403);

        return ['management' => $management, 'requests' => $requests,
            'admin' => $management && app(ClubhouseAccess::class)->administrator($actor, $tenant)];
    }

    private function authorizeTab(string $tab, array $access): void
    {
        abort_unless(in_array($tab, ['overview', 'hours', 'menus', 'requests', 'access'], true), 422);
        abort_unless($tab === 'requests' ? $access['requests'] : $access['management'], 403);
        abort_if($tab === 'access' && ! $access['admin'], 403);
    }

    public function selectTab(string $tab): void
    {
        $this->authorizeTab($tab, $this->access());
        $this->tab = $tab;
    }

    public function render()
    {
        $access = $this->access();
        $this->authorizeTab($this->tab, $access);

        return view('clubunio.clubhouse.hub', compact('access'));
    }
}
