<?php

namespace App\Console\Commands;

use App\ClubUnio\Integrations\Accounting\AccountingConnections;
use App\ClubUnio\Integrations\Accounting\AccountingFrameworkGate;
use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\ErpNextConfiguration;
use App\ClubUnio\Services\ErpNextExpenseTransferService;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use JsonException;

final class ActivateErpNextDevSite extends Command
{
    protected $signature = 'clubunio:erpnext-activate-dev-site {tenant} {actor} {--manifest=}';

    protected $description = 'Verify and activate a provisioned site for a new DEV ERPNext club';

    public function handle(): int
    {
        $tenantId = (string) $this->argument('tenant');
        $actorId = (string) $this->argument('actor');
        $manifestPath = $this->option('manifest');
        $key = getenv('CLUBUNIO_ERP_SITE_API_KEY');
        $secret = getenv('CLUBUNIO_ERP_SITE_API_SECRET');
        if (!ErpNextSites::enabled() || !config('clubunio-erpnext.enabled')
            || !ctype_digit($tenantId) || !ctype_digit($actorId)
            || !is_string($manifestPath) || !is_file($manifestPath) || !is_readable($manifestPath)
            || filesize($manifestPath) > 32768
            || !is_string($key) || !preg_match('/\A[a-f0-9]{24}\z/D', $key)
            || !is_string($secret) || !preg_match('/\A[a-f0-9]{48}\z/D', $secret)) {
            $this->error('Invalid DEV activation parameters.');

            return self::FAILURE;
        }
        try {
            $manifest = json_decode(file_get_contents($manifestPath), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::FAILURE;
        }
        $actor = Account::findOrFail((int) $actorId);
        $tenant = Tenant::where('active', true)->findOrFail((int) $tenantId);
        abort_unless(ErpNextConfiguration::canManage($actor, $tenant), 403);
        $db = DB::connection('clubunio');
        $sites = $db->table('clubora.erpnext_sites')->where('tenant_id', $tenant->id);
        $site = (clone $sites)->first();
        abort_unless($site && ($manifest['environment'] ?? null) === 'dev'
            && ($manifest['site_uuid'] ?? null) === $site->id
            && ($manifest['origin'] ?? null) === $site->origin
            && is_array($manifest['connection'] ?? null)
            && $site->origin === ErpNextSites::origin($site->id)
            && ($manifest['connection']['company'] ?? null) === $site->company
            && $site->state === 'awaiting_review', 409, trans('erpnext.errors.destination'));

        $health = Http::baseUrl($site->origin)->acceptJson()->withoutRedirecting()
            ->connectTimeout(4)->timeout(12)->withHeaders(['Authorization' => 'token '.$key.':'.$secret])
            ->get('/api/method/clubunio_accounting.sso.health');
        abort_unless($health->successful() && $health->json('message.environment') === 'dev'
            && $health->json('message.site_uuid') === $site->id && $health->json('message.company') === $site->company
            && $health->json('message.site') === parse_url($site->origin, PHP_URL_HOST)
            && $health->json('message.reference_field') === true && $health->json('message.sso') === true,
            409, trans('erpnext.errors.destination'));

        $db->transaction(function () use ($tenant, $actor, $site, $sites, $manifest, $key, $secret): void {
            $lockedTenant = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedTenant->active && $lockedTenant->accounting_provider === AccountingProvider::NONE
                && ErpNextConfiguration::canManage($actor, $lockedTenant)
                && !ErpNextInvoiceTransferService::query($tenant)->exists()
                && !ErpNextExpenseTransferService::query($tenant)->exists(), 409, trans('erpnext.errors.destination'));
            abort_unless((clone $sites)->where(['id' => $site->id, 'state' => 'awaiting_review', 'origin' => $site->origin,
                'company' => $site->company])->update(['state' => 'active', 'updated_at' => now()]) === 1, 409);
            app(ErpNextConfiguration::class)->save($actor, $lockedTenant,
                ['api_key' => $key, 'api_secret' => $secret] + $manifest['connection']);
            app(AccountingProvider::class)->choose($actor, $lockedTenant, AccountingProvider::ERPNEXT, AccountingProvider::NONE);
            if (app(AccountingFrameworkGate::class)->enabled()) {
                app(AccountingConnections::class)->adopt($actor, (int) $tenant->id, 'Activate verified isolated DEV ERPNext site');
            }
        });

        $this->info('Verified DEV ERPNext site activated for the selected club.');

        return self::SUCCESS;
    }
}
