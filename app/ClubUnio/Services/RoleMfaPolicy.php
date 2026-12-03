<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Account-wide maximum: mobile tokens can select several tenants after login. */
final class RoleMfaPolicy
{
    public const PROTECTED_ROLES = ['admin', 'office', 'technical_lead'];

    public function enabled(): bool
    {
        return config('clubunio-role-mfa.enabled') === true;
    }

    public function mandatory(Account $actor): bool
    {
        if (! $actor->active || $actor->api_only) {
            return false;
        }
        $db = DB::connection('clubunio');
        if ($db->table('clubora.platform_admins')->where('account_id', $actor->id)->where('active', true)->exists()) {
            return true;
        }
        if (app(StoreReviewMfaException::class)->allows($actor)) return false;
        if ($db->table('clubora.tenant_accounts')->where('account_id', $actor->id)->whereIn('role', self::PROTECTED_ROLES)->exists()) return true;
        if (! Schema::connection('clubunio')->hasTable('clubora.technical_leads')) {
            return false;
        }
        $own = $db->table('clubora.account_member_links as own_link')
            ->join('clubora.tenant_accounts as membership', fn ($join) => $join
                ->on('membership.account_id', 'own_link.account_id')->on('membership.tenant_id', 'own_link.tenant_id'))
            ->where('own_link.account_id', $actor->id)->where('own_link.kind', 'self')->where('own_link.state', 'approved')
            ->whereIn('own_link.member_id', app(MemberAccessService::class)->currentMembers()->select('clubora.members.id'));

        // Do not reuse request-local role projections after an administrator changes a role.
        return $db->table('clubora.technical_leads as lead')
            ->join('clubora.team_seasons as ts', fn ($join) => $join->on('ts.id', 'lead.team_season_id')->on('ts.tenant_id', 'lead.tenant_id'))
            ->join('clubora.teams as team', fn ($join) => $join->on('team.id', 'ts.team_id')->on('team.tenant_id', 'ts.tenant_id'))
            ->join('clubora.seasons as season', fn ($join) => $join->on('season.id', 'ts.season_id')->on('season.tenant_id', 'ts.tenant_id'))
            ->where('lead.active', true)->where('ts.active', true)->where('team.active', true)->where('season.active', true)
            ->where(fn ($query) => $query->whereNull('season.starts_on')->orWhereDate('season.starts_on', '<=', now('Europe/Zurich')->toDateString()))
            ->where(fn ($query) => $query->whereNull('season.ends_on')->orWhereDate('season.ends_on', '>=', now('Europe/Zurich')->toDateString()))
            ->whereExists(fn ($query) => $query->selectRaw('1')->fromSub($own->select('own_link.tenant_id', 'own_link.member_id'), 'represented')
                ->whereColumn('represented.tenant_id', 'lead.tenant_id')->whereColumn('represented.member_id', 'lead.member_id'))
            ->exists();
    }
}
