<?php

namespace App\Console\Commands;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use JsonException;

final class RegisterErpNextDevSite extends Command
{
    protected $signature = 'clubunio:erpnext-register-dev-site {tenant} {--manifest=}';

    protected $description = 'Register a provisioned DEV site for review without changing its accounting provider';

    public function handle(): int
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
        if (!is_array($manifest)) {
            return self::FAILURE;
        }
        $validator = Validator::make($manifest, [
            'environment' => ['required', 'in:dev'],
            'site_uuid' => ['required', 'uuid'],
            'origin' => ['required', 'string', 'max:255'],
            'company' => ['required', 'string', 'max:140'],
            'template_version' => ['required', 'in:ch-club-v1'],
            'state' => ['required', 'in:awaiting_review'],
        ]);
        if ($validator->fails()) {
            $this->error('Invalid DEV provisioning manifest.');

            return self::FAILURE;
        }
        $data = $validator->validated();
        if ($data['site_uuid'] !== strtolower($data['site_uuid'])
            || $data['origin'] !== ErpNextSites::origin($data['site_uuid'])) {
            return self::FAILURE;
        }

        $db = DB::connection('clubunio');
        $matched = $db->transaction(function () use ($db, $tenantId, $data, $secret): bool {
            $tenant = Tenant::whereKey((int) $tenantId)->where('active', true)->lockForUpdate()->first();
            if (!$tenant) {
                return false;
            }
            $row = [
                'id' => $data['site_uuid'],
                'tenant_id' => (int) $tenant->id,
                'origin' => $data['origin'],
                'company' => $data['company'],
                'template_version' => $data['template_version'],
                'authorization_hash' => hash('sha256', $secret),
            ];
            $table = $db->table('clubora.erpnext_sites');
            $existing = (clone $table)->where(fn ($q) => $q->where('tenant_id', $tenant->id)
                ->orWhere('id', $data['site_uuid']))->get();
            if ($existing->isNotEmpty()) {
                return $existing->count() === 1
                    && array_intersect_key((array) $existing->first(), $row) == $row;
            }
            $table->insert($row + ['state' => 'awaiting_review', 'created_at' => now(), 'updated_at' => now()]);

            return true;
        });

        if (!$matched) {
            $this->error('DEV site registration conflicted with an existing binding.');

            return self::FAILURE;
        }
        $this->info('DEV site registered for review.');

        return self::SUCCESS;
    }
}
