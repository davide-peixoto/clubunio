<?php

namespace App\ClubUnio\Integrations\Accounting;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\ErpNextConfiguration;
use App\ClubUnio\Services\ErpNextExpenseTransferService;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

final class ErpNextSiteLifecycle
{
    public function register(int $tenantId, array $manifest, string $authorizationBearer): bool
    {
        if (!ErpNextSites::enabled() || !preg_match('/\A[0-9a-f]{64}\z/D', $authorizationBearer)) {
            return false;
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
            return false;
        }
        $data = $validator->validated();
        if ($data['site_uuid'] !== strtolower($data['site_uuid'])
            || $data['origin'] !== ErpNextSites::origin($data['site_uuid'])) {
            return false;
        }

        $db = DB::connection('clubunio');

        return $db->transaction(function () use ($db, $tenantId, $data, $authorizationBearer): bool {
            $tenant = Tenant::whereKey($tenantId)->lockForUpdate()->first();
            if (!$tenant) {
                return false;
            }
            $row = [
                'id' => $data['site_uuid'],
                'tenant_id' => (int) $tenant->id,
                'origin' => $data['origin'],
                'company' => $data['company'],
                'template_version' => $data['template_version'],
                'authorization_hash' => hash('sha256', $authorizationBearer),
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
    }

    public function activate(Tenant $tenant, Account $actor, array $manifest, string $key, string $secret, ?Account $requester = null): void
    {
        abort_unless(ErpNextSites::enabled() && config('clubunio-erpnext.enabled')
            && preg_match('/\A[a-f0-9]{24}\z/D', $key) && preg_match('/\A[a-f0-9]{48}\z/D', $secret), 422);
        abort_unless(ErpNextConfiguration::canManage($actor, $tenant), 403);
        $db = DB::connection('clubunio');
        $sites = $db->table('clubora.erpnext_sites')->where('tenant_id', $tenant->id);
        $site = (clone $sites)->first();
        abort_unless($site && ($manifest['environment'] ?? null) === 'dev'
            && ($manifest['site_uuid'] ?? null) === $site->id
            && ($manifest['origin'] ?? null) === $site->origin
            && is_array($manifest['connection'] ?? null)
            && $site->origin === ErpNextSites::origin($site->id)
            && ($manifest['connection']['company'] ?? null) === $site->company,
            409, trans('erpnext.errors.destination'));

        if ($site->state === 'active') {
            $connection = app(ErpNextConfiguration::class)->verifiedConnection($tenant);
            abort_unless(AccountingProvider::current($tenant) === AccountingProvider::ERPNEXT
                && hash_equals($connection['api_key'], $key) && hash_equals($connection['api_secret'], $secret),
                409, trans('erpnext.errors.destination'));

            return;
        }
        abort_unless($site->state === 'awaiting_review', 409, trans('erpnext.errors.destination'));

        $health = Http::baseUrl($site->origin)->acceptJson()->withoutRedirecting()
            ->connectTimeout(4)->timeout(12)->withHeaders(['Authorization' => 'token '.$key.':'.$secret])
            ->get('/api/method/clubunio_accounting.sso.health');
        abort_unless($health->successful() && $health->json('message.environment') === 'dev'
            && $health->json('message.site_uuid') === $site->id && $health->json('message.company') === $site->company
            && $health->json('message.site') === parse_url($site->origin, PHP_URL_HOST)
            && $health->json('message.reference_field') === true && $health->json('message.sso') === true,
            409, trans('erpnext.errors.destination'));

        $db->transaction(function () use ($tenant, $actor, $site, $sites, $manifest, $key, $secret, $requester): void {
            if ($requester !== null) {
                app(PlatformAdministrationService::class)->authorize($requester, true);
            }
            $lockedTenant = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedTenant->accounting_provider === AccountingProvider::NONE
                && ErpNextConfiguration::canManage($actor, $lockedTenant)
                && !ErpNextInvoiceTransferService::query($tenant)->exists()
                && !ErpNextExpenseTransferService::query($tenant)->exists(), 409, trans('erpnext.errors.destination'));
            abort_unless((clone $sites)->where(['id' => $site->id, 'state' => 'awaiting_review', 'origin' => $site->origin,
                'company' => $site->company])->update(['state' => 'active', 'updated_at' => now()]) === 1, 409);
            app(ErpNextConfiguration::class)->save($actor, $lockedTenant,
                ['api_key' => $key, 'api_secret' => $secret] + $manifest['connection']);
            app(AccountingProvider::class)->choose($actor, $lockedTenant, AccountingProvider::ERPNEXT, AccountingProvider::NONE);
            if (app(AccountingFrameworkGate::class)->enabled()) {
                app(AccountingConnections::class)->adopt($requester ?? $actor, (int) $tenant->id, 'Activate verified isolated DEV ERPNext site');
            }
        });
    }
}
