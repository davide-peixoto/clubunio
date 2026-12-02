<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (! \App\ClubUnio\Services\StageMigrationTarget::allows($db)) {
            throw new LogicException('Unexpected target');
        }
        $db->statement('ALTER TABLE clubora.members ADD COLUMN sfv_person_id varchar(30), ADD COLUMN js_number varchar(30)');
        $db->statement("ALTER TABLE clubora.members ADD CONSTRAINT members_sfv_person_id_digits CHECK (sfv_person_id IS NULL OR sfv_person_id ~ '^[0-9]{1,30}$'), ADD CONSTRAINT members_js_number_digits CHECK (js_number IS NULL OR js_number ~ '^[0-9]{1,30}$')");
        $db->statement('CREATE UNIQUE INDEX members_tenant_sfv_person_unique ON clubora.members(tenant_id, sfv_person_id) WHERE sfv_person_id IS NOT NULL');
    }

    public function down(): void
    {
        // Identifier data must be exported and explicitly reviewed before destructive rollback.
        throw new LogicException('Association identifiers require an explicitly reviewed data-preserving rollback');
    }
};
