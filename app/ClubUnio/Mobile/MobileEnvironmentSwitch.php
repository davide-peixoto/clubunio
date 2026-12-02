<?php
namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\TenantDomainService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** UI capability only. Never authorizes sessions in another environment. */
final class MobileEnvironmentSwitch
{
    public function tenants(Request $request, Account $actor): array
    {
        if (!$actor->active || $actor->api_only) return [];
        $bound=app(TenantDomainService::class)->resolve($request);
        return DB::connection('clubunio')->table('clubora.tenant_accounts')
            ->where('account_id',$actor->id)->whereIn('role',['admin','office'])
            ->when($bound,fn($q)=>$q->where('tenant_id',$bound->id))
            ->orderBy('tenant_id')->distinct()->pluck('tenant_id')
            ->map(fn($id)=>(int)$id)->all();
    }
}
