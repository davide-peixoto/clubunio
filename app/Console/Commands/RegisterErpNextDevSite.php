<?php

namespace App\Console\Commands;

use App\ClubUnio\Integrations\Accounting\ErpNextSiteLifecycle;
use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use Illuminate\Console\Command;
use JsonException;

final class RegisterErpNextDevSite extends Command
{
    protected $signature = 'clubunio:erpnext-register-dev-site {tenant} {--manifest=}';

    protected $description = 'Register a provisioned DEV site for review without changing its accounting provider';

    public function handle(ErpNextSiteLifecycle $lifecycle): int
    {
        if (!ErpNextSites::enabled()) {
            return self::FAILURE;
        }
        $secret = getenv('CLUBUNIO_ERP_SITE_AUTHORIZATION_SECRET');
        $path = $this->option('manifest');
        $tenantId = $this->argument('tenant');
        if (!is_string($secret) || !preg_match('/\A[0-9a-f]{64}\z/D', $secret)
            || !ctype_digit((string) $tenantId) || !is_string($path) || !is_readable($path)
            || filesize($path) > 32768) {
            $this->error('Invalid local manifest, tenant ID or authorization secret.');

            return self::FAILURE;
        }
        try {
            $manifest = json_decode(file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::FAILURE;
        }
        if (!is_array($manifest) || !$lifecycle->register((int) $tenantId, $manifest, $secret)) {
            $this->error('Invalid DEV manifest or conflicting site binding.');

            return self::FAILURE;
        }
        $this->info('DEV site registered for review.');

        return self::SUCCESS;
    }
}
