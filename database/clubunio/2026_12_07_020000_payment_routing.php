<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $sqlite = DB::connection('clubunio')->getDriverName() === 'sqlite';
        $prefix = $sqlite ? '' : 'clubora.';
        // Composite scope protects direct database writes as well as service calls.
        if ($sqlite) {
            DB::connection('clubunio')->statement('CREATE UNIQUE INDEX clubora.payment_connection_tenant_unique ON integration_connections(id, tenant_id)');
        } else {
            Schema::connection('clubunio')->table('clubora.integration_connections', function (Blueprint $t) {
                $t->unique(['id', 'tenant_id'], 'payment_connection_tenant_unique');
            });
        }
        Schema::connection('clubunio')->create('clubora.integration_payment_policies', function (Blueprint $t) use ($prefix) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('mode', 24)->default('simulation');
            $t->string('purpose', 64);
            $t->string('online_mode', 16)->default('disabled');
            $t->unsignedBigInteger('connection_id')->nullable();
            $t->json('capabilities');
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('updated_by');
            $t->timestamps();
            $t->unique(['tenant_id', 'mode', 'purpose'], 'payment_policy_purpose_unique');
            $t->foreign('tenant_id')->references('id')->on($prefix.'tenants');
            $t->foreign('updated_by')->references('id')->on($prefix.'accounts');
            $t->foreign(['connection_id', 'tenant_id'], 'payment_policy_connection_scope_fk')
                ->references(['id', 'tenant_id'])->on($prefix.'integration_connections');
        });
    }

    public function down(): void
    {
        if (Schema::connection('clubunio')->hasTable('clubora.integration_payment_policies')
            && DB::connection('clubunio')->table('clubora.integration_payment_policies')->exists()) {
            throw new RuntimeException('payment_policy_history_not_empty');
        }
        Schema::connection('clubunio')->dropIfExists('clubora.integration_payment_policies');
        if (DB::connection('clubunio')->getDriverName() === 'sqlite') {
            DB::connection('clubunio')->statement('DROP INDEX IF EXISTS clubora.payment_connection_tenant_unique');
        } else {
            Schema::connection('clubunio')->table('clubora.integration_connections', function (Blueprint $t) {
                $t->dropUnique('payment_connection_tenant_unique');
            });
        }
    }
};
