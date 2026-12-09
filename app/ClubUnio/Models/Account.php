<?php

namespace App\ClubUnio\Models;

use App\ClubUnio\Models\Concerns\UsesClubUnioSchema;
use App\ClubUnio\Services\BackofficeReadContext;
use App\ClubUnio\Services\ModulePermissionService;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;

class Account extends Authenticatable implements FilamentUser, HasName, HasTenants
{
    use UsesClubUnioSchema;

    protected $connection = 'clubunio';

    protected $guarded = ['*'];

    protected $hidden = ['password'];

    protected $casts = ['active' => 'boolean', 'api_only' => 'boolean'];

    public function getRememberTokenName()
    {
        return '';
    }

    public function tenants()
    {
        return $this->belongsToMany(Tenant::class, 'clubora.tenant_accounts')->withPivot('role');
    }

    public function getFilamentName(): string
    {
        return $this->display_name;
    }

    public function getTenants(Panel $panel): array|Collection
    {
        $support = app(\App\ClubUnio\Services\OwnerSupport::class);
        if ($support->active()) return collect(array_filter([$support->tenant($this)]));
        if (! $this->active) {
            return collect();
        }
        $legacy = app(BackofficeReadContext::class)->tenantsFor($this)
            ?? $this->tenants()->wherePivotIn('role', ModulePermissionService::FULL_BACKOFFICE_ROLES)->get();
        $profiles = $this->tenants()->wherePivot('role', 'profile')->get()
            ->filter(fn ($tenant) => app(ModulePermissionService::class)->canEnter($this, $tenant));
        return $legacy->merge($profiles)->unique('id');
    }

    public function canAccessTenant(Model $tenant): bool
    {
        $support = app(\App\ClubUnio\Services\OwnerSupport::class);
        if ($support->active()) return $tenant instanceof Tenant && $support->allows($this, $tenant);
        return $this->active && $tenant instanceof Tenant && app(ModulePermissionService::class)->canEnter($this, $tenant);
    }

    public function hasUnrestrictedBackofficeAccess(Model $tenant): bool
    {
        $support = app(\App\ClubUnio\Services\OwnerSupport::class);
        if ($support->active()) return $tenant instanceof Tenant && $support->allows($this, $tenant);
        if (! $this->active || ! $tenant instanceof Tenant) {
            return false;
        }
        $snapshot = app(BackofficeReadContext::class)->tenantsFor($this);

        return $snapshot !== null ? $snapshot->contains(fn ($item) => (int) $item->id === (int) $tenant->getKey())
            : $this->tenants()->whereKey($tenant->getKey())->wherePivotIn('role', ModulePermissionService::FULL_BACKOFFICE_ROLES)->exists();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return ! $this->api_only && $panel->getId() === 'clubunio' && $this->hasBackofficeTenant();
    }

    public function hasBackofficeTenant(): bool
    {
        $support = app(\App\ClubUnio\Services\OwnerSupport::class);
        if ($support->active()) return $support->tenant($this) !== null;
        if (! $this->active) {
            return false;
        }
        $snapshot = app(BackofficeReadContext::class)->tenantsFor($this);

        if ($snapshot !== null ? $snapshot->isNotEmpty() : $this->tenants()->wherePivotIn('role', ModulePermissionService::FULL_BACKOFFICE_ROLES)->exists()) {
            return true;
        }
        return $this->tenants()->wherePivot('role', 'profile')->get()
            ->contains(fn ($tenant) => app(ModulePermissionService::class)->canEnter($this, $tenant));
    }
}
