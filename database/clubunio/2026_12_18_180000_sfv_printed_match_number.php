<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (!\App\ClubUnio\Services\StageMigrationTarget::allows($db)) {
            throw new LogicException('Unexpected target');
        }
        $db->statement('ALTER TABLE clubora.sfv_schedule ADD COLUMN match_number bigint CHECK (match_number > 0)');
        $db->statement('CREATE INDEX sfv_schedule_printed_number ON clubora.sfv_schedule (tenant_id, match_number) WHERE match_number IS NOT NULL');
    }

    public function down(): void
    {
        throw new LogicException('Reviewed restore required');
    }
};
