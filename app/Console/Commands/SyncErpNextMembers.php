<?php

namespace App\Console\Commands;

use App\ClubUnio\Integrations\Accounting\ErpNextMemberLinks;
use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\ErpNextMemberSyncService;
use App\ClubUnio\Services\MemberAccessService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class SyncErpNextMembers extends Command
{
    protected $signature = 'clubunio:erpnext-sync-members {tenant?} {--limit=20}';

    protected $description = 'Synchronize a bounded batch of active club members on a managed DEV ERPNext site';

    public function handle(ErpNextSites $sites, ErpNextMemberLinks $links, MemberAccessService $access, ErpNextMemberSyncService $sync): int
    {
        if (!ErpNextSites::enabled() || !config('clubunio-erpnext.enabled')) {
            return self::FAILURE;
        }
        $tenantId = $this->argument('tenant');
        $tenants = Tenant::where('accounting_provider', AccountingProvider::ERPNEXT)
            ->whereIn('id', DB::connection('clubunio')->table('clubora.erpnext_sites')->where('state', 'active')->select('tenant_id'));
        if ($tenantId !== null) {
            $tenants->whereKey($tenantId);
        }
        $managed = 0;
        $failedSites = 0;
        foreach ($tenants->lazyById() as $tenant) {
            $site = $sites->activeSite((int) $tenant->id);
            if (!$site) {
                continue;
            }
            $managed++;
            $failedSites += $this->syncTenant($tenant, $site, $links, $access, $sync);
        }

        return $failedSites || ($tenantId !== null && !$managed) ? self::FAILURE : self::SUCCESS;
    }

    private function syncTenant(Tenant $tenant, object $site, ErpNextMemberLinks $links, MemberAccessService $access, ErpNextMemberSyncService $sync): int
    {
        $attempts = $links->query()->where(['site_id' => $site->id, 'tenant_id' => $tenant->id, 'kind' => 'Customer'])
            ->select(['member_id', 'attempted_at', 'failed']);
        $members = $access->activeMembers($tenant)
            ->leftJoinSub($attempts, 'erp_attempts', 'erp_attempts.member_id', '=', 'clubora.members.id')
            ->where(fn ($query) => $query->whereNull('erp_attempts.attempted_at')
                ->orWhere('erp_attempts.attempted_at', '<=', now()->subHours(6))
                ->orWhere(fn ($retry) => $retry->where('erp_attempts.failed', true)
                    ->where('erp_attempts.attempted_at', '<=', now()->subMinutes(15))))
            ->orderByRaw('CASE WHEN erp_attempts.attempted_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('erp_attempts.attempted_at')->orderBy('clubora.members.id')
            ->limit(max(1, min(50, (int) $this->option('limit'))))
            ->get(['clubora.members.id', 'clubora.members.tenant_id']);

        $confirmed = 0;
        $failed = 0;
        foreach ($members as $member) {
            try {
                $confirmed += (int) $sync->syncActiveCustomer($tenant, $site->id, (int) $member->id);
            } catch (HttpExceptionInterface) {
                $links->record($site, $member, 'Customer', null);
                $failed++;
            }
        }
        $this->line("Tenant {$tenant->id}: confirmed {$confirmed}; failed {$failed}");

        return $failed > 0 ? 1 : 0;
    }
}
