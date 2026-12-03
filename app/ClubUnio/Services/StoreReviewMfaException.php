<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;

/** Explicit DEV-only exception for the isolated synthetic Store-review fixture. */
final class StoreReviewMfaException
{
    public function allows(Account $actor): bool
    {
        $entries = config('clubunio-role-mfa.store_review_exceptions', []);
        if (!is_array($entries) || $entries === [] || !$actor->active || $actor->api_only
            || config('app.url') !== 'https://dev.clubunio.ch'
            || DB::connection('clubunio')->getDatabaseName() !== 'clubunio_dev'
            || !preg_match('/\Ahorizon\.review\.admin\.(apple|google)@example\.invalid\z/D', (string)$actor->username)) {
            return false;
        }
        $entry = collect($entries)->first(fn ($row) => is_array($row)
            && ($row['account_id'] ?? null) === (int)$actor->id
            && ($row['username'] ?? null) === $actor->username
            && is_string($row['subject'] ?? null) && $row['subject'] !== '');
        if (!$entry) return false;
        $db = DB::connection('clubunio');
        // Any additional club/platform assignment revokes the exception immediately.
        if ($db->table('clubora.platform_admins')->where('account_id',$actor->id)->exists()) return false;
        $memberships = $db->table('clubora.tenant_accounts')->where('account_id',$actor->id)->get();
        if ($memberships->count() !== 1 || (int)$memberships[0]->tenant_id !== 19490
            || $memberships[0]->role !== 'admin'
            || !$db->table('clubora.tenants')->where('id',19490)->where('slug','fc-horizon-demo')->exists()) return false;
        $links = $db->table('clubora.keycloak_account_links')->where('account_id',$actor->id)->get();
        return $links->count() === 1
            && $links[0]->issuer === config('clubunio-verein-oidc.issuer')
            && $links[0]->subject === $entry['subject'];
    }
}
