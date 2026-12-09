<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Schema};

/** No persisted permission cache. Stock mutations always call this under the tenant lock. */
class MaterialInventoryAccess
{
    /** Preserve the installed modern policy; older ABIs get only a restrictive intersection. */
    public function representedDocuments(Account $actor, Tenant $tenant, bool $ownOnly = false): Builder
    {
        $service = app(MemberAccessService::class);
        if ($this->modernDocuments($service)) return $service->represented($actor, $tenant, $ownOnly, 'documents');
        return $this->legacyDocuments($service, $actor, $tenant, $ownOnly);
    }

    public function documentSigners(Account $actor, Tenant $tenant): Builder
    {
        $service = app(MemberAccessService::class);
        if ($this->modernDocuments($service) && method_exists($service, 'documentSigners')
            && method_exists(app(ParentAccessPolicy::class), 'scopeDocumentSigning')) {
            return $service->documentSigners($actor, $tenant);
        }
        return $this->legacyDocuments($service, $actor, $tenant, false);
    }

    private function modernDocuments(object $service): bool
    {
        return method_exists($service, 'represented')
            && (new \ReflectionMethod($service, 'represented'))->getNumberOfParameters() >= 4
            && method_exists(app(ParentAccessPolicy::class), 'scope')
            && (new \ReflectionMethod(app(ParentAccessPolicy::class), 'scope'))->getNumberOfParameters() >= 4;
    }

    private function legacyDocuments(object $service, Account $actor, Tenant $tenant, bool $ownOnly): Builder
    {
        // Start with the installed policy, never recreate or broaden its membership rules.
        $query = $service->represented($actor, $tenant, $ownOnly);
        $fresh = $actor->fresh();
        if (! $fresh?->active || $fresh->api_only) return $query->whereRaw('1=0');
        $table = $query->getModel()->getTable();
        $sourceKnown = Schema::connection('clubunio')->hasColumn('clubora.account_member_links', 'source');
        $today = now('Europe/Zurich')->toDateString();
        $grammar = $query->getQuery()->getGrammar();
        $birth = $grammar->wrap($table.'.birth_date');
        $driver = DB::connection('clubunio')->getDriverName();
        // SQLite fixture equivalent includes PostgreSQL's leap-day birthday behaviour.
        $adultOn = $driver === 'sqlite'
            ? "CASE WHEN strftime('%m-%d', $birth) = '02-29' THEN date($birth, '+18 years', '-1 day') ELSE date($birth, '+18 years') END > ?"
            : $birth." + interval '18 years' > CAST(? AS date)";
        return $query->where($table.'.tenant_id', $tenant->id)->whereExists(function ($q) use ($actor, $tenant) {
            $q->selectRaw('1')->from('clubora.tenant_accounts as inventory_document_membership')
                ->where('inventory_document_membership.tenant_id', $tenant->id)->where('inventory_document_membership.account_id', $actor->id)
                ->where('inventory_document_membership.role', '<>', 'profile');
        })->whereExists(function ($q) use ($actor, $tenant, $table, $sourceKnown, $ownOnly, $today, $adultOn) {
            $q->selectRaw('1')->from('clubora.account_member_links as inventory_document_link')
                ->where('inventory_document_link.tenant_id', $tenant->id)->where('inventory_document_link.account_id', $actor->id)
                ->where('inventory_document_link.state', 'approved')->whereColumn('inventory_document_link.member_id', $table.'.id');
            if ($sourceKnown) $q->where(fn ($source) => $source->whereNull('inventory_document_link.source')
                ->orWhere('inventory_document_link.source', '<>', 'canonical_representative_login'));
            $q->where(function ($kind) use ($sourceKnown, $ownOnly, $table, $today, $adultOn) {
                $kind->where('inventory_document_link.kind', 'self');
                if (! $ownOnly && $sourceKnown) $kind->orWhere(fn ($parent) => $parent->where('inventory_document_link.kind', 'parent')
                    ->whereNotNull($table.'.birth_date')->where($table.'.birth_date', '<=', $today)->whereRaw($adultOn, [$today]));
            });
        });
    }

    public function fresh(callable $work): mixed
    {
        $request = request();
        $keys = [BackofficeReadContext::class, \App\ClubUnio\Mobile\MobileReadContext::class];
        $previous = [];
        foreach ($keys as $key) { $previous[$key] = $request->attributes->get($key); $request->attributes->remove($key); }
        $workspace = $request->attributes->get('clubunioWorkspace');
        $request->attributes->set('clubunioWorkspace', true);
        try { return $work(); }
        finally {
            foreach ($keys as $key) if ($previous[$key] !== null) $request->attributes->set($key, $previous[$key]);
            if ($workspace === null) $request->attributes->remove('clubunioWorkspace');
            else $request->attributes->set('clubunioWorkspace', $workspace);
        }
    }

    public function ready(): bool
    {
        return Schema::connection('clubunio')->hasTable('clubora.inventory_commands')
            && Schema::connection('clubunio')->hasTable('clubora.inventory_locations');
    }

