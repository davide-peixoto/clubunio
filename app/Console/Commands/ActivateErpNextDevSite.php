<?php

namespace App\Console\Commands;

use App\ClubUnio\Integrations\Accounting\ErpNextSiteLifecycle;
use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Illuminate\Console\Command;
use JsonException;

final class ActivateErpNextDevSite extends Command
{
    protected $signature = 'clubunio:erpnext-activate-dev-site {tenant} {actor} {--manifest=}';

    protected $description = 'Verify and activate a provisioned site for a new DEV ERPNext club';

    public function handle(ErpNextSiteLifecycle $lifecycle): int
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
        if (!is_array($manifest)) {
            return self::FAILURE;
        }

        $lifecycle->activate(Tenant::findOrFail((int) $tenantId), Account::findOrFail((int) $actorId), $manifest, $key, $secret);
        $this->info('Verified DEV ERPNext site activated for the selected club.');

        return self::SUCCESS;
    }
}
