<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        $db->getSchemaBuilder()->table('clubora.mobile_module_releases', function (Blueprint $table) {
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
        });
        if ($db->getDriverName() === 'pgsql') {
            $db->statement("ALTER TABLE clubora.mobile_module_releases ADD CONSTRAINT mobile_penalty_release_window CHECK (
                (starts_at IS NULL AND ends_at IS NULL) OR
                (module_key = 'Penalty' AND starts_at IS NOT NULL AND ends_at IS NOT NULL AND starts_at < ends_at)
            )");
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve scheduled release policies and audit history.');
    }
};
