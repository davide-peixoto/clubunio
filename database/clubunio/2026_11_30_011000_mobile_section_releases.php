<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection='clubunio';
    public function up(): void {
        $db=DB::connection('clubunio');
        foreach($db->table('clubora.tenants')->pluck('id') as $tenant) {
            foreach(['Platzverfugbarkeit','Anlagenstatus','Platzreservationen','ChatUebersetzung'] as $key) {
                $db->table('clubora.mobile_module_releases')->insertOrIgnore(['tenant_id'=>$tenant,'module_key'=>$key,
                    'mode'=>'all','roles'=>'[]','profile_ids'=>'[]','account_ids'=>'[]','revision'=>1]);
            }
        }
    }
    public function down(): void {throw new LogicException('Keep section policies and audit history; use a reviewed rollback.');}
};
