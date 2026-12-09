<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MemberAccessService
{
    public function membership(Account $actor, Tenant $tenant): ?object
    {
        $support = app(OwnerSupport::class);
        if ($support->active()) return $support->allows($actor, $tenant)
            ? (object) ['tenant_id' => $tenant->id, 'account_id' => $actor->id, 'role' => 'admin', 'portal_enabled' => true] : null;
        return app(PortalReadContext::class)->accessFact($actor, 'membership:'.$tenant->id,
            fn () => app(KeycloakSportRole::class)->freshMembership($actor, $tenant));
    }

    public function activeMembers(Tenant $tenant): Builder
    {
        return $this->currentMembers()->where('tenant_id', $tenant->id);
    }

    public function currentMembers(): Builder
    {
        $today = now('Europe/Zurich')->toDateString();

        return Member::withoutGlobalScopes()->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('exit_date')->orWhere('exit_date', '>', $today))
            ->whereDoesntHave('status', fn ($q) => $q->where('ends_membership', true));
    }

    public function represented(Account $actor, Tenant $tenant, bool $ownOnly = false, string $right = 'legacy'): Builder
    {
        return $this->personalMembers($actor, $tenant, $ownOnly, $right);
    }

    public function documentSigners(Account $actor, Tenant $tenant): Builder
    {
        return $this->personalMembers($actor, $tenant, false, 'documents', true);
    }

    private function personalMembers(Account $actor, Tenant $tenant, bool $ownOnly, string $right, bool $documentSigning = false): Builder
    {
        $query = $this->activeMembers($tenant);
        if (app(OwnerSupport::class)->active()) {
            if (! ($membership = $this->membership($actor, $tenant)) || $membership->role === 'profile') {
                return $query->whereRaw('1=0');
            }
        } else {
            // Sport-role derivation never changes profile/non-profile identity. Keep this
            // gate fresh in the member query instead of rereading the entire sport role.
            $query->whereExists(function ($q) use ($actor, $tenant) {
                $q->selectRaw('1')->from('clubora.tenant_accounts as personal_membership')
                    ->join('clubora.accounts as personal_account', 'personal_account.id', '=', 'personal_membership.account_id')
                    ->where('personal_membership.tenant_id', $tenant->id)->where('personal_membership.account_id', $actor->id)
                    ->where('personal_membership.role', '<>', 'profile')->where('personal_account.active', true);
            });
        }

        return $query->whereExists(function ($q) use ($actor, $tenant, $ownOnly, $right, $documentSigning) {
            $q->selectRaw('1')->from('clubora.account_member_links as access_link')
                ->where('access_link.tenant_id', $tenant->id)->where('access_link.account_id', $actor->id)
                ->where('access_link.state', 'approved')->whereColumn('access_link.member_id', 'clubora.members.id')
                ->where(function ($q) use ($ownOnly, $right, $documentSigning) {
                    $q->where('access_link.kind', 'self');
                    if (! $ownOnly) {
                        $q->orWhere(function ($q) use ($right, $documentSigning) {
                            if ($documentSigning) app(ParentAccessPolicy::class)->scopeDocumentSigning($q, 'access_link', 'clubora.members');
                            else app(ParentAccessPolicy::class)->scope($q, 'access_link', 'clubora.members', $right);
                        });
                    }
                });
        });
    }

    public function canEnter(Account $actor, Tenant $tenant): bool
    {
        return app(PortalReadContext::class)->accessFact($actor, 'member-enter:'.$tenant->id, function () use ($actor, $tenant) {
            if (app(BackofficeReadContext::class)->tenantsFor($actor)?->contains(fn ($item) => (int) $item->id === (int) $tenant->id)) {
                return true;
            }
            if (! request()->isMethod('GET') && ! app(OwnerSupport::class)->active()) {
                // Sport-role inference only changes trainer/lead/member, never the
                // admin/office/profile gate. Check that gate and personal access
                // atomically in SQL; GET keeps its existing scoped read facts.
                $personal = $this->personalMembers($actor, $tenant, false, 'view')->selectRaw('1');
                return DB::connection('clubunio')->table('clubora.tenant_accounts as entry_membership')
                    ->join('clubora.accounts as entry_account', 'entry_account.id', '=', 'entry_membership.account_id')
                    ->where('entry_membership.tenant_id', $tenant->id)->where('entry_membership.account_id', $actor->id)
                    ->where('entry_account.active', true)->where(function ($q) use ($personal) {
                        $q->whereIn('entry_membership.role', ['admin', 'office'])
                            ->orWhere(fn ($portal) => $portal->where('entry_membership.role', '<>', 'profile')
                                ->where('entry_membership.portal_enabled', true)->whereExists($personal->toBase()));
                    })->exists();
            }
            $membership = $this->membership($actor, $tenant);
            if (! $membership || $membership->role === 'profile') {
                return false;
            }
            return in_array($membership->role, ['admin', 'office'], true)
                || ($membership->portal_enabled && $this->represented($actor, $tenant, false, 'view')->exists());
        });
    }

    public function responsibleTeams(Account $actor, Tenant $tenant): array
    {
        return app(PortalReadContext::class)->accessFact($actor, 'member-teams:'.$tenant->id, function () use ($actor, $tenant) {
            $role = $this->membership($actor, $tenant)?->role;
            if (! in_array($role, ['trainer', 'technical_lead'], true) || ! $this->canEnter($actor, $tenant)) {
                return [];
            }
            $table = $role === 'trainer' ? 'team_staff' : 'technical_leads';

            $query = DB::connection('clubunio')->table('clubora.'.$table.' as assignment')
                ->join('clubora.team_seasons as season_team', function ($join) {
                    $join->on('season_team.id', '=', 'assignment.team_season_id')->on('season_team.tenant_id', '=', 'assignment.tenant_id');
                })->join('clubora.teams as team', function ($join) {
                    $join->on('team.id', '=', 'season_team.team_id')->on('team.tenant_id', '=', 'season_team.tenant_id');
                })->where('assignment.tenant_id', $tenant->id)->where('assignment.active', true)
                ->where('season_team.active', true)->where('team.active', true)
                ->whereIn('assignment.member_id', $this->represented($actor, $tenant, true)->select('clubora.members.id'));

            return app(TrainerWebSeasonScope::class)->seasonRecords($query, $actor, $tenant, 'season_team.season_id')
                ->distinct()->pluck('assignment.team_season_id')->all();
        });
    }

    public function visibleMembers(Account $actor, Tenant $tenant, string $right = 'legacy'): Builder
    {
        if (! $this->canEnter($actor, $tenant)) {
            return $this->activeMembers($tenant)->whereRaw('1=0');
        }
        if (in_array($this->membership($actor, $tenant)->role, ['admin', 'office'], true)) {
            return Member::withoutGlobalScopes()->where('tenant_id', $tenant->id);
        }
        $teams = $this->responsibleTeams($actor, $tenant);
        $tables = $this->membership($actor, $tenant)->role === 'technical_lead' ? ['team_players', 'team_staff'] : ['team_players'];

        return $this->activeMembers($tenant)->where(function ($q) use ($actor, $tenant, $teams, $tables, $right) {
            $q->whereIn('clubora.members.id', $this->represented($actor, $tenant, false, $right)->select('clubora.members.id'));
            foreach ($tables as $table) {
                $q->orWhereIn('clubora.members.id', DB::connection('clubunio')->table('clubora.'.$table)
                    ->where('tenant_id', $tenant->id)->where('active', true)->whereIn('team_season_id', $teams)->select('member_id'));
            }
        });
    }
}
