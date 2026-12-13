<?php

namespace App\Console\Commands;

use App\ClubUnio\Integrations\Accounting\ErpNextSiteLifecycle;
use App\ClubUnio\Integrations\Accounting\ErpNextSiteRequests;
use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\ErpNextConfiguration;
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Throwable;

final class ProvisionErpNextDevSite extends Command
{
    protected $signature = 'clubunio:erpnext-provision-dev {--tenant=}';

    protected $description = 'Work one eligible request for an isolated DEV ERPNext site';

    public function handle(ErpNextSiteRequests $requests, ErpNextSiteLifecycle $lifecycle, ErpNextSites $sites): int
    {
        $tenantId = $this->option('tenant');
        if (!ErpNextSiteRequests::enabled() || ($tenantId !== null && !preg_match('/\A[1-9][0-9]{0,17}\z/D', $tenantId))) {
            return self::FAILURE;
        }
        $row = $requests->claim($tenantId === null ? null : (int) $tenantId);
        if ($row === null) {
            return self::SUCCESS;
        }

        $failure = 'binding_conflict';
        try {
            $club = Tenant::findOrFail($row->tenant_id);
            $admin = Account::findOrFail($row->admin_id);
            $job = json_decode($row->payload, true, 16, JSON_THROW_ON_ERROR);
            $requester = Account::findOrFail($job['requested_by']);
            app(PlatformAdministrationService::class)->authorize($requester);
            abort_unless($sites->role($admin, $club) === 'admin', 403);
            $site = DB::connection('clubunio')->table('clubora.erpnext_sites')->where('tenant_id', $club->id)->first();
            abort_if($site !== null && $site->id !== $row->id, 409);
            if ($site?->state === 'active') {
                // Recover a process interrupted after its activation transaction committed.
                app(ErpNextConfiguration::class)->verifiedConnection($club);
                abort_unless($club->accounting_provider === AccountingProvider::ERPNEXT, 409);
            } else {
                abort_unless($club->accounting_provider === AccountingProvider::NONE
                    && ($site === null || $site->state === 'awaiting_review'), 409);
                $failure = 'operator_unavailable';
                $result = Process::timeout(1800)->input(json_encode($job['request'], JSON_THROW_ON_ERROR))
                    ->run(['/usr/local/libexec/clubunio-erpnext-dev-prepare']);
                abort_unless($result->successful() && strlen($result->output()) <= 32768, 503);
                $prepared = json_decode($result->output(), true, 16, JSON_THROW_ON_ERROR);
                $manifest = $prepared['manifest'] ?? null;
                abort_unless(is_array($manifest) && ($manifest['site_uuid'] ?? null) === $row->id
                    && ($manifest['company'] ?? null) === $job['request']['legal_name']
                    && is_string($prepared['authorization_bearer'] ?? null)
                    && is_string($prepared['api_key'] ?? null) && is_string($prepared['api_secret'] ?? null), 409);
                $failure = 'activation_unverified';
                abort_unless($lifecycle->register((int) $club->id, $manifest, $prepared['authorization_bearer']), 409);
                $lifecycle->activate($club, $admin, $manifest, $prepared['api_key'], $prepared['api_secret'], $requester);
            }
        } catch (Throwable) {
            // Child stderr and HTTP details may contain provisioning or identity credentials.
            $requests->finish($row, $failure);
            $this->error("DEV ERPNext request {$row->id} will retry ({$failure}).");

            return self::FAILURE;
        }
        if (!$requests->finish($row, null)) {
            return self::FAILURE;
        }
        $this->info("DEV ERPNext request {$row->id} is complete.");

        return self::SUCCESS;
    }
}
