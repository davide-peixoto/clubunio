<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;

/** Account-wide maximum: mobile tokens can select several tenants after login. */
final class RoleMfaPolicy
{
    public const PROTECTED_ROLES = ['admin', 'office'];

    public function enabled(): bool
    {
        return config('clubunio-role-mfa.enabled') === true;
    }

    public function mandatory(Account $actor): bool
    {
        if (! $actor->active || $actor->api_only) {
            return false;
        }
        $db = DB::connection('clubunio');
        if ($db->table('clubora.platform_admins')->where('account_id', $actor->id)->where('active', true)->exists()) {
            return true;
        }
        if (app(StoreReviewMfaException::class)->allows($actor)) return false;
        return $db->table('clubora.tenant_accounts')->where('account_id', $actor->id)
            ->whereIn('role', self::PROTECTED_ROLES)
            ->exists();
    }
}
