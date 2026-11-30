<?php

use App\ClubUnio\Services\StageMigrationTarget;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (PHP_SAPI !== 'cli' || $db->getDriverName() !== 'pgsql'
            || (! in_array($db->getDatabaseName(), ['clubunio_dev', 'clubunio_stage', 'clubunio_prod'], true)
                && ! StageMigrationTarget::allows($db))) {
            throw new LogicException('Reviewed ClubUnio migration target required');
        }
        $db->statement("SET LOCAL lock_timeout='5s'");
        $db->unprepared($this->sql());
    }

    public function sql(): string
    {
        return 'ALTER TABLE clubora.club_functions ADD COLUMN is_board boolean NOT NULL DEFAULT false;';
    }

    public function down(): void
    {
        throw new LogicException('Preserve board classifications and audit; use reviewed additive rollback.');
    }
};
