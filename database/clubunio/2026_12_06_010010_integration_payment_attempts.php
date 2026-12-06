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
        $prefix = DB::connection('clubunio')->getDriverName() === 'sqlite' ? '' : 'clubora.';
        Schema::connection('clubunio')->create('clubora.integration_payment_attempts', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('connection_id');
            $table->unsignedBigInteger('invoice_id');
            $table->string('reference', 100);
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('provider', 32);
            $table->string('status', 24)->default('simulated_pending');
            $table->timestamps();
            $table->unique(['tenant_id', 'connection_id', 'reference'], 'integration_payment_attempt_ref_unique');
            $table->foreign('tenant_id')->references('id')->on($prefix.'tenants');
            $table->foreign('connection_id')->references('id')->on($prefix.'integration_connections');
        });
    }
};
