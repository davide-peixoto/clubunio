<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';
    public function up(): void
    {
        $db=DB::connection('clubunio');
        $db->getSchemaBuilder()->create('clubora.mobile_module_releases',function(Blueprint $t){
            $t->bigIncrements('id'); $t->bigInteger('tenant_id'); $t->string('module_key',80);
            $t->string('mode',16)->default('off'); $t->jsonb('roles'); $t->jsonb('profile_ids'); $t->jsonb('account_ids');
            $t->bigInteger('revision')->default(1); $t->unique(['tenant_id','module_key'],'mobile_module_release_identity');
        });
        if($db->getDriverName()==='pgsql') {
            $db->statement("ALTER TABLE clubora.mobile_module_releases ADD CONSTRAINT mobile_release_mode CHECK (mode IN ('off','pilot','all')), ADD CONSTRAINT mobile_release_revision CHECK (revision>0), ADD CONSTRAINT mobile_release_arrays CHECK (jsonb_typeof(roles)='array' AND jsonb_typeof(profile_ids)='array' AND jsonb_typeof(account_ids)='array'), ADD CONSTRAINT mobile_release_tenant FOREIGN KEY(tenant_id) REFERENCES clubora.tenants(id)");
        }
        foreach($db->table('clubora.tenants')->pluck('id') as $tenant) {
            $db->table('clubora.mobile_module_options')->insertOrIgnore(['tenant_id'=>$tenant,'key'=>'Chat','name'=>'app-modules.chat','sort_order'=>0,'active'=>true]);
            $db->table('clubora.mobile_module_releases')->insert(['tenant_id'=>$tenant,'module_key'=>'Chat','mode'=>'off','roles'=>'[]','profile_ids'=>'[]','account_ids'=>'[]','revision'=>1]);
        }
    }
    public function down(): void {throw new LogicException('Preserve release policies and audit history; use a reviewed rollback.');}
};
