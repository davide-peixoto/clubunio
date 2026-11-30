<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{MemberFunction, Tenant};

/** Minimal organisation projection; never serializes member or dossier models. */
final class WebsiteOrganisationData
{
    public function query(Tenant $tenant)
    {
        return MemberFunction::where('tenant_id', $tenant->id)->where('active', true)
            ->whereIn('member_id', app(MemberAccessService::class)->activeMembers($tenant)->select('id'))
            ->whereHas('clubFunction', fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true))
            ->with(['member' => fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenant->id)->select('id', 'first_name', 'last_name'),
                'clubFunction' => fn ($q) => $q->where('tenant_id', $tenant->id)->select('id', 'legacy_id', 'name', 'is_board')]);
    }

    public function row(MemberFunction $row): array
    {
        return ['id' => $row->id, 'name' => trim($row->member->first_name.' '.$row->member->last_name),
            'function_id' => $row->clubFunction->id, 'legacy_function_id' => $row->clubFunction->legacy_id,
            'role' => $row->clubFunction->name, 'is_board' => (bool) $row->clubFunction->is_board];
    }
}
