<?php

namespace App\ClubUnio\Integrations\Accounting;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\KeycloakAccountLinks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ErpNextSites
{
    public static function enabled(): bool
    {
        return config('clubunio-erpnext-sites.enabled') === true
            && config('app.url') === 'https://dev.clubunio.ch';
    }

    public static function origin(string $id): string
    {
        abort_unless(Str::isUuid($id) && $id === strtolower($id), 422);

        return 'https://club-'.str_replace('-', '', $id).'.clubs.erp-dev.clubunio.com';
    }

    public function activeSite(int $tenantId): ?object
    {
        if (!self::enabled()) {
            return null;
        }

        return $this->query()->where('tenant_id', $tenantId)->where('state', 'active')->first();
    }

    public function role(?Account $actor, Tenant $tenant): ?string
    {
        $account = $actor?->fresh();
        if (!$tenant->active || !$account?->active || $account->api_only) {
            return null;
        }
        $role = DB::connection('clubunio')->table('clubora.tenant_accounts')
            ->where('account_id', $account->id)->where('tenant_id', $tenant->id)->value('role');

        return in_array($role, ['admin', 'office'], true) ? $role : null;
    }

    public function authorizeIdentity(string $siteId, ?string $bearer, string $issuer, string $subject): array
    {
        abort_unless(self::enabled(), 404);
        abort_unless($bearer !== null && preg_match('/\A[0-9a-f]{64}\z/D', $bearer), 401);
        $site = $this->query()->where('id', $siteId)->where('state', 'active')->first();
        abort_unless($site && hash_equals($site->authorization_hash, hash('sha256', $bearer)), 401);
        abort_unless(hash_equals((string) config('clubunio-verein-oidc.issuer'), $issuer), 403);

        $accountId = app(KeycloakAccountLinks::class)->accountId($issuer, $subject);
        $tenant = Tenant::findOrFail($site->tenant_id);
        abort_unless($tenant->accounting_provider === AccountingProvider::ERPNEXT, 403);
        $role = $accountId === null ? null : $this->role(Account::find($accountId), $tenant);
        abort_unless($role !== null, 403);

        return ['account_id' => $accountId, 'role' => $role];
    }

    private function query(): Builder
    {
        return DB::connection('clubunio')->table('clubora.erpnext_sites');
    }
}
