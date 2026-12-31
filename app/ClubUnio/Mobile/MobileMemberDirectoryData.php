<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, Member, MemberChangeRequest, Tenant};
use App\ClubUnio\Services\{MemberAccessService, MemberChangeService, MobileModuleSettings, ModulePermissionService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MobileMemberDirectoryData
{
    public function index(Request $request, Account $actor, Tenant $tenant): array
    {
        $data = $request->validate(['q' => 'nullable|string|max:120', 'start' => 'nullable|integer|min:0|max:100000', 'recperpage' => 'nullable|integer|min:1|max:50']);
        app(MobileAccess::class)->enter($actor, $tenant);
        $access = app(MemberAccessService::class);
        $personalIds = null;
        if (app(ModulePermissionService::class)->allows($actor, $tenant, 'members', 'view')) {
            $query = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id);
        } else {
            $query = $access->represented($actor, $tenant, false, 'view');
            if ($access->membership($actor, $tenant)?->role === 'technical_lead'
                && in_array('Teams', app(MobileModuleSettings::class)->visibleKeys($actor, $tenant), true)) {
                $teams = DB::connection('clubunio')->table('clubora.team_seasons')
                    ->where('tenant_id', $tenant->id)->whereIn('id', $access->responsibleTeams($actor, $tenant));
                $teamIds = app(MobileSeasonScope::class)->teams($teams, $tenant)->pluck('id');
                if ($teamIds->isNotEmpty()) {
                    $personalIds = $query->pluck('id')->flip();
                    // Start from members so that multiple assignments never duplicate rows or counts.
                    $query = $access->activeMembers($tenant)->where(function ($scope) use ($tenant, $personalIds, $teamIds) {
                        $scope->whereIn('id', $personalIds->keys());
                        foreach (['team_players', 'team_staff'] as $table) {
                            $scope->orWhereIn('id', DB::connection('clubunio')->table('clubora.'.$table)
                                ->where('tenant_id', $tenant->id)->where('active', true)
                                ->whereIn('team_season_id', $teamIds)->select('member_id'));
                        }
                    });
                }
            }
        }
        $search = trim($data['q'] ?? '');
        if ($search !== '') {
            // Literal search: wildcard characters must not broaden the requested name.
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(fn ($q) => $q->where('first_name', 'ilike', $pattern)->orWhere('last_name', 'ilike', $pattern)
                ->orWhereRaw("concat_ws(' ', first_name, last_name) ilike ?", [$pattern])
                ->orWhereRaw("concat_ws(' ', last_name, first_name) ilike ?", [$pattern]));
        }
        $total = (clone $query)->count();
        $rows = $query->with(['status' => fn ($q) => $q->where('tenant_id', $tenant->id),
                'type' => fn ($q) => $q->where('tenant_id', $tenant->id)])->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->offset($data['start'] ?? 0)->limit($data['recperpage'] ?? 20)->get(['id', 'first_name', 'last_name', 'email', 'mobile', 'city', 'status_id', 'type_id']);
        $pending=\Illuminate\Support\Facades\DB::connection('clubunio')->table('clubora.account_member_links')->where('tenant_id',$tenant->id)
            ->where('account_id',$actor->id)->where('state','pending')->where('kind','parent')->count();
        return ['Members' => $rows->map(fn ($member) => $personalIds !== null && !$personalIds->has($member->id)
            ? ['MitgliederID' => (int) $member->id, 'Vorname' => $member->first_name,
                'Nachname' => $member->last_name, 'CanOpenDossier' => true]
            : ['MitgliederID' => (int) $member->id,
            'Vorname' => $member->first_name, 'Nachname' => $member->last_name, 'Email' => $member->email,
                'Mobile' => $member->mobile, 'Ort' => $member->city,
                'Status' => $member->status?->id, 'StatusText' => $member->status?->name,
                'MitgliederArt' => $member->type?->id, 'MitgliederartText' => $member->type?->name, 'CanOpenDossier' => true])->all(), 'totalRecordCount' => $total,
            'CanReviewChangeRequests' => app(ModulePermissionService::class)->allows($actor, $tenant, 'member_changes', 'view'),
            'PendingParentLinks'=>(int)$pending];
    }
    public function changes(Request $request, Account $actor, Tenant $tenant): array
    {
        $scope = app(MobileMemberData::class)->scope($actor, $tenant);
        $permissions = app(ModulePermissionService::class); $permissions->authorize($actor, $tenant, 'member_changes', 'view');
        $d = $request->validate(['status' => 'nullable|in:OFFEN,GENEHMIGT,ABGELEHNT,ZURUECKGEZOGEN',
            'start' => 'nullable|integer|min:0|max:100000', 'recperpage' => 'nullable|integer|min:1|max:100']);
        $query = MemberChangeRequest::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereIn('member_id', $scope->select('clubora.members.id'));
        if (!empty($d['status'])) { $query->where('state', array_search($d['status'], MobileMemberData::STATES, true)); }
        $total = (clone $query)->count(); $approve = $permissions->allows($actor, $tenant, 'member_changes', 'approve');
        $update = $permissions->allows($actor, $tenant, 'members', 'update');
        $rows = $query->with(['requester', 'member' => fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenant->id)])
            ->orderByDesc('id')->offset($d['start'] ?? 0)->limit($d['recperpage'] ?? 20)->get();
        return ['requests' => $rows->map(fn ($change) => ['AenderungsantragID' => (int) $change->id, 'MitgliederID' => (int) $change->member_id,
            'Revision' => (int) $change->revision, 'Mitglied' => trim($change->member->first_name.' '.$change->member->last_name),
            'Status' => MobileMemberData::STATES[$change->state], 'CreatedAt' => $change->created_at?->toIso8601String(),
            'AntragstellerUsername' => $change->requester?->display_name, 'EntscheidAm' => $change->reviewed_at?->toIso8601String(),
            'EntscheidBegruendung' => $change->decision_note, 'CanApprove' => $approve && $update && $change->state === 'pending',
            'CanReject' => $approve && $change->state === 'pending',
            'Aenderungen' => array_map(fn ($comparison) => ['field' => $comparison['field'], 'old' => $comparison['before'], 'new' => $comparison['after']],
                app(MemberChangeService::class)->comparison($change, $tenant))])->all(), 'totalRecordCount' => $total];
    }
}
