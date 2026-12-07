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
        if ($sqlite) {
            DB::connection('clubunio')->statement('CREATE UNIQUE INDEX clubora.payment_attempt_scope_unique ON integration_payment_attempts(id, tenant_id, connection_id, invoice_id)');
        } else {
            Schema::connection('clubunio')->table('clubora.integration_payment_attempts', fn (Blueprint $t) => $t->unique(['id', 'tenant_id', 'connection_id', 'invoice_id'], 'payment_attempt_scope_unique'));
        }
        Schema::connection('clubunio')->create('clubora.integration_payment_attempt_routes', function (Blueprint $t) use ($prefix) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedInteger('invoice_revision');
            $t->unsignedBigInteger('attempt_id');
            $t->unsignedBigInteger('connection_id');
            $t->string('purpose', 64);
            $t->unsignedBigInteger('amount_minor');
            $t->string('currency', 3);
            $t->text('binding_encrypted');
            $t->timestampTz('created_at');
            // An unresolved invoice cannot silently acquire another provider or charge.
            $t->unique(['tenant_id', 'invoice_id'], 'payment_invoice_route_unique');
            $t->unique('attempt_id', 'payment_attempt_route_unique');
            $t->foreign(['attempt_id', 'tenant_id', 'connection_id', 'invoice_id'], 'payment_route_attempt_scope_fk')
                ->references(['id', 'tenant_id', 'connection_id', 'invoice_id'])->on($prefix.'integration_payment_attempts');
            $t->foreign(['connection_id', 'tenant_id'], 'payment_route_connection_scope_fk')
                ->references(['id', 'tenant_id'])->on($prefix.'integration_connections');
        });
    }

    public function down(): void
    {
        if (Schema::connection('clubunio')->hasTable('clubora.integration_payment_attempt_routes')
            && DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')->exists()) {
            throw new LogicException('Payment route evidence requires a reviewed rollback');
        }
        Schema::connection('clubunio')->dropIfExists('clubora.integration_payment_attempt_routes');
        if (DB::connection('clubunio')->getDriverName() === 'sqlite') {
            DB::connection('clubunio')->statement('DROP INDEX IF EXISTS clubora.payment_attempt_scope_unique');
        } else {
            Schema::connection('clubunio')->table('clubora.integration_payment_attempts', fn (Blueprint $t) => $t->dropUnique('payment_attempt_scope_unique'));
        }
    }
};