    public function enabled(Tenant $tenant): bool
    {
        return $this->ready() && Schema::connection('clubunio')->hasTable('clubora.inventory_cutovers')
            && DB::connection('clubunio')->table('clubora.inventory_cutovers')->where('tenant_id', $tenant->id)->where('enabled', true)->exists();
    }

    public function guardLegacy(Tenant $tenant): void
    {
        abort_if($this->enabled($tenant), 409, trans('material_inventory.use_inventory'));
    }

    public function guardReceipt(Tenant $tenant, int $receipt): void
    {
        abort_if($this->ready() && DB::connection('clubunio')->table('clubora.inventory_movements')->where('tenant_id', $tenant->id)
            ->where('receipt_id', $receipt)->exists(), 409, trans('material_inventory.use_inventory'));
    }

    public function capabilities(Account $actor, Tenant $tenant, bool $scoped = true): array
    {
        $result = array_fill_keys(['chief','view','manage','transfer','inventory','dispose','season_close'], false);
        if ($simulation = request()->attributes->get('clubunio_impersonation')) {
            if ((int) $simulation->tenant_id !== (int) $tenant->id || (int) $simulation->target_id !== (int) $actor->id) return $result;
        }
        $actor = $actor->fresh();
        if (! $actor?->active || $actor->api_only || ! $this->enabled($tenant)) return $result;
        $db = DB::connection('clubunio');
        $link = $db->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->first();
        if (! $link) return $result;
        $link = app(KeycloakSportRole::class)->effective($actor, $tenant, $link);
        $grants = [];
        $fullRoles = defined(ModulePermissionService::class.'::FULL_BACKOFFICE_ROLES')
            ? ModulePermissionService::FULL_BACKOFFICE_ROLES : ['admin', 'office'];
        if (in_array($link->role, $fullRoles, true)) {
            $grants = array_keys($result);
        } elseif ($link->role === 'profile' && $link->access_profile_id
            && $db->table('clubora.account_roles')->where('code', 'profile')->where('active', true)->exists()) {
            $profile = $db->table('clubora.access_profiles')->where('tenant_id', $tenant->id)
                ->where('id', $link->access_profile_id)->where('active', true)->value('permissions');
            $keys = json_decode($profile ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            if (in_array('material_inventory.view', $keys, true)) {
                foreach (array_keys($result) as $key) if (in_array('material_inventory.'.$key, $keys, true)) $grants[] = $key;
            }
        }
        foreach ($grants as $key) $result[$key] = true;
        $result['chief'] = $result['manage'];
        if ($scoped && ! $result['view'] && ($link->portal_enabled ?? false) && $link->role !== 'profile') {
            $result['view'] = $this->representedDocuments($actor, $tenant)->exists()
                || app(TeamMaterialAccess::class)->teams($actor, $tenant)->exists();
            $result['transfer'] = app(TeamMaterialAccess::class)->teams($actor, $tenant, 'issue')->exists();
        }
        if (request()->attributes->has('clubunio_impersonation')) {
            foreach (['chief','manage','transfer','inventory','dispose','season_close'] as $key) $result[$key] = false;
        }
        return $result;
    }

    public function canEnter(Account $actor, Tenant $tenant): bool
    {
        return $this->capabilities($actor, $tenant)['view'];
    }

    public function locationIds(Account $actor, Tenant $tenant, bool $write = false): array
    {
        $caps = $this->capabilities($actor, $tenant);
        abort_unless($caps['view'], 403);
        $query = DB::connection('clubunio')->table('clubora.inventory_locations')->where('tenant_id', $tenant->id);
        $global = $this->capabilities($actor, $tenant, false);
        if ((! $write && $global['view']) || ($write && $global['transfer'])) return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
        $teams = app(TeamMaterialAccess::class)->teams($actor, $tenant, $write ? 'issue' : 'view')->pluck('id')->all();
        $members = $write ? [] : $this->representedDocuments($actor, $tenant)->pluck('id')->all();
        return $query->where(fn ($q) => $q->whereIn('team_season_id', $teams)->orWhereIn('member_id', $members))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function authorizeTransfer(Account $actor, Tenant $tenant, object $from, object $to): void
    {
        $caps = $this->capabilities($actor, $tenant);
        abort_unless($caps['view'] && ! request()->attributes->has('clubunio_impersonation'), 403);
        if ($this->capabilities($actor, $tenant, false)['transfer']) return;
        $access = app(TeamMaterialAccess::class);
        if ($from->kind === 'team') {
            $access->authorize($actor, $tenant, $from->team_season_id, 'issue');
            if ($to->kind === 'member' && (int) $to->team_season_id === (int) $from->team_season_id
                && $access->members($tenant, $from->team_season_id)->whereKey($to->member_id)->exists()) return;
        }
        if ($to->kind === 'team') {
            $access->authorize($actor, $tenant, $to->team_season_id, 'return');
            if ($from->kind === 'member' && (int) $from->team_season_id === (int) $to->team_season_id
                && $access->members($tenant, $to->team_season_id)->whereKey($from->member_id)->exists()) return;
        }
        abort(403);
    }
}
