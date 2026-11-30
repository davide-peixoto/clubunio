<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Member, MemberRepresentative};
use App\ClubUnio\Services\{MemberBillingRecipientService, RepresentativeService};
use Illuminate\Http\Request;

/** Route registration remains with the central integration owner. */
final class MobileRepresentativesController
{
    private function context(Request $request): array
    {
        $actor = $request->attributes->get('mobile.actor');
        $tenant = $request->attributes->get('mobile.tenant');
        abort_unless($actor && $tenant, 401);
        $member = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNull('archived_at')->findOrFail((int) $request->route('member'));
        app(RepresentativeService::class)->authorize($actor, $tenant, $member);
        return [$actor, $tenant, $member];
    }

    public function index(Request $request)
    {
        [, $tenant, $member] = $this->context($request);
        return response()->json(['data' => ['Representatives' => MemberRepresentative::where('tenant_id', $tenant->id)
            ->where('member_id', $member->id)->with(['contact', 'relationType'])->orderBy('id')->get()->toArray(),
            'Relations' => app(RepresentativeService::class)->relationOptions($tenant), 'CanManage' => true,
            'BillingRecipient' => ['selection' => app(MemberBillingRecipientService::class)->selection($member),
                'options' => app(MemberBillingRecipientService::class)->options($member),
                'version' => app(MemberBillingRecipientService::class)->version($member)]]])
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request)
    {
        [$actor, $tenant, $member] = $this->context($request);
        $id = $request->route('representative');
        app(RepresentativeService::class)->save($actor, $tenant, $member, $id === null ? null : (int) $id, $request->all(),
            fn () => app(MobileSessions::class)->authenticate($request));
        return $this->index($request);
    }

    public function billing(Request $request)
    {
        [$actor, $tenant, $member] = $this->context($request);
        app(MemberBillingRecipientService::class)->save($actor, $tenant, $member->id, $request->all(),
            fn () => app(MobileSessions::class)->authenticate($request));
        return $this->index($request);
    }
}
