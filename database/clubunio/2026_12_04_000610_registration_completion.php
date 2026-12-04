<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';
    public function sql(): string
    {
        return "ALTER TABLE clubora.registration_processes ADD completed_at timestamptz, ADD completion_source varchar(50);";
    }
    public function up(): void { DB::connection('clubunio')->unprepared($this->sql()); }
    public function down(): void { throw new LogicException('Preserve completed admission history; reviewed rollback required'); }
};
