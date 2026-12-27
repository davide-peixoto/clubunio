<?php
use App\ClubUnio\Services\StageMigrationTarget;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (!StageMigrationTarget::isStage($db)) throw new LogicException('Stage only');
        $db->statement('ALTER TABLE clubora.tenants ADD COLUMN IF NOT EXISTS erp_module_enabled boolean NOT NULL DEFAULT false');
    }
};
