<?php

namespace App\ClubUnio\Api\Modules;

use App\ClubUnio\Api\ApiContext;
use App\ClubUnio\Models\{Member, MemberRepresentative};
use App\ClubUnio\Services\{BackofficeReadContext, RepresentativeService};

/** Read adapter only. Grant mutations require a separately reviewed permission contract. */
final class RepresentativePrivateApi
{
    public function dossier(ApiContext $context, int $memberId): array
    {
        abort_unless(app(RepresentativeService::class)->enabled($context->tenant), 503);
        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($context, $memberId) {
            $context->authorize('members:read', 'members', 'view');
            Member::withoutGlobalScopes()->where('tenant_id', $context->tenant->id)->whereNull('archived_at')->findOrFail($memberId);
            return ['member_id' => $memberId, 'representatives' => MemberRepresentative::where('tenant_id', $context->tenant->id)
                ->where('member_id', $memberId)->with(['contact', 'relationType'])->orderBy('id')->get()->toArray(),
                'relations' => app(RepresentativeService::class)->relationOptions($context->tenant)];
        });
    }
}
