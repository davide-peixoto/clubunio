<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Mobile\MobileSeasonScope;
use App\ClubUnio\Models\{Account, Member, Tenant};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\{Crypt, DB};

/** Explicit dossier-only AHV projection; no model accessor, export or list serialization. */
class MemberAhvAccess
{
    public function scope(?Account $actor, ?Tenant $tenant): Builder
    {
        $query = Member::withoutGlobalScopes()->where('tenant_id', $tenant?->id ?? -1)->whereNull('archived_at');
        if (! $actor || ! $tenant || app(OwnerSupport::class)->active()
            || request()->attributes->has('clubunio_impersonation')
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY))) return $query->whereRaw('1=0');

        // Re-read season and all role/link facts, including during a cached GET/Livewire read.
        request()->attributes->remove('mobile.current_season.'.$tenant->id.'.'.now('Europe/Zurich')->toDateString());
        $season = app(MobileSeasonScope::class)->current($tenant);
        $access = app(MemberAccessService::class);
        $own = $access->activeMembers($tenant)->whereIn('clubora.members.id', DB::connection('clubunio')->table('clubora.account_member_links')
            ->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->where('kind', 'self')->where('state', 'approved')->select('member_id'));
        $trainerTeams = DB::connection('clubunio')->table('clubora.team_staff as a')
            ->join('clubora.staff_functions as f', fn ($j) => $j->on('f.id', '=', 'a.staff_function_id')->on('f.tenant_id', '=', 'a.tenant_id'))
            ->where('a.tenant_id', $tenant->id)->where('a.active', true)->where('f.active', true)
            ->whereIn('a.member_id', (clone $own)->select('clubora.members.id'))
            ->where(fn ($q) => $q->whereIn(new Expression('upper(trim(f.code))'), MemberTeamAccessService::TRAINER_CODES)
                ->orWhereIn(new Expression('lower(trim(f.name))'), MemberTeamAccessService::TRAINER_NAMES))->select('a.team_season_id');
        $leadTeams = DB::connection('clubunio')->table('clubora.technical_leads')->where('tenant_id', $tenant->id)->where('active', true)
            ->whereIn('member_id', (clone $own)->select('clubora.members.id'))->select('team_season_id');
        $teams = DB::connection('clubunio')->table('clubora.team_seasons as ts')
            ->join('clubora.teams as t', fn ($j) => $j->on('t.id', '=', 'ts.team_id')->on('t.tenant_id', '=', 'ts.tenant_id'))
            ->where('ts.tenant_id', $tenant->id)->where('ts.season_id', $season?->id ?? -1)->where('ts.active', true)->where('t.active', true)
            ->where(fn ($q) => $q->whereIn('ts.id', $trainerTeams)->orWhereIn('ts.id', $leadTeams))->select('ts.id');
        $teamMembers = $access->activeMembers($tenant)->where(function ($q) use ($tenant, $teams) {
            foreach (['team_players', 'team_staff'] as $i => $table) {
                $method = $i === 0 ? 'whereIn' : 'orWhereIn';
                $q->$method('clubora.members.id', DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id', $tenant->id)
                    ->where('active', true)->whereIn('team_season_id', clone $teams)->select('member_id'));
            }
        });
        $personal = $access->represented($actor, $tenant, false, 'view')->select('clubora.members.id');

        return $query->whereExists(function ($q) use ($actor, $tenant, $personal, $teamMembers) {
            $q->selectRaw('1')->from('clubora.tenant_accounts as ahv_membership')
                ->join('clubora.accounts as ahv_account', 'ahv_account.id', '=', 'ahv_membership.account_id')
                ->where('ahv_membership.tenant_id', $tenant->id)->where('ahv_membership.account_id', $actor->id)
                ->where('ahv_account.active', true)->where('ahv_account.api_only', false)
                ->where(function ($q) use ($tenant, $personal, $teamMembers) {
                    $q->whereIn('ahv_membership.role', ['admin', 'office'])
                        ->orWhere(function ($q) use ($tenant) {
                            $q->where('ahv_membership.role', 'profile')->whereExists(function ($p) use ($tenant) {
                                $p->selectRaw('1')->from('clubora.access_profiles as ahv_profile')
                                    ->join('clubora.account_roles as ahv_role', fn ($j) => $j->where('ahv_role.code', 'profile')->where('ahv_role.active', true))
                                    ->where('ahv_profile.tenant_id', $tenant->id)->whereColumn('ahv_profile.id', 'ahv_membership.access_profile_id')
                                    ->where('ahv_profile.active', true)->whereRaw('ahv_profile.permissions::jsonb @> ?::jsonb', ['["members.view"]']);
                            });
                        })->orWhere(function ($q) use ($personal, $teamMembers) {
                            $q->where('ahv_membership.role', '<>', 'profile')->where('ahv_membership.portal_enabled', true)
                                ->where(fn ($q) => $q->whereIn('clubora.members.id', $personal)->orWhereIn('clubora.members.id', $teamMembers->select('clubora.members.id')));
                        });
                });
        });
    }

    public function readableIds(?Account $actor, ?Tenant $tenant, array $ids): array
    {
        return $this->scope($actor, $tenant)->whereIn('clubora.members.id', array_slice($ids, 0, 100))->pluck('clubora.members.id')->all();
    }

    public function values(?Account $actor, ?Tenant $tenant, array $ids): array
    {
        $values = [];
        foreach ($this->scope($actor, $tenant)->whereIn('clubora.members.id', array_slice($ids, 0, 100))->get(['id', 'ahv_encrypted']) as $member) {
            $values[$member->id] = self::decrypt($member->ahv_encrypted);
        }
        return $values;
    }

    public function dossier(Account $actor, Tenant $tenant, int $id): array
    {
        $member = $this->scope($actor, $tenant)->whereKey($id)->firstOrFail();
        return ['member' => $member, 'ahv' => self::decrypt($member->ahv_encrypted)];
    }

    public static function decrypt(?string $encrypted): ?string
    {
        try { return self::number($encrypted); }
        catch (\Illuminate\Contracts\Encryption\DecryptException) { return trans('association.unreadable'); }
    }

    public static function number(?string $encrypted): ?string
    {
        if (trim((string) $encrypted) === '') return null;
        $plain = trim(Crypt::decryptString($encrypted));
        $digits = preg_replace('/\D/', '', $plain);
        return preg_match('/^756[0-9]{10}$/D', $digits) ? substr($digits, 0, 3).'.'.substr($digits, 3, 4).'.'.substr($digits, 7, 4).'.'.substr($digits, 11) : $plain;
    }
}
