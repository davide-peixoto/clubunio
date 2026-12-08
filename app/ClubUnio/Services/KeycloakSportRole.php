<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Mobile\MobileSeasonScope;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

final class KeycloakSportRole
{
    /** One fresh statement for account, membership and issuer binding; no write-side cache. */
    public function freshMembership(Account $account, Tenant $tenant): ?object
    {
        $db = DB::connection('clubunio');
        $query = $db->table('clubora.tenant_accounts as membership')
            ->join('clubora.accounts as account', 'account.id', '=', 'membership.account_id')
            ->where('membership.tenant_id', $tenant->id)->where('membership.account_id', $account->id)
            ->where('account.active', true)->select('membership.*');
        $automatic = app(AutomaticClubIdentity::class)->enabled($tenant);
        $invites = (bool) config('clubunio-verein-oidc.invites_enabled') || $automatic;
        if ($invites) {
            $linked = $db->table('clubora.keycloak_account_links')->where('issuer', config('clubunio-verein-oidc.issuer'))
                ->whereColumn('account_id', 'membership.account_id');
            $query->selectRaw('case when exists('.$linked->selectRaw('1')->toSql().') then 1 else 0 end as clubunio_oidc_linked', $linked->getBindings());
        }
        $membership = $query->first();
        if (! $membership) {
            return null;
        }
        $linked = (int) ($membership->clubunio_oidc_linked ?? 0) === 1;
        unset($membership->clubunio_oidc_linked);

        return $invites && $linked && in_array($membership->role, ['trainer', 'technical_lead', 'member'], true)
            ? $this->assignedRole($account, $tenant, $membership) : $membership;
    }

    public function effective(Account $account, Tenant $tenant, object $membership): object
    {
        $automatic = app(AutomaticClubIdentity::class)->enabled($tenant);
        if ((! config('clubunio-verein-oidc.invites_enabled') && !$automatic)
            || ! in_array($membership->role, ['trainer', 'technical_lead', 'member'], true)) {
            return $membership;
        }
        $db = DB::connection('clubunio');
        if (! $db->table('clubora.keycloak_account_links')->where('issuer', config('clubunio-verein-oidc.issuer'))
            ->where('account_id', $account->id)->exists()) {
            return $membership;
        }

        return $this->assignedRole($account, $tenant, $membership);
    }

    private function assignedRole(Account $account, Tenant $tenant, object $membership): object
    {
        $db = DB::connection('clubunio');
        $own = app(MemberAccessService::class)->activeMembers($tenant)
            ->whereIn('clubora.members.id', $db->table('clubora.account_member_links')->where('tenant_id', $tenant->id)
                ->where('account_id', $account->id)->where('kind', 'self')->where('state', 'approved')->select('member_id'))
            ->select('clubora.members.id');
        $assigned = fn (string $table) => app(MobileSeasonScope::class)->teams(
            $db->table('clubora.'.$table.' as assignment')
                ->join('clubora.team_seasons as ts', fn ($j) => $j->on('ts.id', 'assignment.team_season_id')->on('ts.tenant_id', 'assignment.tenant_id'))
                ->join('clubora.teams as t', fn ($j) => $j->on('t.id', 'ts.team_id')->on('t.tenant_id', 'ts.tenant_id'))
                ->where('assignment.tenant_id', $tenant->id)->where('assignment.active', true)
                ->where('ts.active', true)->where('t.active', true)->whereIn('assignment.member_id', $own),
            $tenant, 'ts.season_id',
        );
        $trainer = $assigned('team_staff')
            ->join('clubora.staff_functions as sf', fn ($j) => $j->on('sf.id', 'assignment.staff_function_id')->on('sf.tenant_id', 'assignment.tenant_id'))
            ->where('sf.active', true)->where(fn ($q) => $q
            ->whereIn(new Expression('upper(trim(sf.code))'), MemberTeamAccessService::TRAINER_CODES)
            ->orWhereIn(new Expression('lower(trim(sf.name))'), MemberTeamAccessService::TRAINER_NAMES))->selectRaw('1');
        $lead = $assigned('technical_leads')->selectRaw('1');
        $role = $db->selectOne('select case when exists('.$lead->toSql().') then ? when exists('.$trainer->toSql().') then ? else ? end as role',
            [...$lead->getBindings(), 'technical_lead', ...$trainer->getBindings(), 'trainer', 'member']);
        $result = clone $membership;
        $result->role = $role->role;

        return $result;
    }
}
