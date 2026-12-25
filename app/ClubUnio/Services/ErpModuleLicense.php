<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\DB;

final class ErpModuleLicense
{
    // Always read the current entitlement. Cached sessions and old model objects cannot grant access.
    public static function enabled(int $tenant): bool
    {
        $row = DB::connection('clubunio')->table('clubora.tenants')->where('id', $tenant)->first();
        return in_array($row->erp_module_enabled ?? false, [true, 1, '1'], true);
    }

    public static function require(int $tenant): void
    {
        abort_unless(self::enabled($tenant), 403, trans('erp_module.required'));
    }
}
