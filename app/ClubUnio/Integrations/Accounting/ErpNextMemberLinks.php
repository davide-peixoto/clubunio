<?php

namespace App\ClubUnio\Integrations\Accounting;

use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ErpNextMemberLinks
{
    public function record(object $site, Member $member, string $kind, ?string $remoteId): void
    {
        abort_unless((int) $site->tenant_id === (int) $member->tenant_id, 409);
        $key = [
            'site_id' => $site->id,
            'tenant_id' => $member->tenant_id,
            'member_id' => $member->id,
            'kind' => $kind,
        ];
        $values = ['attempted_at' => now(), 'failed' => $remoteId === null];
        if ($remoteId !== null) {
            $previous = $this->query()->where($key)->value('remote_id');
            abort_if($previous !== null && $previous !== $remoteId, 409, trans('erpnext.errors.identity'));
            $values += ['remote_id' => $remoteId, 'confirmed_at' => now()];
        }
        $this->query()->updateOrInsert($key, $values);
    }

    public function forMember(Tenant $tenant, Member $member, string $kind): ?object
    {
        if ((int) $member->tenant_id !== (int) $tenant->id) {
            return null;
        }
        $site = app(ErpNextSites::class)->activeSite((int) $tenant->id);

        return $site ? $this->query()->where([
            'site_id' => $site->id, 'tenant_id' => $tenant->id, 'member_id' => $member->id, 'kind' => $kind,
        ])->first() : null;
    }

    public function query(): Builder
    {
        return DB::connection('clubunio')->table('clubora.erpnext_member_links');
    }
}
