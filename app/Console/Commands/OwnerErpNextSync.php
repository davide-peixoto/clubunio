<?php

namespace App\Console\Commands;

use App\ClubUnio\Services\ErpNextSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class OwnerErpNextSync extends Command
{
    protected $signature='clubunio:owner-erpnext-sync {--limit=25}';
    protected $description='Synchronize owner support Issues and explicitly published replies';
    public function handle(ErpNextSupport $service): int
    {
        if (!$service->enabled()) return self::SUCCESS;
        $limit=filter_var($this->option('limit'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
        if (!$limit) return self::INVALID;
        $ok=$failed=0;
        foreach (DB::connection('clubunio')->table('clubora.support_erpnext_links')->orderByRaw('last_attempt_at IS NOT NULL')->orderBy('last_attempt_at')->limit($limit)->pluck('ticket_id') as $id) {
            try {$service->process($id) ? $ok++ : $failed++;}catch(\Throwable){$failed++;}
        }
        $this->line(json_encode(['synced'=>$ok,'attention'=>$failed],JSON_THROW_ON_ERROR));
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
