<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;

class ClubhouseReservationAccess
{
    public function member(Account $actor, Tenant $tenant): bool
    {
        return $this->fresh(fn () => $this->memberFresh($actor, $tenant));
    }

    private function memberFresh(Account $actor, Tenant $tenant): bool
    {
        if (! app(ClubhouseAccess::class)->member($actor, $tenant)) {
            return false;
        }
        $link = DB::connection('clubunio')->table('clubora.tenant_accounts')
            ->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->first();

        return $link && $link->role !== 'profile' && app(MemberAccessService::class)->canEnter($actor, $tenant);
    }

    public function allows(Account $actor, Tenant $tenant, string $function): bool
    {
        return $this->fresh(fn () => $this->allowsFresh($actor, $tenant, $function));
    }

    private function allowsFresh(Account $actor, Tenant $tenant, string $function): bool
    {
        if (! in_array($function, ['view', 'create', 'update', 'approve', 'cancel', 'export'], true)
            || ! app(ClubhouseAccess::class)->member($actor, $tenant)
            || (request()->attributes->has('clubunio_impersonation') && $function !== 'view')) {
            return false;
        }
        $grant = DB::connection('clubunio')->table('clubora.clubhouse_grants')
            ->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->where('active', true)->first();
        $write = (bool) ($grant->requests_write ?? false);
        $approve = (bool) ($grant->requests_approve ?? false);

        return app(ModulePermissionService::class)->allows($actor, $tenant, 'clubhouse_requests', $function)
            || match ($function) {
                'view' => $write || $approve,
                'create', 'update' => $write,
                'approve', 'cancel' => $approve,
                default => false,
            };
    }

    public function capabilities(Account $actor, Tenant $tenant): array
    {
        return [
            'request_create' => ! request()->attributes->has('clubunio_impersonation')
                && ($this->member($actor, $tenant) || $this->allows($actor, $tenant, 'create'))
                // A new personal request owns a real membership FK. Administrative
                // support may manage requests without becoming their member owner.
                && (! app(OwnerSupport::class)->active() || DB::connection('clubunio')->table('clubora.tenant_accounts')
                    ->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->exists()),
            'request_manage' => $this->allows($actor, $tenant, 'view'),
            'request_approve' => $this->allows($actor, $tenant, 'approve'),
        ];
    }

    public function enter(Account $actor, Tenant $tenant): void
    {
        abort_unless($this->member($actor, $tenant) || $this->allows($actor, $tenant, 'view'), 403);
    }

    public function authorize(Account $actor, Tenant $tenant, string $function): void
    {
        abort_unless($this->allows($actor, $tenant, $function), 403);
    }

    public function administrator(Account $actor, Tenant $tenant): void
    {
        abort_unless($this->fresh(fn () => app(ClubhouseAccess::class)->administrator($actor, $tenant)), 403);
    }

    private function fresh(\Closure $check): mixed
    {
        $attributes = request()->attributes;
        $saved = [];
        $isSnapshot = fn ($key) => in_array($key, [BackofficeReadContext::class, \App\ClubUnio\Mobile\MobileReadContext::class], true)
            || str_starts_with($key, PortalReadContext::class.':');
        foreach ($attributes->all() as $key => $value) {
            if ($isSnapshot($key)) {
                $saved[$key] = $value;
                $attributes->remove($key);
            }
        }
        try {
            return $check();
        } finally {
            foreach (array_keys($attributes->all()) as $key) {
                if ($isSnapshot($key)) {
                    $attributes->remove($key);
                }
            }
            foreach ($saved as $key => $value) {
                $attributes->set($key, $value);
            }
        }
    }
}
